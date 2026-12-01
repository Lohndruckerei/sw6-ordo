<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Controller\Store;

use Lohndruckerei\Ordo\Service\CustomerProgressLoader;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Store-API Kundensicht (Vertrag docs/contract 0.1, store-api.yaml): Auftragsstand je Position einer Bestellung
 * des angemeldeten Kunden. Nur lesend; nie interne Daten.
 *
 * Nicht angemeldet: Shopware antwortet über `_loginRequired` mit 403 CHECKOUT__CUSTOMER_NOT_LOGGED_IN.
 * Fremde oder unbekannte Bestellung (Live-Version): 404 ORDO__ORDER_NOT_FOUND.
 */
#[Route(defaults: ['_routeScope' => ['store-api']])]
class CustomerProgressController extends AbstractController
{
    public const NOT_FOUND = 'ORDO__ORDER_NOT_FOUND';

    public function __construct(private readonly CustomerProgressLoader $loader)
    {
    }

    #[Route(
        path: '/store-api/ld-ordo/account/order/{orderId}/progress',
        name: 'store-api.ld-ordo.account.order.progress',
        defaults: ['_loginRequired' => true],
        methods: ['GET'],
    )]
    public function progress(string $orderId, SalesChannelContext $context): Response
    {
        $orderId = strtolower($orderId);
        $customer = $context->getCustomer();
        if ($customer === null || !$this->loader->belongsTo($orderId, $customer->getId())) {
            return $this->notFound($context);
        }

        $progress = $this->loader->load([$orderId], $context->getLanguageId())[$orderId] ?? null;
        if ($progress === null) {
            return $this->notFound($context);
        }

        return new JsonResponse($progress);
    }

    private function notFound(SalesChannelContext $context): JsonResponse
    {
        $german = str_starts_with(strtolower($context->getLanguageInfo()->localeCode), 'de');

        return new JsonResponse(['errors' => [[
            'status' => (string) Response::HTTP_NOT_FOUND,
            'code' => self::NOT_FOUND,
            'title' => 'Not Found',
            'detail' => $german ? 'Diese Bestellung wurde nicht gefunden.' : 'This order was not found.',
            'meta' => (object) [],
        ]]], Response::HTTP_NOT_FOUND);
    }
}
