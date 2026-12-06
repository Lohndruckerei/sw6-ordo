<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Migration\Migration1795001800FullyShipped;
use Lohndruckerei\Ordo\Service\PositionState;
use Lohndruckerei\Ordo\Service\ShippingResetRules;
use Lohndruckerei\Ordo\Service\StageCatalog;
use PHPUnit\Framework\TestCase;

/**
 * F25 a (Vertrag 1.7): „Komplett versendet“ und „Auf Teilweise versendet zurücksetzen“. Datenbank, Statuswechsel, Stand und
 * Abschluss prüft der MySQL-Test (Wegwerf-Container).
 */
class ShippingResetTest extends TestCase
{
    public function testNames(): void
    {
        static::assertSame(['Komplett versendet', 'Fully shipped'], PositionState::STATES[PositionState::SHIPPED]);
        static::assertSame(['Komplett versendet', 'Fully shipped'], \array_slice(StageCatalog::STAGES['shipping_shipped'], 2, 2));
        static::assertSame(['Teilweise versendet', 'Partially shipped'], \array_slice(StageCatalog::STAGES[ShippingResetRules::STAGE_PARTIAL], 2, 2));
        $root = \dirname(__DIR__, 2);
        foreach (['de-DE' => 'Komplett versendet', 'en-GB' => 'Fully shipped'] as $locale => $name) {
            $admin = json_decode((string) file_get_contents($root . "/src/Resources/app/administration/src/snippet/$locale.json"), true);
            $front = json_decode((string) file_get_contents($root . "/src/Resources/snippet/storefront.$locale.json"), true);
            static::assertSame($name, $admin['ld-ordo']['states']['shipped'] ?? null, $locale . ' Status');
            static::assertSame($name, $admin['ld-ordo']['actions']['ship'] ?? null, $locale . ' Aktion');
            static::assertTrue(\is_string($admin['ld-ordo']['events'][ShippingResetRules::TYPE] ?? null), $locale . ' Protokolltyp');
            static::assertTrue(str_contains((string) file_get_contents($root . "/src/Resources/snippet/storefront.$locale.json"), '"shipped": "' . $name . '"'), $locale . ' Kundenstufe');
            static::assertTrue(\is_array($front), $locale);
        }
    }

    public function testAllowed(): void
    {
        static::assertTrue(ShippingResetRules::allowed(PositionState::SHIPPED, null));
        static::assertTrue(ShippingResetRules::allowed(PositionState::SHIPPED, 'done'));
        static::assertTrue(ShippingResetRules::allowed(PositionState::SUPPLIER_ORDERED, 'shipping_shipped'), 'Lieferant: Stand komplett, Status noch bestellt');
        static::assertSame(false, ShippingResetRules::allowed(PositionState::DELIVERED, 'done'));
        static::assertSame(false, ShippingResetRules::allowed(PositionState::READY_TO_SHIP, 'shipping_partially_shipped'));
        static::assertSame(false, ShippingResetRules::allowed(PositionState::CANCELLED, null));
        static::assertSame(false, ShippingResetRules::allowed(null, null));
    }

    public function testTarget(): void
    {
        static::assertSame(PositionState::SUPPLIER_ORDERED, ShippingResetRules::targetState('supplier', false));
        static::assertSame(PositionState::SUPPLIER_ORDERED, ShippingResetRules::targetState(null, true));
        static::assertSame(PositionState::SUPPLIER_ORDERED, ShippingResetRules::targetState('internal', true), 'Lieferantenbestellung zählt');
        static::assertSame(PositionState::READY_TO_SHIP, ShippingResetRules::targetState('internal', false));
        static::assertSame(PositionState::READY_TO_SHIP, ShippingResetRules::targetState(null, false));

        static::assertSame('move_supplier_ordered', ShippingResetRules::action(PositionState::SHIPPED, PositionState::SUPPLIER_ORDERED));
        static::assertSame('move_ready_to_ship', ShippingResetRules::action(PositionState::SHIPPED, PositionState::READY_TO_SHIP));
        static::assertSame(null, ShippingResetRules::action(PositionState::SUPPLIER_ORDERED, PositionState::SUPPLIER_ORDERED), 'Status bleibt');

        // die Übergänge gibt es in der Status-Maschine
        $allowed = array_map(static fn (array $t): string => $t[0] . ':' . $t[1], PositionState::transitions());
        foreach (ShippingResetRules::TARGET_STATES as $state) {
            static::assertContains('move_' . $state . ':' . PositionState::SHIPPED, $allowed, $state);
        }
        // und die nächste Meldung schaltet von dort wieder um (intern ship, Lieferant ship)
        static::assertContains('ship:' . PositionState::READY_TO_SHIP, $allowed);
        static::assertContains('ship:' . PositionState::SUPPLIER_ORDERED, $allowed);
    }

    public function testReasonAndTexts(): void
    {
        static::assertSame('2 Kartons fehlen', ShippingResetRules::assertReason('  2 Kartons fehlen '));
        foreach ([null, '', '   '] as $missing) {
            try {
                ShippingResetRules::assertReason($missing);
                static::assertTrue(false, 'Grund Pflicht');
            } catch (\InvalidArgumentException $e) {
                static::assertTrue(str_contains($e->getMessage(), 'Grund'));
            }
        }
        static::assertSame(500, mb_strlen(ShippingResetRules::assertReason(str_repeat('ä', 600))));
        static::assertSame('Auf Teilweise versendet zurückgesetzt: 2 Kartons fehlen', ShippingResetRules::reason('2 Kartons fehlen'));
        static::assertSame('Abschluss zurückgenommen: Position „Banner 2x1 m“ auf Teilweise versendet zurückgesetzt (2 Kartons fehlen)',
            ShippingResetRules::reopenReason('Banner 2x1 m', '2 Kartons fehlen'));
        static::assertSame('Abschluss zurückgenommen: Position auf Teilweise versendet zurückgesetzt (x)', ShippingResetRules::reopenReason(null, 'x'));
        static::assertSame('Auf Teilweise versendet zurückgesetzt (Status „Komplett versendet“ → „Versandbereit“, Stand „Teilweise versendet“, Abschluss des Auftrags zurückgenommen, 2 Positionen wieder „Komplett versendet“): 2 Kartons fehlen',
            ShippingResetRules::message('2 Kartons fehlen', PositionState::SHIPPED, PositionState::READY_TO_SHIP, 2));
        static::assertSame('Auf Teilweise versendet zurückgesetzt (Status bleibt „Beim Lieferanten bestellt“, Stand „Teilweise versendet“): x',
            ShippingResetRules::message('x', PositionState::SUPPLIER_ORDERED, PositionState::SUPPLIER_ORDERED, 0));
    }

    public function testRouteAndWiring(): void
    {
        $root = \dirname(__DIR__, 2);
        $controller = (string) file_get_contents($root . '/src/Controller/Api/ShippingResetController.php');
        static::assertTrue(str_contains($controller, "path: '/api/_action/ld-ordo/position/{positionId}/reset-partially-shipped'"), 'Route');
        static::assertTrue(str_contains($controller, "defaults: ['_acl' => [OrdoAcl::EDITOR]]"), 'Recht ld_ordo.editor');
        $services = (string) file_get_contents($root . '/src/Resources/config/services.xml');
        static::assertTrue(str_contains($services, '<service id="Lohndruckerei\\Ordo\\Service\\ShippingResetService">'), 'Dienst');
        static::assertTrue(str_contains($services, '<service id="Lohndruckerei\\Ordo\\Controller\\Api\\ShippingResetController" public="true">'), 'Controller');
        $contract = (string) file_get_contents($root . '/docs/contract/admin-api.md');
        static::assertTrue(str_contains($contract, '`POST /position/{positionId}/reset-partially-shipped` | `ld_ordo.editor`'), 'Vertrag');
    }

    public function testMigration(): void
    {
        if (!class_exists(\Shopware\Core\Framework\Migration\MigrationStep::class)) {
            static::markTestSkipped('braucht Shopware (MigrationStep)');
        }
        static::assertSame(['Versendet' => 'Komplett versendet', 'Shipped' => 'Fully shipped'], Migration1795001800FullyShipped::RENAME);
        static::assertSame(PositionState::MACHINE, Migration1795001800FullyShipped::MACHINE);
        static::assertSame(PositionState::SHIPPED, Migration1795001800FullyShipped::STATE);
        static::assertSame(array_values(Migration1795001800FullyShipped::RENAME), PositionState::STATES[PositionState::SHIPPED]);
        static::assertSame(1795001800, (new Migration1795001800FullyShipped())->getCreationTimestamp());
    }
}
