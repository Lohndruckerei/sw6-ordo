<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Controller\Api;

use Lohndruckerei\Ordo\Core\Ordo\Insight\Api\GlanceController;
use Lohndruckerei\Ordo\Core\Ordo\Insight\DunningHintService;
use Lohndruckerei\Ordo\Service\OrdoAcl;
use Lohndruckerei\Ordo\Service\PaymentGateService;
use Lohndruckerei\Ordo\Service\PaymentReminderService;
use Lohndruckerei\Ordo\Service\PaymentRequestService;
use Shopware\Core\Framework\Context;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Zahlungstor bei Vorkasse (KONZEPT E30, Vertrag admin-api.md 1.1, 5.3): lesen mit `ld_ordo_order:read`, handeln mit
 * `ld_ordo.payment_release`, Grund jeweils Pflicht. Ab 1.27 (Welle 1 O4): „Als bezahlt markieren“ nur Chef oder `ld_pecunia.payment`;
 * erinnern und Zahlungsinformation auch Buchhaltung und Chef. Ab Vertrag 1.2 (E32, 5.4) auch „Erinnerung senden“ und
 * „Zahlungsinformation erneut senden“ (Grund optional). Knöpfe dafür baut der Arbeitsplatz.
 */
#[Route(defaults: ['_routeScope' => ['api']])]
class PaymentController extends AbstractController
{
    public function __construct(
        private readonly PaymentGateService $paymentGate,
        private readonly PaymentReminderService $reminders,
        private readonly ?PaymentRequestService $paymentRequests = null,
        private readonly ?DunningHintService $dunningHints = null,
        /** @var array<string, mixed> */
        private readonly array $bundles = [],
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
        // ab 1.25 (5.16.7): Mahnstand des Kunden aus Pecunia (oder null) für den Hinweis in der Seitenleiste
        // ab 1.43 (5.26, G-36): Mahnstand der Rechnung dieser Bestellung (Pecunia 1.3 `forOrders`), Recht wie W4
        $mayRead = GlanceController::mayReadDunning($context);

        return $this->run(fn (): array => $this->paymentGate->view($ordoOrderId, $context)
            + ['dunning' => $this->dunningHints?->forOrdoOrder($ordoOrderId)]
            + [
                'invoiceDunning' => $mayRead ? $this->dunningHints?->invoiceForOrdoOrder($ordoOrderId) : null,
                'invoiceDunningAvailable' => $mayRead && ($this->dunningHints?->invoiceAvailable() ?? false),
            ]);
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

    #[Route(
        path: '/api/_action/ld-ordo/order/{ordoOrderId}/payment/mark-paid',
        name: 'api.action.ld-ordo.order.payment.mark-paid',
        defaults: ['_acl' => ['ld_ordo_order:read']],
        methods: ['POST'],
    )]
    public function markPaid(string $ordoOrderId, Request $request, Context $context): Response
    {
        // ab 1.27 (Welle 1 O4, Bruch vom Benutzer freigegeben 14.12.): „bezahlt“ setzen nur Chef oder Buchhaltung (wie Nachweis bestätigen)
        return $this->run(function () use ($ordoOrderId, $request, $context): array {
            OrdoAcl::requireAny($context, OrdoAcl::bookPaymentPrivileges(isset($this->bundles['LdPecunia'])));

            return $this->paymentGate->markPaid($ordoOrderId, self::reason($request), $context);
        });
    }

    #[Route(
        path: '/api/_action/ld-ordo/order/{ordoOrderId}/payment/remind',
        name: 'api.action.ld-ordo.order.payment.remind',
        defaults: ['_acl' => ['ld_ordo_order:read']],
        methods: ['POST'],
    )]
    public function remind(string $ordoOrderId, Request $request, Context $context): Response
    {
        return $this->run(function () use ($ordoOrderId, $request, $context): array {
            $this->requireRemind($context);
            $this->reminders->remind($ordoOrderId, self::reason($request), $context);

            return $this->paymentGate->view($ordoOrderId, $context);
        });
    }

    #[Route(
        path: '/api/_action/ld-ordo/order/{ordoOrderId}/payment/resend-info',
        name: 'api.action.ld-ordo.order.payment.resend-info',
        defaults: ['_acl' => ['ld_ordo_order:read']],
        methods: ['POST'],
    )]
    public function resendInfo(string $ordoOrderId, Request $request, Context $context): Response
    {
        return $this->run(function () use ($ordoOrderId, $request, $context): array {
            $this->requireRemind($context);
            $this->reminders->resendInfo($ordoOrderId, self::reason($request), $context);

            return $this->paymentGate->view($ordoOrderId, $context);
        });
    }

    #[Route(
        path: '/api/_action/ld-ordo/order/{ordoOrderId}/payment/request',
        name: 'api.action.ld-ordo.order.payment.request',
        defaults: ['_acl' => ['ld_ordo_order:read']],
        methods: ['POST'],
    )]
    public function paymentRequest(string $ordoOrderId, Request $request, Context $context): Response
    {
        return $this->run(function () use ($ordoOrderId, $request, $context): array {
            $this->requireRemind($context);
            if ($this->paymentRequests === null) {
                throw new \InvalidArgumentException('Zahlungsaufforderungen sind nicht verfügbar.');
            }
            $this->paymentRequests->createManually($ordoOrderId, self::reason($request), $context);

            return $this->paymentGate->view($ordoOrderId, $context);
        });
    }

    /** Erinnern, Zahlungsinformation, Zahlungsaufforderung (ab 1.27): Kundenservice, Buchhaltung oder Chef. */
    private function requireRemind(Context $context): void
    {
        OrdoAcl::requireAny($context, array_values(array_unique([OrdoAcl::PAYMENT_RELEASE,
            ...OrdoAcl::bookPaymentPrivileges(isset($this->bundles['LdPecunia']))])));
    }

    /** @param \Closure(): array<string, mixed> $action */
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
