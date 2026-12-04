<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Service\StageCatalog;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Statuskatalog (Vertrag admin-api.md 5.2): Opus-Stände „Wird entgittert“, „Übertragungspapier wird aufgebracht“ und
 * „Wird sortiert“ (Produktion, nur intern) mit Auslösern `opus.step.started` [`weeding_started`, `application_tape_started`,
 * `sorting_started`] für Kataloge, die 1795000700 schon vorbelegt hat. Überschreibt nichts: einen Stand mit demselben
 * technischen Namen lässt sie stehen, einen Auslöser für denselben Schlüssel (auch auf einen eigenen Stand) ebenso; in einen
 * leeren Katalog schreibt sie nichts. Reihenfolge: direkt nach „Zuschnitt“ bzw. „Laminieren“, wenn dort Platz ist, sonst
 * ans Ende der Produktion; Positionen anderer Stände ändert sie nicht.
 */
class Migration1795001000StageOpusFinishing extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1795001000;
    }

    public function update(Connection $connection): void
    {
        if ((int) $connection->fetchOne('SELECT COUNT(*) FROM `ld_ordo_stage`') === 0) {
            return;
        }
        $now = (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT);
        $languages = $this->languages($connection);
        $missing = [];
        foreach (array_keys(StageCatalog::OPUS_FINISHING) as $technicalName) {
            if ($connection->fetchOne('SELECT 1 FROM `ld_ordo_stage` WHERE `technical_name` = :name', ['name' => $technicalName]) === false) {
                $missing[] = $technicalName;
            }
        }
        $positions = StageCatalog::insertPositions(
            $this->positionOf($connection, ['production_cutting', 'production_laminating']),
            array_map('intval', $connection->fetchFirstColumn('SELECT `position` FROM `ld_ordo_stage` WHERE `area` = :area', ['area' => StageCatalog::AREA_PRODUCTION])),
            \count($missing)
        );

        foreach ($missing as $i => $technicalName) {
            [$area, $visibility, $nameDe, $nameEn, $textDe, $textEn, $icon, $colorKey] = StageCatalog::STAGES[$technicalName];
            $id = Uuid::randomBytes();
            $connection->insert('ld_ordo_stage', [
                'id' => $id,
                'technical_name' => $technicalName,
                'visibility' => $visibility,
                'area' => $area,
                'position' => $positions[$i],
                'icon' => $icon,
                'color_key' => $colorKey,
                'active' => 1,
                'created_at' => $now,
            ]);
            foreach ($languages as $languageId => $german) {
                $connection->insert('ld_ordo_stage_translation', [
                    'ld_ordo_stage_id' => $id,
                    'language_id' => $languageId,
                    'name' => $german ? $nameDe : $nameEn,
                    'customer_text' => $german ? $textDe : $textEn,
                    'created_at' => $now,
                ]);
            }
        }

        foreach (StageCatalog::OPUS_FINISHING as $technicalName => $matchKey) {
            $stageId = $connection->fetchOne('SELECT `id` FROM `ld_ordo_stage` WHERE `technical_name` = :name', ['name' => $technicalName]);
            $taken = $connection->fetchOne(
                'SELECT 1 FROM `ld_ordo_stage_trigger` WHERE `event_name` = :event AND `match_key` = :key',
                ['event' => 'opus.step.started', 'key' => $matchKey]
            );
            if ($stageId === false || $taken !== false) {
                continue;
            }
            $connection->insert('ld_ordo_stage_trigger', [
                'id' => Uuid::randomBytes(),
                'stage_id' => $stageId,
                'event_name' => 'opus.step.started',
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
