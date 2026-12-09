<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Controller\Api;

use Lohndruckerei\Ordo\Service\OfferException;
use Lohndruckerei\Ordo\Service\OfferService;
use Lohndruckerei\Ordo\Service\OrdoAcl;
use Shopware\Core\Framework\Context;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Admin-Routen der Angebote (Vertrag admin-api.md 1.15, 5.9.4): Liste, Detail mit Verlauf, PDF (Recht `ld_ordo.viewer`),
 * Mail erneut senden (`ld_ordo.service`).
 */
#[Route(defaults: ['_routeScope' => ['api']])]
class OfferController extends AbstractController
{
    public function __construct(private readonly OfferService $offers)
    {
    }

    #[Route(path: '/api/_action/ld-ordo/offers', name: 'api.action.ld-ordo.offers', defaults: ['_acl' => [OrdoAcl::VIEWER]], methods: ['GET'])]
    public function list(Request $request): Response
    {
        $term = $request->query->get('term');
        $status = $request->query->get('status');

        return new JsonResponse($this->offers->list(
            \is_string($term) ? $term : null,
            \is_string($status) && $status !== '' ? $status : null,
            $request->query->getInt('page', 1),
            $request->query->getInt('limit', 25),
        ));
    }

    #[Route(path: '/api/_action/ld-ordo/offer/{id}', name: 'api.action.ld-ordo.offer', defaults: ['_acl' => [OrdoAcl::VIEWER]], methods: ['GET'])]
    public function detail(string $id): Response
    {
        $offer = $this->offers->detail($id);

        return $offer === null ? new JsonResponse(null, Response::HTTP_NOT_FOUND) : new JsonResponse($offer);
    }

    #[Route(path: '/api/_action/ld-ordo/offer/{id}/pdf', name: 'api.action.ld-ordo.offer.pdf', defaults: ['_acl' => [OrdoAcl::VIEWER]], methods: ['GET'])]
    public function pdf(string $id): Response
    {
        $pdf = $this->offers->pdfById($id);
        if ($pdf === null) {
            return new JsonResponse(null, Response::HTTP_NOT_FOUND);
        }

        return new Response($pdf['pdf'], Response::HTTP_OK, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $pdf['filename']),
        ]);
    }

    #[Route(path: '/api/_action/ld-ordo/offer/{id}/resend', name: 'api.action.ld-ordo.offer.resend', defaults: ['_acl' => [OrdoAcl::SERVICE]], methods: ['POST'])]
    public function resend(string $id, Request $request, Context $context): Response
    {
        try {
            $offer = $this->offers->resend($id, $request->request->get('email'), $context);
        } catch (OfferException $e) {
            return new JsonResponse(['errors' => [['code' => 'LD_ORDO__INVALID', 'detail' => $e->getMessage()]]], Response::HTTP_BAD_REQUEST);
        }

        return $offer === null ? new JsonResponse(null, Response::HTTP_NOT_FOUND) : new JsonResponse($offer);
    }
}
