<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Service\ComplaintInputException;
use Lohndruckerei\Ordo\Service\ComplaintRules as R;
use PHPUnit\Framework\TestCase;

/**
 * F29 a (Vertrag 1.10, 5.7): Regeln der Reklamation ohne Datenbank. Speichern, Historie und Routen prüft der
 * MySQL-Test (Wegwerf-Container).
 */
class ComplaintRulesTest extends TestCase
{
    public function testReferenceWithCounterInPrefix(): void
    {
        static::assertSame('REKLA_270001 - 1', R::reference('270001 - 1', 1));
        static::assertSame('REKLA2_270001 - 1', R::reference('270001 - 1', 2));
        static::assertSame('REKLA12_270001 - 3', R::reference('270001 - 3', 12));
        static::assertSame('REKLA_270001 - 2', R::number([
            ['reference' => 'REKLA_270001 - 3', 'positionIndex' => 3],
            ['reference' => 'REKLA_270001 - 2', 'positionIndex' => 2],
        ]), 'kleinste Pos.');
        $this->throws(fn () => R::reference('270001 - 1', 0), \InvalidArgumentException::class);
    }

    public function testTransitions(): void
    {
        static::assertSame(R::SUPPLIER_NOTIFIED, R::next(R::SUBMITTED, R::NOTIFY_SUPPLIER, ['supplierPositions' => true]));
        $this->throws(fn () => R::next(R::SUBMITTED, R::NOTIFY_SUPPLIER), \DomainException::class);
        static::assertSame(R::SUPPLIER_DECIDED, R::next(R::SUPPLIER_NOTIFIED, R::SUPPLIER_DECISION));
        static::assertSame(R::SUPPLIER_NOTIFIED, R::next(R::SUPPLIER_NOTIFIED, R::SUPPLIER_DECISION, ['allSuppliersAnswered' => false]), 'zweiter Lieferant fehlt noch');
        static::assertSame(R::IN_REVIEW, R::next(R::SUBMITTED, R::REVIEW));
        $this->throws(fn () => R::next(R::SUBMITTED, R::REVIEW, ['supplierPositions' => true]), \DomainException::class);
        static::assertSame(R::IN_REVIEW, R::next(R::SUBMITTED, R::REVIEW, ['supplierPositions' => true, 'reason' => 'telefonisch geklärt']));
        $this->throws(fn () => R::next(R::SUPPLIER_NOTIFIED, R::REVIEW), \DomainException::class);
        static::assertSame(R::WAITING_FOR_CUSTOMER, R::next(R::IN_REVIEW, R::REQUEST_INFO));
        static::assertSame(R::IN_REVIEW, R::next(R::WAITING_FOR_CUSTOMER, R::CUSTOMER_REPLY));
        $this->throws(fn () => R::next(R::WAITING_FOR_CUSTOMER, R::RESUME), \DomainException::class);
        static::assertSame(R::DECIDED, R::next(R::SUPPLIER_DECIDED, R::DECIDE, ['reason' => 'ok']));
        $this->throws(fn () => R::next(R::SUBMITTED, R::DECIDE, ['reason' => 'ok']), \DomainException::class);
        static::assertSame(R::EXECUTING, R::next(R::DECIDED, R::EXECUTE, ['resolution' => 'reproduction']));
        $this->throws(fn () => R::next(R::DECIDED, R::EXECUTE, ['resolution' => 'rejected']), \DomainException::class);
        static::assertSame(R::RESOLVED, R::next(R::DECIDED, R::FINISH));
        static::assertSame(R::RESOLVED, R::next(R::EXECUTING, R::FINISH));
        foreach (R::STATES as $state) {
            if ($state === R::RESOLVED) {
                $this->throws(fn () => R::next($state, R::RESOLVE, ['reason' => 'x']), \DomainException::class);
                continue;
            }
            static::assertSame(R::RESOLVED, R::next($state, R::RESOLVE, ['reason' => 'Kunde zieht zurück']));
            $this->throws(fn () => R::next($state, R::RESOLVE), \DomainException::class);
        }
        static::assertSame(R::IN_REVIEW, R::next(R::RESOLVED, R::REOPEN, ['reason' => 'neue Fotos']));
        $this->throws(fn () => R::next(R::IN_REVIEW, R::REOPEN, ['reason' => 'x']), \DomainException::class);
        $this->throws(fn () => R::next(R::IN_REVIEW, 'fly'), \DomainException::class);
    }

    public function testAllowedActions(): void
    {
        static::assertSame(['comment', 'update', 'review', 'resolve'], R::allowedActions(R::SUBMITTED));
        static::assertSame(['comment', 'update', 'notify_supplier', 'review', 'resolve'], R::allowedActions(R::SUBMITTED, ['supplierPositions' => true]));
        static::assertSame(['comment', 'update', 'supplier_decision', 'resolve'], R::allowedActions(R::SUPPLIER_NOTIFIED, ['supplierPositions' => true]));
        static::assertSame(['comment', 'update', 'notify_supplier', 'supplier_decision', 'resolve'], R::allowedActions(R::SUPPLIER_NOTIFIED, ['supplierPositions' => true, 'allSuppliersNotified' => false]));
        static::assertSame(['comment', 'update', 'request_info', 'decide', 'resolve'], R::allowedActions(R::IN_REVIEW));
        static::assertSame(['comment', 'update', 'resume', 'resolve'], R::allowedActions(R::WAITING_FOR_CUSTOMER));
        static::assertSame(['comment', 'update', 'resolve', 'replacement'], R::allowedActions(R::DECIDED, ['resolution' => 'reproduction']));
        static::assertSame(['comment', 'update', 'resolve'], R::allowedActions(R::EXECUTING, ['resolution' => 'reproduction', 'replacementRequested' => true]));
        static::assertSame(['comment', 'update', 'resolve', 'settle'], R::allowedActions(R::DECIDED, ['resolution' => 'credit_full']));
        static::assertSame(['comment', 'reopen'], R::allowedActions(R::RESOLVED));
    }

    public function testCustomerStatus(): void
    {
        static::assertSame('submitted', R::customerStatus(R::SUBMITTED, null));
        static::assertSame('in_review', R::customerStatus(R::SUPPLIER_NOTIFIED, null));
        static::assertSame('in_review', R::customerStatus(R::SUPPLIER_DECIDED, null));
        static::assertSame('in_review', R::customerStatus(R::IN_REVIEW, null));
        static::assertSame('waiting_for_customer', R::customerStatus(R::WAITING_FOR_CUSTOMER, null));
        static::assertSame('accepted', R::customerStatus(R::DECIDED, 'reproduction'));
        static::assertSame('rejected', R::customerStatus(R::DECIDED, 'rejected'));
        static::assertSame('accepted', R::customerStatus(R::EXECUTING, 'credit_full'));
        static::assertSame('resolved', R::customerStatus(R::RESOLVED, 'price_reduction'));
        static::assertSame('rejected', R::customerStatus(R::RESOLVED, 'rejected'));
        static::assertSame('resolved', R::customerStatus(R::RESOLVED, null), 'von Hand geschlossen');
    }

    public function testHolidays(): void
    {
        $h = \Lohndruckerei\Ordo\Service\HolidayRules::class;
        static::assertSame('2026-04-05', $h::easter(2026)->format('Y-m-d'));
        static::assertSame('2025-04-20', $h::easter(2025)->format('Y-m-d'));
        static::assertSame('2027-03-28', $h::easter(2027)->format('Y-m-d'));
        static::assertSame('2038-04-25', $h::easter(2038)->format('Y-m-d'), 'spätestes Ostern');
        static::assertSame([
            '2026-01-01' => 'new_year', '2026-04-03' => 'good_friday', '2026-04-06' => 'easter_monday', '2026-05-01' => 'labour_day',
            '2026-05-14' => 'ascension', '2026-05-25' => 'whit_monday', '2026-10-03' => 'german_unity', '2026-12-25' => 'christmas',
            '2026-12-26' => 'boxing_day',
        ], $h::holidays(2026), 'bundesweit (F32 a)');
        $by = $h::holidays(2026, 'BY');
        static::assertSame('epiphany', $by['2026-01-06'] ?? null);
        static::assertSame('corpus_christi', $by['2026-06-04'] ?? null, 'Fronleichnam = Ostern + 60');
        static::assertSame('all_saints', $by['2026-11-01'] ?? null);
        static::assertSame(false, isset($by['2026-10-31']), 'kein Reformationstag in Bayern');
        static::assertSame(false, isset($by['2026-08-15']), 'Bayern (z. B. Nürnberg) ohne Mariä Himmelfahrt');
        static::assertSame('assumption', $h::holidays(2026, 'BY_KATH')['2026-08-15'] ?? null, 'Bayern, katholische Gemeinde: mit 15.8.');
        static::assertSame('BY_KATH', $h::region(' by_kath '));
        static::assertSame('repentance', $h::holidays(2026, 'SN')['2026-11-18'] ?? null, 'Buß- und Bettag 2026');
        static::assertSame('repentance', $h::holidays(2028, 'SN')['2028-11-22'] ?? null, 'Buß- und Bettag am 22.11.');
        static::assertSame('womens_day', $h::holidays(2026, 'BE')['2026-03-08'] ?? null);
        static::assertSame('childrens_day', $h::holidays(2026, 'TH')['2026-09-20'] ?? null);
        static::assertSame('assumption', $h::holidays(2026, 'SL')['2026-08-15'] ?? null);
        static::assertSame(9, \count($h::holidays(2026, 'XX')), 'unbekanntes Land = bundesweit');

        static::assertSame('DE', $h::region(null));
        static::assertSame('DE', $h::region('xx'));
        static::assertSame('BY', $h::region(' by '));
        static::assertSame(['12-24', '12-31', '2026-12-28'], $h::extra("24.12., 31.12.\n2026-12-28; 31.02., quatsch, 2026-13-01"));
        static::assertSame(['01-02'], $h::extra('2.1'));
        static::assertSame([], $h::extra(null));

        static::assertTrue($h::isWorkday(new \DateTimeImmutable('2026-04-02')), 'Gründonnerstag');
        static::assertSame(false, $h::isWorkday(new \DateTimeImmutable('2026-04-03')), 'Karfreitag');
        static::assertSame(false, $h::isWorkday(new \DateTimeImmutable('2026-12-05')), 'Samstag');
        static::assertSame(false, $h::isWorkday(new \DateTimeImmutable('2026-12-24'), 'DE', ['12-24']), 'weiterer freier Tag jährlich');
        static::assertSame(false, $h::isWorkday(new \DateTimeImmutable('2026-12-28'), 'DE', ['2026-12-28']), 'einmalig');
        static::assertTrue($h::isWorkday(new \DateTimeImmutable('2027-12-28'), 'DE', ['2026-12-28']), 'einmalig nur im Jahr');
    }

    public function testDeadlineHolidays(): void
    {
        // Beispiel aus Runde 27 (F32): Ware Mittwoch vor Ostern, Druckfehler 2 Werktage → nicht Karfreitag, sondern Di 7.4.
        static::assertSame('2026-04-07', R::deadline('print_error', '2026-04-01'), 'Ostern (Hilfetext)');
        static::assertSame('2026-04-02', R::deadline('transport_damage', '2026-04-01'));
        static::assertSame('2026-04-07', R::deadline('transport_damage', '2026-04-02'), 'Do vor Ostern + 1 → Di');
        static::assertSame('2026-12-28', R::deadline('print_error', '2026-12-23'), 'Weihnachten: Do 24. zählt, 25.–27. nicht, Mo 28.');
        static::assertSame('2026-12-30', R::deadline('print_error', '2026-12-23', 1, 2, 'DE', ['12-24', '12-31', '2026-12-28']), 'Hilfetext weitere freie Tage');
        static::assertSame('2026-06-03', R::deadline('print_error', '2026-06-01'), 'Fronleichnam bundesweit Werktag');
        static::assertSame('2026-06-05', R::deadline('print_error', '2026-06-02', 1, 2, 'BY'), 'Bayern: Fronleichnam 4.6. frei');
        static::assertSame('2026-05-15', R::deadline('print_error', '2026-05-12'), 'Himmelfahrt 14.5.');
    }

    public function testDeadline(): void
    {
        static::assertSame('2026-12-08', R::deadline('print_error', '2026-12-04'), 'Vertrag: Fr 4.12. + 2 Werktage = Di 8.12.');
        static::assertSame('2026-12-07', R::deadline('transport_damage', '2026-12-04'), 'Transport: 1 Werktag');
        static::assertSame('2026-12-08', R::deadline('wrong_item', '2026-12-04'));
        static::assertSame('2026-12-08', R::deadline('wrong_config', '2026-12-04'));
        static::assertSame('2026-12-08', R::deadline('wrong_quantity', '2026-12-04'));
        static::assertSame('2026-12-08', R::deadline('print_error', '2026-12-05'), 'Sa: Mo 7., Di 8.');
        static::assertSame('2026-12-03', R::deadline('print_error', '2026-12-01'));
        static::assertSame('2026-12-11', R::deadline('print_error', '2026-12-04', 1, 5));
        static::assertSame(null, R::deadline('other', '2026-12-04'));
        static::assertSame(null, R::deadline('neu_unbekannt', '2026-12-04'));
        static::assertSame('2026-12-08', R::deadline('print_error', '2026-12-04T10:00:00+01:00'));
        $this->throws(fn () => R::deadline('print_error', '4.12.2026'), \InvalidArgumentException::class);
        $this->throws(fn () => R::deadline('print_error', '2026-02-30'), \InvalidArgumentException::class);

        $tz = new \DateTimeZone('Europe/Berlin');
        static::assertSame(false, R::late('2026-12-08', new \DateTimeImmutable('2026-12-08 23:59:00', $tz)));
        static::assertSame(true, R::late('2026-12-08', new \DateTimeImmutable('2026-12-09 00:00:30', $tz)));
        static::assertSame(true, R::late('2026-12-08', new \DateTimeImmutable('2026-12-08 23:30:00', new \DateTimeZone('UTC'))), '00:30 deutsche Zeit');
        static::assertSame(false, R::late(null, new \DateTimeImmutable('2030-01-01')));
    }

    public function testAmounts(): void
    {
        static::assertSame(['net' => 100.0, 'gross' => 119.0], R::amounts(100, null, 200.0, 238.0));
        static::assertSame(['net' => 100.0, 'gross' => 119.0], R::amounts(null, '119.00', 200.0, 238.0));
        static::assertSame(['net' => 10.0, 'gross' => 11.3], R::amounts(10, null, 100.0, 113.0), 'gemischte Steuersätze anteilig');
        static::assertSame(null, R::amounts(null, '', 1.0, 1.0));
        $this->throws(fn () => R::amounts(1, 1, 1.0, 1.0), \InvalidArgumentException::class);
        $this->throws(fn () => R::amounts('abc', null, 1.0, 1.0), \InvalidArgumentException::class);
        static::assertSame(['net' => 5.0, 'gross' => 5.0], R::amounts(5, null, 0.0, 0.0), 'ohne Positionswert 1:1');

        static::assertSame(['net' => 1.5, 'gross' => 1.79, 'currency' => 'EUR'], R::money(1.5, 1.79, 'EUR'));
        static::assertSame(null, R::money(null, null, 'EUR'));

        $v = R::valueFor('price_reduction', ['net' => 10.0, 'gross' => 11.9], null, 119.0);
        static::assertSame(['net' => 10.0, 'gross' => 11.9], $v['amounts']);
        static::assertSame(['amounts' => null, 'percent' => 20.0], R::valueFor('price_reduction', null, 20, 119.0));
        $this->throws(fn () => R::valueFor('price_reduction', null, null, 119.0), \InvalidArgumentException::class);
        $this->throws(fn () => R::valueFor('price_reduction', ['net' => 1.0, 'gross' => 1.19], 5, 119.0), \InvalidArgumentException::class);
        $this->throws(fn () => R::valueFor('price_reduction', null, 101, 119.0), \InvalidArgumentException::class);
        $this->throws(fn () => R::valueFor('price_reduction', ['net' => 200.0, 'gross' => 238.0], null, 119.0), \InvalidArgumentException::class);
        $this->throws(fn () => R::valueFor('credit_full', null, 10, 119.0), \InvalidArgumentException::class);
        static::assertSame(['amounts' => null, 'percent' => null], R::valueFor('reproduction', null, null, 119.0));
    }

    public function testPositionsAndTexts(): void
    {
        $available = ['aa' => ['quantity' => 500, 'complained' => 100], 'bb' => ['quantity' => 10, 'complained' => 0]];
        static::assertSame(['aa' => 400, 'bb' => 1], R::positions([['positionId' => 'AA', 'quantity' => 400], ['positionId' => 'bb', 'quantity' => 1]], $available));
        $this->throws(fn () => R::positions([['positionId' => 'aa', 'quantity' => 401]], $available), \InvalidArgumentException::class);
        $this->throws(fn () => R::positions([['positionId' => 'cc', 'quantity' => 1]], $available), \InvalidArgumentException::class);
        $this->throws(fn () => R::positions([['positionId' => 'bb', 'quantity' => 0]], $available), \InvalidArgumentException::class);
        $this->throws(fn () => R::positions([['positionId' => 'bb', 'quantity' => 1], ['positionId' => 'bb', 'quantity' => 1]], $available), \InvalidArgumentException::class);
        $this->throws(fn () => R::positions([], $available), \InvalidArgumentException::class);

        static::assertSame('Text', R::text('  Text ', 'description'));
        static::assertSame(null, R::text('  ', 'note', false));
        $this->throws(fn () => R::text('', 'description'), \InvalidArgumentException::class);
        $this->throws(fn () => R::text(str_repeat('x', 5001), 'description'), \InvalidArgumentException::class);
        static::assertSame('wrong_config', R::key('wrong_config', R::PROBLEM_TYPES, 'problemType'));
        $this->throws(fn () => R::key('wrong', R::PROBLEM_TYPES, 'problemType'), \InvalidArgumentException::class);
        static::assertSame(null, R::key(null, R::PROPOSAL_TYPES, 'proposal', false));
    }

    public function testFiles(): void
    {
        static::assertSame('jpg', R::fileType("\xFF\xD8\xFF\xE0\x00\x10JFIF"));
        static::assertSame('png', R::fileType("\x89PNG\r\n\x1A\n\x00\x00"));
        static::assertSame('pdf', R::fileType('%PDF-1.7 ...'));
        static::assertSame('heic', R::fileType("\x00\x00\x00\x18ftypheic\x00\x00"));
        static::assertSame('heic', R::fileType("\x00\x00\x00\x18ftypmif1\x00\x00"));
        static::assertSame(null, R::fileType("\x00\x00\x00\x18ftypisom\x00\x00"), 'MP4 nicht');
        static::assertSame(null, R::fileType('<svg>'));
        static::assertSame(null, R::fileType('GIF89a'));

        static::assertSame(['fileName' => 'foto.HEIC', 'size' => 15 * 1024 * 1024, 'chunks' => 3], R::uploadPlan('foto.HEIC', 15 * 1024 * 1024));
        static::assertSame(['fileName' => 'a_b.jpg', 'size' => 1, 'chunks' => 1], R::uploadPlan('a/b.jpg', 1));
        $this->throws(fn () => R::uploadPlan('foto.jpg', 20 * 1024 * 1024 + 1), \LengthException::class);
        $this->throws(fn () => R::uploadPlan('foto.gif', 10), \UnexpectedValueException::class);
        $this->throws(fn () => R::uploadPlan('foto.jpg', 0), \InvalidArgumentException::class);

        R::assertFileCount(1, 0, true);
        R::assertFileCount(0, 0, false);
        R::assertFileCount(10, 20, true);
        $this->throws(fn () => R::assertFileCount(0, 0, true), \InvalidArgumentException::class);
        $this->throws(fn () => R::assertFileCount(11, 0, false), \InvalidArgumentException::class);
        $this->throws(fn () => R::assertFileCount(10, 21, false), \InvalidArgumentException::class);
        static::assertTrue(R::suppliersDone(['s1', 's2', 's1'], ['s1' => ['sentAt' => 'x'], 's2' => ['sentAt' => 'y']], 'sentAt'));
        static::assertSame(false, R::suppliersDone(['s1', 's2'], ['s1' => ['sentAt' => 'x']], 'sentAt'));
    }

    private function throws(callable $call, string $class): void
    {
        try {
            $call();
        } catch (\Throwable $e) {
            static::assertSame($class, $e instanceof $class ? $class : $e::class);

            return;
        }
        static::assertSame($class, 'keine Ausnahme');
    }

    /** Vertrag 1.16 (5.7.13a): Code und Feld an Eingabefehlern, Regel „reklamierbar“. */
    public function testInputCodes(): void
    {
        $code = static function (callable $call): array {
            try {
                $call();
            } catch (ComplaintInputException $e) {
                return [$e->getErrorCode(), $e->getField()];
            }

            return ['keine Ausnahme', null];
        };
        static::assertSame([ComplaintInputException::REQUIRED, 'description'], $code(fn () => R::text('  ', 'description')));
        static::assertSame([ComplaintInputException::INVALID_VALUE, 'problemType'], $code(fn () => R::key('x', ['a'], 'problemType')));
        static::assertSame([ComplaintInputException::REQUIRED, 'receivedAt'], $code(fn () => R::date(null, 'receivedAt')));
        static::assertSame([ComplaintInputException::INVALID_VALUE, 'receivedAt'], $code(fn () => R::date('2026-02-30', 'receivedAt')));
        $available = ['aa' => ['quantity' => 2, 'complained' => 1]];
        static::assertSame([ComplaintInputException::POSITION_UNKNOWN, 'positions.1.positionId'], $code(fn () => R::positions([['positionId' => 'aa', 'quantity' => 1], ['positionId' => 'bb', 'quantity' => 1]], $available)));
        static::assertSame([ComplaintInputException::QUANTITY_INVALID, 'positions.0.quantity'], $code(fn () => R::positions([['positionId' => 'aa', 'quantity' => 2]], $available)));
        static::assertSame([ComplaintInputException::UPLOAD_MISSING, 'uploadIds'], $code(fn () => R::assertFileCount(0, 0, true)));
        $e = new ComplaintInputException('x', ComplaintInputException::REQUIRED, 'a');
        static::assertSame('b', $e->withField('b')->getField());
        static::assertSame(true, $e instanceof \InvalidArgumentException);

        static::assertSame(null, R::notComplainableReason('shipped', null, null, 2, 1));
        static::assertSame(null, R::notComplainableReason('in_production', 'shipping_partially_shipped', 'shipping', 2, 0));
        static::assertSame(null, R::notComplainableReason('ready', 'done_archived', 'done', 1, 0));
        static::assertSame(R::NOT_SHIPPED, R::notComplainableReason('ready', 'shipping_packing', 'shipping', 1, 0));
        static::assertSame(R::NOT_SHIPPED, R::notComplainableReason('released', null, null, 1, 0));
        static::assertSame(R::NOT_COMPLAINABLE_CANCELLED, R::notComplainableReason('cancelled', 'shipping_shipped', 'shipping', 1, 0));
        static::assertSame(R::FULLY_COMPLAINED, R::notComplainableReason('delivered', null, null, 3, 3));
    }

    public function testCustomerIsoDates(): void
    {
        if (!class_exists(\Doctrine\DBAL\Connection::class)) {
            static::markTestSkipped('braucht Shopware (Doctrine)');
        }
        $iso = [\Lohndruckerei\Ordo\Service\ComplaintCustomerService::class, 'iso'];
        static::assertSame('2026-12-09T13:04:48+00:00', $iso('2026-12-09 13:04:48.381'));
        static::assertSame('2026-12-09T13:04:48+00:00', $iso('2026-12-09T13:04:48+00:00'));
        static::assertSame(null, $iso(null));
        static::assertSame(null, $iso(''));
    }
}
