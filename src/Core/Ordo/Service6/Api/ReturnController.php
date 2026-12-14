<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Service6\Api;

use Lohndruckerei\Ordo\Core\Ordo\Service6\InquiryService;
use Lohndruckerei\Ordo\Core\Ordo\Service6\ReturnService;
use Lohndruckerei\Ordo\Service\OrdoAcl;
use Shopware\Core\Framework\Context;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Retouren in der Administration (E14, Vertrag 1.26, 5.17.5). Rechte wie bei der Reklamation. */
#[Route(defaults: ['_routeScope' => ['api']])]
class ReturnController extends AbstractController
{
    private const PREFIX = '/api/_action/ld-ordo';

    public function __construct(
        private readonly ReturnService $returns,
        private readonly InquiryService $inquiries,
    ) {
    }

    #[Route(path: self::PREFIX . '/returns', name: 'api.action.ld-ordo.returns', defaults: ['_acl' => [OrdoAcl::COMPLAINT]], methods: ['GET'])]
    public function list(Request $request): Response
    {
        return self::run(fn () => $this->returns->list([
            'state' => $request->query->get('state'), 'term' => $request->query->get('term'),
            'page' => $request->query->getInt('page', 1), 'limit' => $request->query->getInt('limit', 50),
        ]));
    }

    #[Route(path: self::PREFIX . '/return/{id}', name: 'api.action.ld-ordo.return.detail', requirements: ['id' => '[0-9a-fA-F]{32}'], defaults: ['_acl' => [OrdoAcl::COMPLAINT]], methods: ['GET'])]
    public function detail(string $id): Response
    {
        return self::run(fn () => $this->returns->detail($id));
    }

    #[Route(path: self::PREFIX . '/order/{ordoOrderId}/returns', name: 'api.action.ld-ordo.order.returns', defaults: ['_acl' => ['ld_ordo_order:read']], methods: ['GET'])]
    public function forOrder(string $ordoOrderId): Response
    {
        return self::run(fn () => ['returns' => $this->returns->forOrder($ordoOrderId)]);
    }

    #[Route(path: self::PREFIX . '/return-options/{orderId}', name: 'api.action.ld-ordo.return.options', defaults: ['_acl' => [OrdoAcl::COMPLAINT]], methods: ['GET'])]
    public function options(string $orderId): Response
    {
        return self::run(fn () => ['positions' => $this->returns->options(strtolower($orderId))]);
    }

    #[Route(path: self::PREFIX . '/return', name: 'api.action.ld-ordo.return.create', defaults: ['_acl' => [OrdoAcl::COMPLAINT]], methods: ['POST'])]
    public function create(Request $request, Context $context): Response
    {
        return self::run(fn () => $this->returns->detail($this->returns->create($request->request->all(), $context)), Response::HTTP_CREATED);
    }

    #[Route(path: self::PREFIX . '/inquiry/{id}/return', name: 'api.action.ld-ordo.inquiry.return', defaults: ['_acl' => [OrdoAcl::COMPLAINT]], methods: ['POST'])]
    public function fromInquiry(string $id, Request $request, Context $context): Response
    {
        return self::run(function () use ($id, $request, $context) {
            $inquiry = $this->inquiries->row($id);
            $input = $request->request->all();
            $input['inquiryId'] = strtolower($id);
            $input['orderId'] = $input['orderId'] ?? $inquiry['orderId'];
            $returnId = $this->returns->create($input, $context);
            $this->inquiries->linkReturn($id, $returnId, $context);

            return $this->returns->detail($returnId);
        }, Response::HTTP_CREATED);
    }

    #[Route(path: self::PREFIX . '/return/{id}/approve', name: 'api.action.ld-ordo.return.approve', defaults: ['_acl' => [OrdoAcl::COMPLAINT]], methods: ['POST'])]
    public function approve(string $id, Request $request, Context $context): Response
    {
        return self::run(function () use ($id, $request, $context) {
            $note = $request->request->get('note');
            $this->returns->approve($id, (string) $request->request->get('label', ''), \is_string($note) ? $note : null, $context);

            return $this->returns->detail($id);
        });
    }

    #[Route(path: self::PREFIX . '/return/{id}/label-upload', name: 'api.action.ld-ordo.return.label-upload', defaults: ['_acl' => [OrdoAcl::COMPLAINT]], methods: ['POST'])]
    public function labelUpload(string $id, Request $request, Context $context): Response
    {
        return self::run(function () use ($id, $request, $context) {
            $file = $request->files->get('file');
            if (!$file instanceof UploadedFile || !$file->isValid()) {
                throw new \InvalidArgumentException('Bitte den Rücksendeschein als Datei (PDF oder PNG) anhängen.');
            }
            $carrier = $request->request->get('carrier');
            $tracking = $request->request->get('trackingCode');
            $this->returns->labelUpload($id, (string) file_get_contents($file->getPathname()), $file->getClientOriginalName(),
                \is_string($carrier) ? $carrier : null, \is_string($tracking) ? $tracking : null, $context);

            return $this->returns->detail($id);
        });
    }

    #[Route(path: self::PREFIX . '/return/{id}/received', name: 'api.action.ld-ordo.return.received', defaults: ['_acl' => [OrdoAcl::COMPLAINT]], methods: ['POST'])]
    public function received(string $id, Request $request, Context $context): Response
    {
        return self::run(function () use ($id, $request, $context) {
            $this->returns->received($id, $request->request->get('condition'), $request->request->get('note'), $request->request->get('receivedAt'), $context);

            return $this->returns->detail($id);
        });
    }

    #[Route(path: self::PREFIX . '/return/{id}/decide', name: 'api.action.ld-ordo.return.decide', defaults: ['_acl' => [OrdoAcl::COMPLAINT_DECIDE]], methods: ['POST'])]
    public function decide(string $id, Request $request, Context $context): Response
    {
        return self::run(function () use ($id, $request, $context) {
            $this->returns->decide($id, $request->request->all(), $context);

            return $this->returns->detail($id);
        });
    }

    #[Route(path: self::PREFIX . '/return/{id}/settle', name: 'api.action.ld-ordo.return.settle', defaults: ['_acl' => [OrdoAcl::COMPLAINT_DECIDE]], methods: ['POST'])]
    public function settle(string $id, Context $context): Response
    {
        return self::run(function () use ($id, $context) {
            $this->returns->settle($id, $context);

            return $this->returns->detail($id);
        });
    }

    #[Route(path: self::PREFIX . '/return/{id}/state', name: 'api.action.ld-ordo.return.state', defaults: ['_acl' => [OrdoAcl::COMPLAINT]], methods: ['POST'])]
    public function state(string $id, Request $request, Context $context): Response
    {
        return self::run(function () use ($id, $request, $context) {
            $this->returns->setState($id, $request->request->get('state'), $request->request->get('reason'), $context);

            return $this->returns->detail($id);
        });
    }

    private static function run(callable $action, int $status = Response::HTTP_OK): Response
    {
        try {
            return new JsonResponse($action(), $status);
        } catch (\OutOfBoundsException $e) {
            return new JsonResponse(['errors' => [['code' => 'ORDO__RETURN_NOT_FOUND', 'detail' => $e->getMessage()]]], Response::HTTP_NOT_FOUND);
        } catch (\DomainException|\InvalidArgumentException $e) {
            return new JsonResponse(['errors' => [['code' => 'LD_ORDO__INVALID', 'detail' => $e->getMessage()]]], Response::HTTP_BAD_REQUEST);
        }
    }
}
