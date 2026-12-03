<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Controller\Api;

use Lohndruckerei\Ordo\Service\OrdoAcl;
use Lohndruckerei\Ordo\Service\StageService;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Stand je Position von Hand setzen (Vertrag admin-api.md 5.2, KONZEPT E25). Recht `ld_ordo.stage`, Grund Pflicht.
 * Den Katalog liest und pflegt der Arbeitsplatz über die DAL (`ld_ordo_stage`, `ld_ordo_stage_trigger`).
 */
#[Route(defaults: ['_routeScope' => ['api']])]
class StageController extends AbstractController
{
    public function __construct(private readonly StageService $stages)
    {
    }

    #[Route(
        path: '/api/_action/ld-ordo/position/{positionId}/stage',
        name: 'api.action.ld-ordo.position.stage',
        defaults: ['_acl' => [OrdoAcl::STAGE]],
        methods: ['POST'],
    )]
    public function set(string $positionId, Request $request, Context $context): Response
    {
        if (!Uuid::isValid($positionId)) {
            return new JsonResponse(null, Response::HTTP_NOT_FOUND);
        }
        $stageId = $request->request->get('stageId');
        $reason = $request->request->get('reason');
        try {
            $result = $this->stages->set($positionId, \is_string($stageId) ? $stageId : '', \is_string($reason) ? $reason : null, $context);
        } catch (\OutOfBoundsException) {
            return new JsonResponse(null, Response::HTTP_NOT_FOUND);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['errors' => [['code' => 'LD_ORDO__INVALID', 'detail' => $e->getMessage()]]], Response::HTTP_BAD_REQUEST);
        }

        return new JsonResponse($result);
    }
}
