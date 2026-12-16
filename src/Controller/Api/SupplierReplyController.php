<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Controller\Api;

use Lohndruckerei\Ordo\Core\Ordo\SupplierReply\ManualReplyService;
use Lohndruckerei\Ordo\Service\OrdoAcl;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Testtag B18 (Vertrag 1.38, 5.22): Antwort eines Lieferanten von Hand erfassen (Auftragsbestätigung, Termin, Versandmeldung,
 * Rückfrage). Recht: Bearbeiten (`ld_ordo.editor`), Kundenservice (`ld_ordo.service`), Logistik (`ld_ordo.shipping`) oder Chef;
 * LieferLotse-Rechte braucht es nicht.
 */
#[Route(defaults: ['_routeScope' => ['api']])]
class SupplierReplyController extends AbstractController
{
    public const PRIVILEGES = [OrdoAcl::EDITOR, OrdoAcl::SERVICE, OrdoAcl::SHIPPING, OrdoAcl::CHEF];

    public function __construct(private readonly ManualReplyService $replies)
    {
    }

    public static function mayRecord(Context $context): bool
    {
        $source = $context->getSource();
        if (!$source instanceof AdminApiSource || $source->isAdmin()) {
            return true;
        }
        foreach (self::PRIVILEGES as $privilege) {
            if ($source->isAllowed($privilege)) {
                return true;
            }
        }

        return false;
    }

    #[Route(
        path: '/api/_action/ld-ordo/supplier-reply/available',
        name: 'api.action.ld-ordo.supplier-reply.available',
        defaults: ['_acl' => ['ld_ordo_order:read']],
        methods: ['GET'],
    )]
    public function available(Context $context): Response
    {
        return new JsonResponse(['available' => $this->replies->isAvailable(), 'allowed' => self::mayRecord($context)]);
    }

    #[Route(
        path: '/api/_action/ld-ordo/supplier-order/{supplierOrderId}/reply',
        name: 'api.action.ld-ordo.supplier-order.reply',
        defaults: ['_acl' => ['ld_ordo_order:read']],
        methods: ['POST'],
    )]
    public function record(string $supplierOrderId, Request $request, Context $context): Response
    {
        if (!Uuid::isValid($supplierOrderId)) {
            return new JsonResponse(null, Response::HTTP_NOT_FOUND);
        }
        if (!self::mayRecord($context)) {
            return new JsonResponse(['errors' => [['code' => 'LD_ORDO__FORBIDDEN', 'detail' => 'Kein Recht, Antworten von Lieferanten zu erfassen.']]], Response::HTTP_FORBIDDEN);
        }
        try {
            return new JsonResponse($this->replies->record($supplierOrderId, $request->request->all(), $context));
        } catch (\OutOfBoundsException) {
            return new JsonResponse(null, Response::HTTP_NOT_FOUND);
        } catch (\InvalidArgumentException|\DomainException $e) {
            return new JsonResponse(['errors' => [['code' => 'LD_ORDO__INVALID', 'detail' => $e->getMessage()]]], Response::HTTP_BAD_REQUEST);
        }
    }
}
