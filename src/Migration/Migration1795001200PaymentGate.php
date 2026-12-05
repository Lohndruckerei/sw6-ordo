<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Service\PositionState;
use Lohndruckerei\Ordo\Service\StageCatalog;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Zahlungstor bei Vorkasse (KONZEPT E30, Vertrag admin-api.md 1.1, 5.3):
 * - `ld_ordo_order.payment_release` (aktive Freigabe von Hand), `payment_withdrawal` (letzte Rücknahme) und
 *   `payment_marked_paid` („als bezahlt markiert“), alle JSON.
 * - Stand „Wartet auf Zahlung“ (`order_awaiting_payment`) mit Auslöser `ordo.position.state_changed` [`awaiting_payment`]
 *   für Kataloge, die 1795000700 schon vorbelegt hat. Überschreibt nichts: einen Stand mit demselben technischen Namen
 *   oder einen Auslöser für denselben Schlüssel lässt sie stehen; in einen leeren Katalog schreibt sie nichts. Position
 *   direkt nach „Eingang Ihrer Bestellung“, wenn dort Platz ist, sonst ans Ende des Bereichs.
 */
class Migration1795001200PaymentGate extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1795001200;
    }

    public function update(Connection $connection): void
    {
        foreach (['payment_release', 'payment_withdrawal', 'payment_marked_paid'] as $column) {
            if (!$this->hasColumn($connection, 'ld_ordo_order', $column)) {
                $connection->executeStatement('ALTER TABLE `ld_ordo_order` ADD COLUMN `' . $column . '` JSON NULL');
            }
        }

        if ((int) $connection->fetchOne('SELECT COUNT(*) FROM `ld_ordo_stage`') === 0) {
            return;
        }
        $now = (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT);
        $technicalName = StageCatalog::AWAITING_PAYMENT_STAGE;
        $stageId = $connection->fetchOne('SELECT `id` FROM `ld_ordo_stage` WHERE `technical_name` = :name', ['name' => $technicalName]);
        if ($stageId === false) {
            [$area, $visibility, $nameDe, $nameEn, $textDe, $textEn, $icon, $colorKey] = StageCatalog::STAGES[$technicalName];
            $after = $connection->fetchOne('SELECT `position` FROM `ld_ordo_stage` WHERE `technical_name` = :name', ['name' => 'order_received']);
            $positions = StageCatalog::insertPositions(
                $after === false ? null : (int) $after,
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

        $taken = $connection->fetchOne(
            'SELECT 1 FROM `ld_ordo_stage_trigger` WHERE `event_name` = :event AND `match_key` = :key',
            ['event' => 'ordo.position.state_changed', 'key' => PositionState::AWAITING_PAYMENT]
        );
        if ($taken === false) {
            $connection->insert('ld_ordo_stage_trigger', [
                'id' => Uuid::randomBytes(),
                'stage_id' => $stageId,
                'event_name' => 'ordo.position.state_changed',
                'match_key' => PositionState::AWAITING_PAYMENT,
                'active' => 1,
                'created_at' => $now,
            ]);
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }

    private function hasColumn(Connection $connection, string $table, string $column): bool
    {
        return \in_array($column, array_map('strtolower', array_column($connection->fetchAllAssociative('SHOW COLUMNS FROM `' . $table . '`'), 'Field')), true);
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
