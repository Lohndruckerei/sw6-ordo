<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Controller\Store;

use Lohndruckerei\Ordo\Service\OfferException;
use Lohndruckerei\Ordo\Service\OfferRules;
use Lohndruckerei\Ordo\Service\OfferService;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Store-API Angebote (Vertrag admin-api.md 1.15, 5.9.2) für Kunden und Gäste: Angebot aus dem Warenkorb bzw. einer
 * Mensura-Konfiguration, lesen und Warenkorb wiederherstellen über den Code aus dem Link. Kein Login nötig.
 */
#[Route(defaults: ['_routeScope' => ['store-api']])]
class OfferStoreController extends AbstractController
{
    public const CODE = '[0-9a-fA-F]{32}';

    public function __construct(private readonly OfferService $offers)
    {
    }

    #[Route(path: '/store-api/ld-ordo/offer', name: 'store-api.ld-ordo.offer.create', methods: ['POST'])]
    public function create(Request $request, SalesChannelContext $context): Response
    {
        try {
            $result = $this->offers->create(self::input($request), $context);
        } catch (OfferException $e) {
            return new JsonResponse($e->toResponse(), $e->status);
        }

        return self::respond($request, $result);
    }

    #[Route(path: '/store-api/ld-ordo/offer/{code}', name: 'store-api.ld-ordo.offer.read', requirements: ['code' => self::CODE], methods: ['GET'])]
    public function read(string $code, SalesChannelContext $context): Response
    {
        try {
            return new JsonResponse($this->offers->view($code, $context));
        } catch (OfferException $e) {
            return new JsonResponse($e->toResponse(), $e->status);
        }
    }

    #[Route(path: '/store-api/ld-ordo/offer/{code}/restore', name: 'store-api.ld-ordo.offer.restore', requirements: ['code' => self::CODE], methods: ['POST'])]
    public function restore(string $code, Request $request, SalesChannelContext $context): Response
    {
        try {
            return new JsonResponse($this->offers->restore($code, $request->request->getBoolean('replace'), $context));
        } catch (OfferException $e) {
            return new JsonResponse($e->toResponse(), $e->status);
        }
    }

    /** @return array<string, mixed> */
    public static function input(Request $request): array
    {
        $body = $request->request->all();
        $send = $body['send'] ?? true;

        return [
            'source' => $body['source'] ?? null,
            'configuration' => $body['configuration'] ?? null,
            'email' => $body['email'] ?? null,
            'send' => !\in_array($send, [false, 0, '0', 'false'], true),
        ];
    }

    /** JSON (Inhalt + deepLink) oder mit `Accept: application/pdf` das PDF. @param array{id: string, offer: array<string, mixed>, pdf: string, sent: bool} $result */
    public static function respond(Request $request, array $result): Response
    {
        $number = (string) $result['offer']['number'];
        if (str_contains((string) $request->headers->get('Accept'), 'application/pdf')) {
            $filename = OfferRules::filename($number, (string) $result['offer']['language']);

            return new Response($result['pdf'], Response::HTTP_OK, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $filename),
                'ld-ordo-offer-number' => $number,
            ]);
        }

        return new JsonResponse($result['offer'], Response::HTTP_OK, ['ld-ordo-offer-number' => $number]);
    }
}
