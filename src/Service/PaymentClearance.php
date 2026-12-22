<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SystemConfig\SystemConfigService;

/**
 * Zahlungstor (KONZEPT E30, Vertrag admin-api.md 1.1, 5.3): Ist die Zahlung einer Bestellung geklärt?
 *
 * Lesedienst für andere Plugins unter der öffentlichen Service-ID `ordo.payment_clearance` (Proba fragt ihn in
 * `createForOrder`, evtl. vor Ordo): `forOrder()` rechnet bei jedem Aufruf neu aus der letzten `order_transaction` der
 * Live-Version, der Einstellung E29 und der Freigabe von Hand an der Akte; ohne Akte zählt nur die Zahlung. Wirft nie:
 * unbekannte Bestellung, keine Zahlung oder Fehler → geklärt (im Zweifel nicht blockieren).
 */
class PaymentClearance
{
    public const SERVICE_ID = 'ordo.payment_clearance';

    public const REASON_MARKED_PAID = 'marked_paid';
    public const REASON_PAID = 'paid';
    public const REASON_DEFERRED = 'deferred_method';
    public const REASON_MANUAL = 'manual_release';
    /** Freigabe auf Nachweis (Vertrag 1.24, 5.15.2): Beleg des Kunden, Zahlstatus „Nachweis, unbestätigt“. */
    public const REASON_PROOF = 'proof_release';

    public function __construct(
        private readonly Connection $connection,
        private readonly SystemConfigService $systemConfig,
        private readonly LoggerInterface $logger,
        /** E-3 (Vertrag 1.45, 5.28): Pecunias Dienst `pecunia.payment_status`; Geld gehört Pecunia, Ordo fragt nur „geklärt?“ */
        private readonly ?object $paymentStatus = null,
    ) {
    }

    /**
     * @return array{cleared: bool, reason: ?string, at: ?string, proof: ?array{status: ?string, at: ?string, amount: mixed}}
     */
    public function forOrder(string $orderId): array
    {
        try {
            $result = $this->evaluate($orderId);
            $proof = $result['proof'] ?? null;

            // E-3 (Vertrag 1.45, 5.28): `proof` für Pecunia (Stand „Nachweis da, unbestätigt“), ohne Belege und Personen
            return ['cleared' => $result['cleared'], 'reason' => $result['reason'], 'at' => $result['at'],
                'proof' => \is_array($proof) ? ['status' => $proof['status'] ?? null, 'at' => $proof['at'] ?? null, 'amount' => $proof['amount'] ?? null] : null];
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Zahlungstor nicht auswertbar, gilt als geklärt', ['orderId' => $orderId, 'exception' => $e->getMessage()]);

            return ['cleared' => true, 'reason' => null, 'at' => null, 'proof' => null];
        }
    }

    /**
     * Status der Zahlung unter `$override`: nur, wenn der Override eine Zahlung (`transactionId`, `state`) nennt und es diese ist.
     * Pecunias `settled`-Override (E-3) nennt keine Zahlung und lässt den Status unverändert (V-25, 22.12.: vorher `strtolower(null)`).
     *
     * @param array<string, mixed>|null $override
     */
    public static function overrideState(?array $override, string $transactionId, string $state): string
    {
        if (!\is_array($override) || !\is_string($override['transactionId'] ?? null) || !\is_string($override['state'] ?? null)) {
            return $state;
        }

        return strtolower($override['transactionId']) === strtolower($transactionId) ? $override['state'] : $state;
    }

    /**
     * Wie forOrder(), mit Einzelheiten für Ordo selbst (Protokollgrund, Admin-Route). Wirft bei Datenbankfehlern.
     *
     * `$override` rechnet mit einem anderen Status der Zahlung `transactionId` (für „vorher“ bei einem Zustandswechsel);
     * gilt nur, wenn das die letzte Zahlung ist.
     *
     * `methodName` kommt in der Sprache der Bestellung (Kundensichtbares in der Bestellsprache, Runde 20, 23 a), sonst in
     * der ersten Sprache aus `$languageIdChain` (Admin-API: Sprachkette des Aufrufers), dann der Systemsprache.
     *
     * @param array{transactionId?: string, state?: string, settled?: bool}|null $override
     * @param list<string>|null                                 $languageIdChain
     *
     * @return array{cleared: bool, reason: ?string, at: ?string, known: bool, payment: ?array{transactionId: string, state: string, methodId: ?string, methodName: ?string, technicalName: ?string, deferred: bool}, release: ?array<string, mixed>, markedPaid: ?array<string, mixed>, withdrawal: ?array<string, mixed>, ordoOrderId: ?string}
     */
    public function evaluate(string $orderId, ?array $override = null, ?array $languageIdChain = null): array
    {
        $unknown = ['cleared' => true, 'reason' => null, 'at' => null, 'known' => false, 'payment' => null, 'release' => null,
            'markedPaid' => null, 'withdrawal' => null, 'proof' => null, 'ordoOrderId' => null];
        if (!Uuid::isValid($orderId)) {
            return $unknown;
        }
        $orderBytes = Uuid::fromHexToBytes(strtolower($orderId));
        $live = Uuid::fromHexToBytes(Defaults::LIVE_VERSION);
        $order = $this->connection->fetchAssociative(
            'SELECT `order_date_time`, LOWER(HEX(`language_id`)) AS languageId FROM `order` WHERE `id` = :id AND `version_id` = :version',
            ['id' => $orderBytes, 'version' => $live]
        );
        if ($order === false) {
            return $unknown;
        }
        $orderDate = $order['order_date_time'];

        $file = $this->connection->fetchAssociative(
            'SELECT LOWER(HEX(`id`)) AS id, `payment_release`, `payment_marked_paid`, `payment_withdrawal`, `payment_proof` FROM `ld_ordo_order` WHERE `order_id` = :id LIMIT 1',
            ['id' => $orderBytes]
        );
        $release = $file !== false ? self::json($file['payment_release']) : null;
        $markedPaid = $file !== false ? self::json($file['payment_marked_paid']) : null;
        $withdrawal = $file !== false ? self::json($file['payment_withdrawal']) : null;
        $proof = $file !== false ? self::json($file['payment_proof'] ?? null) : null;

        $row = $this->connection->fetchAssociative(
            'SELECT LOWER(HEX(t.id)) AS transactionId, s.technical_name AS state, LOWER(HEX(t.payment_method_id)) AS methodId,
                    pm.technical_name AS technicalName, t.updated_at AS updatedAt, t.created_at AS createdAt
             FROM order_transaction t
             JOIN state_machine_state s ON s.id = t.state_id
             LEFT JOIN payment_method pm ON pm.id = t.payment_method_id
             WHERE t.order_id = :orderId AND t.version_id = :version
             ORDER BY t.created_at DESC LIMIT 1',
            ['orderId' => $orderBytes, 'version' => $live]
        );

        $payment = null;
        $paidAt = null;
        if ($row !== false) {
            $state = self::overrideState($override, (string) $row['transactionId'], (string) $row['state']);
            $payment = [
                'transactionId' => (string) $row['transactionId'],
                'state' => $state,
                'methodId' => $row['methodId'] !== null ? (string) $row['methodId'] : null,
                'methodName' => $this->methodName($row['methodId'] !== null ? (string) $row['methodId'] : null,
                    self::languageChain($languageIdChain, $order['languageId'] !== null ? (string) $order['languageId'] : null)),
                'technicalName' => $row['technicalName'] !== null ? (string) $row['technicalName'] : null,
                'deferred' => false,
            ];
            // E-3 (5.28): ob die Zahlung geklärt ist und welche Art sie hat, sagt Pecunia (Torregel und Einstellung liegen dort)
            $status = $this->pecuniaStatus($orderId);
            $payment['deferred'] = ($status['method'] ?? null) === 'invoice';
            $payment['method'] = \is_string($status['method'] ?? null) ? $status['method'] : null;
            $payment['settled'] = \is_array($override) && \array_key_exists('settled', $override) ? (bool) $override['settled'] : (bool) ($status['settled'] ?? false);
            if (\in_array($state, ArtworkGate::PAYMENT_DONE, true)) {
                $paidAt = $this->connection->fetchOne(
                    'SELECT h.created_at FROM state_machine_history h JOIN state_machine_state s ON s.id = h.to_state_id
                     WHERE h.entity_name = :entity AND h.referenced_id = :id AND s.technical_name = :state
                     ORDER BY h.created_at DESC LIMIT 1',
                    ['entity' => 'order_transaction', 'id' => Uuid::fromHexToBytes($payment['transactionId']), 'state' => $state]
                );
                $paidAt = $paidAt !== false ? (string) $paidAt : (string) ($row['updatedAt'] ?? $row['createdAt']);
            }
        }

        $decision = self::decide($payment, $release, $markedPaid, self::iso($paidAt), self::iso((string) $orderDate), $proof);

        return $decision + ['known' => true, 'payment' => $payment, 'release' => $release, 'markedPaid' => $markedPaid,
            'withdrawal' => $withdrawal, 'proof' => $proof, 'ordoOrderId' => $file !== false ? (string) $file['id'] : null];
    }

    /**
     * Die Regel ohne Datenbank (5.3): erste zutreffende Zeile bestimmt `reason`.
     *
     * @param array{transactionId: string, state: string, deferred: bool}|array<string, mixed>|null $payment
     * @param array<string, mixed>|null $release    aktive Freigabe von Hand `{at, userId, userName, reason}`
     * @param array<string, mixed>|null $markedPaid `{at, userId, userName, reason, transactionId}`
     * @param array<string, mixed>|null $proof      Freigabe auf Nachweis `{status, at, …}` (ab 1.24); zählt nur `unconfirmed`/`confirmed`
     *
     * @return array{cleared: bool, reason: ?string, at: ?string}
     */
    public static function decide(?array $payment, ?array $release, ?array $markedPaid, ?string $paidAt, ?string $orderDate, ?array $proof = null): array
    {
        if ($payment === null) {
            return ['cleared' => true, 'reason' => null, 'at' => null];
        }
        $state = (string) ($payment['state'] ?? '');
        if (\array_key_exists('settled', $payment)) {
            // E-3 (Vertrag 1.45, 5.28): Pecunia sagt „geklärt“; Freigabe auf Nachweis und von Hand bleiben bei Ordo
            if ($payment['settled'] === true) {
                if ($markedPaid !== null && \in_array($state, ['paid', 'refunded_partially'], true)
                    && strtolower((string) ($markedPaid['transactionId'] ?? '')) === strtolower((string) ($payment['transactionId'] ?? ''))) {
                    return ['cleared' => true, 'reason' => self::REASON_MARKED_PAID, 'at' => self::stringOrNull($markedPaid['at'] ?? null)];
                }
                if (!\in_array($state, ArtworkGate::PAYMENT_DONE, true) && ($payment['deferred'] ?? false) === true) {
                    return ['cleared' => true, 'reason' => self::REASON_DEFERRED, 'at' => $orderDate];
                }

                return ['cleared' => true, 'reason' => self::REASON_PAID, 'at' => $paidAt ?? $orderDate];
            }
            if ($proof !== null && \in_array($proof['status'] ?? null, ['unconfirmed', 'confirmed'], true)) {
                return ['cleared' => true, 'reason' => self::REASON_PROOF, 'at' => self::stringOrNull($proof['at'] ?? null)];
            }
            if ($release !== null) {
                return ['cleared' => true, 'reason' => self::REASON_MANUAL, 'at' => self::stringOrNull($release['at'] ?? null)];
            }

            return ['cleared' => false, 'reason' => null, 'at' => null];
        }
        if (\in_array($state, ['paid', 'refunded_partially'], true) && $markedPaid !== null && strtolower((string) ($markedPaid['transactionId'] ?? '')) === strtolower((string) ($payment['transactionId'] ?? ''))) {
            return ['cleared' => true, 'reason' => self::REASON_MARKED_PAID, 'at' => self::stringOrNull($markedPaid['at'] ?? null)];
        }
        if (\in_array($state, ArtworkGate::PAYMENT_DONE, true)) {
            return ['cleared' => true, 'reason' => self::REASON_PAID, 'at' => $paidAt];
        }
        if (($payment['deferred'] ?? false) === true && ArtworkGate::paymentDone($state, true)) {
            return ['cleared' => true, 'reason' => self::REASON_DEFERRED, 'at' => $orderDate];
        }
        if ($proof !== null && \in_array($proof['status'] ?? null, ['unconfirmed', 'confirmed'], true)) {
            return ['cleared' => true, 'reason' => self::REASON_PROOF, 'at' => self::stringOrNull($proof['at'] ?? null)];
        }
        if ($release !== null) {
            return ['cleared' => true, 'reason' => self::REASON_MANUAL, 'at' => self::stringOrNull($release['at'] ?? null)];
        }

        return ['cleared' => false, 'reason' => null, 'at' => null];
    }

    /**
     * Lesbarer Text zur Klärung fürs Protokoll, z. B. „Freigabe von Hand“ oder „Rechnung: Zahlung bei Fälligkeit“.
     *
     * @param array<string, mixed>|null $payment
     */
    public static function clearedText(?string $reason, ?array $payment): string
    {
        $state = (string) ($payment['state'] ?? '');

        return match ($reason) {
            self::REASON_MARKED_PAID => 'als bezahlt markiert',
            self::REASON_PAID => \sprintf('Zahlung „%s“', $state),
            self::REASON_DEFERRED => (string) ArtworkGate::deferredReason($state, true, isset($payment['methodName']) ? (string) $payment['methodName'] : null),
            self::REASON_MANUAL => 'Freigabe von Hand',
            self::REASON_PROOF => 'Freigabe auf Nachweis (unbestätigt)',
            default => 'ohne Zahlung',
        };
    }

    /**
     * Lesbarer Text, warum die Zahlung nicht geklärt ist, z. B. „Vorkasse, Zahlung „open““.
     *
     * @param array<string, mixed>|null $payment
     */
    public static function openText(?array $payment): string
    {
        $name = trim((string) ($payment['methodName'] ?? ''));
        $state = (string) ($payment['state'] ?? 'keine');

        return $name !== '' ? \sprintf('%s, Zahlung „%s“', $name, $state) : \sprintf('Zahlung „%s“', $state);
    }

    /**
     * Sprachkette für den Namen der Zahlart: [Sprache der Bestellung, Kette des Aufrufers …, Systemsprache]; ungültige
     * IDs und doppelte fallen weg, die Systemsprache steht immer am Ende.
     *
     * @param list<string>|null $requested
     *
     * @return list<string>
     */
    public static function languageChain(?array $requested, ?string $orderLanguageId): array
    {
        $chain = [];
        foreach ([$orderLanguageId, ...($requested ?? []), Defaults::LANGUAGE_SYSTEM] as $id) {
            $id = \is_string($id) ? strtolower($id) : null;
            if ($id !== null && Uuid::isValid($id) && !\in_array($id, $chain, true)) {
                $chain[] = $id;
            }
        }

        return $chain;
    }

    /**
     * Erster nicht leerer Name in der Reihenfolge der Kette.
     *
     * @param array<string, mixed> $names   languageId (hex) => Name
     * @param list<string>         $chain
     */
    public static function pickName(array $names, array $chain): ?string
    {
        $names = array_change_key_case($names, \CASE_LOWER);
        foreach ($chain as $languageId) {
            $name = trim((string) ($names[$languageId] ?? ''));
            if ($name !== '') {
                return $name;
            }
        }

        return null;
    }

    /** @param list<string> $chain */
    private function methodName(?string $methodId, array $chain): ?string
    {
        if ($methodId === null || $chain === []) {
            return null;
        }
        $names = $this->connection->fetchAllKeyValue(
            'SELECT LOWER(HEX(`language_id`)), `name` FROM `payment_method_translation` WHERE `payment_method_id` = :id AND `language_id` IN (:languages)',
            ['id' => Uuid::fromHexToBytes($methodId), 'languages' => Uuid::fromHexToBytesList($chain)],
            ['languages' => ArrayParameterType::BINARY]
        );

        return self::pickName($names, $chain);
    }

    /**
     * E-3 (5.28): Antwort von `pecunia.payment_status` `forOrders([orderId])` für diese Bestellung; ohne Pecunia oder bei Fehler null
     * (dann gilt die Zahlung als nicht geklärt; Ordo, Proba, Opus und Pecunia sind ein Paket, U-2).
     *
     * @return array<string, mixed>|null
     */
    private function pecuniaStatus(string $orderId): ?array
    {
        if ($this->paymentStatus === null || !method_exists($this->paymentStatus, 'forOrders')) {
            $this->logger->warning('Ordo: Pecunias Dienst pecunia.payment_status fehlt, Zahlung gilt als nicht geklärt', ['orderId' => $orderId]);

            return null;
        }
        try {
            $rows = $this->paymentStatus->forOrders([strtolower($orderId)]);
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: pecunia.payment_status nicht lesbar', ['orderId' => $orderId, 'exception' => $e->getMessage()]);

            return null;
        }
        $row = \is_array($rows) ? ($rows[strtolower($orderId)] ?? null) : null;

        return \is_array($row) ? $row : null;
    }

    /** @return array<string, mixed>|null */
    private static function json(mixed $value): ?array
    {
        if (!\is_string($value) || $value === '') {
            return null;
        }
        $decoded = json_decode($value, true);

        return \is_array($decoded) ? $decoded : null;
    }

    private static function iso(?string $storage): ?string
    {
        if ($storage === null || $storage === '') {
            return null;
        }
        try {
            return (new \DateTimeImmutable($storage, new \DateTimeZone('UTC')))->format(\DATE_ATOM);
        } catch (\Throwable) {
            return null;
        }
    }

    private static function stringOrNull(mixed $value): ?string
    {
        return \is_string($value) && $value !== '' ? $value : null;
    }
}
