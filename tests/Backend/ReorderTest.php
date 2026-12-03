<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Service\ReorderRules;
use Lohndruckerei\Ordo\Service\StageEvents;
use PHPUnit\Framework\TestCase;

/**
 * Kennzeichen „Nachbestellung“ (Proba Q49, Proba main 7838d9f, Admin-API 0.10) mit nachgebauten Proba- und
 * Partnerportal-Ereignissen.
 */
class ReorderTest extends TestCase
{
    private const ORDER = '0190b1c2d3e4f5061728394a5b6c9001';
    private const LINE = '0190b1c2d3e4f5061728394a5b6c9002';
    private const LINE2 = '0190b1c2d3e4f5061728394a5b6c9003';
    private const SOURCE_ORDER = '0190b1c2d3e4f5061728394a5b6c7f01';
    private const SOURCE_LINE = '0190b1c2d3e4f5061728394a5b6c8001';
    private const ARTWORK = '0190b1c2d3e4f5061728394a5b6ca001';
    private const VERSION = '0190b1c2d3e4f5061728394a5b6ca002';

    /** wie Probas ReorderService `ArtworkReusedEvent` füllt (getArtwork()) */
    public static function reusedArtwork(array $overrides = []): array
    {
        return $overrides + [
            'id' => self::ARTWORK, 'status' => 'manual_review', 'orderId' => self::ORDER, 'lineItemId' => strtoupper(self::LINE), 'lineItemLabel' => 'Schild A4',
            'versionId' => self::VERSION, 'versionNumber' => 1, 'fileName' => 'schild-ohne-beschnitt.pdf', 'archiveFileId' => null,
            'reuse' => ['sourceOrderId' => self::SOURCE_ORDER, 'sourceOrderNumber' => '10057', 'sourceLineItemId' => self::SOURCE_LINE,
                'sourceArtworkId' => '0190b1c2d3e4f5061728394a5b6ca0aa', 'sourceVersionId' => '0190b1c2d3e4f5061728394a5b6ca0ab', 'sourceVersionNumber' => 1,
                'sameTarget' => false, 'changed' => ['materialId']],
            'portalEventId' => 'pp-77', 'actorType' => 'customer', 'actor' => '0190b1c2d3e4f5061728394a5b6cb001', 'occurredAt' => '2026-12-03T10:05:02+01:00',
        ];
    }

    public static function placedPayload(array $data = [], array $overrides = []): array
    {
        return $overrides + [
            'eventId' => 'pp-77', 'name' => 'ld_partnerportal.reorder.placed', 'orderId' => self::ORDER, 'lineItemIds' => [self::LINE, self::LINE2],
            'actorType' => 'customer', 'actor' => 'Erika Muster', 'occurredAt' => '2026-12-03T10:05:00+01:00',
            'data' => $data + ['sourceOrderId' => self::SOURCE_ORDER, 'mapping' => [self::LINE => self::SOURCE_LINE], 'artwork' => [self::LINE => 'reuse', self::LINE2 => 'new']],
        ];
    }

    public function testReusedFromProba(): void
    {
        $event = new class(self::reusedArtwork()) {
            public function __construct(private readonly array $artwork)
            {
            }

            public function getArtwork(): array
            {
                return $this->artwork;
            }
        };
        $read = ReorderRules::fromReused(StageEvents::data($event));
        static::assertSame(self::LINE, $read['lineItemId']);
        static::assertSame([
            'sourceOrderId' => self::SOURCE_ORDER, 'sourceOrderNumber' => '10057', 'sourceLineItemId' => self::SOURCE_LINE,
            'artworkReused' => true, 'sameTarget' => false, 'changed' => ['materialId'], 'fileName' => 'schild-ohne-beschnitt.pdf',
            'artworkId' => self::ARTWORK, 'versionId' => self::VERSION, 'versionNumber' => 1, 'portalEventId' => 'pp-77',
            'source' => 'proba.artwork.reused', 'markedAt' => '2026-12-03T10:05:02+01:00',
        ], $read['reorder']);
        static::assertSame('Nachbestellung aus Bestellung 10057 – Druckdaten übernommen (schild-ohne-beschnitt.pdf), geändert: materialId', ReorderRules::message($read['reorder']));
        static::assertSame(null, ReorderRules::fromReused(['lineItemId' => self::LINE]), 'ohne reuse nichts');
        static::assertSame(null, ReorderRules::fromReused(self::reusedArtwork(['lineItemId' => 'kaputt'])));
        static::assertSame('2026-12-03T09:05:02+00:00', ReorderRules::fromReused(self::reusedArtwork(['occurredAt' => new \DateTimeImmutable('2026-12-03T09:05:02+00:00')]))['reorder']['markedAt'], 'Proba gibt die Zeit als Objekt');
    }

    public function testPlacedWithoutReuse(): void
    {
        $read = ReorderRules::fromPlaced(self::placedPayload());
        static::assertSame(false, $read['wholeOrder']);
        static::assertSame([self::LINE, self::LINE2], array_keys($read['positions']));
        static::assertSame(self::SOURCE_LINE, $read['positions'][self::LINE]['sourceLineItemId'], 'Quelle aus mapping');
        static::assertSame(null, $read['positions'][self::LINE2]['sourceLineItemId']);
        static::assertSame(self::SOURCE_ORDER, $read['positions'][self::LINE2]['sourceOrderId'], 'Quelle aus sourceOrderId');
        static::assertSame(false, $read['positions'][self::LINE]['artworkReused']);
        static::assertSame('ld_partnerportal.reorder.placed', $read['positions'][self::LINE]['source']);
        static::assertSame('Nachbestellung – ohne übernommene Druckdaten', ReorderRules::message($read['positions'][self::LINE2]));

        $whole = ReorderRules::fromPlaced(self::placedPayload(['mapping' => []], ['lineItemIds' => []]));
        static::assertSame(true, $whole['wholeOrder'], 'ohne Positionen: ganze Bestellung');
        static::assertSame(self::ORDER, $whole['orderId']);
        static::assertSame(null, ReorderRules::fromPlaced(['data' => []]));
    }

    public function testMerge(): void
    {
        $reused = ReorderRules::fromReused(self::reusedArtwork())['reorder'];
        $placed = ReorderRules::fromPlaced(self::placedPayload())['positions'][self::LINE];

        static::assertSame($placed, ReorderRules::merge(null, $placed), 'neu: ohne Datenübernahme');
        static::assertSame(true, ReorderRules::merge($placed, $reused)['artworkReused'], 'Proba danach: übernommen');
        static::assertSame(null, ReorderRules::merge($reused, $placed), 'Partnerportal nach Proba: bleibt übernommen');
        static::assertSame(null, ReorderRules::merge($reused, $reused), 'gleiche artworkId + versionId: nichts');
        static::assertSame(null, ReorderRules::merge($placed, $placed), 'gleiche Nachbestellung zweimal: nichts');
        $newVersion = ['versionId' => '0190b1c2d3e4f5061728394a5b6ca003', 'versionNumber' => 2] + $reused;
        static::assertSame(2, ReorderRules::merge($reused, $newVersion)['versionNumber'], 'neue Version ersetzt');
        $withoutNumber = ['sourceOrderNumber' => null] + $reused;
        static::assertSame('10057', ReorderRules::merge(['sourceOrderNumber' => '10057'] + $placed, $withoutNumber)['sourceOrderNumber'], 'fehlende Angaben aus dem bisherigen Kennzeichen');
    }

    public function testWiring(): void
    {
        $root = \dirname(__DIR__, 2);
        $subscriber = (string) file_get_contents($root . '/src/Subscriber/ReorderSubscriber.php');
        static::assertTrue(str_contains($subscriber, "ReorderRules::EVENT_REUSED => 'onReused'") && str_contains($subscriber, "ReorderRules::EVENT_PLACED => 'onPlaced'"));
        static::assertSame(0, preg_match('/^use Lohndruckerei\\\\(Proba|Partnerportal)\\\\/m', $subscriber), 'keine Klassen anderer Plugins');
        static::assertSame('proba.artwork.reused', ReorderRules::EVENT_REUSED);
        static::assertSame(StageEvents::PARTNERPORTAL[0], ReorderRules::EVENT_PLACED, 'derselbe Name wie im Statuskatalog');

        $services = (string) file_get_contents($root . '/src/Resources/config/services.xml');
        static::assertTrue(str_contains($services, 'Lohndruckerei\\Ordo\\Subscriber\\ReorderSubscriber') && str_contains($services, 'Lohndruckerei\\Ordo\\Service\\ReorderService'));
        static::assertTrue(str_contains((string) file_get_contents($root . '/src/Core/Ordo/Position/OrdoPositionDefinition.php'), "new JsonField('reorder', 'reorder')"));
        static::assertTrue(str_contains((string) file_get_contents($root . '/src/Core/Ordo/Order/OrdoOrderDefinition.php'), "new BoolField('is_reorder', 'isReorder')"));
        $migration = (string) file_get_contents($root . '/src/Migration/Migration1795000900Reorder.php');
        static::assertTrue(str_contains($migration, 'return 1795000900;') && str_contains($migration, '`reorder` JSON NULL') && str_contains($migration, '`is_reorder` TINYINT(1)'));
        $stage = (string) file_get_contents($root . '/src/Service/StageService.php');
        static::assertSame(0, preg_match('/reorder/', $stage), 'Standwechsel fassen das Kennzeichen nicht an');
        foreach (['de-DE', 'en-GB'] as $locale) {
            $snippets = json_decode((string) file_get_contents($root . "/src/Resources/app/administration/src/snippet/$locale.json"), true);
            static::assertArrayHasKey('reorder_marked', $snippets['ld-ordo']['events'], $locale);
        }
    }
}
