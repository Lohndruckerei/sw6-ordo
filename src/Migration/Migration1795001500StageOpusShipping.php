<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Service\StageCatalog;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Statuskatalog (Vertrag admin-api.md 5.2), Opus-Vertrag 0.12 Sammelversand: Stände „Wartet auf andere Positionen“
 * (Versand, nur intern, Auslöser `opus.step.collect_waiting`) und „Abholbereit“ (Versand, kundensichtbar, Auslöser
 * `opus.shipment.pickup_ready`) für Kataloge, die 1795000700 schon vorbelegt hat – wie 1795001000: Überschreibt nichts
 * (Stand mit demselben technischen Namen bzw. Auslöser für dasselbe Ereignis ohne Schlüssel bleibt), in einen leeren
 * Katalog schreibt sie nichts. Reihenfolge: nach „Verpackung“ bzw. nach „Übergabe an Versand“, wenn dort Platz ist, sonst
 * ans Ende des Versands; Positionen anderer Stände ändert sie nicht.
 */
class Migration1795001500StageOpusShipping extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1795001500;
    }

    public function update(Connection $connection): void
    {
        if ((int) $connection->fetchOne('SELECT COUNT(*) FROM `ld_ordo_stage`') === 0) {
            return;
        }
        $now = (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT);
        $languages = $this->languages($connection);

        foreach (StageCatalog::OPUS_SHIPPING as $technicalName => [$eventName, $matchKey, $after]) {
            $stageId = $connection->fetchOne('SELECT `id` FROM `ld_ordo_stage` WHERE `technical_name` = :name', ['name' => $technicalName]);
            if ($stageId === false) {
                [$area, $visibility, $nameDe, $nameEn, $textDe, $textEn, $icon, $colorKey] = StageCatalog::STAGES[$technicalName];
                $positions = StageCatalog::insertPositions(
                    $this->positionOf($connection, $after),
                    array_map('intval', $connection->fetchFirstColumn('SELECT `position` FROM `ld_ordo_stage` WHERE `area` = :area', ['area' => $area])),
                    1
                );
                $stageId = Uuid::randomBytes();
                $connection->insert('ld_ordo_stage', [
                    'id' => $stageId,
                    'technical_name' => $technicalName,
                    'visibility' => $visibility,
                    'area' => $area,
                    'position' => $positions[0],
                    'icon' => $icon,
                    'color_key' => $colorKey,
                    'active' => 1,
                    'created_at' => $now,
                ]);
                foreach ($languages as $languageId => $german) {
                    $connection->insert('ld_ordo_stage_translation', [
                        'ld_ordo_stage_id' => $stageId,
                        'language_id' => $languageId,
                        'name' => $german ? $nameDe : $nameEn,
                        'customer_text' => $german ? $textDe : $textEn,
                        'created_at' => $now,
                    ]);
                }
            }

            $taken = $connection->fetchOne(
                'SELECT 1 FROM `ld_ordo_stage_trigger` WHERE `event_name` = :event AND `match_key` <=> :key',
                ['event' => $eventName, 'key' => $matchKey]
            );
            if ($taken !== false) {
                continue;
            }
            $connection->insert('ld_ordo_stage_trigger', [
                'id' => Uuid::randomBytes(),
                'stage_id' => $stageId,
                'event_name' => $eventName,
                'match_key' => $matchKey,
                'active' => 1,
                'created_at' => $now,
            ]);
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }

    /** @param list<string> $technicalNames erster vorhandener gewinnt */
    private function positionOf(Connection $connection, array $technicalNames): ?int
    {
        foreach ($technicalNames as $technicalName) {
            $position = $connection->fetchOne('SELECT `position` FROM `ld_ordo_stage` WHERE `technical_name` = :name', ['name' => $technicalName]);
            if ($position !== false) {
                return (int) $position;
            }
        }

        return null;
    }

    /**
     * Wie 1795000700: Systemsprache, dazu de-DE und en-GB; Deutsch für Locale `de-*`.
     *
     * @return array<string, bool>
     */
    private function languages(Connection $connection): array
    {
        $rows = $connection->fetchAllAssociative(
            'SELECT `language`.`id`, `locale`.`code` FROM `language` LEFT JOIN `locale` ON `locale`.`id` = `language`.`locale_id`
             WHERE `language`.`id` = :system OR `locale`.`code` IN (\'de-DE\', \'en-GB\')',
            ['system' => Uuid::fromHexToBytes(Defaults::LANGUAGE_SYSTEM)]
        );
        $result = [];
        foreach ($rows as $row) {
            $result[(string) $row['id']] = str_starts_with((string) ($row['code'] ?? ''), 'de-');
        }

        return $result;
    }
}
