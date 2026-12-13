<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Stationen Stufe 4 „Versand und Zahlungsalltag“ (Vertrag 1.24, admin-api.md 5.15):
 * - `ld_ordo_order.payment_proof` (Freigabe auf Nachweis, 5.15.2) und `partial_deliveries` (Teillieferungen, 5.15.3), beide JSON;
 * - privater Medienordner „Ordo Zahlungsnachweise“ für die Belege;
 * - Flow „Ordo: Rechnung nach der letzten Sendung“ (Auslöser `ordo.order.fully_shipped`, Shopware-Vorlage „Rechnung“ mit Anhang, 5.15.5).
 */
class Migration1795003000StationShipping extends MigrationStep
{
    public const MEDIA_FOLDER_ENTITY = 'ld_ordo_payment_proof';
    public const EVENT_FULLY_SHIPPED = 'ordo.order.fully_shipped';

    public function getCreationTimestamp(): int
    {
        return 1795003000;
    }

    public static function invoiceFlowId(): string
    {
        return Uuid::fromStringToHex('ld_ordo.flow.invoice_after_last_shipment');
    }

    public function update(Connection $connection): void
    {
        $columns = array_map('strtolower', array_column($connection->fetchAllAssociative('SHOW COLUMNS FROM `ld_ordo_order`'), 'Field'));
        foreach (['payment_proof', 'partial_deliveries'] as $column) {
            if (!\in_array($column, $columns, true)) {
                $connection->executeStatement('ALTER TABLE `ld_ordo_order` ADD COLUMN `' . $column . '` JSON NULL');
            }
        }
        $now = (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT);
        $this->mediaFolder($connection, $now);
        if ($this->invoiceFlow($connection, $now)) {
            $this->registerIndexer($connection, 'flow.indexer');
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }

    private function mediaFolder(Connection $connection, string $now): void
    {
        if ($connection->fetchOne('SELECT 1 FROM `media_default_folder` WHERE `entity` = :entity', ['entity' => self::MEDIA_FOLDER_ENTITY]) !== false) {
            return;
        }
        $defaultFolderId = Uuid::randomBytes();
        $configurationId = Uuid::randomBytes();
        $connection->insert('media_default_folder', ['id' => $defaultFolderId, 'entity' => self::MEDIA_FOLDER_ENTITY, 'created_at' => $now]);
        $connection->insert('media_folder_configuration', [
            'id' => $configurationId, 'create_thumbnails' => 0, 'private' => 1, 'no_association' => 1, 'created_at' => $now,
        ]);
        $connection->insert('media_folder', [
            'id' => Uuid::randomBytes(), 'default_folder_id' => $defaultFolderId, 'name' => 'Ordo Zahlungsnachweise',
            'media_folder_configuration_id' => $configurationId, 'use_parent_configuration' => 0, 'created_at' => $now,
        ]);
    }

    /** Flow mit Shopwares Vorlage „Rechnung“ (`invoice_mail`) und der Rechnung im Anhang; true, wenn angelegt. */
    private function invoiceFlow(Connection $connection, string $now): bool
    {
        $flowId = Uuid::fromHexToBytes(self::invoiceFlowId());
        if ($connection->fetchOne('SELECT 1 FROM `flow` WHERE `id` = :id', ['id' => $flowId]) !== false) {
            return false;
        }
        $typeId = $connection->fetchOne('SELECT `id` FROM `mail_template_type` WHERE `technical_name` = :name', ['name' => 'invoice_mail']);
        $templateId = \is_string($typeId) ? $connection->fetchOne(
            'SELECT `id` FROM `mail_template` WHERE `mail_template_type_id` = :type ORDER BY `system_default` DESC, `created_at` LIMIT 1',
            ['type' => $typeId]
        ) : false;
        $documentTypeId = $connection->fetchOne('SELECT `id` FROM `document_type` WHERE `technical_name` = :name', ['name' => 'invoice']);
        if (!\is_string($typeId) || !\is_string($templateId)) {
            return false; // ohne Shopwares Rechnungsvorlage legt der Betrieb den Flow selbst an
        }
        $connection->insert('flow', [
            'id' => $flowId,
            'name' => 'Ordo: Rechnung nach der letzten Sendung',
            'description' => 'Mitgeliefert von Ordo (Stationen Stufe 4, eine Rechnung am Ende). Schickt dem Kunden die Rechnung, sobald alles versendet ist. Die Rechnung erzeugt Ordo (Einstellung „Rechnung nach der letzten Sendung“).',
            'event_name' => self::EVENT_FULLY_SHIPPED,
            'priority' => 1,
            'invalid' => 0,
            'active' => 1,
            'created_at' => $now,
        ]);
        $connection->insert('flow_sequence', [
            'id' => Uuid::fromHexToBytes(Uuid::fromStringToHex(self::invoiceFlowId() . '.mail')),
            'flow_id' => $flowId,
            'action_name' => 'action.mail.send',
            'config' => json_encode([
                'recipient' => ['type' => 'default', 'data' => []],
                'mailTemplateId' => Uuid::fromBytesToHex($templateId),
                'mailTemplateTypeId' => Uuid::fromBytesToHex($typeId),
                'documentTypeIds' => \is_string($documentTypeId) ? [Uuid::fromBytesToHex($documentTypeId)] : [],
            ], \JSON_THROW_ON_ERROR),
            'position' => 1,
            'display_group' => 1,
            'true_case' => 0,
            'created_at' => $now,
        ]);

        return true;
    }
}
