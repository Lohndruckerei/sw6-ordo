<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Controller\Api;

use Lohndruckerei\Ordo\Core\Ordo\Shipping\HandoverService;
use Lohndruckerei\Ordo\Service\TaskService;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Aufgabenliste (Vertrag admin-api.md 5.1): erledigen, zurückstellen, Freigabe-Erinnerungen neu starten.
 * Lesen geht über die DAL (`ld_ordo_task:read`). Ob jemand eine Aufgabe erledigen darf (Bereichsrecht oder
 * `ld_ordo.editor`), prüft TaskService → 403.
 */
#[Route(defaults: ['_routeScope' => ['api']])]
class TaskController extends AbstractController
{
    public function __construct(
        private readonly TaskService $tasks,
        private readonly ?HandoverService $handover = null,
    ) {
    }

    #[Route(
        path: '/api/_action/ld-ordo/task/{taskId}/done',
        name: 'api.action.ld-ordo.task.done',
        defaults: ['_acl' => ['ld_ordo_task:read']],
        methods: ['POST'],
    )]
    public function done(string $taskId, Request $request, Context $context): Response
    {
        return $this->run($taskId, function () use ($taskId, $request, $context): void {
            $this->tasks->done($taskId, $this->string($request, 'reason'), $context);
            // Übergabekorb (Vertrag 1.24, 5.15.8): Protokoll und Ereignis für Pecunia
            $this->handover?->done($taskId, $this->string($request, 'reason'), $context);
        });
    }

    #[Route(
        path: '/api/_action/ld-ordo/task/{taskId}/snooze',
        name: 'api.action.ld-ordo.task.snooze',
        defaults: ['_acl' => ['ld_ordo_task:read']],
        methods: ['POST'],
    )]
    public function snooze(string $taskId, Request $request, Context $context): Response
    {
        return $this->run($taskId, fn () => $this->tasks->snooze($taskId, $request->request->get('until'), $request->request->get('reason'), $context));
    }

    #[Route(
        path: '/api/_action/ld-ordo/task/{taskId}/restart-approval-reminders',
        name: 'api.action.ld-ordo.task.restart-approval-reminders',
        defaults: ['_acl' => ['ld_ordo.editor']],
        methods: ['POST'],
    )]
    public function restartApprovalReminders(string $taskId, Request $request, Context $context): Response
    {
        return $this->run($taskId, fn () => $this->tasks->restartApprovalReminders($taskId, $this->string($request, 'reason'), $context));
    }

    private function run(string $taskId, callable $action): Response
    {
        if (!Uuid::isValid($taskId)) {
            return new JsonResponse(null, Response::HTTP_NOT_FOUND);
        }
        try {
            $action();
        } catch (\OutOfBoundsException) {
            return new JsonResponse(null, Response::HTTP_NOT_FOUND);
        } catch (\DomainException $e) {
            return new JsonResponse(['errors' => [['code' => 'LD_ORDO__INVALID', 'detail' => $e->getMessage()]]], Response::HTTP_BAD_REQUEST);
        }

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }

    private function string(Request $request, string $key): ?string
    {
        $value = $request->request->get($key);

        return \is_string($value) ? $value : null;
    }
}
