<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Controller\Api;

use Lohndruckerei\Ordo\Archive\ArchiveProvider;
use Lohndruckerei\Ordo\Archive\ArchiveRetention;
use Lohndruckerei\Ordo\Core\Ordo\Order\OrdoOrderCollection;
use Lohndruckerei\Ordo\Core\Ordo\Order\OrdoOrderEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Admin-API des Ordo Archivs (KONZEPT 8a, contract/admin-api.md). Lesen und Herunterladen mit `ld_ordo.archive`,
 * jeder Download steht im Auftragsprotokoll.
 */
#[Route(defaults: ['_routeScope' => ['api']])]
class ArchiveController extends AbstractController
{
    /**
     * @param EntityRepository<OrdoOrderCollection> $ordoOrderRepository
     */
    public function __construct(
        private readonly ArchiveProvider $provider,
        private readonly ArchiveRetention $retention,
        private readonly EntityRepository $ordoOrderRepository,
    ) {
    }

    #[Route(
        path: '/api/_action/ld-ordo/archive/{archiveFileId}/download',
        name: 'api.action.ld-ordo.archive.download',
        defaults: ['_acl' => ['ld_ordo.archive']],
        methods: ['GET'],
    )]
    public function download(string $archiveFileId, Context $context): Response
    {
        $file = $this->provider->get($archiveFileId, $context);
        if ($file === null) {
            return new JsonResponse(null, Response::HTTP_NOT_FOUND);
        }
        if ($file->getDeletedAt() !== null) {
            return new JsonResponse(['errors' => [['code' => 'LD_ORDO__ARCHIVE_DELETED', 'detail' => \sprintf(
                'Die Datei wurde am %s nach der Aufbewahrungsregel gelöscht (%s).',
                $file->getDeletedAt()->setTimezone(new \DateTimeZone('Europe/Berlin'))->format('d.m.Y'),
                (string) ($file->getDeletion()['rule'] ?? '–'),
            )]]], Response::HTTP_GONE);
        }
        try {
            $opened = $this->provider->download($archiveFileId, $context);
        } catch (\RuntimeException $e) {
            return new JsonResponse(['errors' => [['code' => 'LD_ORDO__ARCHIVE_MISSING', 'detail' => $e->getMessage()]]], Response::HTTP_NOT_FOUND);
        }
        if ($opened === null) {
            return new JsonResponse(null, Response::HTTP_NOT_FOUND);
        }
        [$file, $stream] = $opened;

        $response = new StreamedResponse(static function () use ($stream): void {
            $out = fopen('php://output', 'wb');
            if ($out !== false) {
                stream_copy_to_stream($stream, $out);
                fclose($out);
            }
            fclose($stream);
        });
        $fallback = preg_replace('/[^\x20-\x7E]|[%\/\\\\]/', '_', $file->getFileName()) ?: 'datei';
        $response->headers->set('Content-Type', $file->getMimeType() ?? 'application/octet-stream');
        $response->headers->set('Content-Length', (string) $file->getSize());
        $response->headers->set('Content-Disposition', HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $file->getFileName(), $fallback));
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }

    #[Route(
        path: '/api/_action/ld-ordo/order/{ordoOrderId}/archive',
        name: 'api.action.ld-ordo.order.archive',
        defaults: ['_acl' => ['ld_ordo.archive']],
        methods: ['GET'],
    )]
    public function forOrder(string $ordoOrderId, Context $context): Response
    {
        $file = $this->ordoOrder($ordoOrderId, $context);
        if ($file === null) {
            return new JsonResponse(null, Response::HTTP_NOT_FOUND);
        }
        $rules = $this->retention->currentRules();
        $files = array_map(static function (array $entry) use ($rules, $file): array {
            $months = ArchiveRetention::months((string) $entry['kind'], $rules);

            return $entry + [
                'rule' => ArchiveRetention::ruleText((string) $entry['kind'], $months),
                'dueAt' => ArchiveRetention::dueAt($file->getCompletedAt(), $months)?->format(\DATE_ATOM),
            ];
        }, $this->provider->forOrder($file->getOrderId(), $context));

        return new JsonResponse([
            'completedAt' => $file->getCompletedAt()?->format(\DATE_ATOM),
            'keep' => $file->isArchiveKeep(),
            'keepReason' => $file->getArchiveKeepReason(),
            'deletionActive' => $this->retention->isActive(),
            'files' => $files,
        ]);
    }

    #[Route(
        path: '/api/_action/ld-ordo/order/{ordoOrderId}/archive-keep',
        name: 'api.action.ld-ordo.order.archive-keep',
        defaults: ['_acl' => ['ld_ordo.archive', 'ld_ordo.editor']],
        methods: ['POST'],
    )]
    public function keep(string $ordoOrderId, Request $request, Context $context): Response
    {
        if ($this->ordoOrder($ordoOrderId, $context) === null) {
            return new JsonResponse(null, Response::HTTP_NOT_FOUND);
        }
        $reason = $request->request->get('reason');
        $this->retention->setKeep($ordoOrderId, $request->request->getBoolean('keep'), \is_string($reason) ? $reason : null, $context);

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }

    #[Route(
        path: '/api/_action/ld-ordo/archive/due',
        name: 'api.action.ld-ordo.archive.due',
        defaults: ['_acl' => ['ld_ordo.archive']],
        methods: ['GET'],
    )]
    public function due(Request $request): Response
    {
        $limit = max(1, min(1000, $request->query->getInt('limit', 500)));

        return new JsonResponse($this->retention->due(null, $limit));
    }

    private function ordoOrder(string $ordoOrderId, Context $context): ?OrdoOrderEntity
    {
        if (!Uuid::isValid($ordoOrderId)) {
            return null;
        }
        $file = $context->scope(Context::SYSTEM_SCOPE, fn (Context $c) => $this->ordoOrderRepository->search(new Criteria([strtolower($ordoOrderId)]), $c)->first());

        return $file instanceof OrdoOrderEntity ? $file : null;
    }
}
