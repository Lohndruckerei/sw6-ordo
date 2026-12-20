<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Insight\Api;

use Lohndruckerei\Ordo\Core\Ordo\Deadline\DeadlineService;
use Lohndruckerei\Ordo\Core\Ordo\Insight\CustomerGlanceService;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Vertrag 1.41 (admin-api.md 5.24): Liefertermin-Ampel je Position (W3) und „Kunde auf einen Blick“ in der Akte (W4).
 */
#[Route(defaults: ['_routeScope' => ['api']])]
class GlanceController extends AbstractController
{
    /** Offene Rechnungen und Mahnsperre sieht, wer eines dieser Rechte hat (Shop-Admin immer). */
    public const DUNNING_PRIVILEGES = ['ld_pecunia.viewer', 'ld_ordo.service', 'ld_ordo.chef'];

    public function __construct(
        private readonly DeadlineService $deadlines,
        private readonly CustomerGlanceService $glance,
    ) {
    }

    /** `positionIds` als Komma-Liste oder Array, höchstens 200; Antwort `{deadlines: {positionId: {…}}}` ohne Positionen ohne Aussage. */
    #[Route(path: '/api/_action/ld-ordo/deadlines', name: 'api.action.ld-ordo.deadlines', defaults: ['_acl' => ['ld_ordo_position:read']], methods: ['GET'])]
    public function deadlines(Request $request, Context $context): Response
    {
        $raw = $request->query->all()['positionIds'] ?? '';
        $ids = \is_array($raw) ? $raw : explode(',', (string) $raw);
        $result = $this->deadlines->forPositions(array_map('strval', $ids), $context);

        return new JsonResponse(['deadlines' => $result === [] ? new \stdClass() : $result]);
    }

    #[Route(path: '/api/_action/ld-ordo/order/{ordoOrderId}/customer', name: 'api.action.ld-ordo.order.customer', defaults: ['_acl' => ['ld_ordo_order:read']], methods: ['GET'])]
    public function customer(string $ordoOrderId, Context $context): Response
    {
        $result = $this->glance->forOrder(strtolower($ordoOrderId), self::mayReadDunning($context));

        return $result === null ? new JsonResponse(null, Response::HTTP_NOT_FOUND) : new JsonResponse($result);
    }

    public static function mayReadDunning(Context $context): bool
    {
        $source = $context->getSource();
        if (!$source instanceof AdminApiSource) {
            return false;
        }
        if ($source->isAdmin()) {
            return true;
        }
        foreach (self::DUNNING_PRIVILEGES as $privilege) {
            if ($source->isAllowed($privilege)) {
                return true;
            }
        }

        return false;
    }
}
