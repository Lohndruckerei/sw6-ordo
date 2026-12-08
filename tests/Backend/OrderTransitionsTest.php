<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Controller\Api\OrdoController;
use Lohndruckerei\Ordo\Service\OrderFileService;
use PHPUnit\Framework\TestCase;

/**
 * F31 a (Vertrag 1.11): `GET /order/{ordoOrderId}/transitions` liefert die erlaubten Wechsel aller Positionen einer Akte in
 * einer Anfrage; `lo-order-file` nutzt sie statt einer Anfrage je Position. Regeln (Statusmaschine, OrdoAcl::mayHandle)
 * sind dieselben wie bei der Route je Position (gemeinsames transitionsOf).
 */
class OrderTransitionsTest extends TestCase
{
    private const ORDO_ORDER = '0196000000007000800000000000f310';

    public function testRoute(): void
    {
        if (!class_exists(\Symfony\Component\Routing\Attribute\Route::class) && !class_exists(\Symfony\Component\Routing\Annotation\Route::class)) {
            static::markTestSkipped('braucht Symfony (Route)');
        }
        $method = new \ReflectionMethod(OrdoController::class, 'orderTransitions');
        $route = $method->getAttributes()[0]->getArguments();
        static::assertSame('/api/_action/ld-ordo/order/{ordoOrderId}/transitions', $route['path']);
        static::assertSame('api.action.ld-ordo.order.transitions', $route['name']);
        static::assertSame(['_acl' => ['ld_ordo_position:read']], $route['defaults'], 'gleiches Recht wie die Route je Position (Vertrag)');
        static::assertSame(['GET'], $route['methods']);
        $single = (new \ReflectionMethod(OrdoController::class, 'transitions'))->getAttributes()[0]->getArguments();
        static::assertSame($single['defaults'], $route['defaults'], 'ACL wie je Position');
    }

    public function testResponse(): void
    {
        if (!class_exists(\Symfony\Component\HttpFoundation\JsonResponse::class) || !class_exists(\Shopware\Core\Framework\Context::class)) {
            static::markTestSkipped('braucht Shopware (Context, JsonResponse)');
        }
        $context = \Shopware\Core\Framework\Context::createDefaultContext();
        $controller = (new \ReflectionClass(OrdoController::class))->newInstanceWithoutConstructor();
        $files = new class() extends OrderFileService {
            /** @var array<string, array<string, list<array{action: string, to: string}>>|null> */
            public array $data = [];

            public function __construct()
            {
            }

            public function availableTransitionsForOrder(string $ordoOrderId, \Shopware\Core\Framework\Context $context): ?array
            {
                return \array_key_exists($ordoOrderId, $this->data) ? $this->data[$ordoOrderId] : null;
            }
        };
        (new \ReflectionProperty(OrdoController::class, 'orderFileService'))->setValue($controller, $files);

        static::assertSame(404, $controller->orderTransitions('kein-uuid', $context)->getStatusCode(), 'ungültige ID');
        static::assertSame(404, $controller->orderTransitions(self::ORDO_ORDER, $context)->getStatusCode(), 'Akte fehlt');

        $files->data[self::ORDO_ORDER] = [];
        static::assertSame('{"positions":{}}', (string) $controller->orderTransitions(self::ORDO_ORDER, $context)->getContent(), 'ohne Positionen ein Objekt');

        $files->data[self::ORDO_ORDER] = [
            'aa000000000000000000000000000001' => [['action' => 'start', 'to' => 'in_progress'], ['action' => 'hold', 'to' => 'on_hold']],
            'aa000000000000000000000000000002' => [],
        ];
        $body = json_decode((string) $controller->orderTransitions(self::ORDO_ORDER, $context)->getContent(), true);
        static::assertSame(['positions' => $files->data[self::ORDO_ORDER]], $body, 'je Position die Wechsel, leere als []');
    }

    public function testServiceSharesRules(): void
    {
        $root = \dirname(__DIR__, 2);
        $service = (string) file_get_contents($root . '/src/Service/OrderFileService.php');
        static::assertTrue(str_contains($service, 'return $this->transitionsOf($this->position($positionId, $context), $context);'), 'je Position über transitionsOf');
        static::assertTrue(str_contains($service, '$result[$position->getId()] = $this->transitionsOf($position, $context);'), 'je Akte über transitionsOf');
        static::assertTrue(str_contains($service, "new EqualsFilter('ordoOrderId', \$ordoOrderId)"), 'alle Positionen der Akte');
    }

    public function testContractAndAdmin(): void
    {
        $root = \dirname(__DIR__, 2);
        $contract = (string) file_get_contents($root . '/docs/contract/admin-api.md');
        static::assertTrue(str_contains($contract, '| `GET /order/{ordoOrderId}/transitions` (ab 1.11) | `ld_ordo_position:read` | – | `{positions: {<positionId>: [{action, to}]}}`'), 'Vertrag 1.11');
        $file = (string) file_get_contents($root . '/src/Resources/app/administration/src/module/ld-ordo/component/lo-order-file/index.js');
        static::assertTrue(str_contains($file, '/_action/ld-ordo/order/${this.file.id}/transitions'), 'lo-order-file: eine Anfrage je Akte');
        static::assertSame(false, str_contains($file, '/_action/ld-ordo/position/${position.id}/transitions'), 'keine Anfrage je Position mehr');
        static::assertTrue(str_contains($file, 'this.transitions = data?.positions || {};'));
    }
}
