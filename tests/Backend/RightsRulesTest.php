<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Core\Ordo\Rights\RightsRules;
use Lohndruckerei\Ordo\Core\Ordo\Station\OrdoStationTypesSubscriber;
use Lohndruckerei\Ordo\Core\Ordo\Station\StationTypesCollectEvent;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;

/**
 * Stationen Stufe 3 „Rechte“ (Vertrag 1.23, admin-api.md 5.14): Schlüssel aus Arbeitsplätzen, „nie automatisch“, nur der
 * eigene Teil wird ersetzt, Vertretung mit Enddatum, Listenrechte am Sammelereignis.
 */
class RightsRulesTest extends TestCase
{
    /**
     * F3 (Vertrag 1.46, 5.29): „Einrichtung ansehen“ steckt in jeder Zuweisung; die übrigen Prüfungen sehen ohne diese Schlüssel.
     * Ab 1.52 ebenso ohne die abgeleiteten Schlüssel (`ld_ordo.move`, `ld_opus.route`, `ld_opus.route_all`): eigene Prüfungen unten.
     */
    private static function strip(array $keys): array
    {
        return array_values(array_diff($keys, RightsRules::SETUP_VIEW_KEYS, RightsRules::DERIVED_KEYS));
    }

    public function testMoveForEveryEditRole(): void
    {
        // 5.34.9: jede verwaltete Rolle mit einem Arbeitsplatz zum Bearbeiten bekommt `ld_ordo.move`, Ansehen nie
        self::assertSame(true, \in_array('ld_ordo.move', RightsRules::keys([self::PROBA], 'edit'), true));
        self::assertSame(false, \in_array('ld_ordo.move', RightsRules::keys([self::PROBA], 'view'), true));
        self::assertSame([], RightsRules::keys([], 'edit'), 'ohne Station nichts, auch kein Verschieben');
        self::assertSame(false, RightsRules::isNeverAuto('ld_ordo.move'));
    }

    public function testOpusRouteFromWorker(): void
    {
        // 5.34.9 (Opus 0.31 Punkt A): wer automatisch ld_opus.worker bekommt, bekommt ld_opus.route; nie aus Ansehen
        self::assertSame(true, \in_array('ld_opus.route', RightsRules::keys([self::OPUS], 'edit'), true));
        self::assertSame(false, \in_array('ld_opus.route', RightsRules::keys([self::OPUS], 'view'), true));
        self::assertSame(false, \in_array('ld_opus.route', RightsRules::keys([self::PROBA], 'edit'), true), 'ohne Opus-Station kein route');
    }

    public function testChefGetsRouteAllOnlyWithOpus(): void
    {
        $chef = ['view' => ['ld_ordo.viewer'], 'edit' => ['ld_ordo.chef', 'ld_ordo.editor']];
        $role = ['c' => RightsRules::keys([$chef], 'edit'), 'l' => RightsRules::keys([self::OPUS], 'edit')];
        $withOpus = RightsRules::forRole($role, true);
        self::assertSame(true, \in_array('ld_opus.route_all', $withOpus['c'], true));
        self::assertSame(false, \in_array('ld_opus.route', $withOpus['l'], true), 'Chef: kein route (worker wird viewer)');
        self::assertSame(false, \in_array('ld_opus.route_all', $withOpus['l'], true), 'route_all nur an der Chef-Zuweisung');
        self::assertSame(false, \in_array('ld_opus.route_all', RightsRules::forRole($role)['c'], true), 'ohne Opus kein route_all');
        $noChef = RightsRules::forRole(['l' => RightsRules::keys([self::OPUS], 'edit')], true);
        self::assertSame(true, \in_array('ld_opus.route', $noChef['l'], true), 'Produktion behält route');
        self::assertSame(false, \in_array('ld_opus.route_all', $noChef['l'], true));
    }

    public function testMissingDerivedOnlyAdds(): void
    {
        $expand = static fn (string $key): array => $key === 'ld_ordo.move' ? ['ld_ordo_move:read', 'ld_ordo_move:create'] : [];
        // Rolle mit Bearbeiten, Rechte noch ohne Verschieben: Schlüssel plus Entity-Rechte, nichts Vorhandenes doppelt
        self::assertSame(['ld_opus.route', 'ld_ordo.move', 'ld_ordo_move:create'],
            RightsRules::missingDerived(['ld_opus.route', 'ld_opus.worker', 'ld_ordo.move'], ['ld_opus.worker', 'ld_ordo_move:read'], $expand));
        self::assertSame([], RightsRules::missingDerived(['ld_ordo.move'], ['ld_ordo.move'], $expand), 'schon da: nichts');
        self::assertSame([], RightsRules::missingDerived(['ld_ordo.viewer'], [], $expand), 'Ansehen: nichts');
    }

    private static function k(mixed ...$args): array
    {
        return self::strip(RightsRules::keys(...$args));
    }

    public function testSetupViewForEveryWorkspaceRole(): void
    {
        $keys = RightsRules::keys([self::PROBA], 'view');
        foreach (RightsRules::SETUP_VIEW_KEYS as $key) {
            self::assertTrue(\in_array($key, $keys, true), $key);
            self::assertSame(false, RightsRules::isNeverAuto($key), $key);
        }
        self::assertTrue(RightsRules::isNeverAuto('ld_ordo.setup'), 'Ändern nie automatisch');
    }

    public function testOfferedSetupViewKeys(): void
    {
        // F3-Nachtrag (1.46.1, 5.29.3): angebotene Schlüssel zählen dazu, nur `plugin.setup_view`
        $keys = RightsRules::keys([self::PROBA], 'view', [], ['ld_neu.setup_view', 'ld_neu.setup', 'kaputt', 'ld_neu.setup_view']);
        self::assertTrue(\in_array('ld_neu.setup_view', $keys, true));
        self::assertSame(false, \in_array('ld_neu.setup', $keys, true));
        self::assertSame([], RightsRules::keys([], 'view', [], ['ld_neu.setup_view']), 'ohne Station nichts');
        self::assertSame(\count(RightsRules::SETUP_VIEW_KEYS) + 1, \count(RightsRules::setupViewKeys(['ld_neu.setup_view', 'ld_proba.setup_view'])));
        // ohne Auflösung kein 422 für setup_view (nur der Schlüssel), für andere fremde Schlüssel weiter
        self::assertSame(['ld_x.viewer'], RightsRules::unresolvedKeys(['ld_vectura.setup_view', 'ld_x.viewer'], [], []));
    }

    private const PROBA = ['view' => ['ld_proba.viewer'], 'edit' => ['ld_proba.editor'],
        'levels' => [['key' => 'handover', 'privileges' => ['ld_proba.release']]]];
    private const OPUS = ['view' => ['ld_opus.viewer'], 'edit' => ['ld_opus.worker'], 'levels' => []];

    public function testEditIncludesViewAndBase(): void
    {
        self::assertSame(['ld_opus.viewer', 'ld_opus.worker', 'ld_ordo.viewer', 'order.viewer'], self::k([self::OPUS], 'edit'));
        self::assertSame(['ld_opus.viewer', 'ld_ordo.viewer', 'order.viewer'], self::k([self::OPUS], 'view'));
        self::assertSame([], RightsRules::keys([], 'edit'), 'Arbeitsplatz ohne Station bringt nichts, auch kein Grundrecht');
    }

    public function testViewNeverMakesChef(): void
    {
        // ab 1.33 (Befund Neuaufbau 15.12.): Statistik ansehen gab ld_ordo.chef, damit war jede Rolle Chef
        $statistics = ['view' => ['ld_ordo.chef'], 'edit' => ['ld_ordo.chef']];
        self::assertSame(['ld_ordo.viewer', 'order.viewer'], self::k([$statistics], 'view'));
        self::assertSame(['ld_ordo.chef', 'ld_ordo.viewer', 'order.viewer'], self::k([$statistics], 'edit'));
    }

    public function testChefSeesOpusOnly(): void
    {
        $chef = ['view' => ['ld_ordo.viewer'], 'edit' => ['ld_ordo.chef', 'ld_ordo.editor']];
        $roleChef = RightsRules::forRole(['c' => RightsRules::keys([$chef], 'edit'), 'l' => RightsRules::keys([self::OPUS], 'edit')]);
        self::assertSame(['ld_opus.viewer', 'ld_ordo.viewer', 'order.viewer'], self::strip($roleChef['l']), 'Chef: Opus nur ansehen (Checkliste Phase 12)');
        self::assertSame(['ld_ordo.chef', 'ld_ordo.editor', 'ld_ordo.viewer', 'order.viewer'], self::strip($roleChef['c']));
        $roleLogistics = RightsRules::forRole(['c' => RightsRules::keys([$chef], 'view'), 'l' => RightsRules::keys([self::OPUS], 'edit')]);
        self::assertSame(['ld_opus.viewer', 'ld_opus.worker', 'ld_ordo.viewer', 'order.viewer'], self::strip($roleLogistics['l']), 'Logistik behält ld_opus.worker');
    }

    public function testProbaTwoLevels(): void
    {
        self::assertSame(['ld_ordo.viewer', 'ld_proba.editor', 'ld_proba.viewer', 'order.viewer'], self::k([self::PROBA], 'edit'));
        self::assertSame(['ld_ordo.viewer', 'ld_proba.editor', 'ld_proba.release', 'ld_proba.viewer', 'order.viewer'], self::k([self::PROBA], 'edit', ['handover']));
        self::assertSame(['ld_ordo.viewer', 'ld_proba.viewer', 'order.viewer'], self::k([self::PROBA], 'view', ['handover']), 'Zusatzstufe nur mit Bearbeiten');
    }

    public function testNeverAutomatic(): void
    {
        foreach (['ld_mensura.purchase', 'ld_ordo.purchase', 'ld_proba.admin', 'ld_pecunia.admin', 'ld_ordo.setup', 'ld_pecunia.refund',
            'ld_ordo.payment_release', 'ld_pecunia.editor', 'ld_pecunia.dunning', 'ld_pecunia.payment', 'ld_pecunia.invoice_check', 'acl_role:update', 'user:create', 'acl_user_role:delete', 'integration:read', 'system_config:update',
            'plugin:update', 'Unsinn', ''] as $privilege) {
            self::assertTrue(RightsRules::isNeverAuto($privilege), $privilege);
        }
        foreach (['ld_ordo.viewer', 'ld_ordo.chef', 'ld_proba.release', 'order:read', 'user:read', 'acl_role:read', 'system_config:read', 'ld_pecunia.viewer', 'ld_pecunia.handover'] as $privilege) {
            self::assertSame(false, RightsRules::isNeverAuto($privilege), $privilege);
        }
        $type = ['view' => ['ld_x.viewer'], 'edit' => ['ld_x.worker', 'ld_x.admin', 'ld_x.purchase', 'ld_pecunia.refund'], 'levels' => []];
        self::assertSame(['ld_ordo.viewer', 'ld_x.viewer', 'ld_x.worker', 'order.viewer'], self::k([$type], 'edit'), 'auch wenn ein Typ sie meldet');
    }

    public function testResolveOnlyKnownKeysAndRequired(): void
    {
        $expansion = [
            'ld_opus.worker' => ['ld_opus_job:update', 'acl_role:create'],
            'ld_opus.viewer' => ['ld_opus_job:read'],
            'ld_fremd.admin' => ['product:delete'],
        ];
        $resolved = RightsRules::resolve(['ld_opus.viewer', 'ld_opus.worker', 'ld_ordo.viewer'], $expansion, ['language:read'],
            static fn (string $key): array => $key === 'ld_ordo.viewer' ? ['ld_ordo_order:read'] : []);
        self::assertSame(['language:read', 'ld_opus.viewer', 'ld_opus.worker', 'ld_opus_job:read', 'ld_opus_job:update', 'ld_ordo.viewer', 'ld_ordo_order:read'], $resolved);
        self::assertSame([], RightsRules::resolve([], $expansion, ['language:read']), 'ohne Schlüssel keine Pflichtrechte');
    }

    public function testOrderViewerFallback(): void
    {
        // ab 1.28: Akte öffnen braucht Shopwares order.viewer; ohne Auflösung aus der Administration hilft SHOPWARE_FALLBACK
        $resolved = RightsRules::resolve(['order.viewer'], [], [], static fn (string $key): array => RightsRules::SHOPWARE_FALLBACK[$key] ?? []);
        self::assertTrue(\in_array('order:read', $resolved, true));
        self::assertTrue(\in_array('order_delivery:read', $resolved, true));
        self::assertTrue(\in_array('order.viewer', $resolved, true));
        self::assertSame(false, \in_array('user_config:delete', $resolved, true));
    }

    public function testUnresolvedKeys(): void
    {
        // ab 1.31: roles/apply lehnt ab, wenn fremde Schlüssel ohne Auflösung kommen (sonst würden Leserechte entfernt)
        $known = ['ld_ordo.viewer' => ['ld_ordo_order:read']] + RightsRules::SHOPWARE_FALLBACK;
        self::assertSame(['ld_opus.worker', 'ld_proba.viewer'], RightsRules::unresolvedKeys(
            ['ld_proba.viewer', 'ld_ordo.viewer', 'order.viewer', 'ld_opus.worker', 'ld_proba.viewer', 'order:read'], [], $known));
        self::assertSame([], RightsRules::unresolvedKeys(['ld_proba.viewer', 'ld_ordo.viewer'], ['ld_proba.viewer' => []], $known),
            'leere Auflösung zählt als mitgeschickt');
    }

    public function testMergeKeepsManualPart(): void
    {
        $current = ['ld_mensura.purchase', 'ld_opus.viewer', 'ld_opus.worker', 'product:read'];
        $previous = ['ld_opus.viewer', 'ld_opus.worker'];
        $result = RightsRules::merge($current, $previous, ['ld_proba.editor', 'ld_proba.viewer']);
        self::assertSame(['ld_mensura.purchase', 'ld_proba.editor', 'ld_proba.viewer', 'product:read'], $result['privileges']);
        self::assertSame(['ld_proba.editor', 'ld_proba.viewer'], $result['added']);
        self::assertSame(['ld_opus.viewer', 'ld_opus.worker'], $result['removed']);

        $first = RightsRules::merge(['product:read'], [], ['ld_opus.viewer']);
        self::assertSame(['ld_opus.viewer', 'product:read'], $first['privileges'], 'erste Übernahme in eine abgegebene Rolle entfernt nichts');
        self::assertSame([], $first['removed']);
    }

    public function testSubstituteWithEndDate(): void
    {
        $now = new \DateTimeImmutable('2026-12-20 12:00:00', new \DateTimeZone('UTC'));
        $rows = [
            ['privileges' => ['ld_ordo.viewer', 'ld_proba.viewer'], 'validUntil' => null],
            ['privileges' => ['ld_opus.worker'], 'validUntil' => '2026-12-20 11:59:59.000'],
            ['privileges' => ['ld_vectura.ship'], 'validUntil' => '2026-12-21 00:00:00.000'],
        ];
        self::assertSame(['ld_ordo.viewer', 'ld_proba.viewer', 'ld_vectura.ship'], RightsRules::union($rows, $now));
    }

    public function testNeverAutoKeysForDisplay(): void
    {
        self::assertSame(['ld_mensura.purchase', 'ld_ordo.setup'], RightsRules::neverAutoKeys(['ld_ordo.setup', 'acl_role:update', 'ld_ordo.viewer', 'ld_mensura.purchase']));
    }

    public function testListPrivilegesFirstWinsAndEntryBeforeAll(): void
    {
        if (!class_exists(\Symfony\Contracts\EventDispatcher\Event::class)) {
            $this->markTestSkipped('ohne Symfony');
        }
        $event = new StationTypesCollectEvent();
        $event->addListPrivileges(['route' => 'ld.pecunia.workspace', 'entry' => 'zahlungen', 'view' => ['ld_pecunia.viewer'], 'edit' => ['ld_pecunia.payment']]);
        $event->addListPrivileges(['route' => 'ld.pecunia.workspace', 'entry' => null, 'view' => ['ld_pecunia.viewer'], 'edit' => []]);
        $event->addListPrivileges(['route' => 'ld.pecunia.workspace', 'entry' => 'zahlungen', 'view' => [], 'edit' => ['ld_pecunia.editor']]);
        self::assertSame(['ld_pecunia.payment'], $event->getListPrivileges('ld.pecunia.workspace', 'zahlungen')['edit']);
        self::assertSame([], $event->getListPrivileges('ld.pecunia.workspace', 'mahnwesen')['edit']);
        self::assertSame(null, $event->getListPrivileges('ld.fremd.workspace', 'x'));
    }

    public function testExtensionReadsOnlyForeignEntities(): void
    {
        // Mollie hängt mollie_subscription an order; Erweiterungen auf Shopware-Entities der Bestellansicht kommen über order.viewer
        self::assertSame(
            ['mollie_refund:read', 'mollie_subscription:read'],
            RightsRules::extensionReads(['mollie_subscription', 'order', 'mollie_refund', 'mollie_subscription', ''])
        );
        self::assertSame([], RightsRules::extensionReads([]));
    }

    public function testStatisticsVisibleOnlyForChef(): void
    {
        // 1.50.2 (Rollentest 22.12.): Statistik ohne ld_ordo.chef gar nicht sichtbar, statt „Diese Seite: nur mit Recht …“
        $context = static function (array $permissions): Context {
            $source = new AdminApiSource(null);
            $source->setIsAdmin(false);
            $source->setPermissions($permissions);

            return new Context($source);
        };
        $allowed = static fn (Context $c): \Closure => static fn (string $p): bool => $c->isAllowed($p);
        $service = $context(['ld_ordo.viewer', 'ld_ordo.service', 'order.viewer']);
        $chef = $context(['ld_ordo.viewer', 'ld_ordo.chef', 'order.viewer']);
        self::assertSame(false, RightsRules::visible('ordo.statistics', $allowed($service)), 'Kundenservice (test-hs) sieht die Statistik nicht');
        self::assertSame(true, RightsRules::visible('ordo.statistics', $allowed($chef)), 'Chef (test-ch) sieht sie');
        self::assertSame(true, RightsRules::visible('ordo.statistics', static fn (): bool => true), 'Shop-Admin sieht sie');
        self::assertSame(true, RightsRules::visible('ordo.inquiries', $allowed($service)), 'andere Typen unverändert');
        self::assertSame(true, RightsRules::visible('opus.step', $allowed($service)), 'fremde Typen unverändert');
    }

    public function testStatisticsViewStillNeverMakesChef(): void
    {
        // 1.33 bleibt: das Sichtbarkeitsrecht steht in keiner Ansehen-Liste, Ansehen des Chef-Arbeitsplatzes bringt nie ld_ordo.chef
        self::assertSame(['ld_ordo.viewer'], OrdoStationTypesSubscriber::VIEW['ordo.statistics']);
        $statistics = ['view' => OrdoStationTypesSubscriber::VIEW['ordo.statistics'], 'edit' => OrdoStationTypesSubscriber::TYPES['ordo.statistics'][4]];
        $chefWorkspace = [$statistics, ['view' => ['ld_ordo.viewer'], 'edit' => ['ld_ordo.chef']]];
        self::assertSame(false, \in_array('ld_ordo.chef', RightsRules::keys($chefWorkspace, 'view'), true));
        self::assertSame(true, \in_array('ld_ordo.chef', RightsRules::keys($chefWorkspace, 'edit'), true), 'Bearbeiten des Chef-Arbeitsplatzes macht weiter zum Chef');
        foreach (RightsRules::VISIBLE_ONLY_WITH as $privilege) {
            foreach (OrdoStationTypesSubscriber::VIEW as $type => $view) {
                self::assertSame(false, \in_array($privilege, $view, true), $type . ': Sichtbarkeitsrecht darf nicht über Ansehen kommen');
            }
        }
    }
}
