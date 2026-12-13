<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Station;

use Shopware\Core\Framework\Api\Acl\Role\AclRoleDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\BoolField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\DateTimeField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FkField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\JsonField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToOneAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

/**
 * Rolle (Shopware `acl_role`) an einem Arbeitsplatz, Modus `edit` oder `view`, optional bis `validUntil` (Vertretung).
 * `manual` (1.21) ist ab Stufe 3 abgelöst durch `ld_ordo_role.manual` (je Rolle) und wirkt nicht mehr. Ab 1.23: Zusatzstufen
 * `levels` (nur bei `edit`) und die beim letzten Übernehmen berechneten Rechte `privileges` (5.14.4). Einziger Fremdschlüssel nach außen.
 */
class WorkspaceRoleDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_ordo_workspace_role';
    public const MODE_EDIT = 'edit';
    public const MODE_VIEW = 'view';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return WorkspaceRoleEntity::class;
    }

    public function getCollectionClass(): string
    {
        return WorkspaceRoleCollection::class;
    }

    public function getDefaults(): array
    {
        return ['mode' => self::MODE_EDIT, 'manual' => false];
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new FkField('workspace_id', 'workspaceId', WorkspaceDefinition::class))->addFlags(new Required()),
            (new FkField('acl_role_id', 'aclRoleId', AclRoleDefinition::class))->addFlags(new Required()),
            (new StringField('mode', 'mode', 8))->addFlags(new Required()),
            new DateTimeField('valid_until', 'validUntil'),
            new BoolField('manual', 'manual'),
            new JsonField('levels', 'levels'),
            new JsonField('privileges', 'privileges'),
            new ManyToOneAssociationField('workspace', 'workspace_id', WorkspaceDefinition::class, 'id', false),
            new ManyToOneAssociationField('aclRole', 'acl_role_id', AclRoleDefinition::class, 'id', false),
        ]);
    }
}
