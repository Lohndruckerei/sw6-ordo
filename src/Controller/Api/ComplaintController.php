<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Controller\Api;

use Lohndruckerei\Ordo\Service\ComplaintExecutionService;
use Lohndruckerei\Ordo\Service\ComplaintService;
use Lohndruckerei\Ordo\Service\ComplaintUploadService;
use Lohndruckerei\Ordo\Service\OrderFileService;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Reklamationen im Arbeitsplatz (Vertrag admin-api.md 1.10, 5.7.12). Rechte: lesen `ld_ordo_complaint:read`,
 * bearbeiten `ld_ordo.complaint`, entscheiden und wieder öffnen `ld_ordo.complaint_decide`.
 * Fehler: 404 unbekannt, 400 `LD_ORDO__INVALID` (Regel verletzt), 413 Datei zu groß, 415 Format.
 */
#[Route(defaults: ['_routeScope' => ['api']])]
class ComplaintController extends AbstractController
{
    private const PREFIX = '/api/_action/ld-ordo';

    public function __construct(
        private readonly ComplaintService $complaints,
        private readonly ComplaintUploadService $uploads,
        private readonly OrderFileService $orderFileService,
        private readonly ComplaintExecutionService $execution,
    ) {
    }

    #[Route(path: self::PREFIX . '/order/{ordoOrderId}/complaint-options', name: 'api.action.ld-ordo.complaint.options', defaults: ['_acl' => ['ld_ordo_complaint:read']], methods: ['GET'])]
    public function options(string $ordoOrderId, Request $request, Context $context): Response
    {
        return $this->run(fn () => new JsonResponse($this->complaints->options(
            strtolower($ordoOrderId),
            $this->string($request->query->get('receivedAt')),
            $this->complaints->locale($context),
        )));
    }

    #[Route(path: self::PREFIX . '/order/{ordoOrderId}/complaint', name: 'api.action.ld-ordo.complaint.create', defaults: ['_acl' => ['ld_ordo.complaint']], methods: ['POST'])]
    public function create(string $ordoOrderId, Request $request, Context $context): Response
    {
        return $this->run(function () use ($ordoOrderId, $request, $context) {
            $id = $this->complaints->create(strtolower($ordoOrderId), $request->request->all(), $this->actor($context), $context);

            return new JsonResponse($this->complaints->view($id, $this->complaints->locale($context)), Response::HTTP_CREATED);
        });
    }

    #[Route(path: self::PREFIX . '/complaint/{complaintId}', name: 'api.action.ld-ordo.complaint.detail', defaults: ['_acl' => ['ld_ordo_complaint:read']], methods: ['GET'], requirements: ['complaintId' => '[0-9a-fA-F]{32}'])]
    public function detail(string $complaintId, Context $context): Response
    {
        return $this->run(fn () => new JsonResponse($this->complaints->view(strtolower($complaintId), $this->complaints->locale($context))));
    }

    #[Route(path: self::PREFIX . '/complaint/{complaintId}/update', name: 'api.action.ld-ordo.complaint.update', defaults: ['_acl' => ['ld_ordo.complaint']], methods: ['POST'])]
    public function update(string $complaintId, Request $request, Context $context): Response
    {
        return $this->act($complaintId, $context, fn (string $id) => $this->complaints->update($id, $request->request->all(), $this->actor($context), $context));
    }

    #[Route(path: self::PREFIX . '/complaint/{complaintId}/comment', name: 'api.action.ld-ordo.complaint.comment', defaults: ['_acl' => ['ld_ordo.complaint']], methods: ['POST'])]
    public function comment(string $complaintId, Request $request, Context $context): Response
    {
        return $this->run(fn () => new JsonResponse($this->complaints->comment(
            strtolower($complaintId),
            (string) $this->string($request->request->get('visibility')),
            $request->request->get('message'),
            $this->list($request, 'uploadIds'),
            $this->actor($context),
        ), Response::HTTP_CREATED));
    }

    #[Route(path: self::PREFIX . '/complaint/{complaintId}/notify-supplier', name: 'api.action.ld-ordo.complaint.notify-supplier', defaults: ['_acl' => ['ld_ordo.complaint']], methods: ['POST'])]
    public function notifySupplier(string $complaintId, Request $request, Context $context): Response
    {
        return $this->act($complaintId, $context, function (string $id) use ($request, $context): void {
            $supplierId = $this->string($request->request->get('supplierId'));
            if ($supplierId === null || !Uuid::isValid($supplierId)) {
                throw new \InvalidArgumentException('Feld „supplierId“ fehlt.');
            }
            $all = $request->request->all();
            $mediaIds = \array_key_exists('mediaIds', $all) && \is_array($all['mediaIds']) ? array_values($all['mediaIds']) : null;
            $this->execution->notifySupplier($id, $supplierId, (string) $this->string($request->request->get('mode')), $this->string($request->request->get('note')),
                $mediaIds, $this->actor($context), $context);
        });
    }

    #[Route(path: self::PREFIX . '/complaint/{complaintId}/supplier-decision', name: 'api.action.ld-ordo.complaint.supplier-decision', defaults: ['_acl' => ['ld_ordo.complaint']], methods: ['POST'])]
    public function supplierDecision(string $complaintId, Request $request, Context $context): Response
    {
        return $this->act($complaintId, $context, fn (string $id) => $this->complaints->supplierDecision($id, $request->request->all(), $this->actor($context), $context));
    }

    #[Route(path: self::PREFIX . '/complaint/{complaintId}/review', name: 'api.action.ld-ordo.complaint.review', defaults: ['_acl' => ['ld_ordo.complaint']], methods: ['POST'])]
    public function review(string $complaintId, Request $request, Context $context): Response
    {
        return $this->act($complaintId, $context, fn (string $id) => $this->complaints->review($id, $this->string($request->request->get('reason')), $this->actor($context), $context));
    }

    #[Route(path: self::PREFIX . '/complaint/{complaintId}/request-info', name: 'api.action.ld-ordo.complaint.request-info', defaults: ['_acl' => ['ld_ordo.complaint']], methods: ['POST'])]
    public function requestInfo(string $complaintId, Request $request, Context $context): Response
    {
        return $this->act($complaintId, $context, fn (string $id) => $this->complaints->requestInfo($id, $request->request->get('message'), $this->actor($context), $context));
    }

    #[Route(path: self::PREFIX . '/complaint/{complaintId}/resume', name: 'api.action.ld-ordo.complaint.resume', defaults: ['_acl' => ['ld_ordo.complaint']], methods: ['POST'])]
    public function resume(string $complaintId, Request $request, Context $context): Response
    {
        return $this->act($complaintId, $context, fn (string $id) => $this->complaints->resume($id, $this->string($request->request->get('reason')), $this->actor($context), $context));
    }

    #[Route(path: self::PREFIX . '/complaint/{complaintId}/decide', name: 'api.action.ld-ordo.complaint.decide', defaults: ['_acl' => ['ld_ordo.complaint_decide']], methods: ['POST'])]
    public function decide(string $complaintId, Request $request, Context $context): Response
    {
        return $this->act($complaintId, $context, fn (string $id) => $this->execution->decide($id, $request->request->all(), $this->actor($context), $context));
    }

    /** „Neuproduktion anstoßen“ (5.7.7). */
    #[Route(path: self::PREFIX . '/complaint/{complaintId}/replacement', name: 'api.action.ld-ordo.complaint.replacement', defaults: ['_acl' => ['ld_ordo.complaint']], methods: ['POST'])]
    public function replacement(string $complaintId, Request $request, Context $context): Response
    {
        return $this->act($complaintId, $context, fn (string $id) => $this->execution->startReplacement($id, $this->string($request->request->get('reason')), null, $this->actor($context), $context));
    }

    /** „Regulierung anstoßen“ (erneut, nach einem Fehler; Pecunia ist idempotent je Reklamation). */
    #[Route(path: self::PREFIX . '/complaint/{complaintId}/settle', name: 'api.action.ld-ordo.complaint.settle', defaults: ['_acl' => ['ld_ordo.complaint']], methods: ['POST'])]
    public function settle(string $complaintId, Request $request, Context $context): Response
    {
        return $this->act($complaintId, $context, fn (string $id) => $this->execution->settle($id, $context));
    }

    #[Route(path: self::PREFIX . '/complaint/{complaintId}/resolve', name: 'api.action.ld-ordo.complaint.resolve', defaults: ['_acl' => ['ld_ordo.complaint']], methods: ['POST'])]
    public function resolve(string $complaintId, Request $request, Context $context): Response
    {
        return $this->act($complaintId, $context, fn (string $id) => $this->execution->resolve($id, $this->string($request->request->get('reason')), $this->actor($context), $context));
    }

    #[Route(path: self::PREFIX . '/complaint/{complaintId}/reopen', name: 'api.action.ld-ordo.complaint.reopen', defaults: ['_acl' => ['ld_ordo.complaint_decide']], methods: ['POST'])]
    public function reopen(string $complaintId, Request $request, Context $context): Response
    {
        return $this->act($complaintId, $context, fn (string $id) => $this->complaints->reopen($id, $this->string($request->request->get('reason')), $this->actor($context), $context));
    }

    #[Route(path: self::PREFIX . '/complaint/{complaintId}/media', name: 'api.action.ld-ordo.complaint.media.add', defaults: ['_acl' => ['ld_ordo.complaint']], methods: ['POST'])]
    public function addMedia(string $complaintId, Request $request, Context $context): Response
    {
        return $this->act($complaintId, $context, fn (string $id) => $this->complaints->addMedia($id, $this->list($request, 'uploadIds'), $this->actor($context), $context));
    }

    #[Route(path: self::PREFIX . '/complaint/{complaintId}/media/{mediaId}', name: 'api.action.ld-ordo.complaint.media.file', defaults: ['_acl' => ['ld_ordo_complaint:read']], methods: ['GET'])]
    public function mediaFile(string $complaintId, string $mediaId, Request $request, Context $context): Response
    {
        return $this->run(function () use ($complaintId, $mediaId, $request, $context): Response {
            $file = $this->complaints->file(strtolower($complaintId), $mediaId, $context);
            $response = new StreamedResponse(static function () use ($file): void {
                $stream = $file['stream'];
                while (!$stream->eof()) {
                    echo $stream->read(1024 * 1024);
                    flush();
                }
            });
            $inline = $request->query->getBoolean('inline') && $file['mimeType'] !== 'application/pdf' ? HeaderUtils::DISPOSITION_INLINE : HeaderUtils::DISPOSITION_ATTACHMENT;
            $response->headers->set('Content-Type', $file['mimeType']);
            $response->headers->set('Content-Length', (string) $file['size']);
            $response->headers->set('Content-Disposition', HeaderUtils::makeDisposition($inline, $file['fileName'], self::ascii($file['fileName'])));
            $response->headers->set('X-Content-Type-Options', 'nosniff');
            $response->headers->set('Cache-Control', 'private, no-store');

            return $response;
        });
    }

    #[Route(path: self::PREFIX . '/complaint/upload', name: 'api.action.ld-ordo.complaint.upload', defaults: ['_acl' => ['ld_ordo.complaint']], methods: ['POST'])]
    public function upload(Request $request, Context $context): Response
    {
        return $this->run(fn () => new JsonResponse($this->uploads->start($request->request->all(), ComplaintUploadService::staffOwner($context)), Response::HTTP_CREATED));
    }

    #[Route(path: self::PREFIX . '/complaint/upload/{uploadId}/chunk/{index}', name: 'api.action.ld-ordo.complaint.upload.chunk', defaults: ['_acl' => ['ld_ordo.complaint']], methods: ['PUT'], requirements: ['index' => '\d+'])]
    public function chunk(string $uploadId, int $index, Request $request, Context $context): Response
    {
        return $this->run(function () use ($uploadId, $index, $request, $context): Response {
            $body = $request->getContent(true);

            return new JsonResponse($this->uploads->chunk(strtolower($uploadId), $index, $body, ComplaintUploadService::staffOwner($context)));
        });
    }

    #[Route(path: self::PREFIX . '/complaint/upload/{uploadId}/complete', name: 'api.action.ld-ordo.complaint.upload.complete', defaults: ['_acl' => ['ld_ordo.complaint']], methods: ['POST'])]
    public function complete(string $uploadId, Context $context): Response
    {
        return $this->run(fn () => new JsonResponse($this->uploads->complete(strtolower($uploadId), ComplaintUploadService::staffOwner($context), $context)));
    }

    /** Aktion an einer Reklamation, Antwort = Reklamation wie GET. */
    private function act(string $complaintId, Context $context, callable $action): Response
    {
        return $this->run(function () use ($complaintId, $context, $action): Response {
            $id = strtolower($complaintId);
            $action($id);

            return new JsonResponse($this->complaints->view($id, $this->complaints->locale($context)));
        });
    }

    private function run(callable $action): Response
    {
        try {
            return $action();
        } catch (\OutOfBoundsException) {
            return new JsonResponse(null, Response::HTTP_NOT_FOUND);
        } catch (\LengthException $e) {
            return $this->error(Response::HTTP_REQUEST_ENTITY_TOO_LARGE, 'LD_ORDO__FILE_TOO_LARGE', $e->getMessage());
        } catch (\UnexpectedValueException $e) {
            return $this->error(Response::HTTP_UNSUPPORTED_MEDIA_TYPE, 'LD_ORDO__FORMAT_NOT_ALLOWED', $e->getMessage());
        } catch (\InvalidArgumentException|\DomainException $e) {
            return $this->error(Response::HTTP_BAD_REQUEST, 'LD_ORDO__INVALID', $e->getMessage());
        }
    }

    private function error(int $status, string $code, string $detail): JsonResponse
    {
        return new JsonResponse(['errors' => [['code' => $code, 'status' => (string) $status, 'detail' => $detail]]], $status);
    }

    /** @return array<string, mixed> */
    private function actor(Context $context): array
    {
        $user = $this->orderFileService->actor($context);

        return ['type' => 'staff', 'userId' => $user['id'], 'name' => $user['name'], 'owner' => ComplaintUploadService::staffOwner($context)];
    }

    /** @return list<mixed> */
    private function list(Request $request, string $key): array
    {
        $value = $request->request->all()[$key] ?? [];

        return \is_array($value) ? array_values($value) : [];
    }

    private function string(mixed $value): ?string
    {
        return \is_string($value) && trim($value) !== '' ? $value : null;
    }

    private static function ascii(string $name): string
    {
        $ascii = preg_replace('/[^\x20-\x7E]/', '_', $name) ?? 'datei';

        return str_replace(['/', '\\', '%'], '_', $ascii);
    }
}
