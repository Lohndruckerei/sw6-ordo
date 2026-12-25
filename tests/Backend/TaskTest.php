<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Service\OrdoAcl;
use Lohndruckerei\Ordo\Service\TaskRules;
use PHPUnit\Framework\TestCase;

/**
 * Aufgabenliste (Vertrag admin-api.md 5.1): Schlüssel, Proba-Anlass, Zurückstellen, Rechte, Verdrahtung.
 */
class TaskTest extends TestCase
{
    private const ORDER = '0190A1B2C3D4E5F60718293A4B5C6D7E';
    private const POSITION = '0190a1b2c3d4e5f60718293a4b5c6d7f';
    private const SUPPLIER = '0190a1b2c3d4e5f60718293a4b5c6d70';

    public function testDedupeKeyOnePerPositionOrSupplier(): void
    {
        static::assertSame(self::POSITION, TaskRules::dedupeKey(self::ORDER, strtoupper(self::POSITION)));
        static::assertSame(strtolower(self::ORDER) . ':' . self::SUPPLIER, TaskRules::dedupeKey(self::ORDER, null, self::SUPPLIER));
        static::assertSame(strtolower(self::ORDER), TaskRules::dedupeKey(self::ORDER, null));
        // passt in die Spalte dedupe_key (80) und open_key (120)
        static::assertTrue(\strlen(TaskRules::dedupeKey(self::ORDER, null, self::SUPPLIER)) <= 80);
        foreach (array_keys(TaskRules::AREAS) as $type) {
            static::assertTrue(\strlen($type) <= 32, $type);
        }
    }

    public function testFirstStageTypesBelongToService(): void
    {
        static::assertSame(['artwork_missing', 'approval_missing', 'target_open', 'supplier_order_failed', 'shipment_handover_failed', 'payment_open', 'number_range_full', 'complaint_review', 'complaint_supplier_answer', 'complaint_execute', 'complaint_refund_open',
            // ab 1.22 (Stationen Stufe 2, 5.13.7)
            'problem', 'returned', 'moved', 'follow_up', 'artwork_request', 'artwork_request_declined', 'stock_missing',
            // ab 1.24 (Stationen Stufe 4, 5.15)
            'payment_proof_overdue', 'payment_proof_rejected', 'accounting_handover', 'partial_delivery_request', 'partial_delivery_charge',
            'invoice_failed', 'customer_dunning_hint',
            // ab 1.26 (Stationen Stufe 6, 5.17.7)
            'customer_inquiry', 'charge_manual', 'data_service_suggested', 'return_review', 'return_label', 'return_decide', 'return_refund_open',
            // ab 1.30 (Welle 5): Rückfrage des Lieferanten
            'supplier_question', 'supplier_cancel', 'shipment_problem', 'return_replacement',
            // ab 1.53 (5.35.3)
            'deviation'], array_keys(TaskRules::AREAS));
        foreach (TaskRules::AREAS as $type => $area) {
            // ab 1.9: „Nummernkreis fast voll“, ab 1.10 „Erstattung offen“ gehen an die Geschäftsführung (Bereich chef)
            // ab 1.22: die Anfrage an die Datenprüfung liegt bei der Datenprüfung
            $expected = match (true) {
                \in_array($type, [TaskRules::NUMBER_RANGE_FULL, TaskRules::COMPLAINT_REFUND_OPEN, TaskRules::RETURN_REFUND_OPEN], true) => 'chef',
                // ab 1.26: Rücksendeschein bei der Logistik
                $type === TaskRules::RETURN_LABEL => 'shipping',
                $type === TaskRules::ARTWORK_REQUEST => 'artwork',
                // ab 1.24: Nachweis-Frist und Übergabekorb liegen bei der Buchhaltung
                \in_array($type, [TaskRules::PAYMENT_PROOF_OVERDUE, TaskRules::ACCOUNTING_HANDOVER], true) => 'accounting',
                default => 'service',
            };
            static::assertSame($expected, $area, $type);
        }
    }

    public function testSupplierQuestionOnePerMessage(): void
    {
        $order = '0190aaaaaaaaaaaaaaaaaaaaaaaaaaaa';
        $first = TaskRules::supplierQuestionKey(strtoupper($order), 'mail-1');
        static::assertSame($first, TaskRules::supplierQuestionKey($order, 'mail-1'), 'gleiche Meldung, gleiche Aufgabe');
        static::assertTrue($first !== TaskRules::supplierQuestionKey($order, 'mail-2'), 'neue Rückfrage, neue Aufgabe');
        static::assertTrue(str_starts_with($first, 'question:' . $order . ':'));
        static::assertTrue(\strlen($first) <= 80);
        static::assertSame('service', TaskRules::area(TaskRules::SUPPLIER_QUESTION));

        // Rückfrage aus LieferLotse (`error`) ist eine eigene Aufgabe, die nicht mit der nächsten Bestätigung schließt
        $service = (string) file_get_contents(\dirname(__DIR__, 2) . '/src/Service/SupplierReplyService.php');
        static::assertTrue(str_contains($service, 'raise(TaskRules::SUPPLIER_QUESTION'));
        static::assertSame(0, preg_match('/resolve\(TaskRules::SUPPLIER_QUESTION/', $service), 'nur von Hand erledigen');
        foreach (['de-DE', 'en-GB'] as $locale) {
            $snippets = json_decode((string) file_get_contents(\dirname(__DIR__, 2) . "/src/Resources/app/administration/src/snippet/$locale.json"), true);
            static::assertArrayHasKey('supplier_question', $snippets['ld-ordo']['tasks']['types'], $locale);
        }
    }

    public function testComplaintKeyOnePerComplaint(): void
    {
        static::assertSame('complaint:' . self::POSITION, TaskRules::complaintKey(strtoupper(self::POSITION)));
        static::assertTrue(\strlen(TaskRules::complaintKey(self::POSITION)) <= 80);
    }

    /**
     * @return iterable<string, array{0: string, 1: ?string, 2: bool, 3: bool}>
     */
    public static function probaCases(): iterable
    {
        // Art, Proba-Status, anlegen?, noch offen?
        yield 'Daten fehlen' => [TaskRules::ARTWORK_MISSING, 'missing', true, true];
        yield 'extern ausstehend' => [TaskRules::ARTWORK_MISSING, 'external_pending', true, true];
        yield 'Fehlermeldung unbeantwortet (G-21)' => [TaskRules::ARTWORK_MISSING, 'customer_action', true, true];
        yield 'Daten da' => [TaskRules::ARTWORK_MISSING, 'checking', false, false];
        yield 'ohne Status im Ereignis' => [TaskRules::ARTWORK_MISSING, null, true, false];
        yield 'Freigabe offen' => [TaskRules::APPROVAL_MISSING, 'awaiting_approval', true, true];
        yield 'freigegeben' => [TaskRules::APPROVAL_MISSING, 'approved', false, false];
        yield 'Daten fehlerhaft statt Freigabe' => [TaskRules::APPROVAL_MISSING, 'customer_action', false, false];
    }

    /**
     * @dataProvider probaCases
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('probaCases')]
    public function testProbaCreateAndResolve(string $type, ?string $status, bool $create, bool $stillOpen): void
    {
        static::assertSame($create, TaskRules::probaShouldCreate($type, $status));
        static::assertSame($stillOpen, TaskRules::probaStillOpen($type, $status));
    }

    public function testProbaEventsAreAlsoSyncedByArtworkSubscriber(): void
    {
        // als Text gelesen: die Subscriber-Klasse braucht Symfony (ohne Shopware-Autoloader nicht ladbar)
        $code = (string) file_get_contents(\dirname(__DIR__, 2) . '/src/Subscriber/ArtworkSubscriber.php');
        static::assertSame(1, preg_match('/const EVENTS = \[(.*?)\];/s', $code, $m));
        foreach (array_keys(TaskRules::PROBA_EVENTS) as $event) {
            static::assertTrue(str_contains($m[1], "'" . $event . "'"), $event);
        }
        static::assertSame(TaskRules::APPROVAL_MISSING, TaskRules::PROBA_EVENTS['proba.artwork.approval_reminders_exhausted']);
        static::assertSame(TaskRules::ARTWORK_MISSING, TaskRules::PROBA_EVENTS['proba.artwork.reminders_exhausted']);
    }

    public function testSnoozeNeedsFutureAndReason(): void
    {
        $now = new \DateTimeImmutable('2026-12-03T10:00:00+00:00');
        static::assertSame('2026-12-07T08:00:00+00:00', TaskRules::snoozeUntil('2026-12-07T09:00:00+01:00', 'Kunde ruft Montag zurück', $now)->format(\DATE_ATOM));
        foreach ([
            ['2026-12-07T09:00:00', ''],
            ['2026-12-07T09:00:00', null],
            ['', 'Grund'],
            [null, 'Grund'],
            ['kein Datum', 'Grund'],
            ['2026-12-03T10:00:00+00:00', 'Grund'],
            ['2026-12-01', 'Grund'],
        ] as [$until, $reason]) {
            $thrown = false;
            try {
                TaskRules::snoozeUntil($until, $reason, $now);
            } catch (\DomainException) {
                $thrown = true;
            }
            static::assertTrue($thrown, json_encode([$until, $reason]) ?: '');
        }
    }

    public function testMayHandleByAreaOrEditor(): void
    {
        $with = static fn (array $privileges): \Closure => static fn (string $p): bool => \in_array($p, $privileges, true);
        static::assertTrue(TaskRules::mayHandle('service', $with([OrdoAcl::EDITOR])));
        static::assertTrue(TaskRules::mayHandle('production', $with([OrdoAcl::EDITOR])));
        static::assertTrue(TaskRules::mayHandle('service', $with([OrdoAcl::SERVICE])));
        static::assertTrue(TaskRules::mayHandle('artwork', $with([OrdoAcl::ARTWORK])));
        static::assertSame(false, TaskRules::mayHandle('service', $with([OrdoAcl::ARTWORK, OrdoAcl::VIEWER])));
        static::assertSame(false, TaskRules::mayHandle('shipping', $with([OrdoAcl::PRODUCTION])));
        static::assertSame(false, TaskRules::mayHandle('unbekannt', $with([OrdoAcl::SERVICE])));
    }

    public function testReasonIsTrimmedAndCut(): void
    {
        static::assertSame(null, TaskRules::reason('  '));
        static::assertSame(null, TaskRules::reason(['x']));
        static::assertSame('Rückruf', TaskRules::reason(' Rückruf '));
        static::assertSame(TaskRules::MAX_REASON, mb_strlen((string) TaskRules::reason(str_repeat('ä', 900))));
    }

    public function testEveryOrdoRoleMayReadTasks(): void
    {
        static::assertContains('ld_ordo_task:read', OrdoAcl::PRIVILEGES[OrdoAcl::VIEWER]);
        foreach (OrdoAcl::ROLES as $name => [, $keys]) {
            static::assertContains('ld_ordo_task:read', OrdoAcl::expand($keys), $name);
        }
        $acl = (string) file_get_contents(\dirname(__DIR__, 2) . '/src/Resources/app/administration/src/module/ld-ordo/acl/index.js');
        static::assertTrue(str_contains($acl, "'ld_ordo_task:read'"), 'acl/index.js');
    }

    /**
     * Verdrahtung: Routen mit den Rechten aus 5.1, Proba lose, Tabelle beim Deinstallieren, Migration nach dem Archiv.
     */
    public function testWiring(): void
    {
        $root = \dirname(__DIR__, 2);
        $controller = (string) file_get_contents($root . '/src/Controller/Api/TaskController.php');
        foreach ([
            "'/api/_action/ld-ordo/task/{taskId}/done'" => "['ld_ordo_task:read']",
            "'/api/_action/ld-ordo/task/{taskId}/snooze'" => "['ld_ordo_task:read']",
            "'/api/_action/ld-ordo/task/{taskId}/restart-approval-reminders'" => "['ld_ordo.editor']",
        ] as $path => $acl) {
            static::assertSame(1, preg_match('/' . preg_quote($path, '/') . '.{0,120}' . preg_quote("'_acl' => " . $acl, '/') . '/s', $controller), $path);
        }

        $services = (string) file_get_contents($root . '/src/Resources/config/services.xml');
        static::assertTrue(str_contains($services, 'id="Lohndruckerei\\Proba\\Service\\Workflow\\ApprovalReminderService" on-invalid="null"'));
        static::assertTrue(str_contains($services, 'entity="ld_ordo_task"'));
        static::assertTrue(str_contains($services, 'Lohndruckerei\\Ordo\\Subscriber\\TaskSubscriber'));

        // zuerst löschen (Fremdschlüssel auf Akte und Position)
        $plugin = (string) file_get_contents($root . '/src/LdOrdo.php');
        static::assertSame(1, preg_match("/TABLES = \\[[^\\]]*'ld_ordo_task'[^\\]]*'ld_ordo_position'/", $plugin), 'ld_ordo_task vor ld_ordo_position');
        $migration = (string) file_get_contents($root . '/src/Migration/Migration1795000500Task.php');
        static::assertTrue(str_contains($migration, 'UNIQUE KEY `uniq.ld_ordo_task.open_key` (`open_key`)'));
        static::assertTrue(str_contains($migration, "IF(`status` = 'open'"));
    }
}
