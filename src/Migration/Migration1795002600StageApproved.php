<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Service\StageCatalog;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Vertrag 1.19 (admin-api.md 5.2, Generalprobe 260163): Stand „Druckdaten freigegeben“ (Vorstufe, kundensichtbar) für
 * Kataloge, die 1795000700 schon vorbelegt hat, direkt nach „Druckfreigabe“ (sonst am Ende der Vorstufe). Der Auslöser
 * `proba.artwork.status_changed` [`approved`] wird nur umgehängt, wenn er noch auf „Druckfreigabe“ zeigt (Vorbelegung);
 * fehlt er, wird er angelegt. Ein vom Betrieb umgehängter Auslöser und die Stände an Positionen bleiben. Leerer Katalog: nichts.
 */
class Migration1795002600StageApproved extends MigrationStep
{
    private const EVENT = 'proba.artwork.status_changed';
    private const KEY = 'approved';

    public function getCreationTimestamp(): int
    {
        return 1795002600;
    }

    public function update(Connection $connection): void
    {
        if ((int) $connection->fetchOne('SELECT COUNT(*) FROM `ld_ordo_stage`') === 0) {
            return;
        }
        $now = (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT);
        $technicalName = StageCatalog::APPROVED_STAGE;

        $stageId = $connection->fetchOne('SELECT `id` FROM `ld_ordo_stage` WHERE `technical_name` = :name', ['name' => $technicalName]);
        if ($stageId === false) {
            [$area, $visibility, $nameDe, $nameEn, $textDe, $textEn, $icon, $colorKey] = StageCatalog::STAGES[$technicalName];
            $after = $connection->fetchOne('SELECT `position` FROM `ld_ordo_stage` WHERE `technical_name` = :name', ['name' => StageCatalog::APPROVED_AFTER]);
            $positions = StageCatalog::insertPositions(
                $after !== false ? (int) $after : null,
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
            foreach ($this->languages($connection) as $languageId => $german) {
                $connection->insert('ld_ordo_stage_translation', [
                    'ld_ordo_stage_id' => $stageId,
                    'language_id' => $languageId,
                    'name' => $german ? $nameDe : $nameEn,
                    'customer_text' => $german ? $textDe : $textEn,
                    'created_at' => $now,
                ]);
            }
        }

        $trigger = $connection->fetchAssociative(
            'SELECT t.`id`, s.`technical_name` FROM `ld_ordo_stage_trigger` t LEFT JOIN `ld_ordo_stage` s ON s.`id` = t.`stage_id`
             WHERE t.`event_name` = :event AND t.`match_key` = :key',
            ['event' => self::EVENT, 'key' => self::KEY]
        );
        if ($trigger === false) {
            $connection->insert('ld_ordo_stage_trigger', [
                'id' => Uuid::randomBytes(),
                'stage_id' => $stageId,
                'event_name' => self::EVENT,
                'match_key' => self::KEY,
                'active' => 1,
                'created_at' => $now,
            ]);

            return;
        }
        if ($trigger['technical_name'] === StageCatalog::APPROVED_AFTER) {
            $connection->update('ld_ordo_stage_trigger', ['stage_id' => $stageId, 'updated_at' => $now], ['id' => $trigger['id']]);
        }
    }

    public function updateDestructive(Connection $connection): void
    {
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
