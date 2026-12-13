<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Rights;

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
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

/**
 * Kennzeichen „von Ordo verwaltet“ einer Shopware-Rolle (Vertrag 1.23, admin-api.md 5.14.4). Ohne Eintrag oder mit `manual`
 * fasst Ordo die Rolle nicht an. `autoPrivileges`/`autoKeys` = was Ordo zuletzt automatisch gesetzt hat. Schreiben nur über die Routen.
 */
class RoleDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_ordo_role';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return RoleEntity::class;
    }

    public function getCollectionClass(): string
    {
        return RoleCollection::class;
    }

    public function getDefaults(): array
    {
        return ['manual' => false, 'createdByOrdo' => false];
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new FkField('acl_role_id', 'aclRoleId', AclRoleDefinition::class))->addFlags(new Required()),
            new BoolField('manual', 'manual'),
            new BoolField('created_by_ordo', 'createdByOrdo'),
            new JsonField('auto_privileges', 'autoPrivileges'),
            new JsonField('auto_keys', 'autoKeys'),
            new DateTimeField('applied_at', 'appliedAt'),
            new IdField('applied_by_user_id', 'appliedByUserId'),
            new ManyToOneAssociationField('aclRole', 'acl_role_id', AclRoleDefinition::class, 'id', false),
        ]);
    }
}
