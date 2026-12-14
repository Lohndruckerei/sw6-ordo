<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Archive\ArchivePath;
use Lohndruckerei\Ordo\Archive\ArchiveRetention;
use Lohndruckerei\Ordo\Archive\ArchiveService;
use Lohndruckerei\Ordo\Service\OrdoAcl;
use PHPUnit\Framework\TestCase;

/**
 * Ordo Archiv (KONZEPT 8a, INTEGRATION „Ordo Archiv (Q21)“): Pfad, Eingaben, Prüfsumme, Aufbewahrung, Recht.
 */
class ArchiveTest extends TestCase
{
    private const SOURCES = ['proba', 'opus', 'ordo'];
    private const ORDER = '0190a1b2c3d4e5f60718293a4b5c6d7e';
    private const ITEM = '0190a1b2c3d4e5f60718293a4b5c6d7f';

    public function testPathFollowsKonzept(): void
    {
        static::assertSame('2026/10006/1/2_Flyer A5 4-4.pdf', ArchivePath::build(2026, '10006', '1', 2, 'Flyer A5 4-4.pdf'));
        // keine Verzeichnisse aus Dateinamen oder Nummern
        static::assertSame('2026/10_06/_/1_passwd', ArchivePath::build(2026, '10/06', '..', 1, '../../etc/passwd'));
        static::assertSame('Bericht_v2_.pdf', ArchivePath::fileName('Bericht:v2?.pdf'));
        static::assertSame('Prüfbogen.pdf', ArchivePath::fileName('C:\\Daten\\Prüfbogen.pdf'));
        static::assertSame('datei', ArchivePath::fileName(' .. '));
        static::assertTrue(mb_strlen(ArchivePath::fileName(str_repeat('a', 300) . '.pdf')) <= 150);
        static::assertTrue(str_ends_with(ArchivePath::fileName(str_repeat('a', 300) . '.pdf'), '.pdf'));
    }

    public function testAlternativePathNeverOverwrites(): void
    {
        $sha = str_repeat('ab', 32);
        static::assertSame('2026/10006/1/1_Flyer-abababab.pdf', ArchivePath::alternative('2026/10006/1/1_Flyer.pdf', $sha));
        static::assertSame('2026/10006/1/1_Flyer-abababab', ArchivePath::alternative('2026/10006/1/1_Flyer', $sha));
        static::assertSame('2026/100.06/1/1_Flyer-abababab', ArchivePath::alternative('2026/100.06/1/1_Flyer', $sha));
    }

    public function testNormalize(): void
    {
        $file = ArchivePath::normalize([
            'orderId' => strtoupper(self::ORDER), 'lineItemId' => self::ITEM, 'source' => 'Proba', 'kind' => 'artwork',
            'version' => '3', 'name' => ' Flyer.pdf ', 'sha256' => strtoupper(hash('sha256', 'x')), 'mimeType' => 'application/pdf',
        ], self::SOURCES);
        static::assertSame([
            'orderId' => self::ORDER, 'lineItemId' => self::ITEM, 'source' => 'proba', 'kind' => 'artwork', 'version' => 3,
            'name' => 'Flyer.pdf', 'sha256' => hash('sha256', 'x'), 'mimeType' => 'application/pdf',
        ], $file);
        static::assertSame(1, ArchivePath::normalize(['orderId' => self::ORDER, 'lineItemId' => self::ITEM, 'source' => 'opus', 'kind' => 'job_sheet', 'name' => 'a.pdf', 'sha256' => hash('sha256', 'x')], self::SOURCES)['version']);
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>}>
     */
    public static function invalidFiles(): iterable
    {
        $ok = ['orderId' => self::ORDER, 'lineItemId' => self::ITEM, 'source' => 'proba', 'kind' => 'artwork', 'version' => 1, 'name' => 'a.pdf', 'sha256' => hash('sha256', 'x')];
        yield 'ohne Bestellung' => [['orderId' => null] + $ok];
        yield 'Position keine ID' => [['lineItemId' => 'abc'] + $ok];
        yield 'fremde Herkunft' => [['source' => 'mensura'] + $ok];
        yield 'Art mit Leerzeichen' => [['kind' => 'art work'] + $ok];
        yield 'Version 0' => [['version' => 0] + $ok];
        yield 'ohne Name' => [['name' => '  '] + $ok];
        yield 'sha256 zu kurz' => [['sha256' => 'abc'] + $ok];
    }

    /**
     * @dataProvider invalidFiles
     *
     * @param array<string, mixed> $file
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalidFiles')]
    public function testNormalizeRejects(array $file): void
    {
        $thrown = false;
        try {
            ArchivePath::normalize($file, self::SOURCES);
        } catch (\InvalidArgumentException) {
            $thrown = true;
        }
        static::assertTrue($thrown);
    }

    public function testCopyAndVerify(): void
    {
        $content = str_repeat('Druckdaten ', 200000); // > 1 Block
        $stream = fopen('php://memory', 'w+b');
        fwrite($stream, $content);
        rewind($stream);
        [$temp, $size] = ArchiveService::copyAndVerify($stream, strtoupper(hash('sha256', $content)));
        static::assertSame(\strlen($content), $size);
        static::assertSame($content, stream_get_contents($temp));
        fclose($temp);

        rewind($stream);
        $thrown = false;
        try {
            ArchiveService::copyAndVerify($stream, hash('sha256', 'anders'));
        } catch (\RuntimeException $e) {
            $thrown = str_contains($e->getMessage(), 'Prüfsumme');
        }
        static::assertTrue($thrown);
    }

    public function testRetentionRules(): void
    {
        $rules = ArchiveRetention::rules([
            'archiveRetentionMonths' => 24,
            'archiveRetentionArtwork' => 36,
            'archiveRetentionJobSheet' => null,
            'archiveRetentionProof' => 0,
            'archiveRetentionOther' => "photo_proof = 6\nungültig\nsample:0\n",
        ]);
        static::assertSame(36, ArchiveRetention::months('artwork', $rules));
        static::assertSame(24, ArchiveRetention::months('job_sheet', $rules), 'leer = wie gesamt');
        static::assertSame(null, ArchiveRetention::months('proof', $rules), '0 = unbegrenzt');
        static::assertSame(6, ArchiveRetention::months('photo_proof', $rules));
        static::assertSame(null, ArchiveRetention::months('sample', $rules));
        static::assertSame(24, ArchiveRetention::months('unbekannt', $rules));

        // Vorgabe: nichts eingestellt = unbegrenzt
        static::assertSame(null, ArchiveRetention::months('artwork', ArchiveRetention::rules(['archiveRetentionMonths' => 0])));
        static::assertSame(null, ArchiveRetention::months('artwork', ArchiveRetention::rules([])));
        // Feld der Art schlägt die Zeile unter „weitere Arten“
        static::assertSame(12, ArchiveRetention::months('artwork', ArchiveRetention::rules(['archiveRetentionArtwork' => '12', 'archiveRetentionOther' => 'artwork=99'])));
    }

    public function testDueAt(): void
    {
        $completed = new \DateTimeImmutable('2026-01-15 10:00:00');
        static::assertSame('2028-01-15', ArchiveRetention::dueAt($completed, 24)?->format('Y-m-d'));
        static::assertSame(null, ArchiveRetention::dueAt($completed, null), 'unbegrenzt');
        static::assertSame(null, ArchiveRetention::dueAt(null, 24), 'Auftrag nicht abgeschlossen');
        static::assertSame('artwork: 24 Monate ab Abschluss', ArchiveRetention::ruleText('artwork', 24));
        static::assertSame('proof: unbegrenzt', ArchiveRetention::ruleText('proof', null));
    }

    public function testCompletion(): void
    {
        static::assertTrue(ArchiveRetention::isComplete(3, 3));
        static::assertSame(false, ArchiveRetention::isComplete(3, 2));
        static::assertSame(false, ArchiveRetention::isComplete(0, 0), 'Akte ohne Positionen ist nicht abgeschlossen');
    }

    public function testArchivePrivilege(): void
    {
        static::assertSame(['ld_ordo_archive_file:read'], OrdoAcl::PRIVILEGES[OrdoAcl::ARCHIVE]);
        foreach (OrdoAcl::ROLES as $name => [, $keys]) {
            static::assertContains(OrdoAcl::ARCHIVE, $keys, $name);
        }
        static::assertContains('ld_ordo_archive_file:read', OrdoAcl::expand([OrdoAcl::VIEWER, OrdoAcl::ARCHIVE]));
    }

    /** Benutzer 2026-12-09 (Testplan): Kundenservice darf Zahlungstor und Reklamationen entscheiden. */
    public function testServiceRoleRights(): void
    {
        // wie Migration1795002300ServiceRoleRights (die Klasse braucht Shopware)
        [, $service] = OrdoAcl::ROLES['Ordo – Kundenservice'];
        foreach ([OrdoAcl::PAYMENT_RELEASE, OrdoAcl::COMPLAINT_DECIDE] as $key) {
            static::assertContains($key, $service, $key);
            static::assertContains($key, OrdoAcl::ROLES['Ordo – Chef'][1], 'Chef ' . $key);
        }
        static::assertContains(OrdoAcl::COMPLAINT, $service, 'decide setzt complaint voraus');
        foreach (['Ordo – Datenprüfung', 'Ordo – Produktion', 'Ordo – Versand'] as $name) {
            static::assertSame(false, \in_array(OrdoAcl::PAYMENT_RELEASE, OrdoAcl::ROLES[$name][1], true), $name);
            static::assertSame(false, \in_array(OrdoAcl::COMPLAINT_DECIDE, OrdoAcl::ROLES[$name][1], true), $name);
        }
    }

    /** Runde 36, S6-1 c: Nachberechnen als Zusatzrolle je Benutzer; der Chef behält es, sonst keine Arbeitsrolle. */
    public function testChargeAddonRole(): void
    {
        static::assertSame([OrdoAcl::VIEWER, OrdoAcl::CHARGE], OrdoAcl::ADDON_ROLES['Ordo – Nachberechnen'][1]);
        static::assertContains(OrdoAcl::CHARGE, OrdoAcl::ROLES['Ordo – Chef'][1]);
        foreach (OrdoAcl::ROLES as $name => [, $keys]) {
            if ($name !== 'Ordo – Chef') {
                static::assertSame(false, \in_array(OrdoAcl::CHARGE, $keys, true), $name);
            }
        }
        static::assertContains('ld_ordo.charge', OrdoAcl::expand([OrdoAcl::VIEWER, OrdoAcl::CHARGE]));
    }

    public function testBookPaymentPrivileges(): void
    {
        // Welle 1 O4 (Bruch vom Benutzer freigegeben 14.12.): „bezahlt“ nur Chef oder Buchhaltung; ohne Pecunia wie bisher
        static::assertSame([OrdoAcl::CHEF, 'ld_pecunia.payment'], OrdoAcl::bookPaymentPrivileges(true));
        static::assertSame([OrdoAcl::CHEF, OrdoAcl::PAYMENT_RELEASE], OrdoAcl::bookPaymentPrivileges(false));
        static::assertSame(false, \in_array(OrdoAcl::PAYMENT_RELEASE, OrdoAcl::bookPaymentPrivileges(true), true));
    }
}
