<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Gleicht den Ordo-Positionsstatus mit dem Druckdaten-Stand aus Proba ab (Freigabe-Tor, Schritt 6a).
 *
 * Proba ist optional (`on-invalid="null"`): ohne Proba oder ohne Proba-Eintrag einer Position ändert sich nichts,
 * freigegeben wird dann von Hand. Jeder Wechsel läuft über OrderFileService (Protokoll als „Automatik“, Grund mit
 * Proba-Status) und löst PositionStateChangedEvent aus – bei „Freigegeben“ also auch das automatische Senden an den
 * Lieferanten, wenn eingeschaltet (E16).
 *
 * Zahlung (E29/E30): ob sie geklärt ist, entscheidet PaymentClearance (bezahlt, Zahlart ohne Zahlungseingang, Freigabe
 * von Hand, als bezahlt markiert). Nicht geklärt → jede Position vor dem Tor mit Proba-Eintrag auf „Warten auf Zahlung“.
 */
class ArtworkSync
{
    /** Proba `ArtworkStatusProvider` (lose, nur mit `forOrder`), sonst null. */
    private readonly ?object $artworkStatusProvider;

    /** Proba lose als `?object` (wie Vectura und Pecunia): ohne Proba bzw. bei anderer Schnittstelle null. */
    public function __construct(
        private readonly Connection $connection,
        private readonly OrderFileService $orderFileService,
        private readonly LoggerInterface $logger,
        private readonly PaymentClearance $paymentClearance,
        ?object $artworkStatusProvider = null,
    ) {
        $this->artworkStatusProvider = $artworkStatusProvider !== null && method_exists($artworkStatusProvider, 'forOrder') ? $artworkStatusProvider : null;
    }

    public function available(): bool
    {
        return $this->artworkStatusProvider !== null;
    }

    /**
     * Gleicht alle Positionen einer Bestellung ab. Legt die Auftragsakte an, falls sie noch fehlt (Proba meldet sich
     * evtl. noch während der Bestellung, vor Ordo). Gibt die Anzahl der Statuswechsel zurück.
     *
     * @param string $trigger Auslöser fürs Protokoll, z. B. `proba.artwork.approved` oder `sync`
     */
    public function syncOrder(string $orderId, string $trigger): int
    {
        if ($this->artworkStatusProvider === null) {
            return 0;
        }

        $context = Context::createDefaultContext();
        $positions = $this->positions($orderId);
        if ($positions === []) {
            $this->orderFileService->ensure($orderId, $context, 'artwork');
            $positions = $this->positions($orderId);
        }
        if ($positions === []) {
            return 0;
        }

        $artwork = $this->artworkStatusProvider->forOrder($orderId, $context);
        try {
            $clearance = $this->paymentClearance->evaluate($orderId);
        } catch (\Throwable $e) {
            // ohne verlässliche Zahlung nichts schalten; der nächste Abgleich holt es nach
            $this->logger->error('Ordo: Zahlungstor nicht auswertbar, Abgleich übersprungen', ['orderId' => $orderId, 'exception' => $e->getMessage()]);

            return 0;
        }
        $changed = 0;

        foreach ($positions as $position) {
            $artworkStatus = $artwork[$position['lineItemId']]['status'] ?? null;
            $target = ArtworkGate::target($position['state'], $artworkStatus, $clearance['cleared']);
            if ($target === null) {
                continue;
            }

            try {
                // Automatik mit System-Kontext: unabhängig von den Rechten dessen, der in Proba gehandelt hat
                $this->orderFileService->transition(
                    $position['id'],
                    ArtworkGate::ACTIONS[$target],
                    self::reason($artworkStatus, $position['state'], $target, $trigger, $clearance),
                    Context::createDefaultContext()
                );
                ++$changed;
            } catch (\Throwable $e) {
                $this->logger->error('Ordo: Abgleich mit Proba fehlgeschlagen', [
                    'orderId' => $orderId,
                    'positionId' => $position['id'],
                    'target' => $target,
                    'exception' => $e->getMessage(),
                ]);
            }
        }

        return $changed;
    }

    /**
     * @return list<array{id: string, lineItemId: string, state: string}>
     */
    private function positions(string $orderId): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(p.id)) AS id, LOWER(HEX(p.order_line_item_id)) AS lineItemId, s.technical_name AS state
             FROM ld_ordo_position p
             JOIN ld_ordo_order o ON o.id = p.ordo_order_id
             JOIN state_machine_state s ON s.id = p.state_id
             WHERE o.order_id = :orderId',
            ['orderId' => Uuid::fromHexToBytes($orderId)]
        );

        return array_map(static fn (array $row): array => [
            'id' => (string) $row['id'],
            'lineItemId' => (string) $row['lineItemId'],
            'state' => (string) $row['state'],
        ], $rows);
    }

    /**
     * Protokollgrund, z. B. „Proba: Druckdaten „approved“ (sync); Rechnung: Zahlung bei Fälligkeit (Zahlung „open“) –
     * Freigabe-Tor offen“ oder „…; Zahlung nicht geklärt (Vorkasse, Zahlung „open“)“.
     *
     * @param array{cleared: bool, reason: ?string, payment: ?array<string, mixed>} $clearance
     */
    public static function reason(?string $artworkStatus, ?string $from, string $target, string $trigger, array $clearance): string
    {
        $text = \sprintf('Proba: Druckdaten „%s“ (%s)', (string) $artworkStatus, $trigger);
        $payment = $clearance['payment'] ?? null;
        if ($target === PositionState::AWAITING_PAYMENT) {
            return $text . \sprintf('; Zahlung nicht geklärt (%s)', PaymentClearance::openText($payment));
        }
        $cleared = match ($clearance['reason'] ?? null) {
            PaymentClearance::REASON_PAID, PaymentClearance::REASON_DEFERRED => PaymentClearance::clearedText($clearance['reason'], $payment),
            default => 'Zahlung geklärt: ' . PaymentClearance::clearedText($clearance['reason'] ?? null, $payment),
        };
        if ($target === PositionState::RELEASED) {
            return $text . '; ' . $cleared . ' – Freigabe-Tor offen';
        }
        if ($from === PositionState::AWAITING_PAYMENT) {
            return $text . '; ' . $cleared;
        }

        return $text;
    }
}
