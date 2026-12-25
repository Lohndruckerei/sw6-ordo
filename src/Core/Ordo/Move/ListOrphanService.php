<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Move;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Core\Ordo\Path\PathRules;
use Lohndruckerei\Ordo\Core\Ordo\Path\PathService;
use Lohndruckerei\Ordo\Core\Ordo\Station\StationService;
use Lohndruckerei\Ordo\Service\PositionState;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;

/**
 * Ab 1.53.2 (admin-api.md 5.12.3, 5.34.11): Eine Station vom Typ „Liste“ geht ohne Leer-Prüfung aus, aber nie so, dass Positionen
 * verwaisen (Bauplan §1.3). Verwaist ist eine offene Position, deren aktueller Schritt die Liste trägt und die sonst keine aktive,
 * sichtbare Station in einem aktiven Arbeitsplatz zeigt (RelocateRules::orphans). Die Stationen eines Schritts kommen aus dem Weg
 * (PathService::load: vom Eigentümer gemeldet, sonst `stationRef` bzw. Typ).
 *
 * Eigener Dienst, weil PathService selbst StationService braucht; StationService bekommt ihn deshalb beim Aufruf mitgegeben.
 */
class ListOrphanService
{
    public function __construct(
        private readonly Connection $connection,
        private readonly StationService $stations,
        private readonly PathService $paths,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** 400 (\DomainException mit Text), wenn das Abschalten der Station Positionen verwaisen ließe; nur für Listen. */
    public function assertNoOrphans(array $station): void
    {
        $count = \count($this->orphans($station));
        if ($count > 0) {
            throw new \DomainException(RelocateRules::orphanMessage($count));
        }
    }

    /**
     * Positionen, die beim Abschalten der Station verwaisen würden. Leer für Stationen, die keine Liste sind (dort gilt die Leer-Prüfung).
     *
     * @param array<string, mixed> $station
     *
     * @return list<string>
     */
    public function orphans(array $station): array
    {
        if (StationService::deactivateNeedsEmpty((string) ($station['typeKey'] ?? ''))) {
            return [];
        }
        $listId = (string) $station['id'];
        $current = [];
        $system = Context::createDefaultContext();
        foreach ($this->openOrders() as $ordoOrderId) {
            try {
                $loaded = $this->paths->load($ordoOrderId, $system);
            } catch (\Throwable $e) {
                // Ein Weg, der sich nicht laden lässt, blockiert das Abschalten (lieber aktiv lassen als verwaisen)
                $this->logger->warning('Ordo: Weg beim Abschalten einer Liste nicht lesbar', ['ordoOrderId' => $ordoOrderId, 'exception' => $e->getMessage()]);
                throw new \DomainException('Der Auftragsweg ließ sich nicht prüfen; die Liste bleibt aktiv. Bitte später erneut versuchen.');
            }
            foreach ($loaded['positions'] ?? [] as $positionId => $entry) {
                if (PathRules::isFinished($entry['position'])) {
                    continue;
                }
                $step = PathRules::currentStep($entry['path']);
                if ($step !== null) {
                    $current[(string) $positionId] = array_values(array_map('strval', (array) ($step['stationIds'] ?? [])));
                }
            }
        }

        return RelocateRules::orphans($listId, $current, $this->shownStationIds());
    }

    /** @return list<string> Akten mit mindestens einer nicht abgeschlossenen Position */
    private function openOrders(): array
    {
        return array_map('strval', $this->connection->fetchFirstColumn(
            'SELECT DISTINCT LOWER(HEX(p.`ordo_order_id`)) FROM `ld_ordo_position` p
             LEFT JOIN `state_machine_state` s ON s.`id` = p.`state_id`
             WHERE s.`technical_name` IS NULL OR s.`technical_name` NOT IN (:finished)',
            ['finished' => PositionState::FINISHED],
            ['finished' => ArrayParameterType::STRING],
        ));
    }

    /** @return list<string> aktive (und verfügbare), nicht ausgeblendete Stationen in mindestens einem aktiven Arbeitsplatz */
    private function shownStationIds(): array
    {
        $inWorkspace = [];
        foreach ($this->stations->activeWorkspaces() as $workspace) {
            foreach ($workspace['stationIds'] as $id) {
                $inWorkspace[$id] = true;
            }
        }
        $result = [];
        foreach ($this->stations->stations() as $station) {
            if (empty($station['hidden']) && isset($inWorkspace[$station['id']])) {
                $result[] = (string) $station['id'];
            }
        }

        return $result;
    }
}
