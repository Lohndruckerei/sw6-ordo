<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Controller\Api;

use Lohndruckerei\Ordo\Service\SearchService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Nummern (Vertrag admin-api.md 1.9, 5.6): Suche nach „Best.-Nr. - Pos.“ und Auftragsnummer des Lieferanten.
 */
#[Route(defaults: ['_routeScope' => ['api']])]
class NumbersController extends AbstractController
{
    public function __construct(private readonly SearchService $search)
    {
    }

    #[Route(
        path: '/api/_action/ld-ordo/search',
        name: 'api.action.ld-ordo.search',
        defaults: ['_acl' => ['ld_ordo_order:read']],
        methods: ['GET'],
    )]
    public function search(Request $request): Response
    {
        $term = $request->query->get('term');

        return new JsonResponse($this->search->search(\is_string($term) ? $term : ''));
    }
}
