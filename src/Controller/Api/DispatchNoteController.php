<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Controller\Api;

use Lohndruckerei\Ordo\Service\DispatchNoteService;
use Shopware\Core\Framework\Context;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Vertrag 1.42 (admin-api.md 5.25, Gesamttest G-26): Versandangaben des Kunden in der Akte (Heiner, Lisa) und
 * Lieferschein des Kunden zum Öffnen und Beilegen.
 */
#[Route(defaults: ['_routeScope' => ['api']])]
class DispatchNoteController extends AbstractController
{
    public function __construct(private readonly DispatchNoteService $notes)
    {
    }

    #[Route(path: '/api/_action/ld-ordo/order/{ordoOrderId}/dispatch-notes', name: 'api.action.ld-ordo.order.dispatch_notes', defaults: ['_acl' => ['ld_ordo_order:read', 'order:read']], methods: ['GET'])]
    public function notes(string $ordoOrderId, Context $context): Response
    {
        $result = $this->notes->forOrder($ordoOrderId, $context);

        return $result === null ? self::error(Response::HTTP_NOT_FOUND, 'LD_ORDO__ORDER_NOT_FOUND', 'Akte nicht gefunden.') : new JsonResponse($result);
    }

    #[Route(path: '/api/_action/ld-ordo/order/{ordoOrderId}/delivery-note', name: 'api.action.ld-ordo.order.delivery_note', defaults: ['_acl' => ['ld_ordo_order:read', 'order:read']], methods: ['GET'])]
    public function deliveryNote(string $ordoOrderId, Context $context): Response
    {
        $file = $this->notes->deliveryNote($ordoOrderId, $context);
        if ($file === null) {
            return self::error(Response::HTTP_NOT_FOUND, 'LD_ORDO__DELIVERY_NOTE_NOT_FOUND', 'Zu dieser Bestellung gibt es keinen Lieferschein des Kunden (mehr).');
        }
        $response = new Response($file['content']);
        $response->headers->set('Content-Type', $file['mimeType']);
        $response->headers->set('Content-Disposition', 'inline; filename="' . $file['fileName'] . '"');
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }

    private static function error(int $status, string $code, string $detail): JsonResponse
    {
        return new JsonResponse(['errors' => [['status' => (string) $status, 'code' => $code, 'detail' => $detail]]], $status);
    }
}
