<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Controller\Api;

use Lohndruckerei\Ordo\Core\Ordo\Move\MoveService;
use Lohndruckerei\Ordo\Service\AssignmentService;
use Lohndruckerei\Ordo\Service\OrderFileService;
use Lohndruckerei\Ordo\Service\OrdoAcl;
use Lohndruckerei\Ordo\Service\PositionState;
use Lohndruckerei\Ordo\Service\SupplierOrderManager;
use Shopware\Core\Framework\Api\Exception\MissingPrivilegeException;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\StateMachine\Exception\IllegalTransitionException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Admin-API von Ordo. Statuswechsel nur hierüber (nicht über die generische State-Machine-Route),
 * damit jeder Wechsel mit Grund im Protokoll landet.
 */
#[Route(defaults: ['_routeScope' => ['api']])]
class OrdoController extends AbstractController
{
    private const MAX_REASON = 500;

    public function __construct(
        private readonly OrderFileService $orderFileService,
        private readonly AssignmentService $assignmentService,
        private readonly SupplierOrderManager $supplierOrderManager,
        // MoveService als Closure (1.52.1: Halt aus einer Verschiebung beim Lieferantenwechsel lösen)
        private readonly ?\Closure $moves = null,
    ) {
    }

    /** „Lieferant wechseln“ nur Kundenservice und Chef (1.52.1); Logistik hat `ld_ordo.editor`, aber nicht `ld_ordo.service`. */
    private function requireReroute(Context $context): void
    {
        if (!OrdoAcl::mayReroute($context)) {
            throw new MissingPrivilegeException([OrdoAcl::SERVICE]);
        }
    }

    /** @param list<string>|null $changeable */
    private function releaseMoveHold(string $positionId, ?array $changeable, ?string $reason): void
    {
        $moves = $this->moves !== null ? ($this->moves)() : null;
        if ($moves instanceof MoveService) {
            $moves->releaseHoldForReroute($positionId, $changeable, 'Lieferant gewechselt' . ($reason !== null && trim($reason) !== '' ? ': ' . $reason : ''));
        }
    }

    #[Route(
        path: '/api/_action/ld-ordo/order/{ordoOrderId}/supplier-orders',
        name: 'api.action.ld-ordo.order.supplier-orders',
        defaults: ['_acl' => ['ld_ordo_order:read']],
        methods: ['GET'],
    )]
    public function supplierOrders(string $ordoOrderId, Context $context): Response
    {
        if (!Uuid::isValid($ordoOrderId)) {
            return new JsonResponse(null, Response::HTTP_NOT_FOUND);
        }
        try {
            return new JsonResponse($this->supplierOrderManager->plan($ordoOrderId, $context));
        } catch (\DomainException $e) {
            return $this->error($e->getMessage());
        }
    }

    #[Route(
        path: '/api/_action/ld-ordo/order/{ordoOrderId}/supplier/{supplierId}/{mode}',
        name: 'api.action.ld-ordo.order.supplier-order',
        requirements: ['mode' => 'preview|send'],
        defaults: ['_acl' => ['ld_ordo.editor']],
        methods: ['POST'],
    )]
    public function supplierOrder(string $ordoOrderId, string $supplierId, string $mode, Request $request, Context $context): Response
    {
        if (!Uuid::isValid($ordoOrderId) || !Uuid::isValid($supplierId)) {
            return new JsonResponse(null, Response::HTTP_NOT_FOUND);
        }
        $positionIds = $request->request->all()['positionIds'] ?? null;
        $positionIds = \is_array($positionIds) ? array_values(array_filter($positionIds, static fn ($id): bool => \is_string($id) && Uuid::isValid($id))) : null;
        try {
            return new JsonResponse($mode === 'preview'
                ? $this->supplierOrderManager->preview($ordoOrderId, $supplierId, $positionIds, $context)
                : $this->supplierOrderManager->send($ordoOrderId, $supplierId, $positionIds, $context));
        } catch (\DomainException $e) {
            return $this->error($e->getMessage());
        }
    }

    #[Route(
        path: '/api/_action/ld-ordo/order/{ordoOrderId}/supplier-candidates',
        name: 'api.action.ld-ordo.order.supplier-candidates',
        defaults: ['_acl' => ['ld_ordo_position:read']],
        methods: ['GET'],
    )]
    public function supplierCandidates(string $ordoOrderId, Context $context): Response
    {
        if (!Uuid::isValid($ordoOrderId)) {
            return new JsonResponse(null, Response::HTTP_NOT_FOUND);
        }
        $purchase = OrdoAcl::canSeePurchase($context);
        $positions = $this->assignmentService->candidates($ordoOrderId, $purchase, $context);
        foreach ($this->supplierOrderManager->cancelInfo($ordoOrderId, $context) as $positionId => $info) {
            if (isset($positions[$positionId])) {
                $positions[$positionId] += $info;
            }
        }

        return new JsonResponse([
            'purchase' => $purchase,
            'cancelAvailable' => $this->supplierOrderManager->isCancelAvailable(),
            'positions' => $positions,
        ]);
    }

    #[Route(
        path: '/api/_action/ld-ordo/position/{positionId}/cancel-redirect/{mode}',
        name: 'api.action.ld-ordo.position.cancel-redirect',
        requirements: ['mode' => 'preview|send'],
        defaults: ['_acl' => ['ld_ordo.editor']],
        methods: ['POST'],
    )]
    public function cancelRedirect(string $positionId, string $mode, Request $request, Context $context): Response
    {
        if (!Uuid::isValid($positionId)) {
            return new JsonResponse(null, Response::HTTP_NOT_FOUND);
        }
        $this->requireReroute($context);
        $reason = $request->request->get('reason');
        $reason = \is_string($reason) ? mb_substr($reason, 0, self::MAX_REASON) : null;
        try {
            if ($mode === 'send') {
                $this->releaseMoveHold($positionId, null, $reason);
            }
            if ($mode === 'preview') {
                return new JsonResponse($this->supplierOrderManager->cancelPreview($positionId, $reason, $context));
            }
            $target = $request->request->get('target');
            $supplierId = $request->request->get('supplierId');

            return new JsonResponse($this->supplierOrderManager->cancelAndRedirect(
                $positionId,
                \is_string($target) && $target !== '' ? $target : null,
                \is_string($supplierId) && Uuid::isValid($supplierId) ? $supplierId : null,
                $reason,
                $context,
            ));
        } catch (\DomainException $e) {
            return $this->error($e->getMessage());
        }
    }

    #[Route(
        path: '/api/_action/ld-ordo/position/{positionId}/assign',
        name: 'api.action.ld-ordo.position.assign',
        defaults: ['_acl' => ['ld_ordo.editor']],
        methods: ['POST'],
    )]
    public function assign(string $positionId, Request $request, Context $context): Response
    {
        if (!Uuid::isValid($positionId)) {
            return new JsonResponse(null, Response::HTTP_NOT_FOUND);
        }
        $this->requireReroute($context);
        $target = $request->request->get('target');
        $supplierId = $request->request->get('supplierId');
        $reason = $request->request->get('reason');
        try {
            $this->releaseMoveHold($positionId, AssignmentService::CHANGEABLE, \is_string($reason) ? $reason : null);
            $this->orderFileService->setAssignment(
                $positionId,
                \is_string($target) && $target !== '' ? $target : null,
                \is_string($supplierId) && Uuid::isValid($supplierId) ? $supplierId : null,
                \is_string($reason) ? mb_substr($reason, 0, self::MAX_REASON) : null,
                $context,
            );
        } catch (\DomainException $e) {
            return $this->error($e->getMessage());
        }

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }

    #[Route(
        path: '/api/_action/ld-ordo/position/{positionId}/transitions',
        name: 'api.action.ld-ordo.position.transitions',
        defaults: ['_acl' => ['ld_ordo_position:read']],
        methods: ['GET'],
    )]
    public function transitions(string $positionId, Context $context): Response
    {
        if (!Uuid::isValid($positionId)) {
            return new JsonResponse(null, Response::HTTP_NOT_FOUND);
        }

        return new JsonResponse(['transitions' => $this->orderFileService->availableTransitions($positionId, $context)]);
    }

    #[Route(
        path: '/api/_action/ld-ordo/order/{ordoOrderId}/transitions',
        name: 'api.action.ld-ordo.order.transitions',
        defaults: ['_acl' => ['ld_ordo_position:read']],
        methods: ['GET'],
    )]
    public function orderTransitions(string $ordoOrderId, Context $context): Response
    {
        $positions = Uuid::isValid($ordoOrderId) ? $this->orderFileService->availableTransitionsForOrder(strtolower($ordoOrderId), $context) : null;
        if ($positions === null) {
            return new JsonResponse(null, Response::HTTP_NOT_FOUND);
        }

        // Vertrag 1.11: immer ein Objekt, auch ohne Positionen
        return new JsonResponse(['positions' => $positions === [] ? new \stdClass() : $positions]);
    }

    #[Route(
        path: '/api/_action/ld-ordo/position/{positionId}/transition/{action}',
        name: 'api.action.ld-ordo.position.transition',
        defaults: ['_acl' => ['ld_ordo_position:update']],
        methods: ['POST'],
    )]
    public function transition(string $positionId, string $action, Request $request, Context $context): Response
    {
        if (!Uuid::isValid($positionId)) {
            return new JsonResponse(null, Response::HTTP_NOT_FOUND);
        }

        $reason = $request->request->get('reason');
        $reason = \is_string($reason) ? mb_substr(trim($reason), 0, self::MAX_REASON) : null;
        if ($action === 'hold' && ($reason === null || $reason === '')) {
            return $this->error('Zum Anhalten bitte einen Grund angeben, z. B. „Rückfrage zur Folienfarbe offen“.');
        }
        if (str_starts_with($action, PositionState::MOVE_PREFIX) && ($reason === null || $reason === '')) {
            return $this->error('Für „Weiter an …“ bitte einen Grund angeben, z. B. „Kaschierung entfällt, direkt in den Versand“.');
        }

        try {
            $position = $this->orderFileService->transition($positionId, $action, $reason, $context);
        } catch (IllegalTransitionException) {
            return $this->error('Dieser Statuswechsel ist im aktuellen Status nicht erlaubt. Bitte Seite neu laden.');
        }

        return new JsonResponse(['stateId' => $position->getStateId()]);
    }

    #[Route(
        path: '/api/_action/ld-ordo/order/{orderId}/ensure',
        name: 'api.action.ld-ordo.order.ensure',
        defaults: ['_acl' => ['ld_ordo_order:create']],
        methods: ['POST'],
    )]
    public function ensure(string $orderId, Context $context): Response
    {
        if (!Uuid::isValid($orderId)) {
            return new JsonResponse(null, Response::HTTP_NOT_FOUND);
        }
        $id = $this->orderFileService->ensure($orderId, $context, 'manual');

        return $id === null ? new JsonResponse(null, Response::HTTP_NOT_FOUND) : new JsonResponse(['id' => $id]);
    }

    #[Route(
        path: '/api/_action/ld-ordo/order/{ordoOrderId}/note',
        name: 'api.action.ld-ordo.order.note',
        defaults: ['_acl' => ['ld_ordo_event:create']],
        methods: ['POST'],
    )]
    public function note(string $ordoOrderId, Request $request, Context $context): Response
    {
        $text = $request->request->get('text');
        if (!Uuid::isValid($ordoOrderId) || !\is_string($text) || trim($text) === '') {
            return $this->error('Bitte einen Text für die Notiz eingeben.');
        }
        $this->orderFileService->log($ordoOrderId, 'note', mb_substr(trim($text), 0, 5000), null, $context);

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }

    private function error(string $detail): JsonResponse
    {
        return new JsonResponse(['errors' => [['code' => 'LD_ORDO__INVALID', 'detail' => $detail]]], Response::HTTP_BAD_REQUEST);
    }
}
