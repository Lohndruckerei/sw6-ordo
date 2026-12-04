<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Kennzeichen „Nachbestellung“ an der Position speichern (Regeln in ReorderRules, Vertrag admin-api.md 0.7): Spalte
 * `ld_ordo_position.reorder`, am Auftrag `is_reorder`, Protokoll `reorder_marked` (Automatik). Das Kennzeichen bleibt bei
 * allen Stand- und Statuswechseln stehen. Wirft nie.
 */
class ReorderService
{
    public function __construct(
        private readonly Connection $connection,
        private readonly OrderFileService $orderFileService,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @param array<string, mixed> $artwork `getArtwork()` von `proba.artwork.reused`
     */
    public function reused(array $artwork): int
    {
        $read = ReorderRules::fromReused($artwork);
        if ($read === null) {
            return 0;
        }

        return $this->mark([$read['lineItemId'] => $read['reorder']], null);
    }

    /**
     * @param array<string, mixed> $payload `getPayload()` von `ld_partnerportal.reorder.placed`
     */
    public function placed(array $payload): int
    {
        $read = ReorderRules::fromPlaced($payload);
        if ($read === null) {
            return 0;
        }

        return $this->mark($read['positions'], $read['wholeOrder'] ? $read['orderId'] : null, $read['template']);
    }

    /**
     * @param array<string, array<string, mixed>> $marks       Bestellpositions-ID => Kennzeichen
     * @param string|null                         $wholeOrderId alle Positionen dieser Bestellung mit $template
     * @param array<string, mixed>|null           $template
     */
    private function mark(array $marks, ?string $wholeOrderId, ?array $template = null): int
    {
        try {
            if ($wholeOrderId !== null && $template !== null) {
                foreach ($this->connection->fetchFirstColumn(
                    'SELECT LOWER(HEX(p.order_line_item_id)) FROM ld_ordo_position p JOIN ld_ordo_order o ON o.id = p.ordo_order_id WHERE o.order_id = :order',
                    ['order' => Uuid::fromHexToBytes($wholeOrderId)]
                ) as $lineItemId) {
                    $marks[(string) $lineItemId] = $template;
                }
            }
            $count = 0;
            foreach ($marks as $lineItemId => $reorder) {
                $count += $this->markPosition((string) $lineItemId, $reorder) ? 1 : 0;
            }

            return $count;
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Kennzeichen „Nachbestellung“ nicht gespeichert.', ['exception' => $e->getMessage()]);

            return 0;
        }
    }

    /**
     * @param array<string, mixed> $reorder
     */
    private function markPosition(string $lineItemId, array $reorder): bool
    {
        if (!Uuid::isValid($lineItemId)) {
            return false;
        }
        $changed = $this->connection->transactional(function () use ($lineItemId, $reorder): ?array {
            $row = $this->connection->fetchAssociative(
                'SELECT LOWER(HEX(id)) AS id, LOWER(HEX(ordo_order_id)) AS ordoOrderId, reorder FROM ld_ordo_position WHERE order_line_item_id = :line FOR UPDATE',
                ['line' => Uuid::fromHexToBytes($lineItemId)]
            );
            if ($row === false) {
                return null; // keine Ordo-Position (z. B. Versand, Rabatt)
            }
            $current = \is_string($row['reorder']) ? json_decode($row['reorder'], true) : null;
            $next = ReorderRules::merge(\is_array($current) ? $current : null, $reorder);
            if ($next === null) {
                return null;
            }
            $this->connection->update('ld_ordo_position', ['reorder' => json_encode($next, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES)], ['id' => Uuid::fromHexToBytes($row['id'])]);
            $this->connection->update('ld_ordo_order', ['is_reorder' => 1], ['id' => Uuid::fromHexToBytes($row['ordoOrderId'])]);

            return ['positionId' => $row['id'], 'ordoOrderId' => $row['ordoOrderId'], 'reorder' => $next, 'previous' => $current];
        });
        if ($changed === null) {
            return false;
        }
        $this->orderFileService->log($changed['ordoOrderId'], ReorderRules::LOG_TYPE, ReorderRules::message($changed['reorder']),
            $changed['reorder'] + ['updated' => $changed['previous'] !== null], Context::createDefaultContext(), $changed['positionId']);

        return true;
    }
}
