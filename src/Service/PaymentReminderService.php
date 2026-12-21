<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Core\Ordo\Calendar\WorkCalendar;
use Lohndruckerei\Ordo\Event\PaymentInfoRequestedEvent;
use Lohndruckerei\Ordo\Event\PaymentNoticeEvent;
use Lohndruckerei\Ordo\Event\PaymentReminderDueEvent;
use Psr\Log\LoggerInterface;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\Pricing\CashRoundingConfig;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * Zahlungserinnerungen bei Vorkasse (KONZEPT E32, Vertrag admin-api.md 1.2, 5.4).
 *
 * Für Bestellungen, deren Zahlung am Tor nicht geklärt ist (PaymentClearance), löst Ordo `ordo.payment.reminder_due`
 * (Stufe 1, dann 2 = letzte) aus; die mitgelieferten Flows schicken die Shopware-Mail. Jede Stufe einmal (die Stufe an
 * `ld_ordo_order` wird vor dem Ereignis gesetzt, nur wenn sie noch die alte ist), jede Erinnerung ins Protokoll; erreicht
 * eine Erinnerung Stufe 2, einmal die Aufgabe „Zahlung klären“. „Erinnerung senden“ von Hand zählt als nächste Stufe; nach
 * Stufe 2 geht die letzte erneut raus (`repeat`), ohne neue Stufe und ohne weitere Aufgabe. Keine automatische Stornierung.
 *
 * Ereignis und Mail laufen im Kontext der Bestellung (orderContext(): Sprache der Bestellung, dann Systemsprache).
 *
 * Reihenfolge je Erinnerung wie F16: Stufe speichern, Protokoll, dann Ereignis und Aufgabe abgesichert – ein Fehler in
 * einem Flow oder Mailversand bricht die gespeicherte Erinnerung nicht ab.
 */
class PaymentReminderService
{
    private const CANCELLED = 'cancelled';

    public function __construct(
        private readonly Connection $connection,
        private readonly PaymentClearance $clearance,
        private readonly OrderFileService $orderFileService,
        private readonly TaskService $taskService,
        private readonly SystemConfigService $systemConfig,
        private readonly EventDispatcherInterface $dispatcher,
        private readonly LoggerInterface $logger,
        private readonly ?PositionNumber $positionNumber = null,
        private readonly ?WorkCalendar $workCalendar = null,
    ) {
    }

    /** G-14: nächster Arbeitstag aus dem Kalender (Betriebsferien), ohne Kalender null = Fälligkeit unverändert. */
    private function nextWorkday(): ?callable
    {
        $calendar = $this->workCalendar;
        if ($calendar === null) {
            return null;
        }

        return static function (\DateTimeImmutable $day) use ($calendar): string {
            try {
                return $calendar->nextDay($day, 'work');
            } catch (\Throwable) {
                return $day->setTimezone(new \DateTimeZone('Europe/Berlin'))->format('Y-m-d');
            }
        };
    }

    /**
     * Automatik (geplanter Task): je fällige Bestellung höchstens eine Stufe. Wirft nie.
     *
     * @return array{checked: int, sent: int}
     */
    public function run(?\DateTimeImmutable $now = null): array
    {
        $result = ['checked' => 0, 'sent' => 0];
        try {
            if (!PaymentReminderRules::active($this->systemConfig->get(PaymentReminderRules::CONFIG_ACTIVE))) {
                return $result;
            }
            $now ??= new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
            [$days1, $days2] = $this->days();
            $from = PaymentReminderRules::from($this->systemConfig->get(PaymentReminderRules::CONFIG_FROM));

            $sql = 'SELECT LOWER(HEX(o.id)) AS ordoOrderId FROM `ld_ordo_order` o
                 JOIN `order` ord ON ord.id = o.order_id AND ord.version_id = :live
                 JOIN state_machine_state s ON s.id = ord.state_id
                 WHERE o.payment_reminder_level < :final AND s.technical_name <> :cancelled AND ord.order_date_time <= :latest';
            $params = [
                'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION),
                'final' => PaymentReminderRules::FINAL_LEVEL,
                'cancelled' => self::CANCELLED,
                'latest' => $now->modify(\sprintf('-%d days', $days1))->format(Defaults::STORAGE_DATE_TIME_FORMAT),
            ];
            if ($from !== null) {
                $sql .= ' AND ord.order_date_time >= :from';
                $params['from'] = $from->format(Defaults::STORAGE_DATE_TIME_FORMAT);
            }
            $ids = $this->connection->fetchFirstColumn($sql . ' ORDER BY ord.order_date_time', $params);
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Zahlungserinnerungen nicht auswertbar', ['exception' => $e->getMessage()]);

            return $result;
        }

        $context = Context::createCLIContext();
        foreach ($ids as $ordoOrderId) {
            ++$result['checked'];
            try {
                $file = $this->file((string) $ordoOrderId);
                if ($file === null || $file['cancelled']) {
                    continue;
                }
                $level = PaymentReminderRules::dueLevel($file['level'], $file['orderDate'], $file['lastAt'], $now, $days1, $days2, $this->nextWorkday());
                if ($level === null) {
                    continue;
                }
                $state = $this->clearance->evaluate($file['orderId']);
                if ($state['payment'] === null || $state['cleared'] || !PaymentReminderRules::remindable($state['payment']['state'] ?? null)) {
                    continue;
                }
                if ($this->send($file, $level, false, null, $context, $now)) {
                    ++$result['sent'];
                }
            } catch (\Throwable $e) {
                $this->logger->error('Ordo: Zahlungserinnerung fehlgeschlagen', ['ordoOrderId' => $ordoOrderId, 'exception' => $e->getMessage()]);
            }
        }

        return $result;
    }

    /**
     * „Erinnerung senden“ von Hand: nächste Stufe (nach Stufe 2 noch einmal Stufe 2), auch vor Ablauf der Tage und bei
     * ausgeschalteter Automatik. Unbekannte Akte → \OutOfBoundsException, sonst nicht möglich → \InvalidArgumentException.
     */
    public function remind(string $ordoOrderId, ?string $reason, Context $context): void
    {
        $file = $this->requireFile($ordoOrderId);
        $state = $this->clearance->evaluate($file['orderId']);
        if ($state['payment'] === null) {
            throw new \InvalidArgumentException('Die Bestellung hat keine Zahlung.');
        }
        if ($state['cleared']) {
            throw new \InvalidArgumentException('Die Zahlung ist geklärt – keine Erinnerung nötig.');
        }
        if (!PaymentReminderRules::remindable($state['payment']['state'] ?? null)) {
            throw new \InvalidArgumentException('Die Zahlung wurde erstattet – keine Erinnerung.');
        }
        $this->send($file, PaymentReminderRules::manualLevel($file['level']), true, self::reason($reason), $context);
    }

    /** „Zahlungsinformation erneut senden“ von Hand (auch bei Zahlarten aus E29, nicht nach Zahlungseingang). */
    public function resendInfo(string $ordoOrderId, ?string $reason, Context $context): void
    {
        $file = $this->requireFile($ordoOrderId);
        $state = $this->clearance->evaluate($file['orderId']);
        if ($state['payment'] === null) {
            throw new \InvalidArgumentException('Die Bestellung hat keine Zahlung.');
        }
        if (\in_array($state['payment']['state'], ArtworkGate::PAYMENT_DONE, true)) {
            throw new \InvalidArgumentException('Die Zahlung ist schon eingegangen.');
        }
        $reason = self::reason($reason);
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $eventId = Uuid::randomHex();
        $this->orderFileService->log($file['ordoOrderId'], PaymentReminderRules::TYPE_INFO_SENT, PaymentReminderRules::infoMessage($reason), [
            'eventId' => $eventId, 'reason' => $reason,
        ], $context);
        $this->dispatch(new PaymentInfoRequestedEvent(
            $this->payload($file, $eventId, 0, true, $now, $context),
            $file['recipients'],
            $file['salesChannelId'],
            self::orderContext($file, $context)
        ), $file['ordoOrderId']);
    }

    /**
     * Zahlungsinformation einmal automatisch nach der Zahlungsaufforderung im Hintergrund (F30 a): Der Beleg entsteht nicht
     * mehr vor den Flows von `checkout.order.placed`, die Bestellbestätigung hat ihn daher nicht; die Mail
     * „Ordo: Zahlungsinformation“ bringt ihn nach. Höchstens einmal je Schlüssel (Protokoll `payment_info_sent` mit `key`);
     * Protokoll vor dem Ereignis wie F16. Wirft nie.
     */
    public function sendInfoAutomatic(string $ordoOrderId, string $key, ?string $documentId = null): bool
    {
        try {
            $file = $this->file($ordoOrderId);
            if ($file === null || $file['cancelled']) {
                return false;
            }
            $sent = $this->connection->fetchOne(
                'SELECT 1 FROM `ld_ordo_event` WHERE `ordo_order_id` = :id AND `type` = :type AND JSON_UNQUOTE(JSON_EXTRACT(`payload`, \'$.key\')) = :key LIMIT 1',
                ['id' => Uuid::fromHexToBytes($file['ordoOrderId']), 'type' => PaymentReminderRules::TYPE_INFO_SENT, 'key' => $key]
            );
            if ($sent !== false) {
                return false;
            }
            $context = Context::createDefaultContext();
            $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
            $eventId = Uuid::randomHex();
            $this->orderFileService->log($file['ordoOrderId'], PaymentReminderRules::TYPE_INFO_SENT, PaymentReminderRules::infoAutomaticMessage(), [
                'eventId' => $eventId, 'reason' => null, 'automatic' => true, 'key' => $key, 'documentId' => $documentId,
            ], $context);
            $this->dispatch(new PaymentInfoRequestedEvent(
                array_replace($this->payload($file, $eventId, 0, false, $now, $context), ['automatic' => true]),
                $file['recipients'],
                $file['salesChannelId'],
                self::orderContext($file, $context)
            ), $file['ordoOrderId']);

            return true;
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Zahlungsinformation nach der Zahlungsaufforderung nicht gesendet', ['ordoOrderId' => $ordoOrderId, 'exception' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * Teil `reminder` von `GET …/payment`.
     *
     * @param array{cleared: bool, payment: mixed} $clearance
     *
     * @return array{level: int, lastAt: ?string, automatic: bool, next: array{level: int, dueAt: string}|null}
     */
    public function view(string $ordoOrderId, array $clearance): array
    {
        $file = $this->file($ordoOrderId);
        $automatic = PaymentReminderRules::active($this->systemConfig->get(PaymentReminderRules::CONFIG_ACTIVE));
        if ($file === null) {
            return ['level' => 0, 'lastAt' => null, 'automatic' => $automatic, 'next' => null];
        }
        $next = null;
        $from = PaymentReminderRules::from($this->systemConfig->get(PaymentReminderRules::CONFIG_FROM));
        if (!$file['cancelled'] && $clearance['payment'] !== null && !$clearance['cleared'] && PaymentReminderRules::remindable($clearance['payment']['state'] ?? null) && ($from === null || $file['orderDate'] >= $from)) {
            [$days1, $days2] = $this->days();
            $step = PaymentReminderRules::next($file['level'], $file['orderDate'], $file['lastAt'], $days1, $days2);
            $nextWorkday = $this->nextWorkday();
            if ($step !== null && $nextWorkday !== null) {
                $step['dueAt'] = PaymentReminderRules::onWorkday($step['dueAt'], $nextWorkday);
            }
            $next = $step === null ? null : ['level' => $step['level'], 'dueAt' => $step['dueAt']->format(\DATE_ATOM)];
        }

        return ['level' => $file['level'], 'lastAt' => $file['lastAt']?->format(\DATE_ATOM), 'automatic' => $automatic, 'next' => $next];
    }

    /** Zahlung geklärt → Aufgabe „Zahlung klären“ erledigt (Automatik). Wirft nie. */
    public function onCleared(string $ordoOrderId): void
    {
        $this->taskService->resolve(TaskRules::PAYMENT_OPEN, $ordoOrderId, null, 'Zahlung geklärt');
    }

    /** Bestellung storniert → Aufgabe „Zahlung klären“ erledigt (Automatik). Wirft nie. */
    public function onOrderCancelled(string $orderId): void
    {
        try {
            foreach ($this->taskService->ordoOrderIds($orderId) as $ordoOrderId) {
                $this->taskService->resolve(TaskRules::PAYMENT_OPEN, $ordoOrderId, null, 'Bestellung storniert');
            }
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Aufgabe „Zahlung klären“ nach Stornierung nicht erledigt', ['orderId' => $orderId, 'exception' => $e->getMessage()]);
        }
    }

    /**
     * Speichert die Stufe, protokolliert, löst das Ereignis aus und legt nach der letzten Stufe die Aufgabe an.
     * Automatik: nur, wenn die Stufe an der Akte noch die gelesene ist (sonst false, ein anderer Lauf war schneller).
     *
     * @param array<string, mixed> $file
     */
    private function send(array $file, int $level, bool $manual, ?string $reason, Context $context, ?\DateTimeImmutable $now = null): bool
    {
        $now ??= new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $stored = $now->format(Defaults::STORAGE_DATE_TIME_FORMAT);
        $id = Uuid::fromHexToBytes($file['ordoOrderId']);
        if ($manual) {
            $this->connection->executeStatement(
                'UPDATE `ld_ordo_order` SET `payment_reminder_level` = GREATEST(`payment_reminder_level`, :level), `payment_reminder_at` = :at, `updated_at` = :at WHERE `id` = :id',
                ['level' => $level, 'at' => $stored, 'id' => $id]
            );
        } else {
            $claimed = $this->connection->executeStatement(
                'UPDATE `ld_ordo_order` SET `payment_reminder_level` = :level, `payment_reminder_at` = :at, `updated_at` = :at WHERE `id` = :id AND `payment_reminder_level` = :old',
                ['level' => $level, 'at' => $stored, 'id' => $id, 'old' => $file['level']]
            );
            if ($claimed !== 1) {
                return false;
            }
        }

        $final = $level >= PaymentReminderRules::FINAL_LEVEL;
        $repeat = PaymentReminderRules::repeat($file['level'], $level);
        $eventId = Uuid::randomHex();
        $this->orderFileService->log($file['ordoOrderId'], PaymentReminderRules::TYPE_REMINDER_SENT, PaymentReminderRules::reminderMessage($level, $manual, $reason, $repeat), [
            'level' => $level, 'final' => $final, 'manual' => $manual, 'repeat' => $repeat, 'eventId' => $eventId, 'reason' => $reason,
        ], $context);

        $this->dispatch(new PaymentReminderDueEvent(
            array_replace($this->payload($file, $eventId, $level, $manual, $now, $context), ['repeat' => $repeat]),
            $file['recipients'],
            $file['salesChannelId'],
            self::orderContext($file, $context)
        ), $file['ordoOrderId']);

        if (PaymentReminderRules::raisesTask($file['level'], $level)) {
            $this->taskService->raise(TaskRules::PAYMENT_OPEN, $file['ordoOrderId'], null, 'ordo', $eventId, [
                'level' => $level, 'orderNumber' => $file['orderNumber'],
            ], null, 'Zahlung klären: letzte Zahlungserinnerung gesendet, Zahlung nicht geklärt');
        }

        return true;
    }

    private function dispatch(PaymentNoticeEvent $event, string $ordoOrderId): void
    {
        try {
            $this->dispatcher->dispatch($event, $event->getName());
        } catch (\Throwable $e) {
            // Flows und Mails dürfen die gespeicherte Erinnerung nicht abbrechen (F16)
            $this->logger->error('Ordo: Ereignis der Zahlungserinnerung fehlgeschlagen (Erinnerung ist gespeichert)', [
                'ordoOrderId' => $ordoOrderId, 'event' => $event->getName(), 'exception' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @param array<string, mixed> $file
     *
     * @return array<string, mixed>
     */
    private function payload(array $file, string $eventId, int $level, bool $manual, \DateTimeImmutable $now, Context $context): array
    {
        $actor = $this->orderFileService->actor($context);

        return [
            'orderId' => $file['orderId'],
            'ordoOrderId' => $file['ordoOrderId'],
            'eventId' => $eventId,
            'occurredAt' => $now->format(\DATE_ATOM),
            'level' => $level,
            'final' => $level >= PaymentReminderRules::FINAL_LEVEL,
            'manual' => $manual,
            'repeat' => false,
            'daysSinceOrder' => PaymentReminderRules::daysSince($file['orderDate'], $now),
            'actor' => ['type' => $actor['id'] !== null ? 'user' : 'system', 'userId' => $actor['id'], 'name' => $actor['name']],
            // ab 1.9 (F27 a): Positionen mit „Best.-Nr. - Pos.“ für die Mail
            'positions' => $this->positionNumber?->orderPositions($file['ordoOrderId']) ?? [],
        ];
    }

    /** @return array{0: int, 1: int} */
    private function days(): array
    {
        return PaymentReminderRules::days(
            $this->systemConfig->get(PaymentReminderRules::CONFIG_DAYS_1),
            $this->systemConfig->get(PaymentReminderRules::CONFIG_DAYS_2)
        );
    }

    /** @return array<string, mixed> */
    private function requireFile(string $ordoOrderId): array
    {
        $file = Uuid::isValid($ordoOrderId) ? $this->file($ordoOrderId) : null;
        if ($file === null) {
            throw new \OutOfBoundsException(\sprintf('Akte %s nicht gefunden.', $ordoOrderId));
        }
        if ($file['cancelled']) {
            throw new \InvalidArgumentException('Die Bestellung ist storniert.');
        }

        return $file;
    }

    /**
     * Akte mit Bestellung, Stufe und Kunde, oder null.
     *
     * @return array{ordoOrderId: string, orderId: string, orderNumber: ?string, level: int, lastAt: ?\DateTimeImmutable, orderDate: \DateTimeImmutable, cancelled: bool, salesChannelId: string, recipients: array<string, string>}|null
     */
    private function file(string $ordoOrderId): ?array
    {
        if (!Uuid::isValid($ordoOrderId)) {
            return null;
        }
        $row = $this->connection->fetchAssociative(
            'SELECT LOWER(HEX(o.id)) AS ordoOrderId, LOWER(HEX(o.order_id)) AS orderId, o.payment_reminder_level AS level,
                    o.payment_reminder_at AS lastAt, ord.order_number AS orderNumber, ord.order_date_time AS orderDate,
                    LOWER(HEX(ord.sales_channel_id)) AS salesChannelId, s.technical_name AS state,
                    LOWER(HEX(ord.language_id)) AS languageId, LOWER(HEX(ord.currency_id)) AS currencyId,
                    ord.currency_factor AS currencyFactor, ord.rule_ids AS ruleIds, ord.item_rounding AS itemRounding,
                    ord.tax_status AS taxStatus,
                    oc.email AS email, oc.first_name AS firstName, oc.last_name AS lastName
             FROM `ld_ordo_order` o
             JOIN `order` ord ON ord.id = o.order_id AND ord.version_id = :live
             JOIN state_machine_state s ON s.id = ord.state_id
             LEFT JOIN order_customer oc ON oc.order_id = ord.id AND oc.order_version_id = ord.version_id
             WHERE o.id = :id',
            ['id' => Uuid::fromHexToBytes(strtolower($ordoOrderId)), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)]
        );
        if ($row === false) {
            return null;
        }
        $email = trim((string) ($row['email'] ?? ''));

        return [
            'ordoOrderId' => (string) $row['ordoOrderId'],
            'orderId' => (string) $row['orderId'],
            'orderNumber' => $row['orderNumber'] !== null ? (string) $row['orderNumber'] : null,
            'level' => (int) $row['level'],
            'lastAt' => self::date($row['lastAt']),
            'orderDate' => self::date($row['orderDate']) ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC')),
            'cancelled' => $row['state'] === self::CANCELLED,
            'salesChannelId' => (string) $row['salesChannelId'],
            'recipients' => $email !== '' ? [$email => trim($row['firstName'] . ' ' . $row['lastName'])] : [],
            'languageId' => $row['languageId'] !== null ? (string) $row['languageId'] : null,
            'currencyId' => $row['currencyId'] !== null ? (string) $row['currencyId'] : null,
            'currencyFactor' => $row['currencyFactor'] !== null ? (float) $row['currencyFactor'] : 1.0,
            'ruleIds' => self::jsonList($row['ruleIds']),
            'itemRounding' => \is_string($row['itemRounding']) ? json_decode($row['itemRounding'], true) : null,
            'taxStatus' => $row['taxStatus'] !== null ? (string) $row['taxStatus'] : null,
        ];
    }

    /**
     * Kontext der Bestellung für Ereignis und Mail (wie Shopwares OrderStateChangeEventListener): Sprache der Bestellung
     * vorn in der languageIdChain, dann die des Aufrufers (Systemsprache), Währung, Regeln, Steuerstatus und Rundung der
     * Bestellung; Quelle (Benutzer bzw. System) bleibt. So kommen Mail-Vorlage und Zahlart-Beschreibung in der Sprache
     * des Kunden, auch aus dem geplanten Task (CLI-Kontext) und von Hand (Admin-Kontext).
     *
     * @param array<string, mixed> $file
     */
    public static function orderContext(array $file, Context $context): Context
    {
        $chain = $context->getLanguageIdChain();
        if (\is_string($file['languageId'] ?? null) && Uuid::isValid($file['languageId'])) {
            $chain = array_values(array_unique(array_merge([$file['languageId']], $chain)));
        }
        $rounding = $file['itemRounding'] ?? null;
        $orderContext = new Context(
            $context->getSource(),
            \is_array($file['ruleIds'] ?? null) ? $file['ruleIds'] : $context->getRuleIds(),
            \is_string($file['currencyId'] ?? null) && Uuid::isValid($file['currencyId']) ? $file['currencyId'] : $context->getCurrencyId(),
            $chain,
            $context->getVersionId(),
            (float) ($file['currencyFactor'] ?? $context->getCurrencyFactor()),
            true,
            \is_string($file['taxStatus'] ?? null) && $file['taxStatus'] !== '' ? $file['taxStatus'] : $context->getTaxState(),
            \is_array($rounding) ? new CashRoundingConfig((int) ($rounding['decimals'] ?? 2), (float) ($rounding['interval'] ?? 0.01), (bool) ($rounding['roundForNet'] ?? true)) : $context->getRounding()
        );
        $orderContext->addState(...$context->getStates());
        $orderContext->addExtensions($context->getExtensions());

        return $orderContext;
    }

    /** @return list<string>|null */
    private static function jsonList(mixed $value): ?array
    {
        $decoded = \is_string($value) ? json_decode($value, true) : null;

        return \is_array($decoded) ? array_values(array_map('strval', $decoded)) : null;
    }

    private static function date(mixed $value): ?\DateTimeImmutable
    {
        if (!\is_string($value) || $value === '') {
            return null;
        }
        try {
            return new \DateTimeImmutable($value, new \DateTimeZone('UTC'));
        } catch (\Throwable) {
            return null;
        }
    }

    private static function reason(?string $reason): ?string
    {
        $reason = trim((string) $reason);

        return $reason === '' ? null : mb_substr($reason, 0, 1000);
    }
}
