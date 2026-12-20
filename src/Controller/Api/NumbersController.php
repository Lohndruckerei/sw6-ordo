<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Controller\Api;

use Lohndruckerei\Ordo\Service\NumberRangeYearService;
use Lohndruckerei\Ordo\Service\OrdoAcl;
use Lohndruckerei\Ordo\Service\SearchService;
use Lohndruckerei\Ordo\Service\SupplierReferenceService;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Nummern (Vertrag admin-api.md 1.9, 5.6): Suche nach „Best.-Nr. - Pos.“ und Auftragsnummer des Lieferanten, Auftragsnummer
 * des Lieferanten je Position von Hand (`ld_ordo.editor`), Stand „Bestellnummer mit Jahr“ (`ld_ordo.admin`).
 */
#[Route(defaults: ['_routeScope' => ['api']])]
class NumbersController extends AbstractController
{
    public function __construct(
        private readonly SearchService $search,
        private readonly SupplierReferenceService $references,
        private readonly NumberRangeYearService $numberRangeYear,
    ) {
    }

    #[Route(
        path: '/api/_action/ld-ordo/search',
        name: 'api.action.ld-ordo.search',
        defaults: ['_acl' => ['ld_ordo_order:read']],
        methods: ['GET'],
    )]
    public function search(Request $request, Context $context): Response
    {
        $term = $request->query->get('term');

        return new JsonResponse($this->search->search(\is_string($term) ? $term : '', $context));
    }

    #[Route(
        path: '/api/_action/ld-ordo/position/{positionId}/supplier-reference',
        name: 'api.action.ld-ordo.position.supplier-reference',
        defaults: ['_acl' => [OrdoAcl::EDITOR]],
        methods: ['POST'],
    )]
    public function supplierReference(string $positionId, Request $request, Context $context): Response
    {
        if (!Uuid::isValid(strtolower($positionId))) {
            return new JsonResponse(null, Response::HTTP_NOT_FOUND);
        }
        $reason = $request->request->get('reason');
        try {
            $result = $this->references->set($positionId, $request->request->all()['supplierReference'] ?? null, \is_string($reason) ? $reason : null, $context);
        } catch (\OutOfBoundsException) {
            return new JsonResponse(null, Response::HTTP_NOT_FOUND);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['errors' => [['code' => 'LD_ORDO__INVALID', 'detail' => $e->getMessage()]]], Response::HTTP_BAD_REQUEST);
        }

        return new JsonResponse($result);
    }

    #[Route(
        path: '/api/_action/ld-ordo/order-number-year',
        name: 'api.action.ld-ordo.order-number-year',
        defaults: ['_acl' => [OrdoAcl::ADMIN]],
        methods: ['GET'],
    )]
    public function orderNumberYear(): Response
    {
        return new JsonResponse($this->numberRangeYear->view());
    }
}
