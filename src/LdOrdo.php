<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Migration\Migration1795001400PaymentReminder;
use Lohndruckerei\Ordo\Migration\Migration1795002110ComplaintMail;
use Lohndruckerei\Ordo\Core\Ordo\Rights\SetupViewPrivileges;
use Shopware\Core\Framework\Plugin;
use Shopware\Core\Framework\Plugin\Context\ActivateContext;
use Shopware\Core\Framework\Plugin\Context\InstallContext;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;
use Shopware\Core\Framework\Plugin\Context\UpdateContext;

/**
 * Ordo – Auftragsmanagement und Leitstand der Lohndruckerei.
 *
 * Konzept: docs/KONZEPT.md · Schnittstellen: docs/INTEGRATION.md · Entwicklung: docs/ENTWICKLUNG.md
 */
class LdOrdo extends Plugin
{
    /**
     * Tabellen des Plugins, abhängige zuerst. Mit jeder neuen Migration ergänzen.
     */
    public const TABLES = ['ld_ordo_deviation', 'ld_ordo_role', 'ld_ordo_workspace_role', 'ld_ordo_workspace_station', 'ld_ordo_workspace', 'ld_ordo_station', 'ld_ordo_complaint_upload', 'ld_ordo_complaint_history', 'ld_ordo_complaint_media', 'ld_ordo_complaint_comment', 'ld_ordo_complaint_position', 'ld_ordo_complaint', 'ld_ordo_supplier_reply', 'ld_ordo_task', 'ld_ordo_archive_file', 'ld_ordo_event', 'ld_ordo_position', 'ld_ordo_stage_trigger', 'ld_ordo_stage_translation', 'ld_ordo_stage', 'ld_ordo_supplier_order', 'ld_ordo_order'];

    public const STATE_MACHINE = 'ld_ordo_position.state';

    public function postInstall(InstallContext $installContext): void
    {
        parent::postInstall($installContext);
        $this->completeSetupViewPrivileges();
    }

    public function postUpdate(UpdateContext $updateContext): void
    {
        parent::postUpdate($updateContext);
        $this->completeSetupViewPrivileges();
    }

    public function activate(ActivateContext $activateContext): void
    {
        parent::activate($activateContext);
        $this->completeSetupViewPrivileges();
    }

    /**
     * Vertrag 1.50.3 (admin-api.md 5.29.2 Punkt 7): Leserechte hinter `ld_ordo.setup_view`/`ld_ordo.setup` im eigenen Lebenszyklus für alle
     * Rollen ergänzen. Direkt hier statt nur im Subscriber, weil bei postInstall die Subscriber des noch inaktiven Plugins nicht registriert sind.
     * Bricht den Plugin-Vorgang nie ab.
     */
    private function completeSetupViewPrivileges(): void
    {
        try {
            SetupViewPrivileges::complete($this->container->get(Connection::class));
        } catch (\Throwable) {
            // nie abbrechen; SetupViewRefreshSubscriber und der acl_role.written-Subscriber ziehen später nach
        }
    }

    /**
     * Ohne „Daten behalten“ werden alle Tabellen und die Status-Maschine der Positionen entfernt, dazu die mitgelieferten
     * Flows und Mail-Template-Typen der Zahlungserinnerungen (Migration1795001400PaymentReminder) und der Reklamationen
     * (Migration1795002110ComplaintMail). Fotos der Reklamationen (privater Medienordner) bleiben wie das Archiv liegen.
     * Die Shopware-Bestellungen bleiben unverändert. Die Dateien des Ordo Archivs (Ablage `ld_ordo.archive.filesystem`)
     * bleiben bewusst liegen – Druckdaten werden nie mit dem Plugin gelöscht.
     */
    public function uninstall(UninstallContext $uninstallContext): void
    {
        parent::uninstall($uninstallContext);

        if ($uninstallContext->keepUserData()) {
            return;
        }

        /** @var Connection $connection */
        $connection = $this->container->get(Connection::class);

        foreach (self::TABLES as $table) {
            $connection->executeStatement('DROP TABLE IF EXISTS `' . $table . '`');
        }

        // Status-Maschine der Positionen samt Verlauf entfernen
        $machineId = $connection->fetchOne('SELECT id FROM state_machine WHERE technical_name = ?', [self::STATE_MACHINE]);
        if ($machineId !== false) {
            $connection->executeStatement('DELETE FROM state_machine_history WHERE state_machine_id = ?', [$machineId]);
            $connection->executeStatement('DELETE FROM state_machine_transition WHERE state_machine_id = ?', [$machineId]);
            $connection->executeStatement('UPDATE state_machine SET initial_state_id = NULL WHERE id = ?', [$machineId]);
            $connection->executeStatement('DELETE FROM state_machine_state WHERE state_machine_id = ?', [$machineId]);
            $connection->executeStatement('DELETE FROM state_machine WHERE id = ?', [$machineId]);
        }

        // Zahlungserinnerungen (E32): flow_sequence und die Übersetzungen löschen per Fremdschlüssel mit
        $flowIds = [Migration1795001400PaymentReminder::reminderFlowId(), Migration1795001400PaymentReminder::infoFlowId()];
        foreach (Migration1795002110ComplaintMail::TYPES as $type) {
            $flowIds[] = Migration1795002110ComplaintMail::flowId($type);
        }
        foreach ($flowIds as $flowId) {
            $connection->executeStatement('DELETE FROM `flow` WHERE id = UNHEX(:id)', ['id' => $flowId]);
        }
        foreach ([Migration1795001400PaymentReminder::TYPE_REMINDER, Migration1795001400PaymentReminder::TYPE_INFO, ...Migration1795002110ComplaintMail::TYPES] as $type) {
            $connection->executeStatement(
                'DELETE t FROM `mail_template` t JOIN `mail_template_type` y ON y.id = t.mail_template_type_id WHERE y.technical_name = :type',
                ['type' => $type]
            );
            $connection->executeStatement('DELETE FROM `mail_template_type` WHERE technical_name = :type', ['type' => $type]);
        }
    }
}
