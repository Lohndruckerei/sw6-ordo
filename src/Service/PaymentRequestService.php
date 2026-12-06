<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Shopware\Core\Checkout\Document\Service\DocumentGenerator;
use Shopware\Core\Checkout\Document\Struct\DocumentGenerateOperation;
use Shopware\Core\Content\Flow\Indexing\FlowPayloadUpdater;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Zahlungsaufforderung bei Vorkasse (F26, KONZEPT E31, Vertrag admin-api.md 1.8, 5.5): erzeugt den Pecunia-Beleg
 * `ld_pecunia_payment_request` über Shopwares DocumentGenerator (nur der technische Name, keine Pecunia-Klasse), merkt ihn
 * an der Akte (`paymentRequest`) und protokolliert `payment_request_created`.
 *
 * - nach Bestelleingang, wenn die Zahlung am Tor wartet (PaymentRequestRules::awaitsPayment);
 * - neu, wenn sich der Betrag einer Bestellung mit Aufforderung ändert;
 * - von Hand über `POST …/payment/request`.
 * Fehlt der Belegtyp oder der DocumentGenerator, wird still ausgelassen (Log info). Automatik wirft nie.
 */
class PaymentRequestService
{
    private bool $running = false;

    public function __construct(
        private readonly Connection $connection,
        private readonly PaymentClearance $clearance,
        private readonly OrderFileService $orderFileService,
        private readonly LoggerInterface $logger,
        private readonly ?DocumentGenerator $documentGenerator = null,
        private readonly ?FlowPayloadUpdater $flowPayloadUpdater = null,
    ) {
    }

    /** Nach Bestelleingang (nach dem Anlegen der Akte). Gibt die Beleg-ID zurück oder null; wirft nie. */
    public function afterOrderPlaced(string $orderId): ?string
    {
        return $this->automatic(function () use ($orderId): ?string {
            $file = $this->file($orderId);
            if ($file === null || $file['paymentRequest'] !== null) {
                return null;
            }
            $state = $this->clearance->evaluate($file['orderId']);
            if (!PaymentRequestRules::awaitsPayment($state['payment'], $state['markedPaid'])) {
                return null;
            }

            return $this->generate($file, false, null, Context::createDefaultContext());
        }, $orderId);
    }

    /**
     * Nach dem Schreiben von Bestellungen (Live-Version): neu erzeugen, wenn es schon eine Aufforderung gibt und Betrag oder
     * Währung sich geändert haben und die Zahlung noch wartet. Gibt die Zahl neuer Belege zurück; wirft nie.
     *
     * @param list<string> $orderIds
     */
    public function afterOrdersWritten(array $orderIds): int
    {
        $created = 0;
        $orderIds = array_values(array_filter(array_unique(array_map('strtolower', $orderIds)), [Uuid::class, 'isValid']));
        if ($orderIds === [] || $this->running) {
            return 0;
        }
        // nur Bestellungen, zu denen es schon eine Aufforderung gibt (ohne Pecunia nie: kein Log bei jedem Schreiben)
        $withRequest = $this->connection->fetchFirstColumn(
            'SELECT LOWER(HEX(`order_id`)) FROM `ld_ordo_order` WHERE `order_id` IN (:ids) AND `payment_request` IS NOT NULL',
            ['ids' => array_map([Uuid::class, 'fromHexToBytes'], $orderIds)],
            ['ids' => \Doctrine\DBAL\ArrayParameterType::BINARY]
        );
        foreach ($withRequest as $orderId) {
            $created += $this->automatic(function () use ($orderId): ?string {
                $file = $this->file($orderId);
                if ($file === null || !PaymentRequestRules::amountChanged($file['paymentRequest'], $file['amount'], $file['currencyIsoCode'])) {
                    return null;
                }
                $state = $this->clearance->evaluate($file['orderId']);
                if (!PaymentRequestRules::awaitsPayment($state['payment'], $state['markedPaid'])) {
                    return null;
                }

                return $this->generate($file, false, null, Context::createDefaultContext());
            }, $orderId) !== null ? 1 : 0;
        }

        return $created;
    }

    /**
     * Von Hand: immer ein neuer Beleg (auch bei gleichem Betrag und bei Zahlarten aus E29), nur nicht ohne Zahlung, nach
     * Zahlungseingang oder ohne Belegtyp. Wirft OutOfBoundsException (unbekannte Akte) bzw. InvalidArgumentException.
     */
    public function createManually(string $ordoOrderId, ?string $reason, Context $context): string
    {
        $ordoOrderId = strtolower($ordoOrderId);
        $orderId = Uuid::isValid($ordoOrderId) ? $this->connection->fetchOne(
            'SELECT LOWER(HEX(`order_id`)) FROM `ld_ordo_order` WHERE `id` = :id',
            ['id' => Uuid::fromHexToBytes($ordoOrderId)]
        ) : false;
        $file = \is_string($orderId) ? $this->file($orderId) : null;
        if ($file === null) {
            throw new \OutOfBoundsException('Unbekannte Auftragsakte.');
        }
        if (!$this->available()) {
            throw new \InvalidArgumentException('Der Beleg „Zahlungsaufforderung“ ist nicht verfügbar (Pecunia ist nicht installiert oder aktiv).');
        }
        $state = $this->clearance->evaluate($file['orderId']);
        if (($error = PaymentRequestRules::manualAllowed($state['payment'])) !== null) {
            throw new \InvalidArgumentException($error);
        }
        $reason = $reason !== null && trim($reason) !== '' ? mb_substr(trim($reason), 0, 500) : null;
        $documentId = $this->generate($file, true, $reason, $context);
        if ($documentId === null) {
            throw new \InvalidArgumentException('Die Zahlungsaufforderung konnte nicht erzeugt werden. Details stehen im Log.');
        }

        return $documentId;
    }

    /** Gibt es den Belegtyp und den DocumentGenerator? */
    public function available(): bool
    {
        return $this->documentGenerator !== null && PaymentRequestFlows::documentTypeId($this->connection) !== null;
    }

    /**
     * @param \Closure(): ?string $action
     */
    private function automatic(\Closure $action, string $orderId): ?string
    {
        if ($this->running) {
            return null; // Schreiben während des Erzeugens (z. B. Beleg an der Bestellung) löst nichts erneut aus
        }
        $this->running = true;
        try {
            if (!$this->available()) {
                $this->logger->info('Ordo: Zahlungsaufforderung ausgelassen – Belegtyp ld_pecunia_payment_request fehlt (Pecunia nicht installiert).', ['orderId' => $orderId]);

                return null;
            }

            return $action();
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Zahlungsaufforderung nicht erzeugt', ['orderId' => $orderId, 'exception' => $e->getMessage()]);

            return null;
        } finally {
            $this->running = false;
        }
    }

    /**
     * @param array<string, mixed> $file
     */
    private function generate(array $file, bool $manual, ?string $reason, Context $context): ?string
    {
        if ($this->documentGenerator === null) {
            return null;
        }
        $orderContext = PaymentReminderService::orderContext($file, $context);
        // `config` leer: Nummer, Datum, „Zahlbar bis“, Bankdaten und GiroCode ergänzt Pecunia selbst (keine documentNumber mitgeben)
        $operation = new DocumentGenerateOperation($file['orderId'], 'pdf', []);
        try {
            $result = $orderContext->scope(Context::SYSTEM_SCOPE, fn (Context $c) => $this->documentGenerator->generate(
                PaymentRequestRules::DOCUMENT_TYPE, [$file['orderId'] => $operation], $c
            ));
        } catch (\Throwable $e) {
            // z. B. Belegtyp in der Datenbank, aber Pecunias Renderer fehlt (Pecunia deaktiviert oder älterer Stand)
            $this->logger->error('Ordo: Zahlungsaufforderung nicht erzeugt', ['orderId' => $file['orderId'], 'exception' => $e->getMessage()]);

            return null;
        }
        foreach ($result->getErrors() as $error) {
            $this->logger->error('Ordo: Zahlungsaufforderung nicht erzeugt', ['orderId' => $file['orderId'],
                'exception' => $error instanceof \Throwable ? $error->getMessage() : (string) json_encode($error)]);
        }
        $document = $result->getSuccess()->first();
        if ($document === null) {
            return null;
        }
        $documentId = $document->getId();
        $number = $this->connection->fetchOne('SELECT `document_number` FROM `document` WHERE `id` = :id', ['id' => Uuid::fromHexToBytes($documentId)]);
        $number = \is_string($number) && $number !== '' ? $number : null;

        $previous = $file['paymentRequest'];
        $stored = PaymentRequestRules::stored($previous, $documentId, $number, $file['amount'], $file['currencyIsoCode'], $manual,
            new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
        $this->connection->update('ld_ordo_order', ['payment_request' => json_encode($stored, \JSON_THROW_ON_ERROR)],
            ['id' => Uuid::fromHexToBytes($file['ordoOrderId'])]);

        $previousAmount = $previous['amount'] ?? null;
        $this->orderFileService->log($file['ordoOrderId'], PaymentRequestRules::EVENT_TYPE,
            PaymentRequestRules::message($file['amount'], $file['currencyIsoCode'], $previousAmount, $manual, $reason), [
                'documentId' => $documentId,
                'documentNumber' => $number,
                'amount' => $stored['amount'],
                'currencyIsoCode' => $file['currencyIsoCode'],
                'previousAmount' => $previousAmount,
                'reason' => $reason,
                'manual' => $manual,
            ], $context);

        $this->attachToFlows();

        return $documentId;
    }

    /** Pecunia kam erst nach Ordo: Belegtyp in die unveränderten Ordo-Flows eintragen (wie Migration 1795001900). */
    private function attachToFlows(): void
    {
        try {
            $typeId = PaymentRequestFlows::documentTypeId($this->connection);
            $changed = $typeId !== null ? PaymentRequestFlows::attach($this->connection, $typeId) : [];
            if ($changed !== []) {
                $this->flowPayloadUpdater?->update($changed);
                $this->logger->info('Ordo: Zahlungsaufforderung als Anhang in die Ordo-Zahlungsflows eingetragen', ['flowIds' => $changed]);
            }
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Zahlungsaufforderung nicht in die Flows eingetragen', ['exception' => $e->getMessage()]);
        }
    }

    /**
     * Akte und Bestellung (Live-Version) mit allem für den Kontext der Bestellung.
     *
     * @return array<string, mixed>|null
     */
    private function file(string $orderId): ?array
    {
        if (!Uuid::isValid($orderId)) {
            return null;
        }
        $row = $this->connection->fetchAssociative(
            'SELECT LOWER(HEX(o.id)) AS ordoOrderId, LOWER(HEX(o.order_id)) AS orderId, o.payment_request AS paymentRequest,
                    ord.amount_total AS amount, c.iso_code AS currencyIsoCode,
                    LOWER(HEX(ord.language_id)) AS languageId, LOWER(HEX(ord.currency_id)) AS currencyId,
                    ord.currency_factor AS currencyFactor, ord.rule_ids AS ruleIds, ord.item_rounding AS itemRounding, ord.tax_status AS taxStatus
             FROM `ld_ordo_order` o
             JOIN `order` ord ON ord.id = o.order_id AND ord.version_id = :live
             LEFT JOIN `currency` c ON c.id = ord.currency_id
             WHERE o.order_id = :id
             LIMIT 1',
            ['id' => Uuid::fromHexToBytes(strtolower($orderId)), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)]
        );
        if ($row === false) {
            return null;
        }
        $json = static fn (mixed $value): ?array => \is_string($value) && \is_array($decoded = json_decode($value, true)) ? $decoded : null;

        return [
            'ordoOrderId' => (string) $row['ordoOrderId'],
            'orderId' => (string) $row['orderId'],
            'paymentRequest' => $json($row['paymentRequest']),
            'amount' => (float) $row['amount'],
            'currencyIsoCode' => $row['currencyIsoCode'] !== null ? (string) $row['currencyIsoCode'] : null,
            'languageId' => $row['languageId'],
            'currencyId' => $row['currencyId'],
            'currencyFactor' => $row['currencyFactor'],
            'ruleIds' => $json($row['ruleIds']),
            'itemRounding' => $json($row['itemRounding']),
            'taxStatus' => $row['taxStatus'],
        ];
    }
}
