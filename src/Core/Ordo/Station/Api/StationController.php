<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Station\Api;

use Lohndruckerei\Ordo\Core\Ordo\Move\ListOrphanService;
use Lohndruckerei\Ordo\Core\Ordo\Rights\RightsMatrixService;
use Lohndruckerei\Ordo\Core\Ordo\Rights\RightsRules;
use Lohndruckerei\Ordo\Core\Ordo\Rights\RoleRightsService;
use Lohndruckerei\Ordo\Core\Ordo\Station\StationService;
use Lohndruckerei\Ordo\Service\OrdoAcl;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Stationen und Arbeitsplätze (Vertrag 1.21, admin-api.md 5.12) und ihre Rechte (Vertrag 1.23, 5.14). Einrichtung mit
 * `ld_ordo.setup` (5.14.3; das Übergangsrecht `ld_ordo.admin` entfällt ab 1.27, Welle 1 O10); `stations/mine` für jeden angemeldeten
 * Admin-Benutzer (der Rahmen von Admin-Design 4.0 fragt beim Laden).
 */
#[Route(defaults: ['_routeScope' => ['api']])]
class StationController extends AbstractController
{
    public function __construct(
        private readonly StationService $stations,
        private readonly RoleRightsService $rights,
        private readonly ?RightsMatrixService $matrix = null,
        // ab 1.53.2: Listen nur abschalten, wenn keine Positionen verwaisen (5.12.3)
        private readonly ?ListOrphanService $orphans = null,
    ) {
    }

    /** `?asRole=<acl_role_id>` (E-1, Vertrag 1.47, 5.30.3): Leiste einer Rolle ansehen, nur mit „Einrichtung ansehen“. */
    #[Route(path: '/api/_action/ld-ordo/stations/mine', name: 'api.action.ld-ordo.stations.mine', methods: ['GET'])]
    public function mine(Request $request, Context $context): Response
    {
        $asRole = $request->query->get('asRole');
        if (\is_string($asRole) && $asRole !== '') {
            return $this->run(fn () => $this->stations->mineAsRole($asRole), $context, true);
        }

        return new JsonResponse($this->stations->mine($context));
    }

    /** E-1 Raster „Rolle × Station“ mit Widersprüchen (Vertrag 1.47, 5.30.2), lesen mit „Einrichtung ansehen“. */
    #[Route(path: '/api/_action/ld-ordo/rights/matrix', name: 'api.action.ld-ordo.rights.matrix', methods: ['GET'])]
    public function matrix(Context $context): Response
    {
        return $this->run(fn () => $this->matrix?->matrix() ?? throw new \OutOfBoundsException(), $context, true);
    }

    #[Route(path: '/api/_action/ld-ordo/stations/setup', name: 'api.action.ld-ordo.stations.setup', methods: ['GET'])]
    public function setup(Context $context): Response
    {
        // F3 (Vertrag 1.46, 5.29): lesen auch mit „Einrichtung ansehen“
        return $this->run(fn () => ['roles' => $this->rights->roles()] + $this->stations->setup($context) + ['canEdit' => self::maySetup($context)], $context, true);
    }

    #[Route(path: '/api/_action/ld-ordo/station', name: 'api.action.ld-ordo.station.save', methods: ['POST'])]
    public function saveStation(Request $request, Context $context): Response
    {
        return $this->run(fn () => ['id' => $this->stations->saveStation($request->request->all(), $context)], $context);
    }

    #[Route(path: '/api/_action/ld-ordo/station/{stationId}/{action}', name: 'api.action.ld-ordo.station.state', requirements: ['action' => 'hide|show|activate|deactivate'], methods: ['POST'])]
    public function stationState(string $stationId, string $action, Request $request, Context $context): Response
    {
        return $this->run(fn () => $this->stations->setStationState($stationId, $action, $request->request->get('count'), $context, $this->orphans), $context);
    }

    #[Route(path: '/api/_action/ld-ordo/station/{stationId}', name: 'api.action.ld-ordo.station.delete', methods: ['DELETE'])]
    public function deleteStation(string $stationId, Context $context): Response
    {
        return $this->run(fn () => $this->stations->deleteStation($stationId, $context), $context);
    }

    #[Route(path: '/api/_action/ld-ordo/workspace', name: 'api.action.ld-ordo.workspace.save', methods: ['POST'])]
    public function saveWorkspace(Request $request, Context $context): Response
    {
        return $this->run(fn () => ['id' => $this->stations->saveWorkspace($request->request->all(), $context)], $context);
    }

    #[Route(path: '/api/_action/ld-ordo/workspace/{workspaceId}', name: 'api.action.ld-ordo.workspace.delete', methods: ['DELETE'])]
    public function deleteWorkspace(string $workspaceId, Context $context): Response
    {
        return $this->run(fn () => $this->stations->deleteWorkspace($workspaceId, $context), $context);
    }

    #[Route(path: '/api/_action/ld-ordo/role', name: 'api.action.ld-ordo.role.save', methods: ['POST'])]
    public function saveRole(Request $request, Context $context): Response
    {
        return $this->run(fn () => ['id' => $this->rights->saveRole($request->request->all(), $context)], $context);
    }

    #[Route(path: '/api/_action/ld-ordo/roles/apply', name: 'api.action.ld-ordo.roles.apply', methods: ['POST'])]
    public function applyRoles(Request $request, Context $context): Response
    {
        $expansion = $request->request->all('expansion');
        $required = array_values(array_map('strval', $request->request->all('required')));
        $roleIds = $request->request->has('roleIds') ? array_values(array_map('strval', $request->request->all('roleIds'))) : null;

        // F3-Nachtrag (1.46.1, 5.29.3): angebotene `*.setup_view`-Schlüssel aller installierten Plugins, aus der Administration
        // (eigene Liste `setupViewKeys` oder, wie die Administration sie schickt, die `*.setup_view`-Schlüssel in `expansion`)
        $setupView = $request->request->has('setupViewKeys') ? array_values(array_map('strval', $request->request->all('setupViewKeys')))
            : array_values(array_filter(array_map('strval', array_keys($expansion)), static fn (string $k): bool => preg_match(RightsRules::SETUP_VIEW_PATTERN, $k) === 1));
        $setupView = $setupView === [] ? null : $setupView;

        return $this->run(fn () => ['roles' => $this->rights->apply($expansion, $required, $roleIds, $context, $setupView)], $context);
    }

    /** Einrichten: `ld_ordo.setup` (5.14.3, ab 1.27 ohne Übergang `ld_ordo.admin`); Shop-Admin immer. */
    public static function maySetup(Context $context): bool
    {
        $source = $context->getSource();

        return $source instanceof AdminApiSource && ($source->isAdmin() || $source->isAllowed(OrdoAcl::SETUP));
    }

    /** F3 (Vertrag 1.46, 5.29): Einrichtung ansehen mit `ld_ordo.setup_view` oder `ld_ordo.setup`; Shop-Admin immer. */
    public static function mayViewSetup(Context $context): bool
    {
        $source = $context->getSource();

        return self::maySetup($context) || ($source instanceof AdminApiSource && $source->isAllowed(OrdoAcl::SETUP_VIEW));
    }

    private function run(callable $action, Context $context, bool $readOnly = false): Response
    {
        if ($readOnly ? !self::mayViewSetup($context) : !self::maySetup($context)) {
            return new JsonResponse(['errors' => [['status' => '403', 'code' => 'FRAMEWORK__MISSING_PRIVILEGE_ERROR', 'title' => 'Forbidden',
                'detail' => json_encode(['message' => 'Missing privilege', 'missingPrivileges' => [$readOnly ? OrdoAcl::SETUP_VIEW : OrdoAcl::SETUP]])]]], Response::HTTP_FORBIDDEN);
        }
        try {
            $result = $action();
        } catch (\OutOfBoundsException) {
            return new JsonResponse(null, Response::HTTP_NOT_FOUND);
        } catch (\DomainException $e) {
            return new JsonResponse(['errors' => [['code' => 'LD_ORDO__INVALID', 'detail' => $e->getMessage()]]], Response::HTTP_BAD_REQUEST);
        } catch (\UnexpectedValueException $e) {
            // roles/apply ohne Auflösung der Rechte (ab 1.30)
            return new JsonResponse(['errors' => [['code' => 'LD_ORDO__EXPANSION_MISSING', 'detail' => $e->getMessage()]]], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $result === null ? new JsonResponse(null, Response::HTTP_NO_CONTENT) : new JsonResponse($result);
    }
}
