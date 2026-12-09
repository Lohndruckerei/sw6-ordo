<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Storefront\Controller;

use Lohndruckerei\Ordo\Controller\Store\OfferStoreController;
use Lohndruckerei\Ordo\Service\OfferException;
use Lohndruckerei\Ordo\Service\OfferService;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Storefront\Controller\StorefrontController;
use Shopware\Storefront\Page\GenericPageLoaderInterface;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Storefront-Wege der Angebote (Vertrag 5.9.2): Angebot anfordern (Knopf im Warenkorb bzw. Konfigurator, Sitzung des Shops),
 * Link aus der Mail öffnen (stellt den Warenkorb wieder her, fragt bei vollem Warenkorb nach) und PDF laden.
 * Die Rückfrage-Seite ist bewusst schlicht; Gestaltung und Knöpfe im Warenkorb baut Ordo-Frontend bzw. das Theme.
 */
#[Route(defaults: ['_routeScope' => ['storefront'], '_noStore' => true])]
class OfferStorefrontController extends StorefrontController
{
    public function __construct(
        private readonly OfferService $offers,
        private readonly GenericPageLoaderInterface $pageLoader,
    ) {
    }

    #[Route(path: '/ld-ordo/offer', name: 'frontend.ld-ordo.offer', defaults: ['XmlHttpRequest' => true], methods: ['POST'])]
    public function create(Request $request, SalesChannelContext $context): Response
    {
        try {
            $result = $this->offers->create(OfferStoreController::input($request), $context);
        } catch (OfferException $e) {
            return new JsonResponse($e->toResponse(), $e->status);
        }

        return OfferStoreController::respond($request, $result);
    }

    #[Route(path: '/ld-ordo/offer/{code}', name: 'frontend.ld-ordo.offer.open', requirements: ['code' => OfferStoreController::CODE], methods: ['GET'])]
    public function open(string $code, Request $request, SalesChannelContext $context): Response
    {
        try {
            $result = $this->offers->restore($code, $request->query->getBoolean('replace'), $context);
        } catch (OfferException $e) {
            $this->addFlash(self::DANGER, $e->getMessage());

            return $this->redirectToRoute('frontend.checkout.cart.page');
        }
        if ($result['needsConfirmation']) {
            $page = $this->pageLoader->load($request, $context);

            return $this->renderStorefront('@LdOrdo/storefront/page/ld-ordo-offer/confirm.html.twig', [
                'page' => $page,
                'ldOrdoOffer' => $this->offers->view($code, $context),
                'ldOrdoOfferCode' => strtolower($code),
            ]);
        }
        foreach ($result['messages'] as $message) {
            $type = match ($message['code']) {
                'ld-ordo.offer.restored' => self::SUCCESS,
                'ld-ordo.offer.price_changed', 'ld-ordo.offer.items_dropped' => self::WARNING,
                default => self::INFO,
            };
            $this->addFlash($type, $message['message']);
        }

        return $this->redirectToRoute('frontend.checkout.cart.page');
    }

    #[Route(path: '/ld-ordo/offer/{code}/pdf', name: 'frontend.ld-ordo.offer.pdf', requirements: ['code' => OfferStoreController::CODE], methods: ['GET'])]
    public function pdf(string $code, SalesChannelContext $context): Response
    {
        try {
            $pdf = $this->offers->pdfByCode($code, $context);
        } catch (OfferException $e) {
            $this->addFlash(self::DANGER, $e->getMessage());

            return $this->redirectToRoute('frontend.checkout.cart.page');
        }

        return new Response($pdf['pdf'], Response::HTTP_OK, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $pdf['filename']),
        ]);
    }
}
