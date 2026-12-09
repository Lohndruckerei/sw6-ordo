<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Controller\Store;

use Lohndruckerei\Ordo\Service\ComplaintCustomerService;
use Lohndruckerei\Ordo\Service\ComplaintInputException;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Reklamationen im Kundenkonto (Vertrag store-api.yaml 0.3, admin-api.md 5.7.13): dieselbe Logik wie der Dienst
 * `ordo.complaint_customer`, mit dem angemeldeten Kunden als einzigem Konto und Herkunft `storefront`.
 * Nicht angemeldet: 403 über `_loginRequired`; fremd/unbekannt: 404 ORDO__COMPLAINT_NOT_FOUND; Eingabe: 400 LD_ORDO__INVALID.
 */
#[Route(defaults: ['_routeScope' => ['store-api'], '_loginRequired' => true])]
class ComplaintStoreController extends AbstractController
{
    public const NOT_FOUND = 'ORDO__COMPLAINT_NOT_FOUND';
    private const PREFIX = '/store-api/ld-ordo/account/complaint';

    public function __construct(private readonly ComplaintCustomerService $customer)
    {
    }

    #[Route(path: self::PREFIX . '/options/{orderId}', name: 'store-api.ld-ordo.account.complaint.options', methods: ['GET'])]
    public function options(string $orderId, Request $request, SalesChannelContext $context): Response
    {
        return $this->run($context, fn () => new JsonResponse($this->customer->options(
            $orderId,
            $this->ids($context),
            $context->getContext(),
            \is_string($request->query->get('receivedAt')) ? (string) $request->query->get('receivedAt') : null,
        )));
    }

    #[Route(path: self::PREFIX . '/upload', name: 'store-api.ld-ordo.account.complaint.upload', methods: ['POST'])]
    public function upload(Request $request, SalesChannelContext $context): Response
    {
        return $this->run($context, fn () => new JsonResponse($this->customer->uploadStart($this->ids($context), $request->request->all()), Response::HTTP_CREATED));
    }

    #[Route(path: self::PREFIX . '/upload/{uploadId}/chunk/{index}', name: 'store-api.ld-ordo.account.complaint.upload.chunk', methods: ['PUT'], requirements: ['index' => '\d+'])]
    public function chunk(string $uploadId, int $index, Request $request, SalesChannelContext $context): Response
    {
        return $this->run($context, fn () => new JsonResponse($this->customer->uploadChunk($uploadId, $index, (string) $request->getContent(), $this->ids($context))));
    }

    #[Route(path: self::PREFIX . '/upload/{uploadId}/complete', name: 'store-api.ld-ordo.account.complaint.upload.complete', methods: ['POST'])]
    public function complete(string $uploadId, SalesChannelContext $context): Response
    {
        return $this->run($context, fn () => new JsonResponse($this->customer->uploadComplete($uploadId, $this->ids($context))));
    }

    #[Route(path: self::PREFIX, name: 'store-api.ld-ordo.account.complaint.list', methods: ['GET'])]
    public function list(Request $request, SalesChannelContext $context): Response
    {
        return $this->run($context, fn () => new JsonResponse($this->customer->list($this->ids($context), [
            'status' => $request->query->get('status'),
            'page' => $request->query->getInt('page', 1),
            'limit' => $request->query->getInt('limit', 25),
        ], $context->getContext())));
    }

    #[Route(path: self::PREFIX, name: 'store-api.ld-ordo.account.complaint.create', methods: ['POST'])]
    public function create(Request $request, SalesChannelContext $context): Response
    {
        return $this->run($context, function () use ($request, $context): Response {
            $customer = $context->getCustomer();
            $input = ['origin' => 'storefront', 'actor' => [
                'customerId' => $customer?->getId(),
                'name' => trim(($customer?->getFirstName() ?? '') . ' ' . ($customer?->getLastName() ?? '')),
            ]] + $request->request->all();
            $input['origin'] = 'storefront';

            return new JsonResponse($this->customer->create($this->ids($context), $input, $context->getContext()), Response::HTTP_CREATED);
        });
    }

    #[Route(path: self::PREFIX . '/{complaintId}', name: 'store-api.ld-ordo.account.complaint.view', methods: ['GET'], requirements: ['complaintId' => '[0-9a-fA-F]{32}'])]
    public function view(string $complaintId, SalesChannelContext $context): Response
    {
        return $this->run($context, fn () => new JsonResponse($this->customer->view($complaintId, $this->ids($context), $context->getContext())));
    }

    #[Route(path: self::PREFIX . '/{complaintId}/reply', name: 'store-api.ld-ordo.account.complaint.reply', methods: ['POST'])]
    public function reply(string $complaintId, Request $request, SalesChannelContext $context): Response
    {
        return $this->run($context, function () use ($complaintId, $request, $context): Response {
            $customer = $context->getCustomer();
            $input = $request->request->all();
            $input['actor'] = ['customerId' => $customer?->getId(), 'name' => trim(($customer?->getFirstName() ?? '') . ' ' . ($customer?->getLastName() ?? ''))];

            return new JsonResponse($this->customer->reply($complaintId, $this->ids($context), $input, $context->getContext()));
        });
    }

    #[Route(path: self::PREFIX . '/{complaintId}/media/{mediaId}', name: 'store-api.ld-ordo.account.complaint.media', methods: ['GET'])]
    public function media(string $complaintId, string $mediaId, SalesChannelContext $context): Response
    {
        return $this->run($context, function () use ($complaintId, $mediaId, $context): Response {
            $file = $this->customer->media($complaintId, $mediaId, $this->ids($context), $context->getContext());
            $response = new StreamedResponse(static function () use ($file): void {
                while (!$file['stream']->eof()) {
                    echo $file['stream']->read(1024 * 1024);
                    flush();
                }
            });
            $ascii = str_replace(['/', '\\', '%'], '_', preg_replace('/[^\x20-\x7E]/', '_', $file['fileName']) ?? 'datei');
            $response->headers->set('Content-Type', $file['mimeType']);
            $response->headers->set('Content-Length', (string) $file['size']);
            $response->headers->set('Content-Disposition', HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $file['fileName'], $ascii));
            $response->headers->set('X-Content-Type-Options', 'nosniff');
            $response->headers->set('Cache-Control', 'private, no-store');

            return $response;
        });
    }

    /** @return list<string> */
    private function ids(SalesChannelContext $context): array
    {
        $customer = $context->getCustomer();

        return $customer !== null ? [$customer->getId()] : [];
    }

    private function run(SalesChannelContext $context, callable $action): Response
    {
        $german = str_starts_with(strtolower($context->getLanguageInfo()->localeCode), 'de');
        try {
            return $action();
        } catch (\OutOfBoundsException) {
            return $this->error(Response::HTTP_NOT_FOUND, self::NOT_FOUND, $german ? 'Nicht gefunden.' : 'Not found.');
        } catch (\LengthException $e) {
            return $this->error(Response::HTTP_REQUEST_ENTITY_TOO_LARGE, 'LD_ORDO__FILE_TOO_LARGE', $e->getMessage());
        } catch (\UnexpectedValueException $e) {
            return $this->error(Response::HTTP_UNSUPPORTED_MEDIA_TYPE, 'LD_ORDO__FORMAT_NOT_ALLOWED', $e->getMessage());
        } catch (ComplaintInputException $e) {
            // Vertrag 1.16 (5.7.13a): Code und Feld als JSON-Pointer
            $field = $e->getField();

            return $this->error(Response::HTTP_BAD_REQUEST, $e->getErrorCode(), $e->getMessage(), $field !== null ? '/' . str_replace('.', '/', $field) : null);
        } catch (\InvalidArgumentException|\DomainException $e) {
            return $this->error(Response::HTTP_BAD_REQUEST, 'LD_ORDO__INVALID', $e->getMessage());
        }
    }

    private function error(int $status, string $code, string $detail, ?string $pointer = null): JsonResponse
    {
        $error = ['status' => (string) $status, 'code' => $code, 'detail' => $detail];
        if ($pointer !== null) {
            $error['source'] = ['pointer' => $pointer];
        }

        return new JsonResponse(['errors' => [$error]], $status);
    }
}
