<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Controller\Api;

use Lohndruckerei\Ordo\Core\Ordo\Shipping\HandoverService;
use Lohndruckerei\Ordo\Core\Ordo\Shipping\ShippingService;
use Lohndruckerei\Ordo\Service\OrdoAcl;
use Lohndruckerei\Ordo\Service\PaymentGateService;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Api\Exception\MissingPrivilegeException;
use Shopware\Core\Framework\Context;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Stationen Stufe 4 „Versand und Zahlungsalltag“ (Vertrag 1.24, admin-api.md 5.15): Teillieferung, Sammelhinweis, Übergabekorb und die
 * Freigabe auf Nachweis. Rechte, die sich nicht als ein `_acl` schreiben lassen („eines von …“), prüft allowAny() → 403.
 */
#[Route(defaults: ['_routeScope' => ['api']])]
class ShippingController extends AbstractController
{
    private const PREFIX = '/api/_action/ld-ordo';

    /** @param array<string, string> $bundles `%kernel.bundles%` */
    public function __construct(
        private readonly ShippingService $shipping,
        private readonly HandoverService $handover,
        private readonly PaymentGateService $paymentGate,
        private readonly array $bundles = [],
    ) {
    }

    // ------------------------------------------------------------------ Teillieferung (5.15.3)

    #[Route(path: self::PREFIX . '/order/{ordoOrderId}/partial-delivery', name: 'api.action.ld-ordo.order.partial-delivery', defaults: ['_acl' => ['ld_ordo_order:read']], methods: ['GET'])]
    public function partialView(string $ordoOrderId): Response
    {
        return $this->run(fn (): array => $this->shipping->partialView($ordoOrderId));
    }

    #[Route(path: self::PREFIX . '/order/{ordoOrderId}/partial-delivery', name: 'api.action.ld-ordo.order.partial-delivery.release', defaults: ['_acl' => ['ld_ordo_order:read']], methods: ['POST'])]
    public function partialRelease(string $ordoOrderId, Request $request, Context $context): Response
    {
        return $this->run(function () use ($ordoOrderId, $request, $context): array {
            $this->allowAny($context, [OrdoAcl::CHEF, OrdoAcl::EDITOR, OrdoAcl::SERVICE]);

            return $this->shipping->releasePartial($ordoOrderId, self::ids($request, 'positionIds'), self::text($request, 'reason'), $request->request->all()['shippingCost'] ?? null, $context);
        });
    }

    #[Route(path: self::PREFIX . '/order/{ordoOrderId}/partial-delivery/request', name: 'api.action.ld-ordo.order.partial-delivery.request', defaults: ['_acl' => ['ld_ordo_order:read']], methods: ['POST'])]
    public function partialRequest(string $ordoOrderId, Request $request, Context $context): Response
    {
        return $this->run(function () use ($ordoOrderId, $request, $context): array {
            $this->allowAny($context, [OrdoAcl::CHEF, OrdoAcl::EDITOR, OrdoAcl::SHIPPING, 'ld_vectura.ship']);

            return ['taskId' => $this->shipping->requestPartial($ordoOrderId, self::ids($request, 'positionIds'), self::text($request, 'text'), $context)];
        });
    }

    #[Route(path: self::PREFIX . '/order/{ordoOrderId}/partial-delivery/{partialId}/cancel', name: 'api.action.ld-ordo.order.partial-delivery.cancel', defaults: ['_acl' => ['ld_ordo_order:read']], methods: ['POST'])]
    public function partialCancel(string $ordoOrderId, string $partialId, Request $request, Context $context): Response
    {
        return $this->run(function () use ($ordoOrderId, $partialId, $request, $context): array {
            $this->allowAny($context, [OrdoAcl::CHEF, OrdoAcl::EDITOR, OrdoAcl::SERVICE]);

            return $this->shipping->cancelPartial($ordoOrderId, $partialId, self::text($request, 'reason'), $context);
        });
    }

    // ------------------------------------------------------------------ Sammelhinweis (5.15.4)

    #[Route(path: self::PREFIX . '/shipping/bundle-hints', name: 'api.action.ld-ordo.shipping.bundle-hints', defaults: ['_acl' => ['ld_ordo_order:read']], methods: ['POST'])]
    public function bundleHints(Request $request): Response
    {
        return $this->run(fn (): array => $this->shipping->bundleHints(self::ids($request, 'orderIds')));
    }

    // ------------------------------------------------------------------ Übergabekorb (5.15.8)

    #[Route(path: self::PREFIX . '/order/{ordoOrderId}/handover', name: 'api.action.ld-ordo.order.handover', defaults: ['_acl' => ['ld_ordo_order:read']], methods: ['POST'])]
    public function handover(string $ordoOrderId, Request $request, Context $context): Response
    {
        return $this->run(function () use ($ordoOrderId, $request, $context): array {
            $this->allowAny($context, isset($this->bundles['LdPecunia']) ? [OrdoAcl::CHEF, 'ld_pecunia.handover'] : [OrdoAcl::CHEF, OrdoAcl::EDITOR]);

            return ['taskId' => $this->handover->create($ordoOrderId, $request->request->all(), $context)];
        });
    }

    // ------------------------------------------------------------------ Freigabe auf Nachweis (5.15.2)

    /** Welle 1 O9 (Vertrag 1.27, 5.15.6): Rechnung erneut erstellen (Aufgabe „Rechnung nicht erstellt“); Kundenservice, Buchhaltung, Chef. */
    #[Route(path: self::PREFIX . '/order/{ordoOrderId}/invoice/retry', name: 'api.action.ld-ordo.order.invoice.retry', defaults: ['_acl' => ['ld_ordo_order:read']], methods: ['POST'])]
    public function invoiceRetry(string $ordoOrderId, Context $context): Response
    {
        return $this->run(function () use ($ordoOrderId, $context): array {
            $this->allowAny($context, [OrdoAcl::SERVICE, OrdoAcl::EDITOR, ...OrdoAcl::bookPaymentPrivileges(isset($this->bundles['LdPecunia']))]);

            return $this->shipping->retryInvoice($ordoOrderId, $context);
        });
    }

    #[Route(path: self::PREFIX . '/order/{ordoOrderId}/payment/proof', name: 'api.action.ld-ordo.order.payment.proof', defaults: ['_acl' => [OrdoAcl::PAYMENT_RELEASE]], methods: ['POST'])]
    public function proof(string $ordoOrderId, Request $request, Context $context): Response
    {
        return $this->run(function () use ($ordoOrderId, $request, $context): array {
            $uploads = [];
            $files = $request->files->all()['files'] ?? [];
            foreach (\is_array($files) ? $files : [$files] as $file) {
                if ($file instanceof UploadedFile && $file->isValid()) {
                    $uploads[] = ['content' => (string) file_get_contents($file->getPathname()), 'fileName' => $file->getClientOriginalName()];
                }
            }
            $mediaIds = array_values(array_filter((array) ($request->request->all()['mediaIds'] ?? []), static fn ($id): bool => \is_string($id) && preg_match('/^[0-9a-f]{32}$/i', $id) === 1));

            return $this->paymentGate->releaseOnProof($ordoOrderId, $uploads, array_map('strtolower', $mediaIds), self::text($request, 'note'),
                $request->request->get('amount'), $request->request->get('paidAt'), $context);
        });
    }

    #[Route(path: self::PREFIX . '/order/{ordoOrderId}/payment/proof/confirm', name: 'api.action.ld-ordo.order.payment.proof.confirm', defaults: ['_acl' => ['ld_ordo_order:read']], methods: ['POST'])]
    public function proofConfirm(string $ordoOrderId, Request $request, Context $context): Response
    {
        return $this->run(function () use ($ordoOrderId, $request, $context): array {
            $this->allowAny($context, $this->confirmPrivileges());

            return $this->paymentGate->confirmProof($ordoOrderId, self::text($request, 'note'), $context);
        });
    }

    #[Route(path: self::PREFIX . '/order/{ordoOrderId}/payment/proof/reject', name: 'api.action.ld-ordo.order.payment.proof.reject', defaults: ['_acl' => ['ld_ordo_order:read']], methods: ['POST'])]
    public function proofReject(string $ordoOrderId, Request $request, Context $context): Response
    {
        return $this->run(function () use ($ordoOrderId, $request, $context): array {
            $this->allowAny($context, $this->confirmPrivileges());

            return $this->paymentGate->rejectProof($ordoOrderId, self::text($request, 'reason'), $context);
        });
    }

    #[Route(path: self::PREFIX . '/order/{ordoOrderId}/payment/proof/file/{mediaId}', name: 'api.action.ld-ordo.order.payment.proof.file', defaults: ['_acl' => ['ld_ordo_order:read']], methods: ['GET'])]
    public function proofFile(string $ordoOrderId, string $mediaId, Context $context): Response
    {
        try {
            $file = $this->paymentGate->proofFile($ordoOrderId, $mediaId, $context);
        } catch (\OutOfBoundsException) {
            return new JsonResponse(null, Response::HTTP_NOT_FOUND);
        }
        $response = new StreamedResponse(static function () use ($file): void {
            $stream = $file['stream'];
            while (!$stream->eof()) {
                echo $stream->read(65536);
            }
        });
        $response->headers->set('Content-Type', $file['mimeType']);
        $response->headers->set('Content-Disposition', $response->headers->makeDisposition('inline', $file['fileName'], 'beleg'));

        return $response;
    }

    /** @return list<string> */
    private function confirmPrivileges(): array
    {
        return OrdoAcl::bookPaymentPrivileges(isset($this->bundles['LdPecunia']));
    }

    /** @param list<string> $privileges eines davon genügt; Shop-Admin und Automatik immer */
    private function allowAny(Context $context, array $privileges): void
    {
        $source = $context->getSource();
        if (!$source instanceof AdminApiSource || $source->isAdmin()) {
            return;
        }
        foreach ($privileges as $privilege) {
            if ($source->isAllowed($privilege)) {
                return;
            }
        }
        throw new MissingPrivilegeException($privileges);
    }

    /** @param \Closure(): array<string, mixed> $action */
    private function run(\Closure $action): Response
    {
        try {
            return new JsonResponse($action());
        } catch (\OutOfBoundsException) {
            return new JsonResponse(null, Response::HTTP_NOT_FOUND);
        } catch (\InvalidArgumentException|\DomainException $e) {
            return new JsonResponse(['errors' => [['code' => 'LD_ORDO__INVALID', 'detail' => $e->getMessage()]]], Response::HTTP_BAD_REQUEST);
        }
    }

    /** @return list<string> */
    private static function ids(Request $request, string $key): array
    {
        $value = $request->request->all()[$key] ?? [];

        return array_values(array_filter(\is_array($value) ? $value : [], static fn ($id): bool => \is_string($id) && preg_match('/^[0-9a-f]{32}$/i', $id) === 1));
    }

    private static function text(Request $request, string $key): ?string
    {
        $value = $request->request->get($key);

        return \is_string($value) ? $value : null;
    }
}
