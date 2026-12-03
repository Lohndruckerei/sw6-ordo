<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Service\AssignmentService;
use PHPUnit\Framework\TestCase;

/**
 * Testregel (mit Proba abgestimmt, 2026-12-03): Kunden-Mail auf @example.com/@example.test → Testposition,
 * Zuteilung immer „INTERN“ vor der Reihenfolge von E20, als `manual` mit Grund „Testposition“.
 */
class TestPositionTest extends TestCase
{
    /**
     * @return iterable<string, array{0: ?string, 1: bool}>
     */
    public static function emails(): iterable
    {
        yield 'example.com' => ['max@example.com', true];
        yield 'example.test' => ['qa+42@example.test', true];
        yield 'Großschreibung' => ['Max.Muster@EXAMPLE.COM', true];
        yield 'Großschreibung .test, Leerzeichen' => [' Test@Example.Test ', true];
        yield 'echte Mail' => ['einkauf@lohndruckerei.eu', false];
        yield 'Subdomain ist keine Testdomain' => ['max@shop.example.com', false];
        yield 'Domain nur ähnlich' => ['max@myexample.com', false];
        yield 'Domain im Namen' => ['example.com@lohndruckerei.eu', false];
        yield 'andere Endung' => ['max@example.org', false];
        yield 'leer' => ['', false];
        yield 'ohne Mail' => [null, false];
    }

    /**
     * @dataProvider emails
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('emails')]
    public function testIsTestEmail(?string $email, bool $expected): void
    {
        static::assertSame($expected, AssignmentService::isTestEmail($email), (string) $email);
    }

    public function testRuleIsWiredBeforeStandards(): void
    {
        static::assertSame(['example.com', 'example.test'], AssignmentService::TEST_DOMAINS);
        static::assertSame('Testposition', AssignmentService::TEST_REASON);

        $root = \dirname(__DIR__, 2);
        $code = (string) file_get_contents($root . '/src/Service/AssignmentService.php');
        // Testregel vor E20: ohne Standards, Ziel intern mit „INTERN“, Quelle manual, Grund für Protokoll und Ereignis
        static::assertTrue(str_contains($code, '$standards = $test ? [] : $this->standards('));
        static::assertTrue(str_contains($code, "\$choice = \$test ? ['supplierId' => \$internalId, 'source' => self::SOURCE_MANUAL]"));
        static::assertTrue(str_contains($code, "'reason' => \$test ? self::TEST_REASON : null"));
        static::assertTrue(str_contains($code, '`order_customer` WHERE `order_id` = :id AND `order_version_id` = :live'));

        $file = (string) file_get_contents($root . '/src/Service/OrderFileService.php');
        static::assertTrue(str_contains($file, "\$this->log(\$ordoOrderId, 'assigned', \$row['reason'] ?? null, ["));
        static::assertTrue(str_contains($file, "\$row['source'], \$row['reason'] ?? self::REASON_AUTOMATIC, \$context);"));
        static::assertSame(AssignmentService::TARGET_INTERNAL, AssignmentService::targetFor(true));
    }
}
