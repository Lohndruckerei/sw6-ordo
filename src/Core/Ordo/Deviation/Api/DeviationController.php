<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Deviation\Api;

use Lohndruckerei\Ordo\Core\Ordo\Deviation\DeviationRules;
use Lohndruckerei\Ordo\Core\Ordo\Deviation\DeviationService;
use Lohndruckerei\Ordo\Service\OrdoAcl;
use Shopware\Core\Framework\Context;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * „Abweichung von der Bestellung“ (Vertrag 1.53, admin-api.md 5.35.3): Liste je Akte und Entscheidung des Kundenservice.
 * Nachberechnen läuft über `POST /order/{ordoOrderId}/charge` mit `deviationId` (ChargeController).
 */
#[Route(defaults: ['_routeScope' => ['api']])]
class DeviationController extends AbstractController
{
    private const PREFIX = '/api/_action/ld-ordo';

    /** Entscheiden: Kundenservice oder Bearbeiten; Chef immer (Shop-Admin ohnehin). */
    public const DECIDE_PRIVILEGES = [OrdoAcl::SERVICE, OrdoAcl::EDITOR, OrdoAcl::CHEF];

    public function __construct(private readonly DeviationService $deviations)
    {
    }

    #[Route(path: self::PREFIX . '/order/{ordoOrderId}/deviations', name: 'api.action.ld-ordo.order.deviations', defaults: ['_acl' => ['ld_ordo_order:read']], methods: ['GET'])]
    public function list(string $ordoOrderId, Request $request): Response
    {
        $all = \in_array((string) $request->query->get('all', ''), ['1', 'true'], true);

        return self::run(fn () => $this->deviations->list(strtolower($ordoOrderId), $all));
    }

    #[Route(path: self::PREFIX . '/deviation/{deviationId}/decide', name: 'api.action.ld-ordo.deviation.decide', defaults: ['_acl' => ['ld_ordo_order:read']], methods: ['POST'])]
    public function decide(string $deviationId, Request $request, Context $context): Response
    {
        OrdoAcl::requireAny($context, self::DECIDE_PRIVILEGES);

        return self::run(fn () => ['deviation' => $this->deviations->decide(strtolower($deviationId), $request->request->all(), $context)]);
    }

    private static function run(callable $action): Response
    {
        try {
            return new JsonResponse($action());
        } catch (\OutOfBoundsException $e) {
            return new JsonResponse(['errors' => [['code' => 'ORDO__NOT_FOUND', 'detail' => $e->getMessage()]]], Response::HTTP_NOT_FOUND);
        } catch (\InvalidArgumentException $e) {
            $code = $e->getCode() === DeviationRules::ERR_SURCHARGE ? 'LD_ORDO__DEVIATION_USE_CHARGE' : 'LD_ORDO__INVALID';

            return new JsonResponse(['errors' => [['code' => $code, 'detail' => $e->getMessage()]]], Response::HTTP_BAD_REQUEST);
        } catch (\DomainException $e) {
            return new JsonResponse(['errors' => [['code' => 'LD_ORDO__DEVIATION_LOCKED', 'detail' => $e->getMessage()]]], Response::HTTP_BAD_REQUEST);
        }
    }
}
