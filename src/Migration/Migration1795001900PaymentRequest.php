<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Service\PaymentRequestFlows;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Zahlungsaufforderung bei Vorkasse (F26, KONZEPT E31, Vertrag 1.8, 5.5):
 * - Spalte `ld_ordo_order.payment_request` (JSON, letzte Zahlungsaufforderung);
 * - Belegtyp `ld_pecunia_payment_request` (Pecunia, nur als String) als `documentTypeIds` in die Aktion „E-Mail senden“
 *   der mitgelieferten Flows „Ordo: Zahlungserinnerung“ und „Ordo: Zahlungsinformation“ – nur, wenn es den Typ gibt und der
 *   Flow unverändert ist (PaymentRequestRules::flowConfig). Ohne Pecunia passiert hier nichts; dann trägt Ordo ihn beim
 *   ersten Erzeugen nach. Idempotent.
 */
class Migration1795001900PaymentRequest extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1795001900;
    }

    public function update(Connection $connection): void
    {
        $columns = array_map('strtolower', array_column($connection->fetchAllAssociative('SHOW COLUMNS FROM `ld_ordo_order`'), 'Field'));
        if (!\in_array('payment_request', $columns, true)) {
            $connection->executeStatement('ALTER TABLE `ld_ordo_order` ADD COLUMN `payment_request` JSON NULL');
        }

        $typeId = PaymentRequestFlows::documentTypeId($connection);
        if ($typeId !== null && PaymentRequestFlows::attach($connection, $typeId) !== []) {
            $this->registerIndexer($connection, 'flow.indexer');
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
