<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Service6\Api;

use Lohndruckerei\Ordo\Core\Ordo\Insight\ContactService;
use Lohndruckerei\Ordo\Core\Ordo\Service6\TextTemplateService;
use Lohndruckerei\Ordo\Service\OrderFileService;
use Lohndruckerei\Ordo\Service\OrdoAcl;
use Shopware\Core\Framework\Context;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Stationen Stufe 6 (Vertrag 1.26, admin-api.md 5.17.3): Textbausteine pflegen und Kontakt für Angebot, Anfrage, Reklamation, Retoure.
 */
#[Route(defaults: ['_routeScope' => ['api']])]
class CustomerServiceController extends AbstractController
{
    private const PREFIX = '/api/_action/ld-ordo';

    public function __construct(
        private readonly TextTemplateService $templates,
        private readonly ContactService $contact,
        private readonly OrderFileService $orderFileService,
    ) {
    }

    #[Route(path: self::PREFIX . '/text-templates', name: 'api.action.ld-ordo.text-templates', defaults: ['_acl' => [OrdoAcl::VIEWER]], methods: ['GET'])]
    public function list(Request $request): Response
    {
        $context = $request->query->get('context');

        return new JsonResponse(['templates' => $this->templates->list(\is_string($context) && $context !== '' ? $context : null)]);
    }

    #[Route(path: self::PREFIX . '/text-template', name: 'api.action.ld-ordo.text-template.save', defaults: ['_acl' => [OrdoAcl::SETUP]], methods: ['POST'])]
    public function save(Request $request, Context $context): Response
    {
        return self::run(fn () => $this->templates->save($request->request->all(), $this->orderFileService->userName($context)));
    }

    #[Route(path: self::PREFIX . '/text-template/{id}', name: 'api.action.ld-ordo.text-template.delete', defaults: ['_acl' => [OrdoAcl::SETUP]], methods: ['DELETE'])]
    public function delete(string $id): Response
    {
        return self::run(function () use ($id) {
            $this->templates->delete($id);

            return null;
        });
    }

    #[Route(path: self::PREFIX . '/text-template/preview', name: 'api.action.ld-ordo.text-template.preview', defaults: ['_acl' => [OrdoAcl::VIEWER]], methods: ['POST'])]
    public function preview(Request $request, Context $context): Response
    {
        $texts = $request->request->all()['texts'] ?? null;
        $kind = (string) $request->request->get('context', 'order');

        return self::run(fn () => $this->contact->preview(
            \is_array($texts) ? $texts : null,
            self::str($request->request->get('templateId')),
            $kind,
            self::str($request->request->get('id')),
            self::str($request->request->get('lineItemId')),
            $context,
        ));
    }

    #[Route(path: self::PREFIX . '/contact/{kind}/{id}', name: 'api.action.ld-ordo.contact', requirements: ['kind' => 'offer|inquiry|complaint|return'], defaults: ['_acl' => [OrdoAcl::VIEWER]], methods: ['GET'])]
    public function contact(string $kind, string $id, Context $context): Response
    {
        return self::run(fn () => $this->contact->forContext($kind, $id, $context));
    }

    #[Route(path: self::PREFIX . '/contact-log', name: 'api.action.ld-ordo.contact-log', defaults: ['_acl' => ['ld_ordo_event:create']], methods: ['POST'])]
    public function contactLog(Request $request, Context $context): Response
    {
        return self::run(function () use ($request, $context) {
            $this->contact->logContext((string) $request->request->get('context', ''), (string) $request->request->get('id', ''),
                (string) $request->request->get('channel', ''), self::str($request->request->get('template')), $context);

            return null;
        });
    }

    private static function str(mixed $value): ?string
    {
        return \is_string($value) && $value !== '' ? $value : null;
    }

    private static function run(callable $action): Response
    {
        try {
            $result = $action();
        } catch (\OutOfBoundsException) {
            return new JsonResponse(null, Response::HTTP_NOT_FOUND);
        } catch (\DomainException|\InvalidArgumentException $e) {
            return new JsonResponse(['errors' => [['code' => 'LD_ORDO__INVALID', 'detail' => $e->getMessage()]]], Response::HTTP_BAD_REQUEST);
        }

        return $result === null ? new JsonResponse(null, Response::HTTP_NO_CONTENT) : new JsonResponse($result);
    }
}
