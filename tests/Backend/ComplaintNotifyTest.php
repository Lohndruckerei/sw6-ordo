<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Event\ComplaintCreatedEvent;
use Lohndruckerei\Ordo\Event\ComplaintDecidedEvent;
use Lohndruckerei\Ordo\Event\ComplaintFlowEvent;
use Lohndruckerei\Ordo\Event\ComplaintInfoRequestedEvent;
use Lohndruckerei\Ordo\Event\ComplaintReplacementCancelledEvent;
use Lohndruckerei\Ordo\Event\ComplaintReplacementRequestedEvent;
use Lohndruckerei\Ordo\Event\ComplaintStateChangedEvent;
use Lohndruckerei\Ordo\Event\ComplaintTransportDamageEvent;
use Lohndruckerei\Ordo\Migration\Migration1795002110ComplaintMail as M;
use Lohndruckerei\Ordo\Migration\Migration1795004600ComplaintMailWording as W;
use Lohndruckerei\Ordo\Service\ComplaintNotifier as N;
use Lohndruckerei\Ordo\Service\ComplaintRules as R;
use Lohndruckerei\Ordo\Service\TaskRules as T;
use Lohndruckerei\Ordo\Subscriber\FlowEventCollectorSubscriber;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Context;

/**
 * F29 a Commit 3 (Vertrag 1.10, 5.7.9–5.7.11): Ereignisse, Mails und Aufgaben der Reklamation ohne Datenbank.
 * Auslösen aus dem ComplaintService prüft der MySQL-Test.
 */
class ComplaintNotifyTest extends TestCase
{
    private const ID = '0193a1b2c3d4e5f60718293a4b5c6d7e';
    private const ORDER = '0193a1b2c3d4e5f60718293a4b5c6d70';
    private const ORDO = '0193a1b2c3d4e5f60718293a4b5c6d71';
    private const LINE = '0193a1b2c3d4e5f60718293a4b5c6d72';

    public function testTasksPerAction(): void
    {
        static::assertSame(['raise' => [T::COMPLAINT_REVIEW], 'resolve' => []], R::tasks(R::CREATE, R::SUBMITTED));
        static::assertSame(['raise' => [T::COMPLAINT_REVIEW], 'resolve' => []], R::tasks(R::CUSTOMER_REPLY, R::IN_REVIEW));
        static::assertSame(['raise' => [T::COMPLAINT_REVIEW], 'resolve' => []], R::tasks(R::REOPEN, R::IN_REVIEW));
        static::assertSame(['raise' => [T::COMPLAINT_SUPPLIER_ANSWER], 'resolve' => []], R::tasks(R::NOTIFY_SUPPLIER, R::SUPPLIER_NOTIFIED));
        // erst wenn alle Lieferanten geantwortet haben
        static::assertSame([], R::tasks(R::SUPPLIER_DECISION, R::SUPPLIER_NOTIFIED)['resolve']);
        static::assertSame([T::COMPLAINT_SUPPLIER_ANSWER], R::tasks(R::SUPPLIER_DECISION, R::SUPPLIER_DECIDED)['resolve']);
        static::assertSame([T::COMPLAINT_REVIEW, T::COMPLAINT_SUPPLIER_ANSWER], R::tasks(R::DECIDE, R::DECIDED)['resolve']);
        $all = [T::COMPLAINT_REVIEW, T::COMPLAINT_SUPPLIER_ANSWER, T::COMPLAINT_EXECUTE, T::COMPLAINT_REFUND_OPEN];
        static::assertSame($all, R::tasks(R::RESOLVE, R::RESOLVED)['resolve']);
        static::assertSame($all, R::tasks(R::FINISH, R::RESOLVED)['resolve']);
        foreach ([R::REVIEW, R::REQUEST_INFO, R::RESUME, R::EXECUTE] as $action) {
            static::assertSame(['raise' => [], 'resolve' => []], R::tasks($action, R::IN_REVIEW), $action);
        }
        foreach ($all as $type) {
            static::assertTrue(isset(T::AREAS[$type]), $type);
        }
        static::assertSame('chef', T::area(T::COMPLAINT_REFUND_OPEN));
        static::assertSame('service', T::area(T::COMPLAINT_REVIEW));
    }

    /** rekla-grund (Shop-Test Opus 25.12.): Text und Grund stehen an der Aufgabe, nicht nur im Verlauf der Bestellung. */
    public function testTaskDataCarriesMessage(): void
    {
        $data = N::taskData(self::ID, 'RK-2610110-1', 'Problem am Ersatz-Job REKLA_2610110 - 1: Sonstiges: Ersatz REKLA_2610110 - 1 zurück an Kundenservice: Folie falsch',
            ['jobId' => 'abc', 'step' => 'replacement_opus_problem', 'text' => 'Sonstiges: Ersatz REKLA_2610110 - 1 zurück an Kundenservice: Folie falsch']);
        static::assertSame(self::ID, $data['complaintId']);
        static::assertSame('RK-2610110-1', $data['complaintNumber']);
        static::assertSame('replacement_opus_problem', $data['step']);
        static::assertSame('Sonstiges: Ersatz REKLA_2610110 - 1 zurück an Kundenservice: Folie falsch', $data['text']);
        static::assertSame('Problem am Ersatz-Job REKLA_2610110 - 1: Sonstiges: Ersatz REKLA_2610110 - 1 zurück an Kundenservice: Folie falsch', $data['message']);
        // eigene Felder gehen vor, der Bezug lässt sich nicht überschreiben
        static::assertSame('eigen', N::taskData(self::ID, 'RK-1', 'Text', ['message' => 'eigen'])['message']);
        static::assertSame(self::ID, N::taskData(self::ID, 'RK-1', 'Text', ['complaintId' => 'fremd'])['complaintId']);
        static::assertSame(500, mb_strlen(N::taskData(self::ID, 'RK-1', str_repeat('ä', 600))['message']));
    }

    public function testPayloadFromRow(): void
    {
        if (!class_exists(Context::class)) {
            static::markTestSkipped('braucht Shopware (Uuid)');
        }
        $payload = N::payload($this->row(), $this->positions(), 'e1');
        static::assertSame('e1', $payload['eventId']);
        static::assertSame(self::ID, $payload['id']);
        static::assertSame('REKLA_270001 - 1', $payload['number']);
        static::assertSame(self::ORDER, $payload['orderId']);
        static::assertSame('270001', $payload['orderNumber']);
        static::assertSame(true, $payload['late']);
        static::assertSame('2026-12-08', $payload['deadlineAt']);
        static::assertSame('2026-12-04', $payload['receivedAt']);
        static::assertSame(null, $payload['proposalType']);
        static::assertSame(false, $payload['visibleToCustomer']);
        static::assertSame([[
            'orderLineItemId' => self::LINE, 'positionNumber' => '270001 - 1', 'reference' => 'REKLA_270001 - 1',
            'label' => 'Flyer A5', 'quantity' => 200, 'target' => 'supplier',
        ]], $payload['positions'], 'nur die Felder aus 5.7.9');

        $transport = N::transportPayload($this->row(), $this->positions(), ['s1'], 'e2');
        static::assertSame(['eventId', 'complaintId', 'complaintNumber', 'orderId', 'positions', 'shipmentIds', 'receivedAt'], array_keys($transport));
        static::assertSame([['orderLineItemId' => self::LINE, 'positionReference' => 'REKLA_270001 - 1', 'quantity' => 200]], $transport['positions']);
        static::assertSame(['s1'], $transport['shipmentIds']);
    }

    public function testCustomerMailsOnlyWhenVisible(): void
    {
        $order = ['email' => ' kunde@example.org ', 'firstName' => 'Max', 'lastName' => 'Muster'];
        static::assertSame([], N::recipients($this->row(), $order), 'nicht sichtbar → keine Empfänger, keine Mail');
        static::assertSame(['kunde@example.org' => 'Max Muster'], N::recipients(['visible_to_customer' => 1] + $this->row(), $order));
        static::assertSame([], N::recipients(['visible_to_customer' => 1] + $this->row(), ['email' => ''] + $order));
    }

    public function testEventsUnderTheirKey(): void
    {
        $classes = [
            ComplaintCreatedEvent::class => ['ordo.complaint.created', 'complaint'],
            ComplaintStateChangedEvent::class => ['ordo.complaint.state_changed', 'complaint'],
            ComplaintInfoRequestedEvent::class => ['ordo.complaint.info_requested', 'complaint'],
            ComplaintDecidedEvent::class => ['ordo.complaint.decided', 'complaint'],
            ComplaintTransportDamageEvent::class => ['ordo.complaint.transport_damage', 'complaint'],
            ComplaintReplacementRequestedEvent::class => ['ordo.complaint.replacement_requested', 'replacement'],
            ComplaintReplacementCancelledEvent::class => ['ordo.complaint.replacement_cancelled', 'replacement'],
        ];
        if (!class_exists(Context::class)) {
            static::markTestSkipped('ohne Shopware');
        }
        foreach ($classes as $class => [$name, $key]) {
            /** @var ComplaintFlowEvent $event */
            $event = new $class(['eventId' => 'x'], self::ORDER, ['a@b.de' => 'A'], 'sc', Context::createDefaultContext());
            static::assertSame($name, $event->getName());
            static::assertSame([$key => ['eventId' => 'x']], $event->getValues(), $class);
            static::assertSame(self::ORDER, $event->getOrderId());
            static::assertSame(['a@b.de' => 'A'], $event->getMailStruct()->getRecipients());
            static::assertTrue($class::getAvailableData()->toArray() !== [] && \array_key_exists($key, $class::getAvailableData()->toArray()), $class);
            static::assertContains($class, FlowEventCollectorSubscriber::EVENTS, 'im Flow Builder auswählbar');
        }
    }

    public function testMailFlows(): void
    {
        if (!class_exists(Context::class)) {
            static::markTestSkipped('braucht Shopware (MigrationStep)');
        }
        static::assertSame(['ordo.complaint.created', 'ordo.complaint.info_requested', 'ordo.complaint.decided', 'ordo.complaint.created'], array_column(array_values(M::FLOWS), 1));
        static::assertSame(['default', 'default', 'default', 'admin'], array_column(array_values(M::FLOWS), 2), 'Mitarbeiter-Mail: Postfach des Shops, ohne Adresse Shop-Admin (G-31)');
        $ids = array_map(static fn (string $t) => M::flowId($t), M::TYPES);
        static::assertSame(4, \count(array_unique($ids)));
        static::assertSame(M::flowId(M::TYPE_INFO), M::flowId(M::TYPE_INFO), 'feste ID');
        $migration = (string) file_get_contents(\dirname(__DIR__, 2) . '/src/Migration/Migration1795002110ComplaintMail.php');
        static::assertTrue(str_contains($migration, "'documentTypeIds' => []"), 'Beleg nur über documentId');
        $plugin = (string) file_get_contents(\dirname(__DIR__, 2) . '/src/LdOrdo.php');
        static::assertSame(1, preg_match("/TABLES = \\[[^\\]]*'ld_ordo_complaint_media'[^\\]]*'ld_ordo_complaint_comment'[^\\]]*'ld_ordo_complaint'[^\\]]*'ld_ordo_order'/", $plugin), 'Reklamations-Tabellen vor ld_ordo_order, Medien vor Kommentaren');
        static::assertTrue(str_contains($plugin, 'Migration1795002110ComplaintMail::TYPES'), 'Deinstallation entfernt Flows und Mail-Typen');
    }

    /**
     * Alle Vorlagen kompilieren und mit Beispieldaten rendern (Twig mit Ersatz für Shopwares `currency` und `rawUrl`).
     */
    public function testMailTemplatesRender(): void
    {
        if (!class_exists(\Twig\Environment::class) || !class_exists(Context::class)) {
            static::markTestSkipped('ohne Twig');
        }
        $texts = M::texts();
        static::assertSame(M::TYPES, array_keys($texts));
        $env = new \Twig\Environment(new \Twig\Loader\ArrayLoader(), ['strict_variables' => false, 'autoescape' => false]);
        $env->addFilter(new \Twig\TwigFilter('currency', static fn ($v, $iso) => number_format((float) $v, 2, ',', '.') . ' ' . $iso));
        $env->addFunction(new \Twig\TwigFunction('rawUrl', static fn ($name, $params, $domain) => $domain . '/account/order/' . $params['deepLinkCode']));
        $base = [
            'order' => ['orderNumber' => '270001', 'deepLinkCode' => 'dl', 'orderCustomer' => ['firstName' => 'Max', 'lastName' => 'Muster']],
            'salesChannel' => ['translated' => ['name' => 'Lohndruckerei'], 'domains' => [['url' => 'https://shop.test']]],
        ];
        $complaint = N::payload(['visible_to_customer' => 1] + $this->row(), $this->positions(), 'e') + [
            'message' => "Bitte <Foto>\nder Rückseite", 'resolution' => 'price_reduction', 'decisionAmount' => 25.5,
            'decisionPercent' => null, 'documentNumber' => 'GS-1001',
        ];
        $render = static fn (string $tpl, array $c) => $env->createTemplate($tpl)->render($base + ['complaint' => $c]);
        foreach ($texts as $type => $langs) {
            foreach ($langs as $lang => $parts) {
                foreach ($parts as $part => $tpl) {
                    $out = $render($tpl, $complaint);
                    static::assertTrue(str_contains($out, 'REKLA_270001 - 1'), "$type/$lang/$part nennt die Nummer");
                    static::assertTrue(!str_contains($out, '{{') && !str_contains($out, '{%'), "$type/$lang/$part ohne Twig-Reste");
                }
            }
        }
        $created = $render($texts[M::TYPE_CREATED]['de']['html'], $complaint);
        static::assertTrue(str_contains($created, 'nach der Meldefrist (bis 08.12.2026)'), 'Hinweis bei late');
        static::assertTrue(str_contains($created, 'Druckfehler') && str_contains($created, 'Flyer A5'));
        $inTime = $render($texts[M::TYPE_CREATED]['de']['html'], ['late' => false] + $complaint);
        static::assertTrue(!str_contains($inTime, 'nach der Meldefrist'), 'ohne late kein Hinweis');
        static::assertTrue(str_contains($inTime, 'fristgerecht eingegangen (Meldefrist bis 08.12.2026)'), 'V-16: Meldefrist auch bei rechtzeitiger Meldung');
        static::assertTrue(!str_contains($created, 'fristgerecht'), 'bei late nur der Hinweis');
        $info = $render($texts[M::TYPE_INFO]['de']['html'], $complaint);
        static::assertTrue(str_contains($info, 'Bitte &lt;Foto&gt;<br />'), 'Nachricht maskiert, Zeilenumbruch');
        static::assertTrue(str_contains($info, 'https://shop.test/account/order/dl'), 'Link ins Kundenkonto');
        $decided = $render($texts[M::TYPE_DECIDED]['de']['plain'], $complaint);
        static::assertTrue(str_contains($decided, 'Preisminderung (25,50 EUR)') && str_contains($decided, 'Beleg GS-1001'), $decided);
        static::assertTrue(str_contains($render($texts[M::TYPE_DECIDED]['en']['plain'], ['resolution' => 'rejected', 'documentNumber' => null] + $complaint), 'unable to accept'));
        static::assertTrue(str_contains($render($texts[M::TYPE_DECIDED]['de']['plain'], ['resolution' => 'price_reduction', 'decisionPercent' => 10, 'decisionAmount' => null] + $complaint), 'Preisminderung von 10 %.'));
        $staff = $render($texts[M::TYPE_STAFF]['de']['plain'], ['visibleToCustomer' => false] + $complaint);
        static::assertTrue(str_contains($staff, 'nicht sichtbar') && str_contains($staff, 'Nach der Meldefrist'));
        // V-15: Herkunft in Worten, Zeilenumbrüche im Textteil
        static::assertTrue(str_contains($staff, 'Herkunft: Telefon · Ware erhalten: 04.12.2026' . "\n" . 'Nach der Meldefrist') && str_contains($staff, ".\n\n- REKLA_270001 - 1: Flyer A5 × 200\n\nFür den Kunden"), $staff);
        static::assertTrue(str_contains($render($texts[M::TYPE_STAFF]['en']['html'], $complaint), 'Channel: Phone'));
        $createdPlain = $render($texts[M::TYPE_CREATED]['de']['plain'], ['late' => false] + $complaint);
        static::assertTrue(str_contains($createdPlain, "× 200\n\nIhre Meldung ist fristgerecht eingegangen (Meldefrist bis 08.12.2026).\n\nSobald"), $createdPlain);
        // Migration 1795004600: neue Vorlagen bleiben unverändert (zweimal ausführbar), alter Wortlaut wird umgestellt
        foreach ($texts as $langs) {
            foreach ($langs as $parts) {
                foreach ($parts as $tpl) {
                    static::assertSame($tpl, W::wording($tpl));
                }
            }
        }
        static::assertSame(
            'Herkunft: ' . M::CHANNELS_DE . "{{ ldChannels[complaint.channel] ?? complaint.channel }}{% endif %}\n\n{% if complaint.late %}Nach der Meldefrist",
            W::wording("Herkunft: {{ complaint.channel }}{% endif %}\n{% if complaint.late %}Nach der Meldefrist")
        );
        static::assertSame('Herkunft: von Hand', W::wording('Herkunft: von Hand'), 'geänderte Vorlagen bleiben');
    }

    /** @return array<string, mixed> */
    private function row(): array
    {
        return [
            'id' => hex2bin(self::ID), 'ordo_order_id' => hex2bin(self::ORDO), 'order_id' => hex2bin(self::ORDER), 'order_number' => '270001',
            'number' => 'REKLA_270001 - 1', 'origin' => 'staff', 'channel' => 'phone', 'problem_type' => 'print_error', 'late' => '1',
            'deadline_at' => '2026-12-08', 'received_at' => '2026-12-04', 'proposal_type' => null, 'state' => 'submitted',
            'visible_to_customer' => '0', 'currency_iso_code' => 'EUR', 'resolution' => null,
        ];
    }

    /** @return list<array<string, mixed>> */
    private function positions(): array
    {
        return [[
            'id' => 'p', 'positionId' => 'x', 'orderLineItemId' => self::LINE, 'reference' => 'REKLA_270001 - 1', 'counter' => 1,
            'positionNumber' => '270001 - 1', 'positionIndex' => 1, 'label' => 'Flyer A5', 'quantity' => 200, 'target' => 'supplier',
        ]];
    }
}
