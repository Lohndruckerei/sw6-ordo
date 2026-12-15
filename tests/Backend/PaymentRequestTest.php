<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Service\PaymentRequestFlows;
use Lohndruckerei\Ordo\Service\PaymentRequestRules;
use Lohndruckerei\Ordo\Subscriber\PaymentRequestSubscriber;
use PHPUnit\Framework\TestCase;

/**
 * Zahlungsaufforderung bei Vorkasse (F26, KONZEPT E31, Vertrag 1.8, 5.5): Regeln, Texte, Flow-Eintrag, Verdrahtung.
 * Datenbank, Erzeugen mit Belegtyp und ohne prüft der MySQL-Test (Wegwerf-Container).
 */
class PaymentRequestTest extends TestCase
{
    private const TYPE_ID = '0196000000007000800000000000d0c0';

    public function testAwaitsPayment(): void
    {
        $prepayment = ['state' => 'open', 'deferred' => false];
        static::assertTrue(PaymentRequestRules::awaitsPayment($prepayment, null), 'Vorkasse offen');
        static::assertTrue(PaymentRequestRules::awaitsPayment(['state' => 'reminded', 'deferred' => false], null));
        static::assertTrue(PaymentRequestRules::awaitsPayment(['state' => 'paid_partially', 'deferred' => false], null), 'teilweise bezahlt wartet noch');
        static::assertSame(false, PaymentRequestRules::awaitsPayment(['state' => 'open', 'deferred' => true], null), 'Zahlart aus E29 (z. B. Rechnung 30 Tage)');
        static::assertSame(false, PaymentRequestRules::awaitsPayment(['state' => 'paid', 'deferred' => false], null));
        // ab 1.28: Online-Zahlung läuft gerade (Weiterleitung) – keine automatische Aufforderung
        static::assertSame(false, PaymentRequestRules::awaitsPayment(['state' => 'unconfirmed', 'deferred' => false], null), 'Zahlung läuft');
        static::assertSame(false, PaymentRequestRules::awaitsPayment(['state' => 'in_progress', 'deferred' => false], null), 'Zahlung läuft');
        static::assertSame(false, PaymentRequestRules::awaitsPayment(['state' => 'authorized', 'deferred' => false], null), 'autorisiert = bezahlt (5.3.1)');
        static::assertTrue(PaymentRequestRules::ORDER_PLACED_DELAY_MS >= 5 * 60 * 1000, 'Wartezeit nach Bestelleingang');
        static::assertSame(false, PaymentRequestRules::awaitsPayment(['state' => 'authorized', 'deferred' => false], null));
        static::assertSame(false, PaymentRequestRules::awaitsPayment(['state' => 'cancelled', 'deferred' => false], null));
        static::assertSame(false, PaymentRequestRules::awaitsPayment(['state' => 'failed', 'deferred' => false], null));
        static::assertSame(false, PaymentRequestRules::awaitsPayment($prepayment, ['at' => 'x']), 'als bezahlt markiert');
        static::assertSame(false, PaymentRequestRules::awaitsPayment(null, null), 'keine Zahlung');
        static::assertSame(false, PaymentRequestRules::awaitsPayment(['state' => '', 'deferred' => false], null));

        static::assertSame(null, PaymentRequestRules::manualAllowed(['state' => 'open', 'deferred' => true]), 'von Hand auch bei E29');
        static::assertTrue(str_contains((string) PaymentRequestRules::manualAllowed(['state' => 'paid']), 'schon eingegangen'));
        static::assertTrue(str_contains((string) PaymentRequestRules::manualAllowed(null), 'keine Zahlung'));
    }

    public function testAmountChanged(): void
    {
        $stored = ['amount' => 123.45, 'currencyIsoCode' => 'EUR'];
        static::assertSame(false, PaymentRequestRules::amountChanged(null, 10, 'EUR'), 'ohne Aufforderung nichts neu');
        static::assertSame(false, PaymentRequestRules::amountChanged($stored, 123.45, 'EUR'));
        static::assertSame(false, PaymentRequestRules::amountChanged($stored, '123.4500', 'eur'), 'auf Cent, Groß/klein egal');
        static::assertSame(false, PaymentRequestRules::amountChanged($stored, 123.4549, 'EUR'));
        static::assertTrue(PaymentRequestRules::amountChanged($stored, 123.46, 'EUR'));
        static::assertTrue(PaymentRequestRules::amountChanged($stored, 123.45, 'CHF'), 'Währung');
        static::assertSame(12346, PaymentRequestRules::cents('123.455'));
        static::assertSame('1.234,50 EUR', PaymentRequestRules::formatAmount(1234.5, 'EUR'));
    }

    public function testTexts(): void
    {
        static::assertSame('Zahlungsaufforderung erzeugt (Automatik): 123,45 EUR', PaymentRequestRules::message(123.45, 'EUR', null, false, null));
        static::assertSame('Zahlungsaufforderung neu erzeugt – Betrag geändert (100,00 → 123,45 EUR) (Automatik)', PaymentRequestRules::message(123.45, 'EUR', 100, false, null));
        static::assertSame('Zahlungsaufforderung neu erzeugt (von Hand): 123,45 EUR: Kunde hat sie nicht erhalten', PaymentRequestRules::message(123.45, 'EUR', 123.45, true, ' Kunde hat sie nicht erhalten '));
        static::assertSame('Zahlungsaufforderung erzeugt (von Hand): 5,00 EUR', PaymentRequestRules::message(5, 'EUR', null, true, ''));

        $now = new \DateTimeImmutable('2026-12-06T10:00:00+00:00');
        $first = PaymentRequestRules::stored(null, 'd1', 'ZA-1000', '123.454', 'EUR', false, $now);
        static::assertSame(['documentId' => 'd1', 'documentNumber' => 'ZA-1000', 'amount' => 123.45, 'currencyIsoCode' => 'EUR',
            'createdAt' => '2026-12-06T10:00:00+00:00', 'source' => 'automatic', 'count' => 1], $first);
        static::assertSame([2, 'manual'], [PaymentRequestRules::stored($first, 'd2', null, 1, 'EUR', true, $now)['count'], PaymentRequestRules::stored($first, 'd2', null, 1, 'EUR', true, $now)['source']]);
    }

    public function testFlowConfig(): void
    {
        $default = ['recipient' => ['type' => 'default', 'data' => []], 'mailTemplateId' => 'a', 'mailTemplateTypeId' => 'b', 'documentTypeIds' => []];
        $expected = $default;
        $expected['documentTypeIds'] = [self::TYPE_ID];
        $mail = ['action_name' => 'action.mail.send', 'config' => json_encode($default)];
        static::assertSame($expected, PaymentRequestRules::flowConfig([$mail], strtoupper(self::TYPE_ID)), 'nur documentTypeIds ergänzt, ID klein');
        static::assertSame([self::TYPE_ID], PaymentRequestRules::flowConfig([$mail], self::TYPE_ID)['documentTypeIds'] ?? null);
        static::assertSame([self::TYPE_ID], PaymentRequestRules::flowConfig([['action_name' => 'action.mail.send', 'config' => $default]], self::TYPE_ID)['documentTypeIds'] ?? null, 'config als Array');
        // geändert: nichts
        static::assertSame(null, PaymentRequestRules::flowConfig([$mail, ['action_name' => 'action.add.order.tag', 'config' => '{}']], self::TYPE_ID), 'weitere Aktion');
        static::assertSame(null, PaymentRequestRules::flowConfig([], self::TYPE_ID), 'Aktion gelöscht');
        static::assertSame(null, PaymentRequestRules::flowConfig([['action_name' => 'action.mail.send', 'config' => json_encode(['documentTypeIds' => ['x']] + $default)]], self::TYPE_ID), 'schon Belege');
        static::assertSame(null, PaymentRequestRules::flowConfig([['action_name' => 'action.mail.send', 'config' => json_encode(['recipient' => ['type' => 'custom', 'data' => ['a@b.de' => 'A']]] + $default)]], self::TYPE_ID), 'anderer Empfänger');
        static::assertSame(null, PaymentRequestRules::flowConfig([['action_name' => 'action.stop.flow', 'config' => '[]']], self::TYPE_ID));
        static::assertSame(null, PaymentRequestRules::flowConfig([['action_name' => 'action.mail.send', 'config' => 'kaputt']], self::TYPE_ID));
    }

    public function testFlowIdsMatchMigration(): void
    {
        if (!class_exists(\Shopware\Core\Framework\Migration\MigrationStep::class)) {
            static::markTestSkipped('braucht Shopware (MigrationStep)');
        }
        static::assertSame([\Lohndruckerei\Ordo\Migration\Migration1795001400PaymentReminder::reminderFlowId(), \Lohndruckerei\Ordo\Migration\Migration1795001400PaymentReminder::infoFlowId()],
            PaymentRequestFlows::flowIds());
        static::assertSame(1795001900, (new \Lohndruckerei\Ordo\Migration\Migration1795001900PaymentRequest())->getCreationTimestamp());
    }

    public function testSubscriberRelevant(): void
    {
        if (!interface_exists(\Symfony\Component\EventDispatcher\EventSubscriberInterface::class)) {
            static::markTestSkipped('braucht Symfony (EventSubscriberInterface)');
        }
        $live = '0fa91ce3e96a4bc2be4bd9ce752c3425';
        static::assertTrue(PaymentRequestSubscriber::relevant(['id' => 'x', 'versionId' => $live, 'price' => []]));
        static::assertTrue(PaymentRequestSubscriber::relevant(['amountTotal' => 1.0]));
        static::assertSame(false, PaymentRequestSubscriber::relevant(['id' => 'x', 'versionId' => $live, 'customFields' => []]), 'andere Felder');
        static::assertSame(false, PaymentRequestSubscriber::relevant(['id' => 'x', 'versionId' => '0196000000007000800000000000beef', 'price' => []]), 'Entwurfsversion');
    }

    public function testQueueKey(): void
    {
        $order = '0196000000007000800000000000AAAA';
        static::assertSame('payment_request:0196000000007000800000000000aaaa:order_placed', PaymentRequestRules::key($order, PaymentRequestRules::OCCASION_ORDER_PLACED, 12345, 'EUR'), 'nach Bestelleingang ohne Betrag');
        static::assertSame('payment_request:0196000000007000800000000000aaaa:amount_changed:12345:EUR', PaymentRequestRules::key($order, PaymentRequestRules::OCCASION_AMOUNT_CHANGED, 12345, 'eur'));
        static::assertTrue(PaymentRequestRules::key($order, PaymentRequestRules::OCCASION_AMOUNT_CHANGED, 12345, 'EUR') !== PaymentRequestRules::key($order, PaymentRequestRules::OCCASION_AMOUNT_CHANGED, 12346, 'EUR'), 'anderer Betrag = neuer Schlüssel');

        // doppelt zugestellt: Bestelleingang mit jeder vorhandenen Aufforderung, Betrag nur mit gleichem Schlüssel
        $placedKey = PaymentRequestRules::key($order, PaymentRequestRules::OCCASION_ORDER_PLACED);
        static::assertSame(false, PaymentRequestRules::alreadyHandled(null, PaymentRequestRules::OCCASION_ORDER_PLACED, $placedKey), 'noch keine Aufforderung');
        static::assertTrue(PaymentRequestRules::alreadyHandled(['documentId' => 'd', 'key' => $placedKey], PaymentRequestRules::OCCASION_ORDER_PLACED, $placedKey), 'zweite Zustellung');
        static::assertTrue(PaymentRequestRules::alreadyHandled(['documentId' => 'd', 'source' => 'manual'], PaymentRequestRules::OCCASION_ORDER_PLACED, $placedKey), 'von Hand schon erzeugt');
        $amountKey = PaymentRequestRules::key($order, PaymentRequestRules::OCCASION_AMOUNT_CHANGED, 500, 'EUR');
        static::assertTrue(PaymentRequestRules::alreadyHandled(['key' => $amountKey], PaymentRequestRules::OCCASION_AMOUNT_CHANGED, $amountKey));
        static::assertSame(false, PaymentRequestRules::alreadyHandled(['key' => $placedKey], PaymentRequestRules::OCCASION_AMOUNT_CHANGED, $amountKey), 'Betrag geändert nach Bestelleingang');

        $now = new \DateTimeImmutable('2026-12-08T10:00:00+00:00');
        static::assertSame($amountKey, PaymentRequestRules::stored(null, 'd', 'ZA-1', 5, 'EUR', false, $now, $amountKey)['key']);
        static::assertSame(false, \array_key_exists('key', PaymentRequestRules::stored(null, 'd', null, 5, 'EUR', true, $now)), 'von Hand ohne Schlüssel');
        static::assertSame(null, PaymentRequestRules::stored(null, 'd', null, 5, 'EUR', true, $now)['documentNumber'], 'leere Nummer bleibt');
    }

    public function testQueueMessageAndHandler(): void
    {
        if (!interface_exists(\Shopware\Core\Framework\MessageQueue\AsyncMessageInterface::class)) {
            static::markTestSkipped('braucht Shopware (AsyncMessageInterface)');
        }
        $message = new \Lohndruckerei\Ordo\Service\PaymentRequestMessage('0196000000007000800000000000aaaa', PaymentRequestRules::OCCASION_AMOUNT_CHANGED, 700, 'EUR');
        static::assertTrue($message instanceof \Shopware\Core\Framework\MessageQueue\AsyncMessageInterface, 'Transport async');
        static::assertSame('payment_request:0196000000007000800000000000aaaa:amount_changed:700:EUR', $message->key());
        // Nachricht muss serialisierbar sein (Doctrine-Transport)
        static::assertSame($message->key(), unserialize(serialize($message))->key());
        $attributes = (new \ReflectionClass(\Lohndruckerei\Ordo\Service\PaymentRequestHandler::class))->getAttributes(\Symfony\Component\Messenger\Attribute\AsMessageHandler::class);
        static::assertSame(1, \count($attributes), 'AsMessageHandler');
        static::assertSame(\Lohndruckerei\Ordo\Service\PaymentRequestMessage::class, $attributes[0]->getArguments()['handles'] ?? null);
    }

    public function testWiring(): void
    {
        $root = \dirname(__DIR__, 2);
        $services = (string) file_get_contents($root . '/src/Resources/config/services.xml');
        static::assertTrue(str_contains($services, '<argument type="service" id="Shopware\\Core\\Checkout\\Document\\Service\\DocumentGenerator" on-invalid="null"/>'), 'DocumentGenerator lose');
        static::assertTrue(str_contains($services, '<service id="Lohndruckerei\\Ordo\\Subscriber\\PaymentRequestSubscriber">'), 'Subscriber');
        foreach (['src/Service/PaymentRequestService.php', 'src/Service/PaymentRequestRules.php', 'src/Service/PaymentRequestFlows.php', 'src/Migration/Migration1795001900PaymentRequest.php'] as $file) {
            static::assertSame(0, preg_match('/Lohndruckerei\\\\Pecunia/', (string) file_get_contents($root . '/' . $file)), $file . ': keine Pecunia-Klasse');
        }
        $controller = (string) file_get_contents($root . '/src/Controller/Api/PaymentController.php');
        static::assertTrue(str_contains($controller, "path: '/api/_action/ld-ordo/order/{ordoOrderId}/payment/request'"), 'Route');
        static::assertTrue(str_contains((string) file_get_contents($root . '/docs/contract/admin-api.md'), '`POST /order/{ordoOrderId}/payment/request` | `ld_ordo.payment_release`'), 'Vertrag');
        foreach (['de-DE', 'en-GB'] as $locale) {
            $snippets = json_decode((string) file_get_contents($root . "/src/Resources/app/administration/src/snippet/$locale.json"), true);
            static::assertTrue(\is_string($snippets['ld-ordo']['events'][PaymentRequestRules::EVENT_TYPE] ?? null), $locale);
        }
        // Erst Akte, dann Aufforderung
        $placed = (string) file_get_contents($root . '/src/Subscriber/OrderPlacedSubscriber.php');
        static::assertTrue(strpos($placed, '->afterOrderPlaced(') > strpos($placed, '->ensure('), 'nach dem Anlegen der Akte');
        // F30 a: Automatik über die Warteschlange, Handler nur über das Attribut (kein zweiter Tag)
        static::assertTrue(str_contains($services, '<argument type="service" id="messenger.default_bus" on-invalid="null"/>'), 'Message-Bus');
        static::assertTrue(str_contains($services, '<service id="Lohndruckerei\\Ordo\\Service\\PaymentRequestHandler">'), 'Handler');
        static::assertSame(false, str_contains($services, 'messenger.message_handler'), 'kein doppelter Handler-Tag');
        $service = (string) file_get_contents($root . '/src/Service/PaymentRequestService.php');
        static::assertTrue(str_contains($service, 'GET_LOCK'), 'Sperre je Bestellung');
        static::assertTrue(strpos($service, '->sendInfoAutomatic(') > strpos($service, '$documentId = $this->generate($file, false, null, Context::createDefaultContext(), $key)'), 'Mail erst nach dem Beleg');
    }
}
