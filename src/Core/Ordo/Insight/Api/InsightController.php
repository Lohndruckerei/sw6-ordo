<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Insight\Api;

use Lohndruckerei\Ordo\Core\Ordo\Insight\ContactService;
use Lohndruckerei\Ordo\Core\Ordo\Insight\ContradictionRules;
use Lohndruckerei\Ordo\Core\Ordo\Insight\ContradictionService;
use Lohndruckerei\Ordo\Core\Ordo\Insight\CostingService;
use Lohndruckerei\Ordo\Core\Ordo\Insight\HomeService;
use Lohndruckerei\Ordo\Core\Ordo\Insight\StatisticsRules;
use Lohndruckerei\Ordo\Core\Ordo\Insight\StatisticsService;
use Lohndruckerei\Ordo\Service\OrdoAcl;
use Shopware\Core\Framework\Context;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Stationen Stufe 5 (Vertrag 1.25, admin-api.md 5.16): Startseiten, Kontakt-Knöpfe, Chef-Statistik und Nachkalkulation.
 * Statistik nur mit `ld_ordo.chef`, Nachkalkulation nur mit `ld_ordo.purchase` + `ld_mensura.purchase` (serverseitig).
 */
#[Route(defaults: ['_routeScope' => ['api']])]
class InsightController extends AbstractController
{
    private const PREFIX = '/api/_action/ld-ordo';

    public function __construct(
        private readonly HomeService $home,
        private readonly ContactService $contact,
        private readonly StatisticsService $statistics,
        private readonly CostingService $costing,
        private readonly ?ContradictionService $contradictions = null,
    ) {
    }

    #[Route(path: self::PREFIX . '/home', name: 'api.action.ld-ordo.home', methods: ['GET'])]
    public function home(Request $request, Context $context): Response
    {
        $workspaceId = $request->query->get('workspaceId');

        return $this->run(fn () => $this->home->home(\is_string($workspaceId) && $workspaceId !== '' ? $workspaceId : null, $context));
    }

    #[Route(path: self::PREFIX . '/order/{orderId}/contact', name: 'api.action.ld-ordo.order.contact', defaults: ['_acl' => ['ld_ordo_order:read', 'order:read']], methods: ['GET'])]
    public function contact(string $orderId, Request $request, Context $context): Response
    {
        $lineItemId = $request->query->get('lineItemId');

        return $this->run(fn () => $this->contact->forOrder($orderId, \is_string($lineItemId) && $lineItemId !== '' ? $lineItemId : null, $context));
    }

    #[Route(path: self::PREFIX . '/order/{orderId}/contact-log', name: 'api.action.ld-ordo.order.contact-log', defaults: ['_acl' => ['ld_ordo_event:create']], methods: ['POST'])]
    public function contactLog(string $orderId, Request $request, Context $context): Response
    {
        $lineItemId = $request->request->get('lineItemId');
        $template = $request->request->get('template');

        return $this->run(function () use ($orderId, $request, $lineItemId, $template, $context) {
            try {
                $this->contact->log($orderId, (string) $request->request->get('channel', ''), \is_string($lineItemId) && $lineItemId !== '' ? $lineItemId : null,
                    \is_string($template) && $template !== '' ? $template : null, $context);
            } catch (\InvalidArgumentException $e) {
                throw new \DomainException($e->getMessage());
            }

            return null;
        });
    }

    #[Route(path: self::PREFIX . '/statistics/{kind}', name: 'api.action.ld-ordo.statistics', requirements: ['kind' => 'revenue|flow|off-path|complaints|stale|contradictions'], defaults: ['_acl' => [OrdoAcl::CHEF]], methods: ['GET'])]
    public function statistics(string $kind, Request $request, Context $context): Response
    {
        return $this->run(function () use ($kind, $request, $context) {
            $zone = $this->statistics->zone($context);
            if ($kind === 'contradictions') {
                // E-4a (1.50, 5.33): Ergebnis der letzten nächtlichen Prüfung
                return $this->contradictionList(false);
            }
            if ($kind === 'stale') {
                // B1 (1.40, 5.16.7): ohne Zeitraum – alles Offene ohne Bewegung seit mehr als 2 Arbeitstagen
                return $this->statistics->stale($zone);
            }
            [$from, $to] = StatisticsRules::range(self::query($request, 'from'), self::query($request, 'to'), $zone);

            return match ($kind) {
                'revenue' => $this->statistics->revenue($from, $to, self::query($request, 'group') ?? 'day', self::query($request, 'by') ?? 'total', $zone),
                'flow' => $this->statistics->flow($from, $to, $context),
                'off-path' => $this->statistics->offPath($from, $to, self::query($request, 'open') === '1'),
                default => $this->statistics->complaints($from, $to),
            } + ['from' => $from->setTimezone($zone)->format('Y-m-d'), 'to' => $to->setTimezone($zone)->modify('-1 day')->format('Y-m-d')];
        });
    }

    /** E-4a (1.50, 5.33): „Jetzt prüfen“ (nur Chef). */
    #[Route(path: self::PREFIX . '/statistics/contradictions/run', name: 'api.action.ld-ordo.statistics.contradictions-run', defaults: ['_acl' => [OrdoAcl::CHEF]], methods: ['POST'])]
    public function contradictionsRun(): Response
    {
        return $this->run(fn () => $this->contradictionList(true));
    }

    /** @return array<string, mixed> */
    private function contradictionList(bool $run): array
    {
        if ($this->contradictions === null) {
            return ['checkedAt' => null, 'count' => 0, 'items' => [], 'checks' => [], 'kinds' => ContradictionRules::labels()];
        }

        return ($run ? $this->contradictions->run() : $this->contradictions->last()) + ['kinds' => ContradictionRules::labels()];
    }

    #[Route(path: self::PREFIX . '/costing', name: 'api.action.ld-ordo.costing', methods: ['GET'])]
    public function costing(Request $request, Context $context): Response
    {
        if (!OrdoAcl::canSeePurchase($context)) {
            return self::forbidden();
        }

        return $this->run(function () use ($request, $context) {
            $zone = $this->statistics->zone($context);
            [$from, $to] = StatisticsRules::range(self::query($request, 'from'), self::query($request, 'to'), $zone);

            return $this->costing->overview($from, $to, self::query($request, 'by') ?? 'order', self::query($request, 'onlyDeviation') === '1', $this->lang($context))
                + ['from' => $from->setTimezone($zone)->format('Y-m-d'), 'to' => $to->setTimezone($zone)->modify('-1 day')->format('Y-m-d')];
        });
    }

    #[Route(path: self::PREFIX . '/order/{ordoOrderId}/costing', name: 'api.action.ld-ordo.order.costing', methods: ['GET'])]
    public function orderCosting(string $ordoOrderId, Context $context): Response
    {
        if (!OrdoAcl::canSeePurchase($context)) {
            return self::forbidden();
        }

        return $this->run(fn () => $this->costing->forOrder($ordoOrderId, $this->lang($context)));
    }

    private function lang(Context $context): string
    {
        $locale = $this->statistics->userLocale($context);

        return $locale === null || str_starts_with(strtolower($locale), 'de') ? 'de' : 'en';
    }

    private static function query(Request $request, string $key): ?string
    {
        $value = $request->query->get($key);

        return \is_string($value) && $value !== '' ? $value : null;
    }

    private static function forbidden(): JsonResponse
    {
        return new JsonResponse(['errors' => [['status' => '403', 'code' => 'FRAMEWORK__MISSING_PRIVILEGE_ERROR', 'title' => 'Forbidden',
            'detail' => json_encode(['message' => 'Missing privilege', 'missingPrivileges' => [OrdoAcl::PURCHASE, OrdoAcl::MENSURA_PURCHASE]])]]], Response::HTTP_FORBIDDEN);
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
