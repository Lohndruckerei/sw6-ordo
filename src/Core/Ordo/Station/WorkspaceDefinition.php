<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Station;

use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\BoolField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\CascadeDelete;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\WriteProtected;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IntField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\JsonField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\OneToManyAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

/**
 * Arbeitsplatz (KONZEPT-STATIONEN §4.2): benannte Zusammenstellung von Stationen in fester Reihenfolge; Rollen bekommen ihn zum
 * Bearbeiten oder Ansehen (in Stufe 1 nur Sichtbarkeit, die Rechte-Ableitung folgt in Stufe 3).
 */
class WorkspaceDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_ordo_workspace';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return WorkspaceEntity::class;
    }

    public function getCollectionClass(): string
    {
        return WorkspaceCollection::class;
    }

    public function getDefaults(): array
    {
        return ['active' => true, 'position' => 0];
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new StringField('name', 'name', 80))->addFlags(new Required()),
            new StringField('icon', 'icon', 64),
            new IntField('position', 'position'),
            new JsonField('home_tiles', 'homeTiles'),
            // ab 1.32 (5.20.4): Vorlage der Widget-Startseite; geschrieben nur über POST /widgets/template
            new JsonField('home_widgets', 'homeWidgets'),
            new BoolField('active', 'active'),
            // ab 1.52 (5.34.2): Verschieben zu allen Arbeitsplätzen / Vorgabe-Ziel neuer Arbeitsplätze; nur lesen (POST /move/rules)
            (new BoolField('move_to_all', 'moveToAll'))->addFlags(new WriteProtected(Context::SYSTEM_SCOPE)),
            (new BoolField('move_default_target', 'moveDefaultTarget'))->addFlags(new WriteProtected(Context::SYSTEM_SCOPE)),
            // ab 1.53.7 (5.34.15): „Zu mir holen“ none|visited|any; nur lesen (POST /move/rules)
            (new StringField('fetch_scope', 'fetchScope', 16))->addFlags(new WriteProtected(Context::SYSTEM_SCOPE)),
            (new OneToManyAssociationField('stations', WorkspaceStationDefinition::class, 'workspace_id'))->addFlags(new CascadeDelete()),
            (new OneToManyAssociationField('roles', WorkspaceRoleDefinition::class, 'workspace_id'))->addFlags(new CascadeDelete()),
        ]);
    }
}
