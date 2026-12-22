<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Core\Ordo\Rights\SetupViewPrivileges;
use Lohndruckerei\Ordo\Service\OrdoAcl;
use Lohndruckerei\Ordo\Subscriber\SetupViewPrivilegeSubscriber;
use PHPUnit\Framework\TestCase;

/**
 * Befund Umgebung 22.12. (Vertrag 1.50.1, admin-api.md 5.29.2): Wer `ld_ordo.setup_view` (oder `ld_ordo.setup`) nur als Schlüssel hat,
 * bekommt die Leserechte dahinter; ohne Schlüssel ändert sich nichts.
 */
class SetupViewPrivilegesTest extends TestCase
{
    public function testMissingOnlyWithKey(): void
    {
        static::assertSame([], SetupViewPrivileges::missing(['ld_ordo.viewer', 'ld_ordo_order:read']), 'ohne Schlüssel nichts');
        static::assertSame([], SetupViewPrivileges::missing(['ld_proba.setup_view']), 'fremder Schlüssel: Sache des anderen Plugins');

        $missing = SetupViewPrivileges::missing(['ld_ordo.setup_view', 'ld_ordo_station:read']);
        static::assertContains('ld_ordo_workspace:read', $missing);
        static::assertContains('acl_role:read', $missing);
        static::assertSame(false, \in_array('ld_ordo_station:read', $missing, true), 'Vorhandenes nicht doppelt');

        static::assertSame([], SetupViewPrivileges::missing(['ld_ordo.setup_view', ...SetupViewPrivileges::privileges()]), 'vollständig');
        static::assertContains('ld_ordo_workspace_role:read', SetupViewPrivileges::missing(['ld_ordo.setup']), 'Einrichten auch');
    }

    public function testOnlyReads(): void
    {
        static::assertSame(OrdoAcl::PRIVILEGES[OrdoAcl::SETUP_VIEW], SetupViewPrivileges::privileges());
        foreach (SetupViewPrivileges::privileges() as $privilege) {
            static::assertTrue(str_ends_with($privilege, ':read'), $privilege . ' ist nur lesend');
        }
    }

    public function testSubscriberListensOnRoleWrites(): void
    {
        static::assertArrayHasKey('acl_role.written', SetupViewPrivilegeSubscriber::getSubscribedEvents());
    }

    public function testAdminListMatches(): void
    {
        $js = (string) file_get_contents(__DIR__ . '/../../src/Resources/app/administration/src/module/ld-ordo/acl/index.js');
        static::assertSame(1, preg_match('/setup_view:\s*\{\s*privileges:\s*\[(.*?)\]/s', $js, $m), 'setup_view in acl/index.js');
        preg_match_all("/'([^']+)'/", $m[1], $keys);
        static::assertSame(SetupViewPrivileges::privileges(), $keys[1], 'Administration und Server vergeben dieselben Leserechte');
    }
}
