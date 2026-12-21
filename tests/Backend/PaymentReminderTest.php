<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Migration\Migration1795001400PaymentReminder;
use Lohndruckerei\Ordo\Service\PaymentReminderRules;
use Lohndruckerei\Ordo\Service\TaskRules;
use PHPUnit\Framework\TestCase;

/**
 * Zahlungserinnerungen bei Vorkasse (KONZEPT E32, admin-api.md 1.2, 5.4): Einstellungen, Fälligkeit der Stufen, Texte.
 * Datenbank, Ereignisse, Aufgabe und Mail-Vorlagen prüft der MySQL-Test (Wegwerf-Container).
 */
class PaymentReminderTest extends TestCase
{
    private const ORDER = '2026-12-01T09:00:00+00:00';

    public function testSettings(): void
    {
        static::assertSame(true, PaymentReminderRules::active(null), 'nie gespeichert = an');
        static::assertSame(true, PaymentReminderRules::active(true));
        static::assertSame(false, PaymentReminderRules::active(false));
        static::assertSame([3, 7], PaymentReminderRules::days(null, null), 'Vorgabe');
        static::assertSame([2, 5], PaymentReminderRules::days(2, '5'));
        static::assertSame([1, 2], PaymentReminderRules::days(0, 0), 'mindestens 1 Tag, Stufe 2 mindestens einen Tag später');
        static::assertSame([5, 6], PaymentReminderRules::days(5, 3));
        static::assertSame([10, 11], PaymentReminderRules::days(10, null));
        static::assertSame(null, PaymentReminderRules::from(null));
        static::assertSame(null, PaymentReminderRules::from(''));
        static::assertSame(null, PaymentReminderRules::from('kein Datum'));
        static::assertSame('2026-12-05T10:00:00+00:00', PaymentReminderRules::from('2026-12-05T10:00:00.000Z')?->format(\DATE_ATOM));
    }

    /**
     * @return iterable<string, array{0: int, 1: ?string, 2: string, 3: ?int}>
     */
    public static function due(): iterable
    {
        // Stufe an der Akte, letzte Erinnerung, jetzt => fällige Stufe (Bestellung 01.12. 09:00, Tage 3 und 7)
        yield 'zu früh' => [0, null, '2026-12-04T08:59:59+00:00', null];
        yield 'Stufe 1 nach 3 Tagen' => [0, null, '2026-12-04T09:00:00+00:00', 1];
        yield 'nachgeholt: erst Stufe 1' => [0, null, '2026-12-20T09:00:00+00:00', 1];
        yield 'Stufe 2 zu früh' => [1, '2026-12-04T09:00:00+00:00', '2026-12-08T08:00:00+00:00', null];
        yield 'Stufe 2 nach 7 Tagen' => [1, '2026-12-04T09:00:00+00:00', '2026-12-08T09:00:00+00:00', 2];
        yield 'Stufe 2 erst Abstand nach spätem Stufe 1' => [1, '2026-12-20T09:00:00+00:00', '2026-12-21T09:00:00+00:00', null];
        yield 'Stufe 2 nach Abstand' => [1, '2026-12-20T09:00:00+00:00', '2026-12-24T09:00:00+00:00', 2];
        yield 'nach Stufe 2 nichts' => [2, '2026-12-08T09:00:00+00:00', '2027-01-30T09:00:00+00:00', null];
    }

    /**
     * @dataProvider due
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('due')]
    public function testDueLevel(int $level, ?string $lastAt, string $now, ?int $expected): void
    {
        $result = PaymentReminderRules::dueLevel($level, new \DateTimeImmutable(self::ORDER), $lastAt !== null ? new \DateTimeImmutable($lastAt) : null,
            new \DateTimeImmutable($now), 3, 7);
        static::assertSame($expected, $result);
    }

    public function testNext(): void
    {
        $order = new \DateTimeImmutable(self::ORDER);
        $next = PaymentReminderRules::next(0, $order, null, 3, 7);
        static::assertSame([1, '2026-12-04T09:00:00+00:00'], [$next['level'] ?? null, $next['dueAt']->format(\DATE_ATOM)]);
        $next = PaymentReminderRules::next(1, $order, new \DateTimeImmutable('2026-12-04T09:30:00+00:00'), 3, 7);
        static::assertSame([2, '2026-12-08T09:30:00+00:00'], [$next['level'] ?? null, $next['dueAt']->format(\DATE_ATOM)], 'Abstand 4 Tage ab Stufe 1');
        static::assertSame(null, PaymentReminderRules::next(2, $order, null, 3, 7));
    }

    /** G-14: Betriebsferien 24.12.–01.01., nächster Arbeitstag 04.01. (wie Kalender 5.19). */
    public function testOnWorkday(): void
    {
        $calendar = static function (\DateTimeImmutable $day): string {
            $d = $day->setTimezone(new \DateTimeZone('Europe/Berlin'))->format('Y-m-d');

            return $d >= '2026-12-24' && $d <= '2027-01-03' ? '2027-01-04' : $d;
        };
        $due = new \DateTimeImmutable('2026-12-24T07:30:00+00:00');
        static::assertSame('2027-01-04T07:00:00+00:00', PaymentReminderRules::onWorkday($due, $calendar)->format(\DATE_ATOM), '08:00 Berliner Zeit');
        $work = new \DateTimeImmutable('2026-12-22T09:15:00+00:00');
        static::assertSame($work, PaymentReminderRules::onWorkday($work, $calendar), 'Arbeitstag bleibt');
        // Stufe 1 wäre am 24.12. fällig: am 28.12. noch nicht, am 04.01. ab 08:00
        $order = new \DateTimeImmutable('2026-12-21T09:00:00+00:00');
        static::assertSame(null, PaymentReminderRules::dueLevel(0, $order, null, new \DateTimeImmutable('2026-12-28T10:00:00+00:00'), 3, 7, $calendar));
        static::assertSame(1, PaymentReminderRules::dueLevel(0, $order, null, new \DateTimeImmutable('2027-01-04T07:05:00+00:00'), 3, 7, $calendar));
        static::assertSame(1, PaymentReminderRules::dueLevel(0, $order, null, new \DateTimeImmutable('2026-12-28T10:00:00+00:00'), 3, 7), 'ohne Kalender wie bisher');
    }

    public function testRemindable(): void
    {
        static::assertSame(true, PaymentReminderRules::remindable('open'));
        static::assertSame(true, PaymentReminderRules::remindable('failed'));
        static::assertSame(false, PaymentReminderRules::remindable('refunded'));
        static::assertSame(false, PaymentReminderRules::remindable(null));
    }

    public function testManualLevel(): void
    {
        static::assertSame(1, PaymentReminderRules::manualLevel(0));
        static::assertSame(2, PaymentReminderRules::manualLevel(1));
        static::assertSame(2, PaymentReminderRules::manualLevel(2), 'nach der letzten noch einmal die letzte');
        // zählt als Stufe; erneute letzte ohne neue Stufe und ohne zweite Aufgabe
        static::assertSame([false, false], [PaymentReminderRules::repeat(0, 1), PaymentReminderRules::raisesTask(0, 1)]);
        static::assertSame([false, true], [PaymentReminderRules::repeat(1, 2), PaymentReminderRules::raisesTask(1, 2)]);
        static::assertSame([true, false], [PaymentReminderRules::repeat(2, 2), PaymentReminderRules::raisesTask(2, 2)]);
        static::assertSame('Letzte Zahlungserinnerung (Stufe 2) erneut gesendet – mit Frage nach Stornierung (von Hand)', PaymentReminderRules::reminderMessage(2, true, null, true));
    }

    public function testMessages(): void
    {
        static::assertSame('Zahlungserinnerung 1 gesendet (Automatik)', PaymentReminderRules::reminderMessage(1, false, null));
        static::assertSame('Letzte Zahlungserinnerung (Stufe 2) gesendet – mit Frage nach Stornierung (von Hand): Kunde angerufen',
            PaymentReminderRules::reminderMessage(2, true, 'Kunde angerufen'));
        static::assertSame('Zahlungsinformation erneut gesendet', PaymentReminderRules::infoMessage(null));
        static::assertSame('Zahlungsinformation mit Zahlungsaufforderung gesendet (Automatik, nach Bestelleingang)', PaymentReminderRules::infoAutomaticMessage());
        static::assertSame('Zahlungsinformation erneut gesendet: Kunde fand Bankverbindung nicht', PaymentReminderRules::infoMessage('Kunde fand Bankverbindung nicht'));
        static::assertSame(0, PaymentReminderRules::daysSince(new \DateTimeImmutable(self::ORDER), new \DateTimeImmutable('2026-11-30')));
        static::assertSame(7, PaymentReminderRules::daysSince(new \DateTimeImmutable(self::ORDER), new \DateTimeImmutable('2026-12-08T10:00:00+00:00')));
    }

    public function testOrderContextUsesOrderLanguage(): void
    {
        if (!class_exists(\Shopware\Core\Framework\Context::class)) {
            static::markTestSkipped('braucht Shopware (Context)');
        }
        $german = '01994d239970718a8f44e92089b804dd';
        $system = \Shopware\Core\Defaults::LANGUAGE_SYSTEM;
        $file = ['languageId' => $german, 'currencyId' => '0196000000007000800000000000c0f0', 'currencyFactor' => 0.95,
            'ruleIds' => ['0196000000007000800000000000aaaa'], 'itemRounding' => ['decimals' => 2, 'interval' => 0.05, 'roundForNet' => false], 'taxStatus' => 'net'];

        // geplanter Task (CLI, Systemsprache Englisch) → Mail in der Sprache der Bestellung
        $cli = \Shopware\Core\Framework\Context::createCLIContext();
        $context = \Lohndruckerei\Ordo\Service\PaymentReminderService::orderContext($file, $cli);
        static::assertSame([$german, $system], $context->getLanguageIdChain());
        static::assertSame($german, $context->getLanguageId());
        static::assertSame(['0196000000007000800000000000c0f0', 0.95, ['0196000000007000800000000000aaaa'], 'net', 0.05, true],
            [$context->getCurrencyId(), $context->getCurrencyFactor(), $context->getRuleIds(), $context->getTaxState(), $context->getRounding()->getInterval(), $context->considerInheritance()]);
        static::assertSame($cli->getSource(), $context->getSource(), 'Quelle bleibt (Automatik bzw. Benutzer)');

        // von Hand (Admin, Systemsprache) ebenso; englische Bestellung bleibt bei der Systemsprache
        $admin = new \Shopware\Core\Framework\Context(new \Shopware\Core\Framework\Api\Context\AdminApiSource('0196000000007000800000000000adad'));
        static::assertSame([$german, $system], \Lohndruckerei\Ordo\Service\PaymentReminderService::orderContext($file, $admin)->getLanguageIdChain());
        static::assertSame([$system], \Lohndruckerei\Ordo\Service\PaymentReminderService::orderContext(['languageId' => $system] + $file, $admin)->getLanguageIdChain());
        static::assertSame([$system], \Lohndruckerei\Ordo\Service\PaymentReminderService::orderContext(['languageId' => null], $admin)->getLanguageIdChain());

        // Ereignis meldet die Sprache an den Flow (LanguageAware)
        $event = new \Lohndruckerei\Ordo\Event\PaymentReminderDueEvent(['orderId' => '0196000000007000800000000000o0o0'], [], '0196000000007000800000000000sc00', $context);
        static::assertSame($german, $event->getLanguageId());
    }

    public function testTaskType(): void
    {
        static::assertSame('service', TaskRules::area(TaskRules::PAYMENT_OPEN));
    }

    public function testMailTexts(): void
    {
        if (!class_exists(\Shopware\Core\Framework\Migration\MigrationStep::class)) {
            static::markTestSkipped('braucht Shopware (MigrationStep)');
        }
        $reminder = Migration1795001400PaymentReminder::reminderTexts();
        $info = Migration1795001400PaymentReminder::infoTexts();
        foreach (['de', 'en'] as $lang) {
            static::assertTrue(str_contains($reminder[$lang]['html'], '{% if reminder.final %}'), '{% if reminder.final %}');
            static::assertTrue(str_contains($reminder[$lang]['plain'], '{% if reminder.final %}'), '{% if reminder.final %}');
            static::assertTrue(str_contains($info[$lang]['subject'], 'order.orderNumber'), 'order.orderNumber');
        }
        static::assertTrue(!str_contains($info['de']['html'] . $info['de']['plain'], 'noch einmal'), 'V-9: erste Zahlungsinformation ohne „noch einmal“');
        static::assertTrue(!str_contains($info['en']['html'] . $info['en']['plain'], 'once more'), 'V-9: first payment information without “once more”');
        $old = '<p>hier sind noch einmal die Angaben zur Zahlung Ihrer Bestellung:</p>';
        $fixed = \Lohndruckerei\Ordo\Migration\Migration1795004500PaymentInfoWording::wording($old);
        static::assertSame('<p>hier sind die Angaben zur Zahlung Ihrer Bestellung:</p>', $fixed);
        static::assertSame($fixed, \Lohndruckerei\Ordo\Migration\Migration1795004500PaymentInfoWording::wording($fixed), 'zweimal ausführbar');
        static::assertTrue(str_contains($info['de']['html'], $fixed), 'Neuinstallation und Migration gleich');
        static::assertTrue(str_contains($reminder['de']['html'], 'Möchten Sie Ihre Bestellung stornieren?'), 'Möchten Sie Ihre Bestellung stornieren?');
        static::assertTrue(str_contains($reminder['en']['plain'], 'Would you like to cancel your order?'), 'Would you like to cancel your order?');
        static::assertSame(PaymentReminderRules::CONFIG_FROM, Migration1795001400PaymentReminder::CONFIG_FROM);
        static::assertSame(\Lohndruckerei\Ordo\Event\PaymentReminderDueEvent::EVENT_NAME, Migration1795001400PaymentReminder::EVENT_REMINDER);
        static::assertSame(\Lohndruckerei\Ordo\Event\PaymentInfoRequestedEvent::EVENT_NAME, Migration1795001400PaymentReminder::EVENT_INFO);
    }
}
