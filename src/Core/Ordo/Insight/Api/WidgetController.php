<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Insight\Api;

use Lohndruckerei\Ordo\Core\Ordo\Insight\WidgetService;
use Lohndruckerei\Ordo\Service\OrdoAcl;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Startseite aus Widgets (Vertrag 1.32, admin-api.md 5.20; KONZEPT-STATIONEN §11.11). Startseite und Bibliothek für jeden angemeldeten
 * Admin-Benutzer (wie `GET /home`, Inhalte nach Rechten gefiltert), eigenes Layout je Benutzer, Vorlagen nur Chef und Einrichtung.
 */
#[Route(defaults: ['_routeScope' => ['api']])]
class WidgetController extends AbstractController
{
    private const PREFIX = '/api/_action/ld-ordo/widgets';

    public function __construct(private readonly WidgetService $widgets)
    {
    }

    #[Route(path: self::PREFIX, name: 'api.action.ld-ordo.widgets', methods: ['GET'])]
    public function page(Request $request, Context $context): Response
    {
        return $this->run($context, fn () => $this->widgets->page(self::workspace($request->query->get('workspaceId')), $context));
    }

    #[Route(path: self::PREFIX . '/catalog', name: 'api.action.ld-ordo.widgets.catalog', methods: ['GET'])]
    public function catalog(Request $request, Context $context): Response
    {
        return $this->run($context, fn () => $this->widgets->catalog(self::workspace($request->query->get('workspaceId')), $context));
    }

    #[Route(path: self::PREFIX . '/layout', name: 'api.action.ld-ordo.widgets.layout.save', methods: ['POST'])]
    public function saveLayout(Request $request, Context $context): Response
    {
        // Antwort `{widgets, arrangement}`; `arrangement` (grouped|free) ist optional, ohne bleibt die gespeicherte Anordnung
        return $this->run($context, fn () => $this->widgets->saveLayout(self::workspace($request->request->get('workspaceId')),
            $request->request->all()['widgets'] ?? null, $context, $request->request->all()['arrangement'] ?? null));
    }

    #[Route(path: self::PREFIX . '/layout', name: 'api.action.ld-ordo.widgets.layout.reset', methods: ['DELETE'])]
    public function resetLayout(Request $request, Context $context): Response
    {
        return $this->run($context, function () use ($request, $context) {
            $this->widgets->resetLayout(self::workspace($request->query->get('workspaceId')), $context);

            return null;
        });
    }

    #[Route(path: self::PREFIX . '/template', name: 'api.action.ld-ordo.widgets.template.save', methods: ['POST'])]
    public function saveTemplate(Request $request, Context $context): Response
    {
        if (!WidgetService::mayTemplate($context)) {
            return self::forbidden(OrdoAcl::CHEF);
        }

        return $this->run($context, fn () => $this->widgets->saveTemplate(self::workspace($request->request->get('workspaceId')),
            $request->request->all()['widgets'] ?? null, $context, $request->request->all()['arrangement'] ?? null) ?? ['widgets' => null]);
    }

    #[Route(path: self::PREFIX . '/template', name: 'api.action.ld-ordo.widgets.template.reset', methods: ['DELETE'])]
    public function resetTemplate(Request $request, Context $context): Response
    {
        if (!WidgetService::mayTemplate($context)) {
            return self::forbidden(OrdoAcl::CHEF);
        }

        return $this->run($context, function () use ($request, $context) {
            $this->widgets->saveTemplate(self::workspace($request->query->get('workspaceId')), null, $context);

            return null;
        });
    }

    private static function workspace(mixed $value): ?string
    {
        return \is_string($value) && $value !== '' ? $value : null;
    }

    private static function forbidden(string $privilege): JsonResponse
    {
        return new JsonResponse(['errors' => [['status' => '403', 'code' => 'FRAMEWORK__MISSING_PRIVILEGE_ERROR', 'title' => 'Forbidden',
            'detail' => json_encode(['message' => 'Missing privilege', 'missingPrivileges' => [$privilege]])]]], Response::HTTP_FORBIDDEN);
    }

    private function run(Context $context, callable $action): Response
    {
        if (!$context->getSource() instanceof AdminApiSource) {
            return self::forbidden('ld_ordo');
        }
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
