<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Service6\Api;

use Lohndruckerei\Ordo\Core\Ordo\Service6\ChargeInvoiceExistsException;
use Lohndruckerei\Ordo\Core\Ordo\Service6\ChargeService;
use Lohndruckerei\Ordo\Service\OrdoAcl;
use Shopware\Core\Framework\Context;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Datenservice nachberechnen (E20, Vertrag 1.26, 5.17.4): Liste und Buchen, nur mit `ld_ordo.charge`. */
#[Route(defaults: ['_routeScope' => ['api']])]
class ChargeController extends AbstractController
{
    private const PREFIX = '/api/_action/ld-ordo';

    public function __construct(private readonly ChargeService $charges)
    {
    }

    #[Route(path: self::PREFIX . '/order/{ordoOrderId}/charges', name: 'api.action.ld-ordo.order.charges', defaults: ['_acl' => ['ld_ordo_order:read']], methods: ['GET'])]
    public function list(string $ordoOrderId): Response
    {
        return self::run(fn () => $this->charges->list(strtolower($ordoOrderId)));
    }

    #[Route(path: self::PREFIX . '/order/{ordoOrderId}/charge', name: 'api.action.ld-ordo.order.charge', defaults: ['_acl' => [OrdoAcl::CHARGE]], methods: ['POST'])]
    public function charge(string $ordoOrderId, Request $request, Context $context): Response
    {
        return self::run(fn () => ['charge' => $this->charges->charge(strtolower($ordoOrderId), $request->request->all(), $context)], Response::HTTP_CREATED);
    }

    private static function run(callable $action, int $status = Response::HTTP_OK): Response
    {
        try {
            return new JsonResponse($action(), $status);
        } catch (\OutOfBoundsException $e) {
            return new JsonResponse(['errors' => [['code' => 'ORDO__NOT_FOUND', 'detail' => $e->getMessage()]]], Response::HTTP_NOT_FOUND);
        } catch (ChargeInvoiceExistsException $e) {
            $code = $e->reason === ChargeInvoiceExistsException::ALREADY_PAID ? ChargeService::ALREADY_PAID : ChargeService::INVOICE_EXISTS;

            return new JsonResponse(['errors' => [['code' => $code, 'detail' => $e->getMessage()]]], Response::HTTP_BAD_REQUEST);
        } catch (\DomainException|\InvalidArgumentException $e) {
            return new JsonResponse(['errors' => [['code' => 'LD_ORDO__INVALID', 'detail' => $e->getMessage()]]], Response::HTTP_BAD_REQUEST);
        }
    }
}
