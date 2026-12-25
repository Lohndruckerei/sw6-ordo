<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Core\Ordo\Deviation\DeviationRules;
use Lohndruckerei\Ordo\Core\Ordo\Service6\ChargeRules;
use Lohndruckerei\Ordo\Service\TaskRules;
use PHPUnit\Framework\TestCase;

/** „Abweichung von der Bestellung“ (Vertrag 1.53, admin-api.md 5.35): Abgleich, Neuöffnen, Text, Entscheidung, Druckliste. */
class DeviationRulesTest extends TestCase
{
    /** wie Opus-Beispiel deviation-steps-dropped.json (0711418) */
    private const DROPPED = [
        'items' => [
            ['key' => 'option:laminat', 'label' => ['de-DE' => 'Laminat', 'en-GB' => 'Laminate'], 'ordered' => ['de-DE' => '3J Laminat matt', 'en-GB' => '3y laminate matt'],
                'changed' => ['de-DE' => 'entfällt', 'en-GB' => 'omitted'], 'by' => ['type' => 'user', 'name' => 'Sepp Beispiel', 'userId' => 'x', 'extra' => 1], 'at' => '2026-12-28T08:12:00+01:00'],
            ['key' => 'step:01960000000070008000000000007004', 'label' => ['de-DE' => 'Schneiden', 'en-GB' => 'Cutting'], 'ordered' => ['de-DE' => 'bestellt', 'en-GB' => 'ordered'],
                'changed' => ['de-DE' => 'entfällt', 'en-GB' => 'omitted'], 'by' => null, 'at' => '2026-12-28T08:12:00+01:00'],
            ['key' => '', 'label' => ['de-DE' => 'ohne Key']],
            'kaputt',
        ],
        'clearedKeys' => [],
        'revision' => 4,
    ];

    public function testPayloadReadsFullStateTolerantly(): void
    {
        $payload = DeviationRules::payload(self::DROPPED);
        self::assertSame(['option:laminat', 'step:01960000000070008000000000007004'], array_keys($payload['items']));
        self::assertSame(4, $payload['revision']);
        self::assertSame(['type' => 'user', 'name' => 'Sepp Beispiel', 'userId' => 'x'], $payload['items']['option:laminat']['by']);
        self::assertSame(['de-DE' => 'entfällt', 'en-GB' => 'omitted'], $payload['items']['option:laminat']['changed']);

        $cleared = DeviationRules::payload(['items' => [], 'clearedKeys' => ['option:laminat', 'option:laminat', 7, null], 'revision' => '5']);
        self::assertSame(['option:laminat', '7'], $cleared['clearedKeys']);
        self::assertSame(5, $cleared['revision']);
        self::assertSame(null, DeviationRules::payload(null)['revision']);
        self::assertSame([], DeviationRules::payload('kaputt')['items']);
    }

    public function testRevisionOrder(): void
    {
        self::assertSame(true, DeviationRules::isStale(4, 4), 'gleiche revision (doppelt)');
        self::assertSame(true, DeviationRules::isStale(3, 4), 'kleinere revision (vertauscht)');
        self::assertSame(false, DeviationRules::isStale(5, 4));
        self::assertSame(false, DeviationRules::isStale(1, null), 'erste Meldung des Jobs');
        self::assertSame(false, DeviationRules::isStale(null, 4), 'ohne revision tolerant');
    }

    public function testReconcileFullStateAndClearedKeys(): void
    {
        $items = DeviationRules::payload(self::DROPPED)['items'];
        $laminat = $items['option:laminat'];
        $stored = [
            // gleich geblieben
            'option:laminat' => ['changed' => $laminat['changed'], 'label' => $laminat['label'], 'ordered' => $laminat['ordered'], 'state' => 'decided'],
            // fehlt im vollen Stand → hinfällig
            'option:material' => ['changed' => ['de-DE' => 'Folie weiß'], 'state' => 'open'],
            // schon hinfällig: bleibt, wie es ist
            'option:weiss' => ['changed' => ['de-DE' => 'ja'], 'state' => 'withdrawn'],
        ];
        $plan = DeviationRules::reconcile($stored, $items, []);
        self::assertSame(['step:01960000000070008000000000007004'], $plan['create']);
        self::assertSame([], $plan['changed']);
        self::assertSame(['option:material'], $plan['withdraw']);

        // geänderter Ist-Wert, nur Beschriftung geändert, wieder gemeldet
        $stored['option:laminat']['changed'] = ['de-DE' => '3J Laminat glänzend', 'en-GB' => '3y laminate gloss'];
        $stored['step:01960000000070008000000000007004'] = ['changed' => ['en-GB' => 'omitted', 'de-DE' => 'entfällt'], 'label' => ['de-DE' => 'Schnitt', 'en-GB' => 'Cutting'],
            'ordered' => $items['step:01960000000070008000000000007004']['ordered'], 'state' => 'open'];
        $withWhite = $items + ['option:weiss' => ['key' => 'option:weiss', 'label' => [], 'ordered' => [], 'changed' => ['de-DE' => 'ja'], 'by' => null, 'at' => null]];
        $plan = DeviationRules::reconcile($stored, $withWhite, []);
        self::assertSame(['option:laminat'], $plan['changed']);
        self::assertSame(['step:01960000000070008000000000007004'], $plan['refresh']);
        self::assertSame(['option:weiss'], $plan['revive']);

        // clearedKeys (Beispiel deviation-cleared.json): items leer → alles Offene hinfällig, der Key im vollen Stand gewinnt
        $cleared = DeviationRules::payload(['items' => [], 'clearedKeys' => ['option:laminat'], 'revision' => 5]);
        $plan = DeviationRules::reconcile($stored, $cleared['items'], $cleared['clearedKeys']);
        self::assertSame(['option:laminat', 'option:material', 'step:01960000000070008000000000007004'], $plan['withdraw']);
        $plan = DeviationRules::reconcile($stored, $items, ['option:laminat']);
        self::assertSame(false, \in_array('option:laminat', $plan['withdraw'], true));
    }

    public function testReopenAfterDecision(): void
    {
        $new = 'Laminat: 3J Laminat matt → 3J Laminat glänzend';
        self::assertSame(['decision' => null, 'state' => 'open', 'customerText' => $new, 'keepSurcharge' => false],
            DeviationRules::reopen('silent', 'Laminat: 3J Laminat matt → entfällt', false, $new));
        self::assertSame('Ohne Laminat geliefert', DeviationRules::reopen('notice', 'Ohne Laminat geliefert', true, $new)['customerText'], 'von Hand geändert bleibt');
        self::assertSame(['decision' => 'surcharge', 'state' => 'decided', 'customerText' => 'Laminat glänzend', 'keepSurcharge' => true],
            DeviationRules::reopen('surcharge', 'Laminat glänzend', false, $new));
        self::assertSame('open', DeviationRules::reopen(null, 'x', false, $new)['state']);
    }

    public function testTextInOrderLanguage(): void
    {
        $item = DeviationRules::payload(self::DROPPED)['items']['option:laminat'];
        self::assertSame('Laminat: 3J Laminat matt → entfällt', DeviationRules::text($item['label'], $item['ordered'], $item['changed'], DeviationRules::locale('de-DE')));
        self::assertSame('Laminate: 3y laminate matt → omitted', DeviationRules::text($item['label'], $item['ordered'], $item['changed'], DeviationRules::locale('en-GB')));
        self::assertSame('de-DE', DeviationRules::locale('de-AT'));
        self::assertSame('en-GB', DeviationRules::locale('fr-FR'));
        self::assertSame('de-DE', DeviationRules::locale(null));
        // fehlt die Sprache, die andere gelieferte
        self::assertSame('Laminat: nicht bestellt → 3J Laminat matt', DeviationRules::text(['de-DE' => 'Laminat'], ['de-DE' => 'nicht bestellt'], ['de-DE' => '3J Laminat matt'], 'en-GB'));
        self::assertSame(500, mb_strlen(DeviationRules::text(['de-DE' => str_repeat('a', 255)], ['de-DE' => str_repeat('b', 255)], ['de-DE' => str_repeat('c', 255)], 'de-DE')));
    }

    public function testDecision(): void
    {
        self::assertSame(['decision' => 'notice', 'customerText' => null, 'reason' => null], DeviationRules::decision(['decision' => 'notice']));
        self::assertSame(['decision' => 'silent', 'customerText' => 'Glänzend statt matt', 'reason' => 'Kunde einverstanden'],
            DeviationRules::decision(['decision' => 'silent', 'customerText' => ' Glänzend statt matt ', 'reason' => 'Kunde einverstanden']));
        try {
            DeviationRules::decision(['decision' => 'surcharge']);
            self::assertSame(true, false, 'surcharge muss abgelehnt werden');
        } catch (\InvalidArgumentException $e) {
            self::assertSame(DeviationRules::ERR_SURCHARGE, $e->getCode());
            self::assertSame('Bitte über ‚Nachberechnen‘.', $e->getMessage());
        }
        foreach ([['decision' => 'x'], ['decision' => 'notice', 'customerText' => ''], ['decision' => 'notice', 'customerText' => str_repeat('a', 501)],
            ['decision' => 'notice', 'reason' => str_repeat('a', 1001)]] as $input) {
            try {
                DeviationRules::decision($input);
                self::assertSame(true, false, json_encode($input));
            } catch (\InvalidArgumentException $e) {
                self::assertSame(0, $e->getCode());
            }
        }
    }

    public function testDecideAndChargeBlocked(): void
    {
        self::assertSame(null, DeviationRules::decideBlocked('open', null, true), 'erste Entscheidung auch nach Rechnung');
        self::assertSame(null, DeviationRules::decideBlocked('decided', 'notice', false), 'änderbar ohne Rechnung');
        self::assertSame(true, DeviationRules::decideBlocked('decided', 'silent', true) !== null, 'nicht mehr nach Rechnung');
        self::assertSame(true, DeviationRules::decideBlocked('decided', 'surcharge', false) !== null, 'surcharge nur über Gutschrift');
        self::assertSame(true, DeviationRules::decideBlocked('withdrawn', null, false) !== null);
        self::assertSame(null, DeviationRules::chargeBlocked('open', 'notice'));
        self::assertSame(true, DeviationRules::chargeBlocked('decided', 'surcharge') !== null);
        self::assertSame(true, DeviationRules::chargeBlocked('withdrawn', null) !== null);
    }

    public function testPrintList(): void
    {
        $row = static fn (string $id, ?string $decision, string $state = 'open', int $sort = 1, ?string $charge = null, string $text = 'Laminat: matt → glänzend'): array => [
            'deviationId' => $id, 'lineItemId' => 'li' . $sort, 'positionNumber' => '270061 - ' . $sort, 'customerText' => $text, 'decision' => $decision,
            'chargeId' => $charge, 'state' => $state, 'sort' => $sort, 'reportedAt' => '2026-12-28 08:00:00.000',
        ];
        $rows = [
            $row('a', null, 'open', 2),
            $row('b', 'notice', 'decided', 1),
            $row('c', 'silent', 'decided', 1),
            $row('d', null, 'withdrawn', 1),
            $row('e', 'surcharge', 'decided', 3, 'c1'),
            $row('f', 'surcharge', 'decided', 4, 'c2'),
            $row('g', 'surcharge', 'decided', 5, 'c-fehlt'),
        ];
        $labels = ['c1' => 'Aufpreis Laminat:  matt → GLÄNZEND', 'c2' => 'Aufpreis Veredelung'];
        $list = DeviationRules::printable($rows, $labels);
        self::assertSame(['b', 'a', 'f', 'g'], array_column($list, 'deviationId'));
        self::assertSame(['deviationId', 'lineItemId', 'positionNumber', 'customerText', 'decision', 'chargeId'], array_keys($list[0]));
        self::assertSame(true, DeviationRules::chargeCovers('Aufpreis Laminat: matt → glänzend', 'laminat: matt → glänzend'));
        self::assertSame(false, DeviationRules::chargeCovers(null, 'x'));
        self::assertSame(false, DeviationRules::chargeCovers('x', ''));
    }

    public function testTaskMessages(): void
    {
        self::assertSame('Abweichung von der Bestellung: Laminat: 3J Laminat matt → entfällt – Hinweis, Nachberechnung oder stillschweigend?',
            DeviationRules::taskMessage('reported', 'Laminat: 3J Laminat matt → entfällt'));
        self::assertSame('Wert geändert – vorhandene Nachberechnung „Aufpreis Laminat“ prüfen: Laminat: matt → glänzend',
            DeviationRules::taskMessage('surcharge_changed', 'x', false, 'Aufpreis Laminat', 'Laminat: matt → glänzend'));
        self::assertSame(true, str_contains(DeviationRules::taskMessage('changed', 'Eigener Text', true, null, 'Laminat: matt → glänzend'), 'Neuer Wert: Laminat: matt → glänzend'));
        self::assertSame('service', TaskRules::area(TaskRules::DEVIATION));
        self::assertContains('deviation', ChargeRules::KINDS);
    }

    public function testWiring(): void
    {
        $root = \dirname(__DIR__, 2);
        $services = (string) file_get_contents($root . '/src/Resources/config/services.xml');
        self::assertSame(true, str_contains($services, '<service id="ordo.deviation_info" alias="Lohndruckerei\Ordo\Core\Ordo\Deviation\DeviationInfoService" public="true"/>'));
        self::assertSame(true, str_contains($services, 'entity="ld_ordo_deviation"'));
        $subscriber = (string) file_get_contents($root . '/src/Core/Ordo/Deviation/DeviationSubscriber.php');
        self::assertSame(true, str_contains($subscriber, "'opus.order.deviation_changed'"));
        self::assertSame(true, str_contains((string) file_get_contents($root . '/src/LdOrdo.php'), "'ld_ordo_deviation'"));
        self::assertSame(true, str_contains((string) file_get_contents($root . '/src/Service/OrdoAcl.php'), "'ld_ordo_deviation:read'"));
        self::assertSame(true, str_contains((string) file_get_contents($root . '/src/Resources/app/administration/src/module/ld-ordo/acl/index.js'), "'ld_ordo_deviation:read'"));
        self::assertSame(true, str_contains((string) file_get_contents($root . '/src/Subscriber/FlowEventCollectorSubscriber.php'), 'OrderDeviationDecidedEvent::class'));
        $migration = (string) file_get_contents($root . '/src/Migration/Migration1795004850Deviation.php');
        self::assertSame(true, str_contains($migration, 'UNIQUE KEY `uniq.ld_ordo_deviation.source` (`source_plugin`, `job_id`, `source_key`)'));
        foreach (['de-DE', 'en-GB'] as $locale) {
            $snippets = json_decode((string) file_get_contents($root . '/src/Resources/app/administration/src/snippet/' . $locale . '.json'), true);
            self::assertArrayHasKey('deviation', $snippets['ld-ordo']['tasks']['types'], $locale);
            self::assertArrayHasKey('order_deviation', $snippets['sw-flow']['triggers'], $locale);
        }
    }
}
