<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Service6;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Core\Ordo\Deviation\DeviationService;
use Lohndruckerei\Ordo\Core\Ordo\Shipping\ShippingService;
use Lohndruckerei\Ordo\Event\OrderChargeAddedEvent;
use Lohndruckerei\Ordo\Service\OrderFileService;
use Lohndruckerei\Ordo\Service\TaskRules;
use Lohndruckerei\Ordo\Service\TaskService;
use Psr\Log\LoggerInterface;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Datenservice nachberechnen (E20, Vertrag 1.26, 5.17.4). Nur von Hand mit Recht `ld_ordo.charge`, nur nach Absprache
 * mit dem Kunden. Gebucht wird über Pecunia `OrderChargeService::charge()` (lose); ohne Pecunia oder bei Fehler bleibt
 * die Nachberechnung `manual`/`failed` mit Aufgabe `charge_manual` – Ordo ändert die Bestellung nie selbst. Ist die
 * Rechnung schon erstellt, bucht Ordo nicht (Übergabe an die Buchhaltung).
 */
class ChargeService
{
    public const CONFIG = 'LdOrdo.config.';
    public const INVOICE_EXISTS = 'LD_ORDO__INVOICE_EXISTS';
    public const ALREADY_PAID = 'LD_ORDO__ALREADY_PAID';

    public function __construct(
        private readonly Connection $connection,
        private readonly SystemConfigService $config,
        private readonly OrderFileService $orderFiles,
        private readonly EventDispatcherInterface $dispatcher,
        private readonly LoggerInterface $logger,
        private readonly ?TaskService $tasks = null,
        /** Pecunia `Lohndruckerei\Pecunia\Service\Charge\OrderChargeService` (lose) */
        private readonly ?object $pecunia = null,
        /** ab 1.53 (5.35.3): Nachberechnung zu einer Abweichung (`deviationId`) */
        private readonly ?DeviationService $deviations = null,
    ) {
    }

    /** @return array{charges: list<array<string, mixed>>, invoiceExists: bool, rate: float, maxNet: float, pecunia: bool} */
    public function list(string $ordoOrderId): array
    {
        $order = $this->order($ordoOrderId);
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(`id`)) AS id, LOWER(HEX(`line_item_id`)) AS lineItemId, `kind`, `label`, `minutes`, `amount_net` AS amountNet,
                `tax_rate` AS taxRate, `amount_gross` AS amountGross, `reason`, `agreement`, `status`, LOWER(HEX(`charge_line_item_id`)) AS chargeLineItemId,
                `error`, `user_name` AS userName, `created_at` AS createdAt
             FROM `ld_ordo_charge` WHERE `ordo_order_id` = :id ORDER BY `created_at` DESC',
            ['id' => Uuid::fromHexToBytes($ordoOrderId)]
        );

        return [
            'charges' => array_map(static function (array $r): array {
                $r['minutes'] = $r['minutes'] !== null ? (int) $r['minutes'] : null;
                $r['amountNet'] = (float) $r['amountNet'];
                $r['taxRate'] = (float) $r['taxRate'];
                $r['amountGross'] = (float) $r['amountGross'];
                $r['agreement'] = json_decode((string) $r['agreement'], true) ?: null;

                return $r;
            }, $rows),
            'invoiceExists' => $this->invoiceExists($order['orderId']),
            'rate' => $this->rate(),
            'maxNet' => $this->maxNet(),
            'pecunia' => $this->pecunia !== null && method_exists($this->pecunia, 'charge'),
        ];
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array<string, mixed> die Nachberechnung
     */
    public function charge(string $ordoOrderId, array $input, Context $context): array
    {
        $order = $this->order($ordoOrderId);
        $clean = ChargeRules::validate($input, $this->maxNet(), new \DateTimeImmutable());
        if ($clean['lineItemId'] !== null && !\in_array($clean['lineItemId'], array_keys($this->taxRates($order['orderId'])), true)) {
            throw new \InvalidArgumentException('Die Bezugsposition gehört nicht zu dieser Bestellung.');
        }
        // ab 1.53 (5.35.3): optional `deviationId`; gehört sie zur Akte und ist sie noch offen?
        $deviationId = null;
        if (($input['deviationId'] ?? null) !== null && $input['deviationId'] !== '') {
            if ($this->deviations === null) {
                throw new \InvalidArgumentException('Abweichungen sind nicht verfügbar.');
            }
            $deviationId = (string) $this->deviations->forCharge($input['deviationId'], $ordoOrderId)['id'];
        }
        if ($this->invoiceExists($order['orderId'])) {
            throw new ChargeInvoiceExistsException(ChargeInvoiceExistsException::INVOICE_EXISTS);
        }
        $taxRate = $clean['taxRate'] ?? $this->defaultTaxRate($order['orderId'], $clean['lineItemId']);
        $gross = ChargeRules::gross($clean['amountNet'], $taxRate);
        $id = Uuid::randomHex();
        $source = $context->getSource();
        $userName = $this->orderFiles->userName($context);
        $now = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s.v');
        $this->connection->insert('ld_ordo_charge', [
            'id' => Uuid::fromHexToBytes($id),
            'ordo_order_id' => Uuid::fromHexToBytes($ordoOrderId),
            'order_id' => Uuid::fromHexToBytes($order['orderId']),
            'line_item_id' => $clean['lineItemId'] !== null ? Uuid::fromHexToBytes($clean['lineItemId']) : null,
            'kind' => $clean['kind'],
            'label' => $clean['label'],
            'minutes' => $clean['minutes'],
            'amount_net' => $clean['amountNet'],
            'tax_rate' => $taxRate,
            'amount_gross' => $gross,
            'reason' => $clean['reason'],
            'agreement' => json_encode($clean['agreement'], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE),
            'status' => ChargeRules::STATUS_MANUAL,
            'user_id' => $source instanceof AdminApiSource && $source->getUserId() !== null ? Uuid::fromHexToBytes($source->getUserId()) : null,
            'user_name' => $userName,
            'created_at' => $now,
        ]);

        $status = ChargeRules::STATUS_MANUAL;
        $error = null;
        $lineItemId = null;
        if ($this->pecunia !== null && method_exists($this->pecunia, 'charge')) {
            try {
                $result = $this->pecunia->charge($id, $order['orderId'], $clean['label'], $clean['amountNet'], $taxRate, $clean['lineItemId'], $clean['reason'], $context);
                // Pecunia (14.12.): Array mit `status` charged | invoice_exists | already_paid; Ausnahmen nur bei echten Fehlern.
                $refused = ChargeRules::refusal($result);
                if ($refused !== null) {
                    $this->connection->delete('ld_ordo_charge', ['id' => Uuid::fromHexToBytes($id)]);

                    throw new ChargeInvoiceExistsException($refused);
                }
                $lineItemId = \is_array($result) && \is_string($result['lineItemId'] ?? null) ? strtolower($result['lineItemId']) : null;
                $status = ChargeRules::STATUS_BOOKED;
            } catch (ChargeInvoiceExistsException $e) {
                throw $e;
            } catch (\Throwable $e) {
                if (ChargeRules::isInvoiceExists($e)) {
                    $this->connection->delete('ld_ordo_charge', ['id' => Uuid::fromHexToBytes($id)]);

                    throw new ChargeInvoiceExistsException(ChargeInvoiceExistsException::INVOICE_EXISTS);
                }
                $status = ChargeRules::STATUS_FAILED;
                $error = mb_substr($e->getMessage(), 0, 1000);
                $this->logger->error('Ordo: Nachberechnung in Pecunia fehlgeschlagen.', ['charge' => $id, 'exception' => $e->getMessage()]);
            }
        }
        $this->connection->update('ld_ordo_charge', [
            'status' => $status, 'error' => $error, 'updated_at' => $now,
            'charge_line_item_id' => $lineItemId !== null && Uuid::isValid($lineItemId) ? Uuid::fromHexToBytes($lineItemId) : null,
        ], ['id' => Uuid::fromHexToBytes($id)]);

        $amount = number_format($clean['amountNet'], 2, ',', '.') . ' € netto';
        $agreed = ['phone' => 'telefonisch', 'mail' => 'per Mail', 'in_person' => 'persönlich'][$clean['agreement']['channel']];
        if ($status === ChargeRules::STATUS_BOOKED) {
            $this->orderFiles->log($ordoOrderId, 'charge_added', \sprintf('Nachberechnet: %s (%s), %s mit dem Kunden abgesprochen. Grund: %s', $clean['label'], $amount, $agreed, $clean['reason']),
                ['chargeId' => $id, 'kind' => $clean['kind'], 'amountNet' => $clean['amountNet'], 'taxRate' => $taxRate, 'lineItemId' => $lineItemId, 'agreement' => $clean['agreement']], $context);
        } else {
            $this->orderFiles->log($ordoOrderId, 'charge_failed', \sprintf('Nachberechnung nicht gebucht (%s): %s (%s). Bitte von Hand in der Bestellung ergänzen.',
                $status === ChargeRules::STATUS_FAILED ? 'Fehler in Pecunia' : 'ohne Pecunia', $clean['label'], $amount),
                ['chargeId' => $id, 'error' => $error, 'amountNet' => $clean['amountNet'], 'taxRate' => $taxRate, 'agreement' => $clean['agreement']], $context);
            try {
                $this->tasks?->createManual(TaskRules::CHARGE_MANUAL, $ordoOrderId, null, ['sourceRef' => $id],
                    ['chargeId' => $id, 'label' => $clean['label'], 'amountNet' => $clean['amountNet'], 'taxRate' => $taxRate],
                    \sprintf('Position von Hand in der Bestellung ergänzen: %s (%s)', $clean['label'], $amount), $context, 'charge:' . $id);
            } catch (\Throwable $e) {
                $this->logger->error('Ordo: Aufgabe zur Nachberechnung nicht angelegt.', ['charge' => $id, 'exception' => $e->getMessage()]);
            }
        }
        if ($status === ChargeRules::STATUS_BOOKED && $deviationId !== null) {
            // nur bei `charged`; bei invoice_exists/already_paid kam es nicht bis hier, bei manual/failed bleibt die Abweichung offen
            $this->deviations?->markSurcharge($deviationId, $id, $clean['label'], $context);
        }
        if ($status === ChargeRules::STATUS_BOOKED) {
            try {
                $values = ['id' => $id, 'kind' => $clean['kind'], 'label' => $clean['label'], 'amountNet' => $clean['amountNet'], 'taxRate' => $taxRate,
                    'amountGross' => $gross, 'lineItemId' => $lineItemId, 'eventId' => Uuid::randomHex()];
                $this->dispatcher->dispatch(new OrderChargeAddedEvent($values, $order['orderId'], [], $order['salesChannelId'], $context), OrderChargeAddedEvent::EVENT_NAME);
            } catch (\Throwable $e) {
                $this->logger->error('Ordo: Ereignis zur Nachberechnung nicht ausgelöst.', ['charge' => $id, 'exception' => $e->getMessage()]);
            }
        }

        foreach ($this->list($ordoOrderId)['charges'] as $charge) {
            if ($charge['id'] === $id) {
                return $charge;
            }
        }

        return ['id' => $id, 'status' => $status];
    }

    /**
     * Vorschlag der Datenprüfung (Proba `proba.artwork.data_service_suggested`): Aufgabe `data_service_suggested`.
     *
     * @param array<string, mixed> $data
     */
    public function suggested(array $data): void
    {
        $lineItemId = \is_string($data['lineItemId'] ?? null) && Uuid::isValid($data['lineItemId']) ? strtolower($data['lineItemId']) : null;
        if ($lineItemId === null || $this->tasks === null) {
            return;
        }
        $row = $this->connection->fetchAssociative(
            'SELECT LOWER(HEX(p.`id`)) AS positionId, LOWER(HEX(p.`ordo_order_id`)) AS ordoOrderId FROM `ld_ordo_position` p WHERE p.`order_line_item_id` = :id LIMIT 1',
            ['id' => Uuid::fromHexToBytes($lineItemId)]
        );
        if ($row === false) {
            return;
        }
        $minutes = is_numeric($data['minutes'] ?? null) ? (int) $data['minutes'] : null;
        $note = \is_string($data['note'] ?? null) ? trim($data['note']) : '';
        $message = 'Datenservice mit dem Kunden abstimmen' . ($minutes !== null ? ' (' . $minutes . ' Min.)' : '') . ($note !== '' ? ': ' . $note : '');
        $this->tasks->createManual(TaskRules::DATA_SERVICE_SUGGESTED, (string) $row['ordoOrderId'], (string) $row['positionId'],
            ['sourceRef' => \is_string($data['eventId'] ?? null) ? $data['eventId'] : null],
            ['lineItemId' => $lineItemId, 'minutes' => $minutes, 'note' => $note, 'actor' => $data['actor'] ?? null, 'plugin' => 'proba'],
            $message, Context::createDefaultContext(), 'data_service:' . $lineItemId . ':' . ($data['eventId'] ?? ''));
    }

    public function rate(): float
    {
        $rate = $this->config->get(self::CONFIG . 'dataServiceRate');

        return is_numeric($rate) && (float) $rate > 0 ? (float) $rate : ChargeRules::DEFAULT_RATE;
    }

    public function maxNet(): float
    {
        $max = $this->config->get(self::CONFIG . 'chargeMaxNet');

        return is_numeric($max) && (float) $max > 0 ? (float) $max : ChargeRules::DEFAULT_MAX_NET;
    }

    private function invoiceExists(string $orderId): bool
    {
        return $this->connection->fetchOne(
            'SELECT 1 FROM `document` d JOIN `document_type` t ON t.`id` = d.`document_type_id` WHERE d.`order_id` = :order AND t.`technical_name` IN (:types) LIMIT 1',
            ['order' => Uuid::fromHexToBytes($orderId), 'types' => ShippingService::INVOICE_TYPES], ['types' => ArrayParameterType::STRING]
        ) !== false;
    }

    /** @return array<string, float> Bestellpositions-ID => Steuersatz */
    private function taxRates(string $orderId): array
    {
        $rows = $this->connection->fetchAllKeyValue(
            'SELECT LOWER(HEX(`id`)), `price` FROM `order_line_item` WHERE `order_id` = :order AND `order_version_id` = :live',
            ['order' => Uuid::fromHexToBytes($orderId), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)]
        );
        $rates = [];
        foreach ($rows as $id => $price) {
            $decoded = json_decode((string) $price, true);
            $rates[(string) $id] = (float) ($decoded['calculatedTaxes'][0]['taxRate'] ?? $decoded['taxRules'][0]['taxRate'] ?? 0);
        }

        return $rates;
    }

    private function defaultTaxRate(string $orderId, ?string $lineItemId): float
    {
        $rates = $this->taxRates($orderId);
        if ($lineItemId !== null && isset($rates[$lineItemId])) {
            return $rates[$lineItemId];
        }

        return $rates === [] ? 19.0 : max($rates);
    }

    /** @return array{orderId: string, salesChannelId: string} */
    private function order(string $ordoOrderId): array
    {
        if (!Uuid::isValid($ordoOrderId)) {
            throw new \OutOfBoundsException('Akte nicht gefunden.');
        }
        $row = $this->connection->fetchAssociative(
            'SELECT LOWER(HEX(oo.`order_id`)) AS orderId, LOWER(HEX(o.`sales_channel_id`)) AS salesChannelId
             FROM `ld_ordo_order` oo JOIN `order` o ON o.`id` = oo.`order_id` AND o.`version_id` = :live WHERE oo.`id` = :id',
            ['id' => Uuid::fromHexToBytes(strtolower($ordoOrderId)), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)]
        );
        if ($row === false) {
            throw new \OutOfBoundsException('Akte nicht gefunden.');
        }

        return $row;
    }
}
