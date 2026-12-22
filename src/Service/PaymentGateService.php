<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Core\Ordo\Shipping\ShippingRules;
use Lohndruckerei\Ordo\Event\PaymentClearanceEvent;
use Lohndruckerei\Ordo\Event\PaymentProofConfirmedEvent;
use Lohndruckerei\Ordo\Event\PaymentProofRejectedEvent;
use Lohndruckerei\Ordo\Event\PaymentProofReleasedEvent;
use Lohndruckerei\Ordo\Migration\Migration1795003000StationShipping;
use Lohndruckerei\Ordo\Event\PaymentClearedEvent;
use Lohndruckerei\Ordo\Event\PaymentWithdrawnEvent;
use Psr\Log\LoggerInterface;
use Shopware\Core\Content\Media\MediaService;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\StateMachine\StateMachineRegistry;
use Shopware\Core\System\StateMachine\Transition;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * Zahlungstor bei Vorkasse (KONZEPT E30, Vertrag admin-api.md 1.1, 5.3): Freigabe von Hand, Rücknahme, „als bezahlt
 * markieren“ und die Ereignisse `ordo.order.payment_cleared`/`_withdrawn`.
 *
 * Jeder Wechsel von „geklärt“ ↔ „nicht geklärt“ (vorher/nachher über PaymentClearance) läuft durch changed(): erst
 * Protokoll, dann Ordos eigene Folge (Freigabe-Tor neu abgleichen), zuletzt das Ereignis für andere Plugins – beides
 * abgesichert wie F16. Gleich vorher und nachher → nichts.
 */
class PaymentGateService
{
    public const TYPE_RELEASED = 'payment_released';
    public const TYPE_WITHDRAWN_RELEASE = 'payment_release_withdrawn';
    public const TYPE_MARKED_PAID = 'payment_marked_paid';
    public const TYPE_CLEARED = 'payment_cleared';
    public const TYPE_WITHDRAWN = 'payment_withdrawn';
    public const TYPE_PROOF_RELEASED = 'payment_proof_released';
    public const TYPE_PROOF_CONFIRMED = 'payment_proof_confirmed';
    public const TYPE_PROOF_REJECTED = 'payment_proof_rejected';
    public const PROOF_MAX_SIZE = 20 * 1024 * 1024;

    public function __construct(
        private readonly Connection $connection,
        private readonly PaymentClearance $clearance,
        private readonly OrderFileService $orderFileService,
        private readonly ArtworkSync $artworkSync,
        private readonly StateMachineRegistry $stateMachineRegistry,
        private readonly EventDispatcherInterface $dispatcher,
        private readonly LoggerInterface $logger,
        /** E-3 (Vertrag 1.45, 5.28): Pecunias Dienst `pecunia.payment_booking` (Nachweis bestätigen = Zahlungseingang buchen) */
        private readonly ?object $paymentBooking = null,
        private readonly ?MediaService $mediaService = null,
        private readonly ?TaskService $tasks = null,
    ) {
    }

    /**
     * Antwort von `GET /order/{ordoOrderId}/payment`. Name der Zahlart in der Sprache der Bestellung, Rückfall auf die
     * Sprachkette von `$context` (Admin-Request), dann Systemsprache.
     *
     * @return array<string, mixed>
     */
    public function view(string $ordoOrderId, ?Context $context = null): array
    {
        $orderId = $this->orderIdOf($ordoOrderId);
        $state = $this->clearance->evaluate($orderId, null, $context?->getLanguageIdChain());
        $blocking = $this->blockingPositions($ordoOrderId);

        return [
            'cleared' => $state['cleared'],
            'reason' => $state['reason'],
            'at' => $state['at'],
            'payment' => $state['payment'],
            'release' => $state['release'],
            'withdrawal' => $state['withdrawal'],
            'markedPaid' => $state['markedPaid'],
            // Stationen Stufe 4 (admin-api.md 1.24, 5.15.2)
            'proof' => $state['proof'] ?? null,
            'paymentStatus' => ShippingRules::paymentStatus($state, $state['proof'] ?? null),
            'withdrawable' => $state['release'] !== null && $blocking === [],
            'blockingPositions' => $blocking,
        ];
    }

    /** „Zahlung freigeben“: Freigabe der ganzen Bestellung von Hand, Grund Pflicht. */
    public function release(string $ordoOrderId, ?string $reason, Context $context): array
    {
        $reason = self::requireReason($reason);
        $orderId = $this->orderIdOf($ordoOrderId);
        $before = $this->clearance->evaluate($orderId);
        if ($before['cleared']) {
            throw new \InvalidArgumentException(\sprintf('Die Zahlung ist schon geklärt (%s).', PaymentClearance::clearedText($before['reason'], $before['payment'])));
        }
        $actor = $this->orderFileService->actor($context);
        $this->write($ordoOrderId, ['payment_release' => [
            'at' => self::now(), 'userId' => $actor['id'], 'userName' => $actor['name'], 'reason' => $reason,
        ]]);
        $this->orderFileService->log($ordoOrderId, self::TYPE_RELEASED, $reason, [
            'reason' => $reason, 'clearedBefore' => $before['cleared'], 'reasonBefore' => $before['reason'],
        ], $context);
        $this->changed($orderId, $before, $this->clearance->evaluate($orderId), $context, 'payment_release');

        return $this->view($ordoOrderId, $context);
    }

    /** „Freigabe zurücknehmen“: nur, solange keine Position hinter dem Tor ist. */
    public function withdraw(string $ordoOrderId, ?string $reason, Context $context): array
    {
        $reason = self::requireReason($reason);
        $orderId = $this->orderIdOf($ordoOrderId);
        $before = $this->clearance->evaluate($orderId);
        if ($before['release'] === null) {
            throw new \InvalidArgumentException('Es gibt keine Freigabe von Hand, die zurückgenommen werden kann.');
        }
        $blocking = $this->blockingPositions($ordoOrderId);
        if ($blocking !== []) {
            throw new \InvalidArgumentException('Freigabe kann nicht zurückgenommen werden, Positionen sind schon hinter dem Tor: '
                . implode(', ', array_map(static fn (array $p): string => \sprintf('%s (%s)', $p['label'] ?? $p['positionId'], $p['state']), $blocking)));
        }
        $actor = $this->orderFileService->actor($context);
        $this->write($ordoOrderId, [
            'payment_release' => null,
            'payment_withdrawal' => [
                'at' => self::now(), 'userId' => $actor['id'], 'userName' => $actor['name'], 'reason' => $reason,
                'releasedAt' => $before['release']['at'] ?? null,
            ],
        ]);
        $this->orderFileService->log($ordoOrderId, self::TYPE_WITHDRAWN_RELEASE, $reason, [
            'reason' => $reason, 'releasedAt' => $before['release']['at'] ?? null, 'releasedBy' => $before['release']['userName'] ?? null,
        ], $context);
        $this->changed($orderId, $before, $this->clearance->evaluate($orderId), $context, 'payment_withdraw');

        return $this->view($ordoOrderId, $context);
    }

    /**
     * E-3 (Vertrag 1.45, 5.28): Pecunia meldet `pecunia.payment.settled` bzw. `pecunia.payment.unsettled`. Vorher mit dem umgekehrten Stand
     * rechnen, nachher mit Pecunias Antwort; nur ein echter Wechsel des Tors löst Protokoll, Abgleich und Ereignis aus (idempotent).
     */
    public function onPecuniaPayment(string $orderId, bool $settled, Context $context): void
    {
        if (!Uuid::isValid($orderId)) {
            return;
        }
        $orderId = strtolower($orderId);
        $before = $this->clearance->evaluate($orderId, ['settled' => !$settled]);
        $after = $this->clearance->evaluate($orderId);
        $this->changed($orderId, $before, $after, $context, 'pecunia.payment.' . ($settled ? 'settled' : 'unsettled'));
        if ($settled) {
            $this->confirmProofByPayment($orderId, $after, $context);
        }
    }

    public const TYPE_REMINDER_SENT = 'payment_reminder_sent';
    public const TYPE_INFO_SENT = 'payment_info_sent';

    /**
     * Pecunia hat eine Vorkasse-Erinnerung gesendet (`pecunia.payment.reminder_due`, 5.28.4): Vermerk in der Akte (Pecunia führt kein
     * eigenes Aktenprotokoll) und bei der letzten Stufe, zum ersten Mal erreicht (`final && !repeat`), die Aufgabe „Zahlung klären“.
     * Wirft nie.
     *
     * @param array<string, mixed> $reminder `getReminder()`: level, final, manual, repeat, reason, …
     */
    public function onPecuniaReminder(string $orderId, array $reminder, Context $context): void
    {
        try {
            $level = (int) ($reminder['level'] ?? 0);
            $final = (bool) ($reminder['final'] ?? false);
            $repeat = (bool) ($reminder['repeat'] ?? false);
            $reason = \is_string($reminder['reason'] ?? null) && $reminder['reason'] !== '' ? $reminder['reason'] : null;
            foreach ($this->tasks?->ordoOrderIds($orderId) ?? self::ordoOrderIdsOf($this->connection, $orderId) as $ordoOrderId) {
                $this->orderFileService->log($ordoOrderId, self::TYPE_REMINDER_SENT, self::reminderText($level, $final, (bool) ($reminder['manual'] ?? false), $repeat, $reason), [
                    'level' => $level, 'final' => $final, 'manual' => (bool) ($reminder['manual'] ?? false), 'repeat' => $repeat, 'reason' => $reason, 'source' => 'pecunia',
                ], $context);
                if ($final && !$repeat) {
                    $this->tasks?->raise(TaskRules::PAYMENT_OPEN, $ordoOrderId, null, 'pecunia', null, [
                        'level' => $level, 'orderNumber' => $reminder['orderNumber'] ?? null,
                    ], null, 'Zahlung klären: letzte Zahlungserinnerung gesendet, Zahlung nicht geklärt');
                }
            }
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Pecunias Zahlungserinnerung nicht in die Akte übernommen', ['orderId' => $orderId, 'exception' => $e->getMessage()]);
        }
    }

    /** Pecunia hat die Zahlungsinformation erneut gesendet (`pecunia.payment.info_requested`): nur Vermerk in der Akte. Wirft nie. */
    public function onPecuniaInfoRequested(string $orderId, ?string $reason, Context $context): void
    {
        try {
            foreach ($this->tasks?->ordoOrderIds($orderId) ?? self::ordoOrderIdsOf($this->connection, $orderId) as $ordoOrderId) {
                $this->orderFileService->log($ordoOrderId, self::TYPE_INFO_SENT, 'Zahlungsinformation erneut gesendet' . ($reason !== null && $reason !== '' ? ': ' . $reason : ''), [
                    'reason' => $reason, 'source' => 'pecunia',
                ], $context);
            }
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Pecunias Zahlungsinformation nicht in die Akte übernommen', ['orderId' => $orderId, 'exception' => $e->getMessage()]);
        }
    }

    public static function reminderText(int $level, bool $final, bool $manual, bool $repeat, ?string $reason): string
    {
        $text = $final
            ? \sprintf('Letzte Zahlungserinnerung (Stufe %d) %sgesendet – mit Frage nach Stornierung', $level, $repeat ? 'erneut ' : '')
            : \sprintf('Zahlungserinnerung %d gesendet', $level);
        $text .= $manual ? ' (von Hand)' : ' (Automatik)';

        return $reason !== null ? $text . ': ' . $reason : $text;
    }

    /** @return list<string> */
    private static function ordoOrderIdsOf(Connection $connection, string $orderId): array
    {
        if (!Uuid::isValid($orderId)) {
            return [];
        }

        return array_map('strval', $connection->fetchFirstColumn(
            'SELECT LOWER(HEX(`id`)) FROM `ld_ordo_order` WHERE `order_id` = :id',
            ['id' => Uuid::fromHexToBytes($orderId)],
        ));
    }

    /** Bestellung storniert → Aufgabe „Zahlung klären“ erledigt (Automatik, bisher bei den Ordo-Erinnerungen). Wirft nie. */
    public function onOrderCancelled(string $orderId): void
    {
        try {
            foreach ($this->tasks?->ordoOrderIds($orderId) ?? [] as $ordoOrderId) {
                $this->tasks?->resolve(TaskRules::PAYMENT_OPEN, $ordoOrderId, null, 'Bestellung storniert');
            }
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Aufgabe „Zahlung klären“ nach Stornierung nicht erledigt', ['orderId' => $orderId, 'exception' => $e->getMessage()]);
        }
    }

    /**
     * @param array{cleared: bool, reason: ?string, payment: ?array<string, mixed>, ordoOrderId: ?string} $before
     * @param array{cleared: bool, reason: ?string, payment: ?array<string, mixed>, ordoOrderId: ?string} $after
     */
    private function changed(string $orderId, array $before, array $after, Context $context, string $trigger): void
    {
        if ($before['cleared'] === $after['cleared']) {
            return;
        }
        $eventId = Uuid::randomHex();
        $cleared = $after['cleared'];
        $ordoOrderId = $after['ordoOrderId'];
        if ($ordoOrderId !== null) {
            $message = $cleared
                ? 'Zahlung geklärt: ' . PaymentClearance::clearedText($after['reason'], $after['payment'])
                : \sprintf('Zahlung nicht mehr geklärt (%s)', PaymentClearance::openText($after['payment']));
            $this->orderFileService->log($ordoOrderId, $cleared ? self::TYPE_CLEARED : self::TYPE_WITHDRAWN, $message, [
                'cleared' => $cleared, 'reason' => $after['reason'], 'reasonBefore' => $before['reason'], 'eventId' => $eventId, 'trigger' => $trigger,
            ], $context);
        }

        $name = $cleared ? PaymentClearedEvent::EVENT_NAME : PaymentWithdrawnEvent::EVENT_NAME;
        try {
            // Ordos eigene Folge: Positionen vor dem Tor neu abgleichen (E30)
            $this->artworkSync->syncOrder($orderId, $name);
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Abgleich nach Wechsel des Zahlungstors fehlgeschlagen', ['orderId' => $orderId, 'event' => $name, 'exception' => $e->getMessage()]);
        }

        if ($cleared && $ordoOrderId !== null) {
            // E32: Aufgabe „Zahlung klären“ erledigt sich (wirft nie)
            $this->tasks?->resolve(TaskRules::PAYMENT_OPEN, $ordoOrderId, null, 'Zahlung geklärt');
        }

        $actor = $this->orderFileService->actor($context);
        $payment = [
            'orderId' => $orderId,
            'eventId' => $eventId,
            'occurredAt' => self::now(),
            'cleared' => $cleared,
            'reason' => $cleared ? $after['reason'] : null,
            'actor' => ['type' => $actor['id'] !== null ? 'user' : 'system', 'userId' => $actor['id'], 'name' => $actor['name']],
        ];
        try {
            $event = $cleared ? new PaymentClearedEvent($payment, $context) : new PaymentWithdrawnEvent($payment, $context);
            $this->dispatch($event);
        } catch (\Throwable $e) {
            // Flows und Mails anderer Plugins dürfen den gespeicherten Wechsel nicht abbrechen (F16)
            $this->logger->error('Ordo: Ereignis des Zahlungstors fehlgeschlagen (Wechsel ist gespeichert)', [
                'orderId' => $orderId, 'event' => $name, 'exception' => $e->getMessage(),
            ]);
        }
    }

    private function dispatch(PaymentClearanceEvent $event): void
    {
        $this->dispatcher->dispatch($event, $event->getName());
    }

    /**
     * Positionen hinter dem Tor (nicht vor dem Tor, nicht angehalten, nicht storniert).
     *
     * @return list<array{positionId: string, lineItemId: string, label: ?string, state: string}>
     */
    public function blockingPositions(string $ordoOrderId): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(p.id)) AS positionId, LOWER(HEX(p.order_line_item_id)) AS lineItemId, li.label AS label, s.technical_name AS state
             FROM ld_ordo_position p
             JOIN state_machine_state s ON s.id = p.state_id
             LEFT JOIN order_line_item li ON li.id = p.order_line_item_id AND li.version_id = :version
             WHERE p.ordo_order_id = :id
             ORDER BY li.position, p.id',
            ['id' => Uuid::fromHexToBytes(strtolower($ordoOrderId)), 'version' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)]
        );
        $result = [];
        foreach ($rows as $row) {
            if (!self::behindGate((string) $row['state'])) {
                continue;
            }
            $result[] = [
                'positionId' => (string) $row['positionId'],
                'lineItemId' => (string) $row['lineItemId'],
                'label' => $row['label'] !== null ? (string) $row['label'] : null,
                'state' => (string) $row['state'],
            ];
        }

        return $result;
    }

    /** Hinter dem Tor = `released` oder später: nicht in AUTOMATIC_FROM, nicht angehalten, nicht storniert. */
    public static function behindGate(string $state): bool
    {
        return !\in_array($state, ArtworkGate::AUTOMATIC_FROM, true)
            && !\in_array($state, [PositionState::ON_HOLD, PositionState::CANCELLED], true);
    }

    public static function requireReason(?string $reason): string
    {
        $reason = trim((string) $reason);
        if ($reason === '') {
            throw new \InvalidArgumentException('Bitte einen Grund angeben.');
        }

        return mb_substr($reason, 0, 1000);
    }

    /** Bestellung zur Akte; unbekannte Akte → \OutOfBoundsException (404). */
    private function orderIdOf(string $ordoOrderId): string
    {
        $orderId = Uuid::isValid($ordoOrderId) ? $this->connection->fetchOne(
            'SELECT LOWER(HEX(`order_id`)) FROM `ld_ordo_order` WHERE `id` = :id',
            ['id' => Uuid::fromHexToBytes(strtolower($ordoOrderId))]
        ) : false;
        if ($orderId === false) {
            throw new \OutOfBoundsException(\sprintf('Akte %s nicht gefunden.', $ordoOrderId));
        }

        return (string) $orderId;
    }

    private function transactionState(string $transactionId): ?string
    {
        $state = $this->connection->fetchOne(
            'SELECT s.technical_name FROM order_transaction t JOIN state_machine_state s ON s.id = t.state_id
             WHERE t.id = :id AND t.version_id = :version',
            ['id' => Uuid::fromHexToBytes($transactionId), 'version' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)]
        );

        return $state === false ? null : (string) $state;
    }

    /** @param array<string, array<string, mixed>|null> $values Spalte => JSON-Wert */
    private function write(string $ordoOrderId, array $values): void
    {
        $data = ['updated_at' => (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format(Defaults::STORAGE_DATE_TIME_FORMAT)];
        foreach ($values as $column => $value) {
            $data[$column] = $value === null ? null : json_encode($value, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE);
        }
        $this->connection->update('ld_ordo_order', $data, ['id' => Uuid::fromHexToBytes(strtolower($ordoOrderId))]);
    }

    // ------------------------------------------------------------------ Freigabe auf Nachweis (Vertrag 1.24, 5.15.2)

    /**
     * „Freigabe auf Nachweis“: Beleg des Kunden ist Pflicht (Dateien aus der Anfrage bzw. schon gespeicherte Medien), das Tor öffnet
     * sofort, Zahlstatus „Nachweis, unbestätigt“.
     *
     * @param list<array{content: string, fileName: string}> $uploads
     * @param list<string>                                    $mediaIds
     */
    public function releaseOnProof(string $ordoOrderId, array $uploads, array $mediaIds, ?string $note, mixed $amount, mixed $paidAt, Context $context): array
    {
        $orderId = $this->orderIdOf($ordoOrderId);
        $before = $this->clearance->evaluate($orderId);
        if ($before['cleared']) {
            throw new \InvalidArgumentException(\sprintf('Die Zahlung ist schon geklärt (%s).', PaymentClearance::clearedText($before['reason'], $before['payment'])));
        }
        $files = [];
        foreach ($mediaIds as $mediaId) {
            $files[] = ['mediaId' => $mediaId, 'fileName' => null, 'mimeType' => null, 'size' => null];
        }
        foreach (\array_slice($uploads, 0, 5) as $upload) {
            $files[] = $this->storeProofFile($upload['content'], $upload['fileName'], $context);
        }
        if ($files === []) {
            throw new \InvalidArgumentException('Bitte den Zahlungsbeleg des Kunden anhängen.');
        }
        $note = trim((string) $note);
        $actor = $this->orderFileService->actor($context);
        $proof = [
            'status' => ShippingRules::PROOF_UNCONFIRMED,
            'files' => $files,
            'mediaIds' => array_column($files, 'mediaId'),
            'note' => $note !== '' ? mb_substr($note, 0, 1000) : null,
            'amount' => \is_numeric($amount) ? round((float) $amount, 2) : null,
            'paidAt' => \is_string($paidAt) && preg_match('/^\d{4}-\d{2}-\d{2}/', $paidAt) === 1 ? substr($paidAt, 0, 10) : null,
            'at' => self::now(), 'userId' => $actor['id'], 'userName' => $actor['name'],
            'confirmedAt' => null, 'confirmedBy' => null, 'confirmedHow' => null,
            'rejectedAt' => null, 'rejectedBy' => null, 'rejectReason' => null, 'overdueNotifiedAt' => null,
        ];
        $this->write($ordoOrderId, ['payment_proof' => $proof]);
        $this->orderFileService->log($ordoOrderId, self::TYPE_PROOF_RELEASED,
            'Freigabe auf Nachweis' . ($proof['note'] !== null ? ': ' . $proof['note'] : ''),
            ['proof' => $proof, 'reasonBefore' => $before['reason']], $context);
        $this->tasks?->resolve(TaskRules::PAYMENT_PROOF_REJECTED, $ordoOrderId, null, 'Neuer Nachweis', null, 'proof:' . $ordoOrderId);
        $this->changed($orderId, $before, $this->clearance->evaluate($orderId), $context, 'payment_proof');
        $this->dispatchProof(PaymentProofReleasedEvent::class, $orderId, $proof, $context);

        return $this->view($ordoOrderId, $context);
    }

    /**
     * Buchhaltung bestätigt den Nachweis. E-3 (Vertrag 1.45, 5.28): Ordo bucht nicht selbst, sondern ruft Pecunias
     * `pecunia.payment_booking->book(orderId, amount, note, Context)`; Pecunia meldet danach `pecunia.payment.settled`.
     */
    public function confirmProof(string $ordoOrderId, ?string $note, Context $context): array
    {
        $orderId = $this->orderIdOf($ordoOrderId);
        $state = $this->clearance->evaluate($orderId);
        $proof = $state['proof'] ?? null;
        if (($proof['status'] ?? null) !== ShippingRules::PROOF_UNCONFIRMED) {
            throw new \InvalidArgumentException('Es gibt keinen unbestätigten Nachweis.');
        }
        if ($this->paymentBooking === null || !method_exists($this->paymentBooking, 'book')) {
            throw new \InvalidArgumentException('Ohne Pecunia kann der Nachweis nicht gebucht werden.');
        }
        $actor = $this->orderFileService->actor($context);
        $note = trim((string) $note);
        $proof = ['status' => ShippingRules::PROOF_CONFIRMED, 'confirmedAt' => self::now(), 'confirmedBy' => $actor['name'], 'confirmedHow' => 'manual',
            'confirmNote' => $note !== '' ? mb_substr($note, 0, 1000) : null] + $proof;
        $this->write($ordoOrderId, ['payment_proof' => $proof]);
        $payment = $state['payment'];
        // ab 1.27 (Welle 1 O7): eine Teilzahlung (`paid_partially`, z. B. aus der OP-Liste) nicht stillschweigend auf `paid` setzen;
        // den Rest bucht die Buchhaltung in Pecunia („Zahlungseingang buchen“)
        $partial = $payment !== null && ArtworkGate::paymentGroup($payment['state']) === 'partial';
        if ($partial) {
            $proof['confirmNote'] = trim(($proof['confirmNote'] ?? '') . ' (Zahlung nur teilweise eingegangen, Zahlstatus bleibt „teilweise bezahlt“)');
            $this->write($ordoOrderId, ['payment_proof' => $proof]);
        }
        if ($payment !== null && !$partial && !\in_array($payment['state'], ArtworkGate::PAYMENT_DONE, true)) {
            try {
                $booked = $this->paymentBooking->book($orderId, isset($proof['amount']) && is_numeric($proof['amount']) ? (float) $proof['amount'] : null,
                    $proof['confirmNote'] ?? null, $context);
                if (\is_array($booked) && ($booked['status'] ?? null) === 'error') {
                    $this->logger->error('Ordo: Nachweis bestätigt, Pecunia hat nicht gebucht', ['orderId' => $orderId, 'message' => $booked['message'] ?? null]);
                }
            } catch (\Throwable $e) {
                $this->logger->error('Ordo: Nachweis bestätigt, Buchung bei Pecunia fehlgeschlagen', ['orderId' => $orderId, 'exception' => $e->getMessage()]);
            }
        }
        $this->orderFileService->log($ordoOrderId, self::TYPE_PROOF_CONFIRMED,
            'Nachweis bestätigt' . ($proof['confirmNote'] !== null ? ': ' . $proof['confirmNote'] : ''), ['proof' => $proof], $context);
        $this->tasks?->resolve(TaskRules::PAYMENT_PROOF_OVERDUE, $ordoOrderId, null, 'Nachweis bestätigt', null, 'proof:' . $ordoOrderId);
        $this->dispatchProof(PaymentProofConfirmedEvent::class, $orderId, $proof, $context);

        return $this->view($ordoOrderId, $context);
    }

    /** Buchhaltung lehnt den Nachweis ab: Tor wieder zu für Positionen vor dem Tor, keine Sperre; Aufgabe an den Kundenservice. */
    public function rejectProof(string $ordoOrderId, ?string $reason, Context $context): array
    {
        $reason = self::requireReason($reason);
        $orderId = $this->orderIdOf($ordoOrderId);
        $before = $this->clearance->evaluate($orderId);
        $proof = $before['proof'] ?? null;
        if (($proof['status'] ?? null) !== ShippingRules::PROOF_UNCONFIRMED) {
            throw new \InvalidArgumentException('Es gibt keinen unbestätigten Nachweis.');
        }
        $actor = $this->orderFileService->actor($context);
        $proof = ['status' => ShippingRules::PROOF_REJECTED, 'rejectedAt' => self::now(), 'rejectedBy' => $actor['name'], 'rejectReason' => $reason] + $proof;
        $this->write($ordoOrderId, ['payment_proof' => $proof]);
        $this->orderFileService->log($ordoOrderId, self::TYPE_PROOF_REJECTED, 'Nachweis abgelehnt: ' . $reason, ['proof' => $proof], $context);
        $this->changed($orderId, $before, $this->clearance->evaluate($orderId), $context, 'payment_proof_rejected');
        $this->tasks?->resolve(TaskRules::PAYMENT_PROOF_OVERDUE, $ordoOrderId, null, 'Nachweis abgelehnt', null, 'proof:' . $ordoOrderId);
        $this->tasks?->raise(TaskRules::PAYMENT_PROOF_REJECTED, $ordoOrderId, null, 'ordo', null, ['reason' => $reason],
            null, 'Zahlungsnachweis abgelehnt: ' . $reason . ' – bitte mit dem Kunden klären (keine automatische Sperre).', 'proof:' . $ordoOrderId);
        $this->dispatchProof(PaymentProofRejectedEvent::class, $orderId, $proof, $context);

        return $this->view($ordoOrderId, $context);
    }

    /**
     * Frist ohne Bestätigung (Aufgabe `ld_ordo.payment_proof_check`): je Nachweis einmal die Aufgabe `payment_proof_overdue`.
     *
     * @return int Anzahl neu gemeldeter Nachweise
     */
    public function checkOverdueProofs(int $days, ?\DateTimeImmutable $now = null): int
    {
        if ($days <= 0) {
            return 0;
        }
        $now ??= new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $rows = $this->connection->fetchAllAssociative(
            "SELECT LOWER(HEX(`id`)) AS id, `payment_proof` FROM `ld_ordo_order` WHERE JSON_UNQUOTE(JSON_EXTRACT(`payment_proof`, '$.status')) = :status",
            ['status' => ShippingRules::PROOF_UNCONFIRMED]
        );
        $count = 0;
        foreach ($rows as $row) {
            $proof = json_decode((string) $row['payment_proof'], true);
            if (!\is_array($proof) || !ShippingRules::proofOverdue($proof, $days, $now)) {
                continue;
            }
            $proof['overdueNotifiedAt'] = $now->format(\DATE_ATOM);
            $this->write((string) $row['id'], ['payment_proof' => $proof]);
            $this->tasks?->raise(TaskRules::PAYMENT_PROOF_OVERDUE, (string) $row['id'], null, 'ordo', null, ['days' => $days],
                null, \sprintf('Zahlungsnachweis seit mehr als %d Tagen unbestätigt – bitte in der Buchhaltung prüfen (keine Sperre).', $days), 'proof:' . $row['id']);
            ++$count;
        }

        return $count;
    }

    /**
     * Beleg einer Akte als Datenstrom (nur Medien, die zum Nachweis gehören).
     *
     * @return array{stream: \Psr\Http\Message\StreamInterface, fileName: string, mimeType: string}
     */
    public function proofFile(string $ordoOrderId, string $mediaId, Context $context): array
    {
        $this->orderIdOf($ordoOrderId);
        $raw = $this->connection->fetchOne('SELECT `payment_proof` FROM `ld_ordo_order` WHERE `id` = :id', ['id' => Uuid::fromHexToBytes(strtolower($ordoOrderId))]);
        $proof = \is_string($raw) ? json_decode($raw, true) : null;
        $mediaId = strtolower($mediaId);
        foreach ((array) ($proof['files'] ?? []) as $file) {
            if (($file['mediaId'] ?? null) === $mediaId && $this->mediaService !== null) {
                $stream = $context->scope(Context::SYSTEM_SCOPE, fn (Context $c) => $this->mediaService->loadFileStream($mediaId, $c));

                return ['stream' => $stream, 'fileName' => (string) ($file['fileName'] ?? 'beleg'), 'mimeType' => (string) ($file['mimeType'] ?? 'application/octet-stream')];
            }
        }
        throw new \OutOfBoundsException('Beleg nicht gefunden.');
    }

    /** Zahlung auf anderem Weg bezahlt (Lexware über Pecunia, Buchhaltung, Anbieter) → Nachweis bestätigt sich selbst. */
    private function confirmProofByPayment(string $orderId, array $after, Context $context): void
    {
        $proof = $after['proof'] ?? null;
        $ordoOrderId = $after['ordoOrderId'] ?? null;
        if ($ordoOrderId === null || ($proof['status'] ?? null) !== ShippingRules::PROOF_UNCONFIRMED) {
            return;
        }
        try {
            $proof = ['status' => ShippingRules::PROOF_CONFIRMED, 'confirmedAt' => self::now(), 'confirmedBy' => null, 'confirmedHow' => 'paid'] + $proof;
            $this->write($ordoOrderId, ['payment_proof' => $proof]);
            $this->orderFileService->log($ordoOrderId, self::TYPE_PROOF_CONFIRMED, 'Nachweis bestätigt: Zahlung ist eingegangen', ['proof' => $proof], Context::createDefaultContext());
            $this->tasks?->resolve(TaskRules::PAYMENT_PROOF_OVERDUE, $ordoOrderId, null, 'Zahlung eingegangen', null, 'proof:' . $ordoOrderId);
            $this->dispatchProof(PaymentProofConfirmedEvent::class, $orderId, $proof, $context);
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Nachweis nicht automatisch bestätigt', ['orderId' => $orderId, 'exception' => $e->getMessage()]);
        }
    }

    /** @return array{mediaId: string, fileName: string, mimeType: string, size: int} */
    private function storeProofFile(string $content, string $fileName, Context $context): array
    {
        if ($this->mediaService === null) {
            throw new \InvalidArgumentException('Belege können gerade nicht gespeichert werden.');
        }
        if (\strlen($content) > self::PROOF_MAX_SIZE) {
            throw new \InvalidArgumentException('Der Beleg ist größer als 20 MB.');
        }
        $type = ComplaintRules::fileType(substr($content, 0, 16));
        if ($type === null) {
            throw new \InvalidArgumentException('Erlaubt sind JPG, PNG, HEIC/HEIF und PDF (am Inhalt geprüft).');
        }
        $mime = ComplaintRules::MIME[$type];
        $base = pathinfo($fileName, \PATHINFO_FILENAME);
        $base = preg_replace('/[^\w\-]+/u', '_', $base !== '' ? $base : 'beleg') ?? 'beleg';
        $mediaId = $context->scope(Context::SYSTEM_SCOPE, fn (Context $c): string => $this->mediaService->saveFile(
            $content, $type, $mime, mb_substr($base, 0, 150) . '_' . substr(Uuid::randomHex(), 0, 8), $c,
            Migration1795003000StationShipping::MEDIA_FOLDER_ENTITY, null, true,
        ));

        return ['mediaId' => $mediaId, 'fileName' => mb_substr($fileName !== '' ? $fileName : 'beleg.' . $type, 0, 255), 'mimeType' => $mime, 'size' => \strlen($content)];
    }

    /** @param array<string, mixed> $proof */
    private function dispatchProof(string $name, string $orderId, array $proof, Context $context): void
    {
        $actor = $this->orderFileService->actor($context);
        try {
            /** @var class-string<PaymentClearanceEvent> $name */
            $event = new $name([
                'orderId' => $orderId, 'eventId' => Uuid::randomHex(), 'occurredAt' => self::now(), 'proof' => $proof,
                'actor' => ['type' => $actor['id'] !== null ? 'user' : 'system', 'userId' => $actor['id'], 'name' => $actor['name']],
            ], $context);
            $this->dispatch($event);
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Ereignis zum Zahlungsnachweis fehlgeschlagen (gespeichert)', ['orderId' => $orderId, 'event' => $name, 'exception' => $e->getMessage()]);
        }
    }

    private static function now(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format(\DATE_ATOM);
    }
}
