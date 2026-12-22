<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Service\ComplaintExecutionRules as X;
use Lohndruckerei\Ordo\Service\StageEvents;
use Lohndruckerei\Ordo\Subscriber\ComplaintSubscriber;
use PHPUnit\Framework\TestCase;

/**
 * F29 a Commit 4 (Vertrag 1.10, 5.7.6–5.7.8): Regeln der losen Aufrufe ohne Datenbank und ohne die anderen Plugins.
 * Den Ablauf mit nachgebauten LieferLotse/Opus/Pecunia/Vectura prüft der MySQL-Test.
 */
class ComplaintExecutionTest extends TestCase
{
    private const S1 = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa1';
    private const L1 = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb1';
    private const L2 = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb2';
    private const C = 'cccccccccccccccccccccccccccccccc';

    public function testNotifyRequestOnlyOwnPositions(): void
    {
        $r = X::notifyRequest($this->row(), $this->positions(), strtoupper(self::S1), self::C, 'o1', ' bitte bis Freitag ', ['m1']);
        static::assertSame(['supplierId', 'orderId', 'reference', 'complaintId', 'positions', 'problemType', 'text', 'mediaIds', 'deadline'], array_keys($r));
        static::assertSame(self::S1, $r['supplierId']);
        static::assertSame('REKLA_270001 - 2', $r['reference'], 'Referenz der ersten Position dieses Lieferanten');
        static::assertSame([['orderLineItemId' => self::L2, 'quantity' => 3, 'positionReference' => '270001 - 2', 'label' => 'Banner']], $r['positions']);
        static::assertSame("Farbe zu blass\n\nbitte bis Freitag", $r['text'], 'Beschreibung des Kunden plus Hinweis');
        static::assertSame('2026-12-08', $r['deadline']);
        static::assertSame('wrong_config', $r['problemType'], 'Schlüssel unverändert (LieferLotse ab 0.22.1)');
        $this->throws(fn () => X::notifyRequest($this->row(), $this->positions(), 'ffffffffffffffffffffffffffffffff', self::C, 'o1', null, []), \InvalidArgumentException::class);
    }

    public function testNoticeMediaLimit(): void
    {
        $media = [['id' => 'M1', 'size' => 10 * 1024 * 1024, 'mimeType' => 'image/jpeg'], ['id' => 'm2', 'size' => 6 * 1024 * 1024, 'mimeType' => 'image/jpeg']];
        $this->throws(fn () => X::noticeMedia(null, $media), \InvalidArgumentException::class);
        static::assertSame(['m1'], X::noticeMedia(['M1'], $media), 'Auswahl');
        static::assertSame([], X::noticeMedia([], $media), 'ohne Fotos');
        $this->throws(fn () => X::noticeMedia(['fremd'], $media), \InvalidArgumentException::class);
        static::assertSame(['m2'], X::noticeMedia(null, [$media[1]]));
    }

    public function testReplacementValues(): void
    {
        $p = $this->positions()[0];
        $v = X::replacementRequested($this->row(), $p, self::C, 'o1', 'e1', null, null, '2026-12-07T10:00:00+00:00');
        static::assertSame(['eventId', 'complaintId', 'complaintNumber', 'orderId', 'orderLineItemId', 'positionNumber', 'baseNumber', 'reference', 'counter', 'quantity', 'reason', 'problemType', 'target', 'dueDate', 'requestedAt'], array_keys($v));
        static::assertSame('270001 - 1', $v['baseNumber']);
        static::assertSame('REKLA_270001 - 1', $v['reference'], 'Opus übernimmt sie als jobNumber');
        static::assertSame(5, $v['quantity']);
        static::assertSame('Druck fehlerhaft', $v['reason'], 'Grund der Entscheidung');
        static::assertSame('internal', $v['target']);
        static::assertSame(['eventId', 'complaintId', 'orderLineItemId', 'reference', 'reason'], array_keys(X::replacementCancelled($p, self::C, 'e2', 'neu entschieden')));
        static::assertTrue(X::replacementOpen(['requestedAt' => 'x']));
        static::assertTrue(!X::replacementOpen(['requestedAt' => 'x', 'shippedAt' => 'y']));
        static::assertTrue(!X::replacementOpen(['requestedAt' => 'x', 'cancelledAt' => 'y']));
        static::assertTrue(!X::replacementOpen(null));
        static::assertTrue(X::replacementActive(['requestedAt' => 'x', 'shippedAt' => 'y']));
    }

    /** 1.38.2 (Testtag R-1): Ersatz nach „Job fertig“ versandbereit, Zeile für replacementsReady. */
    public function testReadyReplacement(): void
    {
        static::assertTrue(X::replacementReady(['requestedAt' => 'x', 'readyAt' => 'y']));
        static::assertTrue(!X::replacementReady(['requestedAt' => 'x']), 'noch in Produktion');
        static::assertTrue(!X::replacementReady(['readyAt' => 'y', 'shippedAt' => 'z']), 'schon versendet');
        static::assertTrue(!X::replacementReady(['readyAt' => 'y', 'cancelledAt' => 'z']), 'zurückgenommen');
        $row = ['complaintId' => 'c1', 'complaintNumber' => 'REKLA_2610019 - 1', 'state' => 'executing', 'orderId' => 'o1', 'orderNumber' => '2610019',
            'orderLineItemId' => 'l1', 'positionNumber' => '2610019 - 1', 'reference' => 'REKLA_2610019 - 1', 'label' => 'Aufkleber', 'quantity' => '1',
            'replacement' => json_encode(['jobNumber' => 'REKLA_2610019 - 1', 'dueDate' => '2027-01-07', 'readyAt' => '2026-12-20T17:48:17+00:00'])];
        $ready = X::readyReplacement($row);
        static::assertSame(['complaintId', 'complaintNumber', 'orderId', 'orderNumber', 'orderLineItemId', 'positionNumber', 'reference', 'label', 'quantity', 'readyAt', 'dueDate'], array_keys($ready));
        static::assertSame(1, $ready['quantity']);
        static::assertSame('2027-01-07', $ready['dueDate']);
        static::assertSame(null, X::readyReplacement(['state' => 'resolved'] + $row), 'Reklamation erledigt');
        static::assertSame(null, X::readyReplacement(['replacement' => json_encode(['jobNumber' => 'x'])] + $row), 'nicht fertig');
    }

    public function testRefundReleaseUrl(): void
    {
        static::assertSame('#/ld/pecunia/settlement?state=pending&complaint=REKLA_270001%20-%202', X::refundReleaseUrl('REKLA_270001 - 2', 'pending'));
        static::assertSame('#/ld/pecunia/settlement?state=failed&complaint=REKLA2_270001%20-%202', X::refundReleaseUrl(' REKLA2_270001 - 2 ', 'failed'));
        static::assertSame('#/ld/pecunia/settlement?state=pending&complaint=A%26B%2FC', X::refundReleaseUrl('A&B/C', null), 'URL-kodiert');
        static::assertSame(null, X::refundReleaseUrl(null, 'pending'));
        static::assertSame(null, X::refundReleaseUrl('  ', 'pending'));
        static::assertSame('ld.pecunia.settlement', X::RELEASE_ROUTE);
    }

    public function testSettleArgs(): void
    {
        $row = ['resolution' => 'price_reduction', 'decision_amount_gross' => '23.80', 'decision_percent' => null] + $this->row();
        $a = X::settleArgs($row, $this->positions());
        static::assertSame('price_reduction', $a['type']);
        static::assertSame(23.8, $a['amount']);
        static::assertSame(null, $a['percent']);
        static::assertSame([['orderLineItemId' => self::L1, 'quantity' => 5], ['orderLineItemId' => self::L2, 'quantity' => 3]], $a['positions']);
        static::assertSame('REKLA_270001 - 1', $a['complaintNumber']);
        $p = X::settleArgs(['decision_percent' => '10.00'] + $row, $this->positions());
        static::assertSame([null, 10.0], [$p['amount'], $p['percent']], 'genau eines von amount/percent');
        $f = X::settleArgs(['resolution' => 'credit_full', 'decision_amount_gross' => '99'] + $row, $this->positions());
        static::assertSame([null, null], [$f['amount'], $f['percent']], 'credit_full ohne Betrag');
        static::assertSame(null, X::settleArgs(['resolution' => 'reproduction'] + $row, []));
        static::assertSame(null, X::settleArgs(['resolution' => 'rejected'] + $row, []));
    }

    public function testRefundCompletedTakesMethod(): void
    {
        $pending = X::settlement(['refund' => 'transfer_pending', 'refundState' => 'pending', 'amountGross' => 11.9], 'vorher');
        $done = X::refundCompleted($pending, 'transfer', 'jetzt');
        static::assertSame('transfer', $done['refund'], 'aus transfer_pending wird transfer (Pecunia-Hinweis REKLA2_10006)');
        static::assertSame('done', $done['refundState']);
        static::assertSame('transfer', $done['refundMethod']);
        static::assertSame('jetzt', $done['refundedAt']);
        static::assertSame(11.9, $done['amountGross'], 'übrige Felder bleiben');
        static::assertSame('mollie', X::refundCompleted(['refund' => 'mollie', 'refundState' => 'pending'], 'mollie', 'x')['refund']);
        static::assertSame('transfer_pending', X::refundCompleted(['refund' => 'transfer_pending'], null, 'x')['refund'], 'ohne method bleibt refund');
        static::assertSame('offset', X::refundCompleted(['refund' => 'offset'], 'fremd', 'x')['refund'], 'unbekannte method ändert refund nicht');
        static::assertTrue(X::finished('price_reduction', [], X::refundCompleted($pending, 'transfer', 'x')));
    }

    public function testAutomaticReason(): void
    {
        static::assertSame('Regulierung gebucht (Pecunia)', X::automaticReason('execute', 'settle'));
        static::assertSame('Regulierung gebucht (Pecunia)', X::automaticReason('execute', 'pecunia.complaint.settled'));
        static::assertSame('Ausführung gestartet', X::automaticReason('execute', 'irgendwas'));
        static::assertSame('Erstattung erledigt (Pecunia)', X::automaticReason('finish', 'pecunia.refund.completed'));
        static::assertSame('Regulierung erledigt (Pecunia)', X::automaticReason('finish', 'settle'));
        static::assertSame('Ersatz versendet (Vectura)', X::automaticReason('finish', StageEvents::VECTURA_SHIPPED));
        static::assertSame('Ersatz versendet (Lieferant)', X::automaticReason('finish', 'supplier_reply'));
        static::assertSame('Alle Ausführungen erledigt', X::automaticReason('finish', 'opus.job.finished'));
    }

    public function testSettlementAndFinished(): void
    {
        $s = X::settlement(['documentId' => 'ABC', 'documentNumber' => 'GS-1', 'amountGross' => '23.8', 'refund' => 'mollie', 'refundState' => 'pending', 'fremd' => 1], 'now');
        static::assertSame('abc', $s['documentId']);
        static::assertSame(23.8, $s['amountGross']);
        static::assertTrue(!isset($s['fremd']));
        static::assertSame('done', X::settlement([], 'now')['refundState'], 'ohne Angabe erledigt');
        static::assertTrue(X::sameSettlement($s, ['settledAt' => 'später'] + $s));
        static::assertTrue(!X::sameSettlement($s, ['refundState' => 'done'] + $s));

        static::assertTrue(X::finished('price_reduction', [], ['refundState' => 'done']));
        static::assertTrue(!X::finished('price_reduction', [], ['refundState' => 'pending']));
        static::assertTrue(!X::finished('credit_full', [], null));
        $shipped = ['replacement' => ['requestedAt' => 'x', 'shippedAt' => 'y']];
        $open = ['replacement' => ['requestedAt' => 'x']];
        $cancelled = ['replacement' => ['requestedAt' => 'x', 'cancelledAt' => 'y']];
        static::assertTrue(X::finished('reproduction', [$shipped, $cancelled, ['replacement' => null]], null), 'zurückgenommene zählen nicht');
        static::assertTrue(!X::finished('reproduction', [$shipped, $open], null));
        static::assertTrue(!X::finished('reproduction', [$cancelled], null), 'ohne Ersatz nicht fertig');
        static::assertTrue(!X::finished('rejected', [], null));
    }

    public function testComplaintEventsAreNotPositionStages(): void
    {
        static::assertSame(self::C, X::complaintIdOf(['complaintId' => strtoupper(self::C)]));
        static::assertSame(null, X::complaintIdOf(['shipmentGroup' => ['complaintId' => self::C]]), 'U-2: keine Sendungsgruppen mehr');
        static::assertSame(null, X::complaintIdOf(['complaintId' => null]));
        static::assertSame(null, X::complaintIdOf(['complaintId' => 'kaputt']));

        $job = ['name' => 'opus.job.started', 'lineItemIds' => [self::L1], 'jobId' => self::S1, 'statusKey' => 'in_production'];
        static::assertTrue(StageEvents::read('opus.job.started', self::event(['opus' => $job])) !== null, 'normaler Job setzt Stand');
        static::assertSame(null, StageEvents::read('opus.job.started', self::event(['opus' => $job + ['complaintId' => self::C, 'kind' => 'REKLA']])), 'REKLA-Job nicht');
        $shipment = new class(['shipmentId' => self::S1, 'lineItems' => [['orderLineItemId' => self::L1, 'quantity' => 5]], 'complaintId' => self::C]) {
            public function __construct(private readonly array $p)
            {
            }

            public function getKey(): string
            {
                return 'ld_vectura.shipment.shipped';
            }

            public function getPayload(): array
            {
                return $this->p;
            }
        };
        static::assertSame(null, StageEvents::read(StageEvents::VECTURA_EVENT_CLASS, $shipment), 'Ersatzsendung setzt keinen Stand');
    }

    public function testSubscriberReadsNamesOnly(): void
    {
        if (!interface_exists(\Symfony\Component\EventDispatcher\EventSubscriberInterface::class)) {
            static::markTestSkipped('braucht Symfony (EventSubscriberInterface)');
        }
        $events = ComplaintSubscriber::getSubscribedEvents();
        foreach ([...ComplaintSubscriber::OPUS, ...ComplaintSubscriber::PECUNIA, StageEvents::VECTURA_EVENT_CLASS, ComplaintSubscriber::VECTURA_DAMAGE_CLASS] as $name) {
            static::assertTrue(isset($events[$name]), $name);
        }
        static::assertSame(['complaintId' => self::C, 'x' => 1], ComplaintSubscriber::values(self::event(['complaintId' => self::C, 'x' => 1])), 'Pecunia flach');
        static::assertSame(['complaintId' => self::C], ComplaintSubscriber::values(self::event(['damage' => ['complaintId' => self::C]])), 'eine Ebene tiefer');
        static::assertSame([], ComplaintSubscriber::values(new \stdClass()));
    }

    public function testDamageReportsAndShipments(): void
    {
        $one = X::addDamageReport([], ['eventId' => 'e1', 'shipmentId' => 's1', 'carrierReference' => 'DHL-1', 'reportedAt' => '2026-12-09']);
        static::assertSame(1, \count($one));
        static::assertSame('DHL-1', $one[0]['carrierReference']);
        static::assertSame(null, X::addDamageReport($one, ['eventId' => 'e1']), 'Duplikat an der eventId');
        static::assertSame(2, \count(X::addDamageReport($one, ['eventId' => 'e2'])), 'erneut gemeldet');
        $shipments = [
            ['shipmentId' => 'S1', 'status' => 'shipped', 'lineItems' => [['orderLineItemId' => self::L1]]],
            ['shipmentId' => 's2', 'status' => 'cancelled', 'lineItems' => [['orderLineItemId' => self::L1]]],
            ['shipmentId' => 's3', 'status' => 'shipped', 'lineItems' => [['orderLineItemId' => self::L2]]],
        ];
        static::assertSame(['s1'], X::damageShipmentIds($shipments, [self::L1]));
        static::assertSame([], X::damageShipmentIds($shipments, ['zzz']));
    }

    /** @return array<string, mixed> */
    private function row(): array
    {
        return ['number' => 'REKLA_270001 - 1', 'description' => 'Farbe zu blass', 'problem_type' => 'wrong_config', 'deadline_at' => '2026-12-08',
            'decision_reason' => 'Druck fehlerhaft', 'resolution' => null, 'decision_amount_gross' => null, 'decision_percent' => null];
    }

    /** @return list<array<string, mixed>> */
    private function positions(): array
    {
        return [
            ['id' => 'p1', 'orderLineItemId' => self::L1, 'reference' => 'REKLA_270001 - 1', 'counter' => 1, 'positionNumber' => '270001 - 1', 'label' => 'Flyer', 'quantity' => 5, 'target' => 'internal', 'supplierId' => null],
            ['id' => 'p2', 'orderLineItemId' => self::L2, 'reference' => 'REKLA_270001 - 2', 'counter' => 1, 'positionNumber' => '270001 - 2', 'label' => 'Banner', 'quantity' => 3, 'target' => 'supplier', 'supplierId' => self::S1],
        ];
    }

    private static function event(array $values): object
    {
        return new class($values) {
            public function __construct(private readonly array $values)
            {
            }

            public function getValues(): array
            {
                return $this->values;
            }
        };
    }

    private function throws(callable $fn, string $class): void
    {
        try {
            $fn();
        } catch (\Throwable $e) {
            static::assertTrue($e instanceof $class, $e::class . ': ' . $e->getMessage());

            return;
        }
        static::assertTrue(false, 'keine Ausnahme');
    }
}
