<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Controller\Api;

use Lohndruckerei\Ordo\Service\OrdoAcl;
use Lohndruckerei\Ordo\Service\PaymentGateService;
use Shopware\Core\Framework\Context;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Zahlungstor bei Vorkasse (KONZEPT E30, Vertrag admin-api.md 1.1, 5.3): lesen mit `ld_ordo_order:read`, Freigabe von Hand und
 * Zurücknehmen mit `ld_ordo.payment_release`, Grund jeweils Pflicht. Ab E-3 (Vertrag 1.45, 5.28) gehört alles Geld Pecunia:
 * „Als bezahlt markieren“, Erinnerungen, Zahlungsinformation, Zahlungsaufforderung und Mahnstand sind entfallen (Pecunias Karte
 * „Zahlung“ in der Akte). Freigabe auf Nachweis steht im ShippingController (5.15.2).
 */
#[Route(defaults: ['_routeScope' => ['api']])]
class PaymentController extends AbstractController
{
    public function __construct(
        private readonly PaymentGateService $paymentGate,
    ) {
    }

    #[Route(
        path: '/api/_action/ld-ordo/order/{ordoOrderId}/payment',
        name: 'api.action.ld-ordo.order.payment',
        defaults: ['_acl' => ['ld_ordo_order:read']],
        methods: ['GET'],
    )]
    public function view(string $ordoOrderId, Context $context): Response
    {
        return $this->run(fn (): array => $this->paymentGate->view($ordoOrderId, $context));
    }

    #[Route(
        path: '/api/_action/ld-ordo/order/{ordoOrderId}/payment/release',
        name: 'api.action.ld-ordo.order.payment.release',
        defaults: ['_acl' => [OrdoAcl::PAYMENT_RELEASE]],
        methods: ['POST'],
    )]
    public function release(string $ordoOrderId, Request $request, Context $context): Response
    {
        return $this->run(fn (): array => $this->paymentGate->release($ordoOrderId, self::reason($request), $context));
    }

    #[Route(
        path: '/api/_action/ld-ordo/order/{ordoOrderId}/payment/withdraw',
        name: 'api.action.ld-ordo.order.payment.withdraw',
        defaults: ['_acl' => [OrdoAcl::PAYMENT_RELEASE]],
        methods: ['POST'],
    )]
    public function withdraw(string $ordoOrderId, Request $request, Context $context): Response
    {
        return $this->run(fn (): array => $this->paymentGate->withdraw($ordoOrderId, self::reason($request), $context));
    }

    private function run(\Closure $action): Response
    {
        try {
            return new JsonResponse($action());
        } catch (\OutOfBoundsException) {
            return new JsonResponse(null, Response::HTTP_NOT_FOUND);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['errors' => [['code' => 'LD_ORDO__INVALID', 'detail' => $e->getMessage()]]], Response::HTTP_BAD_REQUEST);
        }
    }

    private static function reason(Request $request): ?string
    {
        $reason = $request->request->get('reason');

        return \is_string($reason) ? $reason : null;
    }
}
