<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Move;

use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;
use Shopware\Core\Framework\DataAbstractionLayer\Field\BoolField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IntField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\JsonField;

/** Grund einer Verschiebung (Vertrag 1.52, admin-api.md 5.34.3): DAL lesen mit `ld_ordo_position:read`; schreiben nur über `POST /move/reason`. */
class MoveReasonDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_ordo_move_reason';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return MoveReasonEntity::class;
    }

    public function getCollectionClass(): string
    {
        return MoveReasonCollection::class;
    }

    public function getDefaults(): array
    {
        return ['active' => true, 'position' => 0];
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new JsonField('label', 'label'))->addFlags(new Required()),
            new BoolField('active', 'active'),
            new IntField('position', 'position'),
            new JsonField('workspace_ids', 'workspaceIds'),
        ]);
    }
}
