<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Path\Api;

use Lohndruckerei\Ordo\Core\Ordo\Deadline\DeadlineService;
use Lohndruckerei\Ordo\Core\Ordo\Deviation\DeviationInfoService;
use Lohndruckerei\Ordo\Core\Ordo\Move\MoveInfoService;
use Lohndruckerei\Ordo\Core\Ordo\Move\MoveService;
use Lohndruckerei\Ordo\Core\Ordo\Path\PathService;
use Lohndruckerei\Ordo\Core\Ordo\Path\StationCountService;
use Lohndruckerei\Ordo\Core\Ordo\Path\StationQueueService;
use Lohndruckerei\Ordo\Service\OrdoAcl;
use Lohndruckerei\Ordo\Service\TaskService;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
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
 * Admin-Routen von Stationen Stufe 2 (Vertrag 1.22, admin-api.md 5.13): Auftragsweg, Knöpfe und Aktionen, Anfrage an die
 * Datenprüfung, Problem melden, Wiedervorlage, Zuständigkeit, Wareneingang, Lagerprüfung, Stationslisten, Zähler, Protokoll.
 */
#[Route(defaults: ['_routeScope' => ['api']])]
class PathController extends AbstractController
{
    private const PREFIX = '/api/_action/ld-ordo';

    public function __construct(
        private readonly PathService $paths,
        private readonly StationQueueService $queues,
        private readonly TaskService $tasks,
        private readonly ?DeadlineService $deadlines = null,
        private readonly ?StationCountService $stationCounts = null,
        // ab 1.52 (5.34.4): Kennzeichen `moveIn` je Zeile der Stationsliste
        private readonly ?MoveInfoService $moveInfo = null,
        // ab 1.53 (5.35.3): Kennzeichen `deviation` je Zeile der Stationsliste
        private readonly ?DeviationInfoService $deviationInfo = null,
        // ab 1.53.5: `canMove` je Position in den Knöpfen
        private readonly ?MoveService $moveService = null,
    ) {
    }

    #[Route(path: self::PREFIX . '/order/{ordoOrderId}/path', name: 'api.action.ld-ordo.order.path', defaults: ['_acl' => ['ld_ordo_position:read']], methods: ['GET'])]
    public function path(string $ordoOrderId, Context $context): Response
    {
        return $this->found($this->paths->path($ordoOrderId, $context));
    }

    #[Route(path: self::PREFIX . '/order/{ordoOrderId}/actions', name: 'api.action.ld-ordo.order.actions', defaults: ['_acl' => ['ld_ordo_position:read']], methods: ['GET'])]
    public function actions(string $ordoOrderId, Context $context): Response
    {
        if ($this->moveService === null) {
            return $this->found($this->paths->actions($ordoOrderId, $context));
        }
        $loaded = $this->paths->load($ordoOrderId, $context);
        if ($loaded === null) {
            return $this->found(null);
        }
        $result = $this->paths->actionsFor($loaded, $context);
        // 1.53.5: „Verschieben“ nur anbieten, wenn move-targets eine Quelle fände (Befund 25.12.: sonst nur „geht nicht“);
        // 1.53.7 (5.34.15): Werkzeugkasten `moveButton`, `returnButton`, eine Berechnung für alle Positionen
        foreach ($this->moveService->toolboxOf($loaded, $context) as $positionId => $box) {
            if (isset($result['positions'][$positionId])) {
                $result['positions'][$positionId] += $box;
            }
        }

        return $this->found($result);
    }

    #[Route(
        path: self::PREFIX . '/position/{positionId}/action/{key}',
        name: 'api.action.ld-ordo.position.action',
        requirements: ['key' => '[a-z_]+(:[a-z0-9_.-]+)?'],
        defaults: ['_acl' => ['ld_ordo_position:update']],
        methods: ['POST'],
    )]
    public function action(string $positionId, string $key, Request $request, Context $context): Response
    {
        return $this->run(fn () => $this->paths->execute($positionId, $key, $request->request->all(), $context));
    }

    #[Route(path: self::PREFIX . '/position/{positionId}/artwork-request', name: 'api.action.ld-ordo.position.artwork-request', defaults: ['_acl' => ['ld_ordo_position:update']], methods: ['POST'])]
    public function artworkRequest(string $positionId, Request $request, Context $context): Response
    {
        return $this->run(function () use ($positionId, $request, $context): array {
            $result = $this->paths->execute($positionId, 'back', ['target' => 'artwork', 'reason' => $request->request->get('reason')], $context);

            return ['requestId' => $result['requestId'] ?? null, 'path' => $result['path']];
        });
    }

    #[Route(path: self::PREFIX . '/position/{positionId}/problem', name: 'api.action.ld-ordo.position.problem', defaults: ['_acl' => ['ld_ordo_position:update']], methods: ['POST'])]
    public function problem(string $positionId, Request $request, Context $context): Response
    {
        return $this->run(function () use ($positionId, $request, $context): array {
            $result = $this->paths->execute($positionId, 'problem', $request->request->all(), $context);

            return ['taskId' => $result['taskId'] ?? null];
        });
    }

    #[Route(path: self::PREFIX . '/follow-up', name: 'api.action.ld-ordo.follow-up', defaults: ['_acl' => ['ld_ordo_position:update']], methods: ['POST'])]
    public function followUp(Request $request, Context $context): Response
    {
        return $this->run(fn () => ['taskId' => $this->paths->followUp($request->request->all(), $context)]);
    }

    #[Route(path: self::PREFIX . '/task/{taskId}/assign', name: 'api.action.ld-ordo.task.assign', defaults: ['_acl' => ['ld_ordo_task:read']], methods: ['POST'])]
    public function assign(string $taskId, Request $request, Context $context): Response
    {
        $user = $request->request->get('assignedUserId');
        $workspace = $request->request->get('workspaceId');
        if (($user !== null && (!\is_string($user) || !Uuid::isValid($user))) || ($workspace !== null && (!\is_string($workspace) || !Uuid::isValid($workspace)))) {
            return $this->error('Bitte eine gültige Person bzw. einen gültigen Arbeitsplatz wählen.');
        }
        $reason = $request->request->get('reason');

        return $this->run(function () use ($taskId, $user, $workspace, $request, $reason, $context): ?array {
            $this->tasks->assign($taskId, $user !== null ? strtolower($user) : null, $workspace !== null ? strtolower($workspace) : null,
                $request->request->has('workspaceId'), \is_string($reason) ? $reason : null, $context);

            return null;
        });
    }

    #[Route(path: self::PREFIX . '/position/{positionId}/goods-in', name: 'api.action.ld-ordo.position.goods-in', defaults: ['_acl' => ['ld_ordo.editor']], methods: ['POST'])]
    public function goodsIn(string $positionId, Request $request, Context $context): Response
    {
        $next = $request->request->get('next');

        return $this->run(fn () => ['goodsIn' => $this->paths->setGoodsIn($positionId, $next === '' ? null : $next,
            $request->request->all()['processes'] ?? [], PathService::text($request->request->get('reason'), PathService::MAX_REASON), $context)]);
    }

    #[Route(path: self::PREFIX . '/position/{positionId}/stock-check', name: 'api.action.ld-ordo.position.stock-check', defaults: ['_acl' => ['ld_ordo_position:update']], methods: ['POST'])]
    public function stockCheck(string $positionId, Request $request, Context $context): Response
    {
        $source = $context->getSource();
        if ($source instanceof AdminApiSource && !$source->isAdmin() && !$source->isAllowed(OrdoAcl::EDITOR) && !$source->isAllowed(OrdoAcl::SERVICE)) {
            throw new MissingPrivilegeException([OrdoAcl::SERVICE]);
        }
        $result = $request->request->get('result');

        return $this->run(fn () => ['stockCheck' => $this->paths->stockCheck($positionId, \is_string($result) ? $result : '',
            PathService::text($request->request->get('note'), PathService::MAX_REASON), $context)]);
    }

    // Welle 1 O14 (Code-Prüfung 4.4): Zahlen nur mit Leserecht auf Positionen
    /**
     * Zählvertrag 1.44 (5.27.3): Zahlen aller Stationen des Benutzers, auch fremder (`ordo.station_counts.collect`). Jeder angemeldete
     * Admin-Benutzer; Ordo-Stationen werden weiter nur mit `ld_ordo_position:read` gezählt.
     */
    #[Route(path: self::PREFIX . '/stations/counts', name: 'api.action.ld-ordo.stations.counts', methods: ['POST'])]
    public function counts(Request $request, Context $context): Response
    {
        $ids = $request->request->all()['stationIds'] ?? [];
        $ids = \is_array($ids) ? array_values(array_filter($ids, 'is_string')) : [];
        if ($this->stationCounts !== null) {
            $counts = $this->stationCounts->collect($ids, $context);
        } else {
            OrdoAcl::requireAny($context, ['ld_ordo_position:read']);
            $counts = $this->queues->counts($ids);
        }

        return new JsonResponse($counts === [] ? new \stdClass() : $counts);
    }

    #[Route(path: self::PREFIX . '/station/{stationId}/positions', name: 'api.action.ld-ordo.station.positions', defaults: ['_acl' => ['ld_ordo_position:read']], methods: ['GET'])]
    public function stationPositions(string $stationId, Request $request, Context $context): Response
    {
        $term = $request->query->get('term');
        $result = Uuid::isValid($stationId) ? $this->queues->positions(strtolower($stationId), (int) $request->query->get('page', '1'),
            (int) $request->query->get('limit', '25'), \is_string($term) ? $term : null, $request->query->get('sort') === 'dueDate' ? 'dueDate' : null) : null;
        if (\is_array($result) && $this->deadlines !== null && ($result['positions'] ?? []) !== []) {
            // 1.41 W3: Liefertermin-Ampel je Zeile (`deadline`, null = keine Aussage)
            $deadlines = $this->deadlines->forPositions(array_column($result['positions'], 'positionId'), $context);
            foreach ($result['positions'] as &$row) {
                $row['deadline'] = $deadlines[$row['positionId']] ?? null;
            }
            unset($row);
        }
        if (\is_array($result) && $this->moveInfo !== null && ($result['positions'] ?? []) !== []) {
            $moveIn = $this->moveInfo->moveIn(array_column($result['positions'], 'positionId'), $context);
            foreach ($result['positions'] as &$row) {
                $row['moveIn'] = $moveIn[$row['positionId']] ?? null;
            }
            unset($row);
        }
        if (\is_array($result) && $this->moveService !== null && ($result['positions'] ?? []) !== []) {
            // 1.53.7 (5.34.15): Werkzeugkasten je Zeile, eine Berechnung für alle Zeilen (je Bestellung ein Weg)
            $boxes = $this->moveService->toolboxFor(array_column($result['positions'], 'positionId'), $context);
            foreach ($result['positions'] as &$row) {
                $box = $boxes[strtolower((string) $row['positionId'])] ?? MoveInfoService::noToolbox();
                $row['moveButton'] = $box['moveButton'];
                $row['returnButton'] = $box['returnButton'];
            }
            unset($row);
        }
        if (\is_array($result) && $this->deviationInfo !== null && ($result['positions'] ?? []) !== []) {
            // 1.53 (5.35.3): `deviation` {count, open} bzw. null ohne Abweichung
            $deviations = $this->deviationInfo->flags(array_column($result['positions'], 'positionId'));
            foreach ($result['positions'] as &$row) {
                $row['deviation'] = $deviations[$row['positionId']] ?? null;
            }
            unset($row);
        }

        return $this->found($result, false);
    }

    #[Route(path: self::PREFIX . '/order/{ordoOrderId}/history', name: 'api.action.ld-ordo.order.history', defaults: ['_acl' => ['ld_ordo_event:read']], methods: ['GET'])]
    public function history(string $ordoOrderId, Request $request): Response
    {
        if (!Uuid::isValid($ordoOrderId)) {
            return new JsonResponse(null, Response::HTTP_NOT_FOUND);
        }
        $positionId = $request->query->get('positionId');
        $section = $request->query->get('section');

        return new JsonResponse(['entries' => $this->queues->history(strtolower($ordoOrderId), \is_string($positionId) ? $positionId : null,
            \is_string($section) ? $section : null)]);
    }

    /** @param bool $keyed `positions` ist ein Objekt je Positions-ID (path, actions), sonst eine Liste (Stationsliste) */
    private function found(?array $data, bool $keyed = true): JsonResponse
    {
        if ($data === null) {
            return new JsonResponse(null, Response::HTTP_NOT_FOUND);
        }
        if ($keyed && isset($data['positions']) && $data['positions'] === []) {
            $data['positions'] = new \stdClass();
        }

        return new JsonResponse($data);
    }

    /** @param callable(): ?array $callback */
    private function run(callable $callback): Response
    {
        try {
            $result = $callback();
        } catch (\OutOfBoundsException|\InvalidArgumentException) {
            return new JsonResponse(null, Response::HTTP_NOT_FOUND);
        } catch (\DomainException $e) {
            return $this->error($e->getMessage());
        } catch (IllegalTransitionException) {
            return $this->error('Dieser Schritt ist im aktuellen Status nicht erlaubt. Bitte die Seite neu laden.');
        }

        return $result === null ? new JsonResponse(null, Response::HTTP_NO_CONTENT) : new JsonResponse($result);
    }

    private function error(string $detail): JsonResponse
    {
        return new JsonResponse(['errors' => [['code' => 'LD_ORDO__INVALID', 'detail' => $detail]]], Response::HTTP_BAD_REQUEST);
    }
}
