<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Controller\Api;

use Lohndruckerei\Ordo\Service\OrdoAcl;
use Lohndruckerei\Ordo\Service\ShippingResetService;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\StateMachine\Exception\IllegalTransitionException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * „Auf Teilweise versendet zurücksetzen“ je Position (F25 a, Vertrag admin-api.md 1.7, 5.2). Recht `ld_ordo.editor`,
 * Grund Pflicht; nur aus Status `shipped` bzw. Stand „Komplett versendet“.
 */
#[Route(defaults: ['_routeScope' => ['api']])]
class ShippingResetController extends AbstractController
{
    public function __construct(private readonly ShippingResetService $reset)
    {
    }

    #[Route(
        path: '/api/_action/ld-ordo/position/{positionId}/reset-partially-shipped',
        name: 'api.action.ld-ordo.position.reset-partially-shipped',
        defaults: ['_acl' => [OrdoAcl::EDITOR]],
        methods: ['POST'],
    )]
    public function reset(string $positionId, Request $request, Context $context): Response
    {
        if (!Uuid::isValid($positionId)) {
            return new JsonResponse(null, Response::HTTP_NOT_FOUND);
        }
        $reason = $request->request->get('reason');
        try {
            $result = $this->reset->reset($positionId, \is_string($reason) ? $reason : null, $context);
        } catch (\OutOfBoundsException) {
            return new JsonResponse(null, Response::HTTP_NOT_FOUND);
        } catch (IllegalTransitionException) {
            return $this->error('Dieser Statuswechsel ist im aktuellen Status nicht erlaubt. Bitte Seite neu laden.');
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage());
        }

        return new JsonResponse($result);
    }

    private function error(string $detail): JsonResponse
    {
        return new JsonResponse(['errors' => [['code' => 'LD_ORDO__INVALID', 'detail' => $detail]]], Response::HTTP_BAD_REQUEST);
    }
}
