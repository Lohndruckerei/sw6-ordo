<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Station\Api;

use Lohndruckerei\Ordo\Core\Ordo\Station\StationService;
use Shopware\Core\Framework\Context;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Stationen und Arbeitsplätze (Vertrag 1.21 Entwurf, admin-api.md 5.12). Einrichtung mit `ld_ordo.admin` (ab Stufe 3 `ld_ordo.setup`),
 * `stations/mine` für jeden angemeldeten Admin-Benutzer (der Rahmen von Admin-Design 4.0 fragt beim Laden).
 */
#[Route(defaults: ['_routeScope' => ['api']])]
class StationController extends AbstractController
{
    public function __construct(private readonly StationService $stations)
    {
    }

    #[Route(path: '/api/_action/ld-ordo/stations/mine', name: 'api.action.ld-ordo.stations.mine', methods: ['GET'])]
    public function mine(Context $context): JsonResponse
    {
        return new JsonResponse($this->stations->mine($context));
    }

    #[Route(path: '/api/_action/ld-ordo/stations/setup', name: 'api.action.ld-ordo.stations.setup', defaults: ['_acl' => ['ld_ordo.admin']], methods: ['GET'])]
    public function setup(): JsonResponse
    {
        return new JsonResponse($this->stations->setup());
    }

    #[Route(path: '/api/_action/ld-ordo/station', name: 'api.action.ld-ordo.station.save', defaults: ['_acl' => ['ld_ordo.admin']], methods: ['POST'])]
    public function saveStation(Request $request, Context $context): Response
    {
        return $this->run(fn () => ['id' => $this->stations->saveStation($request->request->all(), $context)]);
    }

    #[Route(path: '/api/_action/ld-ordo/station/{stationId}/{action}', name: 'api.action.ld-ordo.station.state', requirements: ['action' => 'hide|show|activate|deactivate'], defaults: ['_acl' => ['ld_ordo.admin']], methods: ['POST'])]
    public function stationState(string $stationId, string $action, Request $request, Context $context): Response
    {
        return $this->run(fn () => $this->stations->setStationState($stationId, $action, $request->request->get('count'), $context));
    }

    #[Route(path: '/api/_action/ld-ordo/station/{stationId}', name: 'api.action.ld-ordo.station.delete', defaults: ['_acl' => ['ld_ordo.admin']], methods: ['DELETE'])]
    public function deleteStation(string $stationId, Context $context): Response
    {
        return $this->run(fn () => $this->stations->deleteStation($stationId, $context));
    }

    #[Route(path: '/api/_action/ld-ordo/workspace', name: 'api.action.ld-ordo.workspace.save', defaults: ['_acl' => ['ld_ordo.admin']], methods: ['POST'])]
    public function saveWorkspace(Request $request, Context $context): Response
    {
        return $this->run(fn () => ['id' => $this->stations->saveWorkspace($request->request->all(), $context)]);
    }

    #[Route(path: '/api/_action/ld-ordo/workspace/{workspaceId}', name: 'api.action.ld-ordo.workspace.delete', defaults: ['_acl' => ['ld_ordo.admin']], methods: ['DELETE'])]
    public function deleteWorkspace(string $workspaceId, Context $context): Response
    {
        return $this->run(fn () => $this->stations->deleteWorkspace($workspaceId, $context));
    }

    private function run(callable $action): Response
    {
        try {
            $result = $action();
        } catch (\OutOfBoundsException) {
            return new JsonResponse(null, Response::HTTP_NOT_FOUND);
        } catch (\DomainException $e) {
            return new JsonResponse(['errors' => [['code' => 'LD_ORDO__INVALID', 'detail' => $e->getMessage()]]], Response::HTTP_BAD_REQUEST);
        }

        return $result === null ? new JsonResponse(null, Response::HTTP_NO_CONTENT) : new JsonResponse($result);
    }
}
