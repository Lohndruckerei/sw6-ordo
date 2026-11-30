<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Proba\Service\ArtworkStatusProvider;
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
 */
class ArtworkSync
{
    public function __construct(
        private readonly Connection $connection,
        private readonly OrderFileService $orderFileService,
        private readonly LoggerInterface $logger,
        private readonly ?ArtworkStatusProvider $artworkStatusProvider = null,
    ) {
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
        $payment = $this->paymentState($orderId);
        $changed = 0;

        foreach ($positions as $position) {
            $artworkStatus = $artwork[$position['lineItemId']]['status'] ?? null;
            $target = ArtworkGate::target($position['state'], $artworkStatus, $payment);
            if ($target === null) {
                continue;
            }

            try {
                // Automatik mit System-Kontext: unabhängig von den Rechten dessen, der in Proba gehandelt hat
                $this->orderFileService->transition(
                    $position['id'],
                    ArtworkGate::ACTIONS[$target],
                    $this->reason($artworkStatus, $payment, $target, $trigger),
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

    /** Status der letzten Zahlung der Bestellung (Shopware `order_transaction.state`). */
    private function paymentState(string $orderId): ?string
    {
        $state = $this->connection->fetchOne(
            'SELECT s.technical_name FROM order_transaction t
             JOIN state_machine_state s ON s.id = t.state_id
             WHERE t.order_id = :orderId AND t.version_id = :version
             ORDER BY t.created_at DESC LIMIT 1',
            ['orderId' => Uuid::fromHexToBytes($orderId), 'version' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)]
        );

        return $state === false ? null : (string) $state;
    }

    private function reason(?string $artworkStatus, ?string $payment, string $target, string $trigger): string
    {
        $text = \sprintf('Proba: Druckdaten „%s“ (%s)', (string) $artworkStatus, $trigger);
        if ($target === PositionState::RELEASED) {
            return $text . \sprintf('; Zahlung „%s“ – Freigabe-Tor offen', (string) $payment);
        }
        if ($target === PositionState::AWAITING_PAYMENT) {
            return $text . \sprintf('; Zahlung „%s“ noch offen', $payment ?? 'keine');
        }

        return $text;
    }
}
