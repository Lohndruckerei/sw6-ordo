<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Task;

use Lohndruckerei\Ordo\Core\Ordo\Order\OrdoOrderDefinition;
use Lohndruckerei\Ordo\Core\Ordo\Position\OrdoPositionDefinition;
use Lohndruckerei\Ordo\Service\TaskRules;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\DateTimeField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FkField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Runtime;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\JsonField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToOneAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

/**
 * Aufgabe im Arbeitsplatz (Vertrag admin-api.md 5.1, KONZEPT 1/7, E7, E18): was ein Mensch tun muss, je Bereich.
 * Schreibt nur der Kern (TaskService); der Arbeitsplatz liest über die DAL. Höchstens eine offene Aufgabe je
 * `type` + `dedupeKey` (Position bzw. Auftrag + Lieferant), in der Datenbank über die Spalte `open_key` gesichert.
 */
class OrdoTaskDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_ordo_task';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return OrdoTaskEntity::class;
    }

    public function getCollectionClass(): string
    {
        return OrdoTaskCollection::class;
    }

    public function getDefaults(): array
    {
        return ['status' => TaskRules::STATUS_OPEN];
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new StringField('type', 'type', 32))->addFlags(new Required()),
            (new StringField('area', 'area', 32))->addFlags(new Required()),
            // ab 1.9 ohne Auftrag möglich (Aufgabe „Nummernkreis fast voll“, Migration 1795002000)
            new FkField('ordo_order_id', 'ordoOrderId', OrdoOrderDefinition::class),
            new FkField('position_id', 'positionId', OrdoPositionDefinition::class),
            (new StringField('source', 'source', 16))->addFlags(new Required()),
            new StringField('source_ref', 'sourceRef', 64),
            (new StringField('status', 'status', 16))->addFlags(new Required()),
            (new StringField('dedupe_key', 'dedupeKey', 80))->addFlags(new Required()),
            new DateTimeField('snoozed_until', 'snoozedUntil'),
            new DateTimeField('due_at', 'dueAt'),
            new JsonField('data', 'data'),
            new DateTimeField('done_at', 'doneAt'),
            new IdField('done_by_user_id', 'doneByUserId'),
            new StringField('done_reason', 'doneReason', 500),
            // Stationen Stufe 2 (Vertrag 1.22, 5.13.7, E5): lose Bezüge ohne Fremdschlüssel
            new IdField('workspace_id', 'workspaceId'),
            new IdField('assigned_user_id', 'assignedUserId'),
            new IdField('offer_id', 'offerId'),
            // ab 1.52 (5.34.4): Kennzeichen „verschoben“ an den Aufgaben `moved` und `returned` (nur lesen, gesetzt beim Laden)
            (new JsonField('move_in', 'moveIn'))->addFlags(new Runtime()),
            // ab 1.53.7 (5.34.15): Werkzeugkasten an Aufgaben mit Position, nur beim Lesen über die Admin-API gesetzt (ToolboxSubscriber)
            (new JsonField('move_button', 'moveButton'))->addFlags(new Runtime()),
            (new JsonField('return_button', 'returnButton'))->addFlags(new Runtime()),
            new ManyToOneAssociationField('ordoOrder', 'ordo_order_id', OrdoOrderDefinition::class, 'id', false),
            new ManyToOneAssociationField('position', 'position_id', OrdoPositionDefinition::class, 'id', false),
        ]);
    }
}
