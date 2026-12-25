<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Move\Api;

use Lohndruckerei\Ordo\Core\Ordo\Move\MoveService;
use Lohndruckerei\Ordo\Core\Ordo\Move\MoveSetupService;
use Lohndruckerei\Ordo\Core\Ordo\Move\MoveWarningException;
use Lohndruckerei\Ordo\Core\Ordo\Move\StationRelocateService;
use Lohndruckerei\Ordo\Core\Ordo\Station\Api\StationController;
use Lohndruckerei\Ordo\Service\OrdoAcl;
use Shopware\Core\Framework\Api\Exception\MissingPrivilegeException;
use Shopware\Core\Framework\Context;
use Shopware\Core\System\StateMachine\Exception\IllegalTransitionException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Admin-Routen „Verschieben“ (Vertrag 1.52, admin-api.md 5.34.8). Recht `ld_ordo.move` (Chef und Shop-Admin immer) prüft der Dienst,
 * weil `_acl` kein „oder“ kennt; `ld_ordo_position:update` wird nicht verlangt. Fehler wie 1.: 400 `LD_ORDO__INVALID` bzw.
 * `LD_ORDO__MOVE_WARNING`, 403 ohne Recht oder Ziel nicht erlaubt, 404.
 */
#[Route(defaults: ['_routeScope' => ['api']])]
class MoveController extends AbstractController
{
    private const PREFIX = '/api/_action/ld-ordo';

    public function __construct(
        private readonly MoveService $moves,
        private readonly MoveSetupService $setup,
        // ab Etappe 2 (5.34.11): Station abschalten mit Verlegen
        private readonly ?StationRelocateService $relocate = null,
    ) {
    }

    #[Route(path: self::PREFIX . '/position/{positionId}/move-targets', name: 'api.action.ld-ordo.position.move-targets', methods: ['GET'])]
    public function targets(string $positionId, Request $request, Context $context): Response
    {
        $workspaceId = $request->query->get('workspaceId');

        return $this->run(fn () => $this->moves->targetsOf($positionId, \is_string($workspaceId) ? $workspaceId : null, $context));
    }

    #[Route(path: self::PREFIX . '/move-targets', name: 'api.action.ld-ordo.move-targets', methods: ['POST'])]
    public function targetsOfMany(Request $request, Context $context): Response
    {
        return $this->run(fn () => $this->moves->targetsOfMany($request->request->all(), $context));
    }

    #[Route(path: self::PREFIX . '/move', name: 'api.action.ld-ordo.move', methods: ['POST'])]
    public function move(Request $request, Context $context): Response
    {
        return $this->run(fn () => $this->moves->move($request->request->all(), $context));
    }

    #[Route(path: self::PREFIX . '/move/{moveId}/undo', name: 'api.action.ld-ordo.move.undo', requirements: ['moveId' => '[0-9a-fA-F]{32}'], methods: ['POST'])]
    public function undo(string $moveId, Context $context): Response
    {
        return $this->run(fn () => $this->moves->undo(strtolower($moveId), $context));
    }

    #[Route(path: self::PREFIX . '/move/{moveId}/return', name: 'api.action.ld-ordo.move.return', requirements: ['moveId' => '[0-9a-fA-F]{32}'], methods: ['POST'])]
    public function returnToSender(string $moveId, Request $request, Context $context): Response
    {
        return $this->run(fn () => $this->moves->returnToSender(strtolower($moveId), $request->request->all(), $context));
    }

    /** 1.53.7 (5.34.15): „Zurückgeben“ – der Server wählt das Ziel (offene Verschiebung bzw. letzter erledigter Schritt); Antwort wie `POST /move` */
    #[Route(path: self::PREFIX . '/position/{positionId}/return', name: 'api.action.ld-ordo.position.return', requirements: ['positionId' => '[0-9a-fA-F]{32}'], methods: ['POST'])]
    public function returnPosition(string $positionId, Request $request, Context $context): Response
    {
        return $this->run(fn () => $this->moves->returnPosition(strtolower($positionId), $request->request->all(), $context));
    }

    #[Route(path: self::PREFIX . '/move/reasons', name: 'api.action.ld-ordo.move.reasons', defaults: ['_acl' => ['ld_ordo_position:read']], methods: ['GET'])]
    public function reasons(Request $request, Context $context): Response
    {
        $workspaceId = $request->query->get('workspaceId');

        return $this->run(fn () => $this->moves->reasonList(\is_string($workspaceId) ? $workspaceId : null, $context));
    }

    #[Route(path: self::PREFIX . '/order/{ordoOrderId}/moves', name: 'api.action.ld-ordo.order.moves', defaults: ['_acl' => ['ld_ordo_position:read']], methods: ['GET'])]
    public function orderMoves(string $ordoOrderId): Response
    {
        $result = $this->moves->orderMoves($ordoOrderId);

        return $result === null ? new JsonResponse(null, Response::HTTP_NOT_FOUND) : new JsonResponse($result);
    }

    #[Route(path: self::PREFIX . '/move/setup', name: 'api.action.ld-ordo.move.setup', methods: ['GET'])]
    public function setup(Context $context): Response
    {
        return $this->run(fn () => $this->setup->setup($context));
    }

    #[Route(path: self::PREFIX . '/move/rules', name: 'api.action.ld-ordo.move.rules', methods: ['POST'])]
    public function saveRules(Request $request, Context $context): Response
    {
        return $this->run(function () use ($request, $context): ?array {
            $this->setup->saveRules($request->request->all(), $context);

            return null;
        });
    }

    #[Route(path: self::PREFIX . '/move/reason', name: 'api.action.ld-ordo.move.reason', methods: ['POST'])]
    public function saveReason(Request $request, Context $context): Response
    {
        return $this->run(fn () => ['id' => $this->setup->saveReason($request->request->all(), $context)]);
    }

    #[Route(path: self::PREFIX . '/station/{stationId}/relocate-preview', name: 'api.action.ld-ordo.station.relocate-preview', requirements: ['stationId' => '[0-9a-fA-F]{32}'], methods: ['GET'])]
    public function relocatePreview(string $stationId, Context $context): Response
    {
        return $this->run(function () use ($stationId, $context): array {
            $this->requireSetup($context);

            return $this->relocateService()->preview($stationId, $context);
        });
    }

    #[Route(path: self::PREFIX . '/station/{stationId}/relocate', name: 'api.action.ld-ordo.station.relocate', requirements: ['stationId' => '[0-9a-fA-F]{32}'], methods: ['POST'])]
    public function relocate(string $stationId, Request $request, Context $context): Response
    {
        return $this->run(function () use ($stationId, $request, $context): array {
            $this->requireSetup($context);

            return $this->relocateService()->relocate($stationId, $request->request->all(), $context);
        });
    }

    private function requireSetup(Context $context): void
    {
        if (!StationController::maySetup($context)) {
            throw new MissingPrivilegeException([OrdoAcl::SETUP]);
        }
    }

    private function relocateService(): StationRelocateService
    {
        return $this->relocate ?? throw new \DomainException('Aufträge verschieben ist gerade nicht verfügbar. Bitte den Cache leeren.');
    }

    /** @param callable(): ?array $callback */
    private function run(callable $callback): Response
    {
        try {
            $result = $callback();
        } catch (\OutOfBoundsException|\InvalidArgumentException) {
            return new JsonResponse(null, Response::HTTP_NOT_FOUND);
        } catch (MoveWarningException $e) {
            return $this->error($e->getMessage(), 'LD_ORDO__MOVE_WARNING');
        } catch (\DomainException $e) {
            return $this->error($e->getMessage());
        } catch (IllegalTransitionException) {
            return $this->error('Dieser Schritt ist im aktuellen Status nicht erlaubt. Bitte die Seite neu laden.');
        }

        return $result === null ? new JsonResponse(null, Response::HTTP_NO_CONTENT) : new JsonResponse($result);
    }

    private function error(string $detail, string $code = 'LD_ORDO__INVALID'): JsonResponse
    {
        return new JsonResponse(['errors' => [['code' => $code, 'detail' => $detail]]], Response::HTTP_BAD_REQUEST);
    }
}
