<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Service6\Api;

use Lohndruckerei\Ordo\Core\Ordo\Service6\InquiryCustomerService;
use Lohndruckerei\Ordo\Core\Ordo\Service6\InquiryInputException;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Kundenanfragen in der Store-API 0.4 (Vertrag store-api.yaml, admin-api.md 5.17.6): angemeldete Kunden über
 * `/account/inquiry…` (dieselbe Logik wie der Dienst `ordo.inquiry_customer`), Gäste über `POST /inquiry`.
 * Fremd/unbekannt: 404 ORDO__INQUIRY_NOT_FOUND; Eingabe: 400 mit Code und Feld; zu viele Anfragen: 429.
 */
#[Route(defaults: ['_routeScope' => ['store-api']])]
class InquiryStoreController extends AbstractController
{
    public const NOT_FOUND = 'ORDO__INQUIRY_NOT_FOUND';
    private const PREFIX = '/store-api/ld-ordo/account/inquiry';

    public function __construct(private readonly InquiryCustomerService $customer)
    {
    }

    #[Route(path: self::PREFIX . '/options', name: 'store-api.ld-ordo.account.inquiry.options', methods: ['GET'], defaults: ['_loginRequired' => true])]
    public function options(Request $request, SalesChannelContext $context): Response
    {
        $orderId = $request->query->get('orderId');

        return $this->run($context, fn () => new JsonResponse($this->customer->options(
            \is_string($orderId) && $orderId !== '' ? $orderId : null,
            $this->ids($context),
            $context->getContext(),
            $context->getSalesChannelId(),
        )));
    }

    #[Route(path: self::PREFIX, name: 'store-api.ld-ordo.account.inquiry.create', methods: ['POST'], defaults: ['_loginRequired' => true])]
    public function create(Request $request, SalesChannelContext $context): Response
    {
        return $this->run($context, function () use ($request, $context): Response {
            $customer = $context->getCustomer();
            $input = $request->request->all();
            $input['origin'] = 'storefront';
            $input['salesChannelId'] = $context->getSalesChannelId();
            unset($input['email']);
            $input['actor'] = ['customerId' => $customer?->getId(), 'name' => trim(($customer?->getFirstName() ?? '') . ' ' . ($customer?->getLastName() ?? ''))];

            return new JsonResponse($this->customer->create($this->ids($context), $input, $context->getContext()), Response::HTTP_CREATED);
        });
    }

    #[Route(path: '/store-api/ld-ordo/account/inquiries', name: 'store-api.ld-ordo.account.inquiry.list', methods: ['GET'], defaults: ['_loginRequired' => true])]
    public function list(Request $request, SalesChannelContext $context): Response
    {
        return $this->run($context, fn () => new JsonResponse($this->customer->list($this->ids($context), [
            'status' => $request->query->get('status'),
            'page' => $request->query->getInt('page', 1),
            'limit' => $request->query->getInt('limit', 25),
        ], $context->getContext())));
    }

    #[Route(path: '/store-api/ld-ordo/inquiry', name: 'store-api.ld-ordo.inquiry.guest', methods: ['POST'])]
    public function guest(Request $request, SalesChannelContext $context): Response
    {
        return $this->run($context, fn () => new JsonResponse(
            $this->customer->createGuest($request->request->all(), $context->getContext(), $context->getSalesChannelId()),
            Response::HTTP_CREATED
        ));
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
        } catch (InquiryInputException $e) {
            $status = match ($e->getErrorCode()) {
                InquiryInputException::TOO_MANY => Response::HTTP_TOO_MANY_REQUESTS,
                InquiryInputException::INACTIVE => Response::HTTP_SERVICE_UNAVAILABLE,
                default => Response::HTTP_BAD_REQUEST,
            };
            $field = $e->getField();

            return $this->error($status, $e->getErrorCode(), $e->getMessage(), $field !== null ? '/' . str_replace('.', '/', $field) : null);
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
