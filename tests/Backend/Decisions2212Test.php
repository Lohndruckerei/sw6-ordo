<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Core\Ordo\Station\OrdoStationTypesSubscriber;
use Lohndruckerei\Ordo\Core\Ordo\Station\StationService;
use Lohndruckerei\Ordo\Core\Ordo\Station\StationTypesCollectEvent;
use Lohndruckerei\Ordo\Migration\Migration1795001400PaymentReminder;
use Lohndruckerei\Ordo\Migration\Migration1795002110ComplaintMail;
use Lohndruckerei\Ordo\Migration\Migration1795003500Return;
use Lohndruckerei\Ordo\Migration\Migration1795004700MailGreeting as G;
use Lohndruckerei\Ordo\Migration\Migration1795004710ShopwareOrderMailGreeting as S;
use PHPUnit\Framework\TestCase;

/** Entscheidungen des Benutzers 22.12. (Vertrag 1.43.5): F12 Leiste ehrlich, F16 Station Reklamationen, F17 Anrede. */
class Decisions2212Test extends TestCase
{
    /** F16: Typ, Rechte (Ansehen ld_ordo.viewer, Bearbeiten ld_ordo.complaint) und Vorschlag; den Zähler liefert Ordo Kern. */
    public function testComplaintStation(): void
    {
        static::assertSame(['Reklamationen', 'Complaints', 'regular-exclamation-triangle', 'flow', ['ld_ordo.complaint']],
            OrdoStationTypesSubscriber::TYPES['ordo.complaints']);
        static::assertTrue(!isset(OrdoStationTypesSubscriber::VIEW['ordo.complaints']), 'Ansehen mit der Vorgabe ld_ordo.viewer');

        if (!class_exists(\Symfony\Contracts\EventDispatcher\Event::class)) {
            static::markTestSkipped('ohne Symfony');
        }
        $event = new StationTypesCollectEvent();
        (new OrdoStationTypesSubscriber([]))->collect($event);
        $type = $event->getTypes()['ordo.complaints'] ?? null;
        static::assertSame(['view' => ['ld_ordo.viewer'], 'edit' => ['ld_ordo.complaint']], [
            'view' => $type['privileges']['view'] ?? null, 'edit' => $type['privileges']['edit'] ?? null,
        ]);
        static::assertSame('Reklamationen', $type['label']['de-DE'] ?? null);
        $offers = array_column($event->getOffers(), 'typeKey', 'key');
        static::assertSame('ordo.complaints', $offers['ordo.complaints'] ?? null);
    }

    /** F12: „Bearbeiten“ nur, wenn mindestens eine Station wirklich bearbeitet werden darf. */
    public function testWorkspaceEditableOnlyWithEditRight(): void
    {
        $christa = static fn (string $p): bool => \in_array($p, ['ld_ordo.chef', 'ld_ordo.viewer', 'ld_opus.viewer', 'ld_ordo.editor'], true);
        // Produktion: nur Opus-Maschinen (Bearbeiten ld_opus.worker) → ansehen
        static::assertSame(false, StationService::anyEditable([['ld_opus.worker'], ['ld_opus.worker']], $christa));
        // Chef: Leitstand und Statistik → bearbeiten
        static::assertSame(true, StationService::anyEditable([['ld_ordo.chef', 'ld_ordo.editor'], ['ld_ordo.chef']], $christa));
        // gemischt: eine bearbeitbare Station genügt
        static::assertSame(true, StationService::anyEditable([['ld_opus.worker'], ['ld_ordo.editor']], $christa));
        // Station ohne Bearbeiten-Rechte (Archiv) zählt nicht
        static::assertSame(false, StationService::anyEditable([[]], $christa));
        // ohne Stationen nichts herabstufen
        static::assertSame(true, StationService::anyEditable([], $christa));
    }

    /** F17: „Guten Tag <Vorname Nachname>,“, ohne Namen „Guten Tag,“; Migration nur für die alte Anrede, zweimal ausführbar. */
    public function testMailGreeting(): void
    {
        $old = "<p>" . G::OLD_DE . "</p>\n<p>vielen Dank</p>";
        $new = G::greeting($old);
        static::assertSame('<p>' . G::GREETING_DE . "</p>\n<p>vielen Dank</p>", $new);
        static::assertSame($new, G::greeting($new));
        static::assertSame(G::GREETING_EN . "\n\nthanks", G::greeting(G::OLD_EN . "\n\nthanks"));
        static::assertSame('Hallo Max,', G::greeting('Hallo Max,'), 'von Hand geänderte Anrede bleibt');

        // Neuinstallation: die Ursprungsmigrationen schreiben schon die neue Anrede
        $texts = [Migration1795001400PaymentReminder::reminderTexts(), Migration1795001400PaymentReminder::infoTexts(), Migration1795003500Return::texts()];
        foreach (Migration1795002110ComplaintMail::texts() as $type => $langs) {
            if ($type !== Migration1795002110ComplaintMail::TYPE_STAFF) {
                $texts[] = $langs;
            }
        }
        $count = 0;
        array_walk_recursive($texts, static function (mixed $value, string|int $key) use (&$count): void {
            if (!\is_string($value) || !\in_array($key, ['html', 'plain'], true)) {
                return;
            }
            static::assertTrue(!str_contains($value, G::OLD_DE) && !str_contains($value, G::OLD_EN), 'alte Anrede in einer Ursprungsvorlage');
            static::assertTrue(str_contains($value, G::GREETING_DE) || str_contains($value, G::GREETING_EN), 'neue Anrede fehlt');
            ++$count;
        });
        static::assertTrue($count >= 28, "alle Vorlagen geprüft ($count)");

        if (!class_exists(\Twig\Environment::class)) {
            static::markTestSkipped('ohne Twig');
        }
        $env = new \Twig\Environment(new \Twig\Loader\ArrayLoader(), ['strict_variables' => false, 'autoescape' => false]);
        $render = static fn (string $tpl, array $customer): string => $env->createTemplate($tpl)->render(['order' => ['orderCustomer' => $customer]]);
        static::assertSame('Guten Tag Max Mustermann,', $render(G::GREETING_DE, ['firstName' => 'Max', 'lastName' => 'Mustermann']));
        static::assertSame('Guten Tag Mustermann,', $render(G::GREETING_DE, ['firstName' => '', 'lastName' => 'Mustermann']));
        static::assertSame('Guten Tag,', $render(G::GREETING_DE, ['firstName' => '', 'lastName' => '']));
        static::assertSame('Guten Tag,', $render(G::GREETING_DE, []));
        static::assertSame('Dear Max Mustermann,', $render(G::GREETING_EN, ['firstName' => 'Max', 'lastName' => 'Mustermann']));
        static::assertSame('Dear customer,', $render(G::GREETING_EN, []));
    }

    /** F17 Ergänzung: Shopwares Bestellbestätigung und Bestellstatus-Mails, nur die Anrede des Auslieferungsstands, zweimal ausführbar. */
    public function testShopwareOrderMailGreeting(): void
    {
        $html = "<p>\n        " . S::SHOPWARE_DE . "<br/>\n        <br/>\n        der Bestellstatus</p>";
        $new = S::greeting($html);
        static::assertSame("<p>\n        " . G::GREETING_DE . "<br/>\n        <br/>\n        der Bestellstatus</p>", $new);
        static::assertSame($new, S::greeting($new));
        $plain = "{% set currencyIsoCode = order.currency.isoCode %}\n" . S::SHOPWARE_EN . "\n\nWe have received your order";
        static::assertSame("{% set currencyIsoCode = order.currency.isoCode %}\n" . G::GREETING_EN . "\n\nWe have received your order", S::greeting($plain));
        $custom = 'Hallo {{ order.orderCustomer.firstName }},';
        static::assertSame($custom, S::greeting($custom), 'von Hand angepasste Anrede bleibt');
        static::assertTrue(str_contains(S::SHOPWARE_DE, "salutationKey != 'not_specified'") && str_contains(S::SHOPWARE_EN, 'letterName ~'));
    }
}
