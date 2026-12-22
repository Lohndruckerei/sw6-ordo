<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Core\Ordo\Rights\RightsMatrixRules as R;
use PHPUnit\Framework\TestCase;

/**
 * E-1 Raster „Rolle × Station“ (Vertrag 1.47, admin-api.md 5.30): Zelle aus Zuweisung und gespeicherten Rechten der Rolle,
 * Widersprüche aus dem Volltest 2 (A-5, A-9, A-16).
 */
class RightsMatrixTest extends TestCase
{
    private const PROOF = ['view' => ['ld_ordo.viewer'], 'edit' => ['ld_ordo.payment_release'], 'levels' => []];
    private const OPUS = ['view' => ['ld_opus.viewer'], 'edit' => ['ld_opus.worker'], 'levels' => []];
    private const PROBA = ['view' => ['ld_proba.viewer'], 'edit' => ['ld_proba.editor'],
        'levels' => [['key' => 'handover', 'privileges' => ['ld_proba.release']]]];
    private const BASE = ['ld_ordo.viewer', 'order.viewer'];

    public function testEditWithAllRights(): void
    {
        $cell = R::cell(self::PROOF, 'edit', [], [...self::BASE, 'ld_ordo.payment_release'], false);
        self::assertSame('edit', $cell['effective']);
        self::assertSame([], $cell['notes']);
        self::assertSame(null, R::severity($cell['notes']));
    }

    public function testEditWithoutEditRightsIsViewOnly(): void
    {
        // A-16: Buchhaltung hat „Nachweise bestätigen“ zum Bearbeiten, die Rolle aber nicht das Recht
        $cell = R::cell(self::PROOF, 'edit', [], self::BASE, false);
        self::assertSame('view', $cell['effective']);
        self::assertSame([R::MISSING_EDIT], $cell['notes']);
        self::assertSame(['ld_ordo.payment_release'], $cell['missing']);
        self::assertSame(R::WARN, R::severity($cell['notes']));
    }

    public function testAssignedWithoutViewRights(): void
    {
        // A-5: Station zugewiesen, Plugin-Recht fehlt → zeigt Falsches
        $cell = R::cell(self::OPUS, 'view', [], self::BASE, false);
        self::assertSame('none', $cell['effective']);
        self::assertSame([R::MISSING_VIEW], $cell['notes']);
        self::assertSame(['ld_opus.viewer'], $cell['missing']);
    }

    public function testLevelsAreRequiredOnlyWhenAssigned(): void
    {
        $have = [...self::BASE, 'ld_proba.viewer', 'ld_proba.editor'];
        self::assertSame('edit', R::cell(self::PROBA, 'edit', [], $have, false)['effective']);
        $cell = R::cell(self::PROBA, 'edit', ['handover'], $have, false);
        self::assertSame(['ld_proba.release'], $cell['missing']);
    }

    public function testChefSeesEverythingButOpusOnlyView(): void
    {
        $chef = [...self::BASE, 'ld_ordo.chef', 'ld_opus.viewer', 'ld_ordo.payment_release'];
        $cell = R::cell(self::PROOF, null, [], $chef, true);
        self::assertSame(true, $cell['implicit']);
        self::assertSame('edit', $cell['effective']);
        $opus = R::cell(self::OPUS, 'edit', [], $chef, true);
        self::assertSame('view', $opus['effective']);
        self::assertSame([R::CHEF_VIEW_ONLY], $opus['notes']);
        self::assertSame(R::INFO, R::severity($opus['notes']));
    }

    public function testRightsWithoutStation(): void
    {
        // A-16: Zusatzrolle „Freigabe auf Nachweis“ ohne Arbeitsplatz mit dieser Station
        $cell = R::cell(self::PROOF, null, [], [...self::BASE, 'ld_ordo.payment_release'], false);
        self::assertSame(null, $cell['assigned']);
        self::assertSame([R::RIGHTS_WITHOUT_STATION], $cell['notes']);
        // allgemeine Schlüssel allein melden nichts
        $generic = ['view' => ['ld_ordo.viewer'], 'edit' => ['ld_ordo.editor'], 'levels' => []];
        self::assertSame([], R::cell($generic, null, [], [...self::BASE, 'ld_ordo.editor'], false)['notes']);
    }

    public function testExpiredAndSetupViewNotRequired(): void
    {
        self::assertSame([R::EXPIRED], R::cell(self::OPUS, null, [], self::BASE, false, true)['notes']);
        foreach (R::required(self::PROBA, 'edit', ['handover'], false) as $key) {
            self::assertSame(false, str_ends_with($key, '.setup_view'), $key);
        }
    }

    public function testStatisticsCellOnlyWithChef(): void
    {
        // 1.50.2 (Rollentest 22.12.): Raster wie stations/mine – Statistik ohne ld_ordo.chef keine Zelle
        self::assertSame(false, R::shown('ordo.statistics', 'view', self::BASE), 'nur ansehen, ohne Chef: weg');
        self::assertSame(false, R::shown('ordo.statistics', null, self::BASE));
        self::assertSame(true, R::shown('ordo.statistics', 'view', [...self::BASE, 'ld_ordo.chef']));
        self::assertSame(true, R::shown('ordo.statistics', 'edit', self::BASE), 'Bearbeiten zugewiesen, Chef fehlt: Widerspruch bleibt sichtbar');
        self::assertSame(true, R::shown('ordo.payment_proof', 'view', self::BASE), 'andere Stationen unverändert');
    }
}
