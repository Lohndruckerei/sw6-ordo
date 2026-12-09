<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Migration\Migration1795002400StateNames;
use Lohndruckerei\Ordo\Service\PositionState;
use PHPUnit\Framework\TestCase;

/**
 * Vertrag 1.13: Statusnamen nach dem Begriffsverzeichnis (Admin-Design 7.16). Vorgaben in PositionState, Admin-Snippets und
 * Migration sagen dasselbe.
 */
class StateNamesTest extends TestCase
{
    private const NAMES = [
        PositionState::RELEASED => ['Für Produktion frei', 'Released for production'],
        PositionState::ARTWORK_REJECTED => ['Neue Daten nötig', 'New files needed'],
        PositionState::AWAITING_APPROVAL => ['Warten auf Kundenfreigabe', 'Awaiting customer approval'],
    ];

    public function testDefaults(): void
    {
        $root = \dirname(__DIR__, 2);
        $snippets = [];
        foreach (['de-DE', 'en-GB'] as $i => $locale) {
            $json = json_decode((string) file_get_contents($root . '/src/Resources/app/administration/src/snippet/' . $locale . '.json'), true);
            $snippets[$i] = $json['ld-ordo']['states'] ?? [];
        }
        foreach (self::NAMES as $state => $names) {
            static::assertSame($names, PositionState::STATES[$state], $state);
            static::assertSame($names[0], $snippets[0][$state] ?? null, 'Admin de-DE ' . $state);
            static::assertSame($names[1], $snippets[1][$state] ?? null, 'Admin en-GB ' . $state);
        }
        $contract = (string) file_get_contents($root . '/docs/contract/admin-api.md');
        static::assertTrue(str_contains($contract, '**1.13**'), 'Vertrag 1.13');
    }

    public function testMigration(): void
    {
        if (!class_exists(\Shopware\Core\Framework\Migration\MigrationStep::class)) {
            static::markTestSkipped('braucht Shopware (MigrationStep)');
        }
        static::assertSame(PositionState::MACHINE, Migration1795002400StateNames::MACHINE);
        static::assertSame(array_keys(self::NAMES), array_keys(Migration1795002400StateNames::RENAME));
        foreach (Migration1795002400StateNames::RENAME as $state => $rename) {
            static::assertSame(self::NAMES[$state], array_values($rename), $state);
        }
        static::assertSame(1795002400, (new Migration1795002400StateNames())->getCreationTimestamp());
    }
}
