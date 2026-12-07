<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Storefront\Controller;

use Lohndruckerei\Ordo\Service\ComplaintCustomerService;
use Lohndruckerei\Ordo\Storefront\ComplaintWindow;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Storefront\Controller\StorefrontController;
use Shopware\Storefront\Page\GenericPageLoaderInterface;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Reklamationen im Kundenkonto (KONZEPT 5.7, Vertrag admin-api.md 5.7.13, Entscheidung 29-1 a): Formular, Liste
 * „Meine Reklamationen“ und Detailseite. Alles läuft über den Kundendienst `ordo.complaint_customer` mit dem
 * angemeldeten Kunden als einzigem Konto und Herkunft `storefront`; der Kontext-Token bleibt im Server.
 * Fotos lädt das Formular per Ajax in Stücken hoch (5.7.4), abgeschickt wird klassisch per POST.
 * Fremde oder unbekannte IDs → 404. Die Kundenansicht enthält nie EK, Marge, Lieferanten oder interne Notizen.
 */
#[Route(defaults: ['_routeScope' => ['storefront'], '_loginRequired' => true, '_noStore' => true])]
class AccountComplaintController extends StorefrontController
{
    private const PREFIX = '/account/ld-ordo/complaint';
    private const ID = '[0-9a-fA-F]{32}';

    public function __construct(
        private readonly ComplaintCustomerService $customer,
        private readonly ComplaintWindow $window,
        private readonly GenericPageLoaderInterface $pageLoader,
    ) {
    }

    // ------------------------------------------------------------------ Seiten

    #[Route(path: self::PREFIX, name: 'frontend.ld-ordo.complaint.list', methods: ['GET'])]
    public function list(Request $request, SalesChannelContext $context): Response
    {
        $status = $request->query->get('status');
        $status = \is_string($status) && \in_array($status, ComplaintCustomerService::CUSTOMER_STATUSES, true) ? $status : null;
        $result = $this->customer->list($this->ids($context), [
            'status' => $status,
            'page' => max(1, $request->query->getInt('p', 1)),
            'limit' => 10,
        ], $context->getContext());

        return $this->page('@LdOrdo/storefront/page/account/ld-ordo-complaint/index.html.twig', 'ldOrdo.complaint.list.title', $request, $context, [
            'result' => $result,
            'status' => $status,
            'statuses' => ComplaintCustomerService::CUSTOMER_STATUSES,
            'pages' => (int) max(1, ceil($result['total'] / max(1, $result['limit']))),
        ]);
    }

    #[Route(path: self::PREFIX . '/new/{orderId}', name: 'frontend.ld-ordo.complaint.new', requirements: ['orderId' => self::ID], methods: ['GET'])]
    public function new(string $orderId, Request $request, SalesChannelContext $context): Response
    {
        $position = $request->query->get('position');

        return $this->form($orderId, $request, $context, [
            'positions' => \is_string($position) && Uuid::isValid($position) ? [strtolower($position) => ['selected' => '1']] : [],
        ]);
    }

    #[Route(path: self::PREFIX . '/new/{orderId}', name: 'frontend.ld-ordo.complaint.create', requirements: ['orderId' => self::ID], methods: ['POST'])]
    public function create(string $orderId, Request $request, SalesChannelContext $context): Response
    {
        $values = $request->request->all();
        $input = [
            'orderId' => strtolower($orderId),
            'positions' => $this->positions($values['positions'] ?? null),
            'problemType' => $values['problemType'] ?? null,
            'description' => $values['description'] ?? null,
            'receivedAt' => $values['receivedAt'] ?? null,
            'proposal' => $this->proposal($values['proposal'] ?? null),
            'uploadIds' => $this->uploadIds($values['uploads'] ?? null),
            'origin' => 'storefront',
            'actor' => $this->actor($context),
        ];
        if ($input['positions'] === []) {
            return $this->form($orderId, $request, $context, $values, $this->trans('ldOrdo.complaint.error.noPosition'));
        }
        if ($input['uploadIds'] === []) {
            return $this->form($orderId, $request, $context, $values, $this->trans('ldOrdo.complaint.error.noPhoto'));
        }

        try {
            $view = $this->customer->create($this->ids($context), $input, $context->getContext());
        } catch (\OutOfBoundsException) {
            throw new NotFoundHttpException();
        } catch (\InvalidArgumentException|\DomainException|\LengthException|\UnexpectedValueException $e) {
            return $this->form($orderId, $request, $context, $values, $this->message($e, $context));
        }

        $this->addFlash(self::SUCCESS, $this->trans('ldOrdo.complaint.flash.created', ['%number%' => (string) $view['number']]));

        return $this->redirectToRoute('frontend.ld-ordo.complaint.detail', ['complaintId' => $view['id']]);
    }

    #[Route(path: self::PREFIX . '/{complaintId}', name: 'frontend.ld-ordo.complaint.detail', requirements: ['complaintId' => self::ID], methods: ['GET'])]
    public function detail(string $complaintId, Request $request, SalesChannelContext $context): Response
    {
        return $this->detailPage($complaintId, $request, $context);
    }

    #[Route(path: self::PREFIX . '/{complaintId}/reply', name: 'frontend.ld-ordo.complaint.reply', requirements: ['complaintId' => self::ID], methods: ['POST'])]
    public function reply(string $complaintId, Request $request, SalesChannelContext $context): Response
    {
        $values = $request->request->all();
        $message = \is_string($values['message'] ?? null) ? trim($values['message']) : '';
        if ($message === '') {
            return $this->detailPage($complaintId, $request, $context, $values, $this->trans('ldOrdo.complaint.error.noMessage'));
        }

        try {
            $this->customer->reply($complaintId, $this->ids($context), [
                'message' => $message,
                'uploadIds' => $this->uploadIds($values['uploads'] ?? null),
                'actor' => $this->actor($context),
            ], $context->getContext());
        } catch (\OutOfBoundsException) {
            throw new NotFoundHttpException();
        } catch (\InvalidArgumentException|\DomainException|\LengthException|\UnexpectedValueException $e) {
            return $this->detailPage($complaintId, $request, $context, $values, $this->message($e, $context));
        }

        $this->addFlash(self::SUCCESS, $this->trans('ldOrdo.complaint.flash.replied'));

        return $this->redirectToRoute('frontend.ld-ordo.complaint.detail', ['complaintId' => strtolower($complaintId)]);
    }

    #[Route(path: self::PREFIX . '/{complaintId}/media/{mediaId}', name: 'frontend.ld-ordo.complaint.media', requirements: ['complaintId' => self::ID, 'mediaId' => self::ID], methods: ['GET'])]
    public function media(string $complaintId, string $mediaId, SalesChannelContext $context): Response
    {
        try {
            $file = $this->customer->media($complaintId, $mediaId, $this->ids($context), $context->getContext());
        } catch (\OutOfBoundsException) {
            throw new NotFoundHttpException();
        }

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
    }

    // ------------------------------------------------------------------ Ajax (Formular)

    #[Route(path: self::PREFIX . '/deadline', name: 'frontend.ld-ordo.complaint.deadline', defaults: ['XmlHttpRequest' => true], methods: ['GET'])]
    public function deadline(Request $request, SalesChannelContext $context): JsonResponse
    {
        $problemType = $request->query->get('problemType');
        $receivedAt = $request->query->get('receivedAt');
        if (!\is_string($problemType) || !\is_string($receivedAt) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $receivedAt) !== 1) {
            return $this->jsonError(Response::HTTP_BAD_REQUEST, 'LD_ORDO__INVALID', $this->trans('ldOrdo.complaint.error.invalid'));
        }

        return $this->jsonCall(fn () => $this->customer->deadline($problemType, $receivedAt, $context->getContext()), $context);
    }

    #[Route(path: self::PREFIX . '/upload', name: 'frontend.ld-ordo.complaint.upload', defaults: ['XmlHttpRequest' => true], methods: ['POST'])]
    public function upload(Request $request, SalesChannelContext $context): JsonResponse
    {
        $payload = json_decode((string) $request->getContent(), true);
        $payload = \is_array($payload) ? $payload : $request->request->all();

        return $this->jsonCall(fn () => $this->customer->uploadStart($this->ids($context), [
            'fileName' => $payload['fileName'] ?? null,
            'size' => $payload['size'] ?? null,
            'mimeType' => $payload['mimeType'] ?? null,
        ]), $context, Response::HTTP_CREATED);
    }

    #[Route(path: self::PREFIX . '/upload/{uploadId}/chunk/{index}', name: 'frontend.ld-ordo.complaint.upload.chunk', requirements: ['uploadId' => self::ID, 'index' => '\d+'], defaults: ['XmlHttpRequest' => true], methods: ['PUT'])]
    public function chunk(string $uploadId, int $index, Request $request, SalesChannelContext $context): JsonResponse
    {
        return $this->jsonCall(fn () => $this->customer->uploadChunk($uploadId, $index, (string) $request->getContent(), $this->ids($context)), $context);
    }

    #[Route(path: self::PREFIX . '/upload/{uploadId}/complete', name: 'frontend.ld-ordo.complaint.upload.complete', requirements: ['uploadId' => self::ID], defaults: ['XmlHttpRequest' => true], methods: ['POST'])]
    public function complete(string $uploadId, SalesChannelContext $context): JsonResponse
    {
        return $this->jsonCall(fn () => $this->customer->uploadComplete($uploadId, $this->ids($context)), $context);
    }

    // ------------------------------------------------------------------ intern

    /**
     * @param array<string, mixed> $values Eingaben (bei Fehlern zurück ins Formular)
     */
    private function form(string $orderId, Request $request, SalesChannelContext $context, array $values = [], ?string $error = null): Response
    {
        try {
            $options = $this->customer->options(strtolower($orderId), $this->ids($context), $context->getContext());
        } catch (\OutOfBoundsException) {
            throw new NotFoundHttpException();
        }

        $response = $this->page('@LdOrdo/storefront/page/account/ld-ordo-complaint/form.html.twig', 'ldOrdo.complaint.form.title', $request, $context, [
            'orderId' => strtolower($orderId),
            'options' => $options,
            'values' => $values,
            'uploads' => $this->uploads($values['uploads'] ?? null),
            'error' => $error,
            'days' => $this->window->days(),
            'today' => (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Berlin')))->format('Y-m-d'),
        ]);
        if ($error !== null) {
            $response->setStatusCode(Response::HTTP_BAD_REQUEST);
        }

        return $response;
    }

    /**
     * @param array<string, mixed> $values
     */
    private function detailPage(string $complaintId, Request $request, SalesChannelContext $context, array $values = [], ?string $error = null): Response
    {
        try {
            $complaint = $this->customer->view($complaintId, $this->ids($context), $context->getContext());
        } catch (\OutOfBoundsException) {
            throw new NotFoundHttpException();
        }

        $response = $this->page('@LdOrdo/storefront/page/account/ld-ordo-complaint/detail.html.twig', 'ldOrdo.complaint.detail.title', $request, $context, [
            'complaint' => $complaint,
            'values' => $values,
            'uploads' => $this->uploads($values['uploads'] ?? null),
            'error' => $error,
        ]);
        if ($error !== null) {
            $response->setStatusCode(Response::HTTP_BAD_REQUEST);
        }

        return $response;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function page(string $template, string $titleSnippet, Request $request, SalesChannelContext $context, array $data): Response
    {
        $page = $this->pageLoader->load($request, $context);
        $meta = $page->getMetaInformation();
        if ($meta !== null) {
            $meta->setMetaTitle($this->trans($titleSnippet));
            $meta->setRobots('noindex,nofollow');
        }

        return $this->renderStorefront($template, ['page' => $page, 'ldOrdo' => $data]);
    }

    /**
     * Formularfelder `positions[<lineItemId>][selected|quantity]` → `[{orderLineItemId, quantity}]`.
     *
     * @return list<array{orderLineItemId: string, quantity: int|string|null}>
     */
    private function positions(mixed $rows): array
    {
        $positions = [];
        foreach (\is_array($rows) ? $rows : [] as $lineItemId => $row) {
            if (!\is_string($lineItemId) || !Uuid::isValid($lineItemId) || !\is_array($row) || ($row['selected'] ?? '') !== '1') {
                continue;
            }
            $quantity = $row['quantity'] ?? null;
            $positions[] = [
                'orderLineItemId' => strtolower($lineItemId),
                'quantity' => \is_string($quantity) && ctype_digit(trim($quantity)) ? (int) trim($quantity) : null,
            ];
        }

        return $positions;
    }

    /**
     * Vorschlag des Kunden (optional): `{type, amountNet?|percent?}`; Beträge mit Komma oder Punkt.
     *
     * @return array<string, mixed>|null
     */
    private function proposal(mixed $proposal): ?array
    {
        if (!\is_array($proposal) || !\is_string($proposal['type'] ?? null) || $proposal['type'] === '') {
            return null;
        }
        $result = ['type' => $proposal['type']];
        if ($proposal['type'] === 'price_reduction') {
            $mode = ($proposal['mode'] ?? 'amount') === 'percent' ? 'percent' : 'amountNet';
            $raw = $mode === 'percent' ? ($proposal['percent'] ?? null) : ($proposal['amountNet'] ?? null);
            $number = \is_string($raw) ? self::normalizeNumber($raw) : null;
            $result[$mode] = $number !== null && is_numeric($number) ? (float) $number : $raw;
        }

        return $result;
    }

    /** „1.234,50“ → „1234.50“, „12.5“ → „12.5“ */
    private static function normalizeNumber(string $raw): string
    {
        $raw = str_replace(' ', '', trim($raw));
        if (str_contains($raw, ',')) {
            return str_replace(',', '.', str_replace('.', '', $raw));
        }

        return $raw;
    }

    /**
     * Fertige Uploads aus dem Formular (`uploads[i][id|name]`).
     *
     * @return list<array{id: string, name: string}>
     */
    private function uploads(mixed $rows): array
    {
        $uploads = [];
        foreach (\is_array($rows) ? $rows : [] as $row) {
            if (\is_array($row) && \is_string($row['id'] ?? null) && Uuid::isValid($row['id'])) {
                $uploads[] = ['id' => strtolower($row['id']), 'name' => mb_substr(\is_string($row['name'] ?? null) ? $row['name'] : '', 0, 255)];
            }
        }

        return $uploads;
    }

    /** @return list<string> */
    private function uploadIds(mixed $rows): array
    {
        return array_values(array_unique(array_column($this->uploads($rows), 'id')));
    }

    /** @return array{customerId: ?string, name: string} */
    private function actor(SalesChannelContext $context): array
    {
        $customer = $context->getCustomer();

        return [
            'customerId' => $customer?->getId(),
            'name' => trim(($customer?->getFirstName() ?? '') . ' ' . ($customer?->getLastName() ?? '')),
        ];
    }

    /** @return list<string> */
    private function ids(SalesChannelContext $context): array
    {
        $customer = $context->getCustomer();

        return $customer !== null ? [$customer->getId()] : [];
    }

    /**
     * Fehlermeldung für den Kunden: der Kern formuliert deutsch; im englischen Shop ein allgemeiner Text.
     */
    private function message(\Throwable $e, SalesChannelContext $context): string
    {
        if ($e instanceof \LengthException) {
            return $this->trans('ldOrdo.complaint.error.fileTooLarge');
        }
        if ($e instanceof \UnexpectedValueException) {
            return $this->trans('ldOrdo.complaint.error.format');
        }
        if ($this->german($context) && $e->getMessage() !== '') {
            return $e->getMessage();
        }

        return $this->trans('ldOrdo.complaint.error.invalid');
    }

    private function jsonCall(callable $action, SalesChannelContext $context, int $status = Response::HTTP_OK): JsonResponse
    {
        try {
            return new JsonResponse($action(), $status);
        } catch (\OutOfBoundsException) {
            return $this->jsonError(Response::HTTP_NOT_FOUND, 'ORDO__COMPLAINT_NOT_FOUND', $this->trans('ldOrdo.complaint.error.notFound'));
        } catch (\LengthException $e) {
            return $this->jsonError(Response::HTTP_REQUEST_ENTITY_TOO_LARGE, 'LD_ORDO__FILE_TOO_LARGE', $this->message($e, $context));
        } catch (\UnexpectedValueException $e) {
            return $this->jsonError(Response::HTTP_UNSUPPORTED_MEDIA_TYPE, 'LD_ORDO__FORMAT_NOT_ALLOWED', $this->message($e, $context));
        } catch (\InvalidArgumentException|\DomainException $e) {
            return $this->jsonError(Response::HTTP_BAD_REQUEST, 'LD_ORDO__INVALID', $this->message($e, $context));
        }
    }

    private function jsonError(int $status, string $code, string $detail): JsonResponse
    {
        return new JsonResponse(['errors' => [['status' => (string) $status, 'code' => $code, 'detail' => $detail]]], $status);
    }

    private function german(SalesChannelContext $context): bool
    {
        return str_starts_with(strtolower($context->getLanguageInfo()->localeCode), 'de');
    }
}
