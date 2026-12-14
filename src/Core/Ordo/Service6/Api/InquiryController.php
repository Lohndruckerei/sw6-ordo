<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Service6\Api;

use Lohndruckerei\Ordo\Core\Ordo\Service6\InquiryInputException;
use Lohndruckerei\Ordo\Core\Ordo\Service6\InquiryRules;
use Lohndruckerei\Ordo\Core\Ordo\Service6\InquiryService;
use Lohndruckerei\Ordo\Service\OrdoAcl;
use Shopware\Core\Framework\Context;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Kundenanfragen in der Administration (E21, Vertrag 1.26, 5.17.6): Liste und Detail für die Station `ordo.inquiries`,
 * Erfassen von Mails und Anrufen durch den Kundenservice, Statuswechsel mit Antwortweg.
 */
#[Route(defaults: ['_routeScope' => ['api']])]
class InquiryController extends AbstractController
{
    private const PREFIX = '/api/_action/ld-ordo';

    public function __construct(private readonly InquiryService $inquiries)
    {
    }

    #[Route(path: self::PREFIX . '/inquiries', name: 'api.action.ld-ordo.inquiries', defaults: ['_acl' => [OrdoAcl::VIEWER]], methods: ['GET'])]
    public function list(Request $request): Response
    {
        return self::run(fn () => $this->inquiries->list([
            'status' => $request->query->get('status'),
            'topic' => $request->query->get('topic'),
            'term' => $request->query->get('term'),
            'orderId' => $request->query->get('orderId'),
            'page' => $request->query->getInt('page', 1),
            'limit' => $request->query->getInt('limit', 50),
        ]));
    }

    #[Route(path: self::PREFIX . '/inquiry/{id}', name: 'api.action.ld-ordo.inquiry.detail', requirements: ['id' => '[0-9a-fA-F]{32}'], defaults: ['_acl' => [OrdoAcl::VIEWER]], methods: ['GET'])]
    public function detail(string $id): Response
    {
        return self::run(fn () => $this->inquiries->detail($id));
    }

    #[Route(path: self::PREFIX . '/inquiry', name: 'api.action.ld-ordo.inquiry.create', defaults: ['_acl' => [OrdoAcl::SERVICE]], methods: ['POST'])]
    public function create(Request $request, Context $context): Response
    {
        return self::run(function () use ($request, $context) {
            $input = $request->request->all();
            $channel = \is_string($input['channel'] ?? null) && \in_array($input['channel'], InquiryRules::STAFF_CHANNELS, true) ? $input['channel'] : 'manual';
            $clean = InquiryRules::validate($input);
            $orderId = \is_string($input['orderId'] ?? null) && $input['orderId'] !== '' ? $input['orderId'] : null;
            if ($orderId === null && !\is_string($input['email'] ?? null) && !\is_string($input['phone'] ?? null)) {
                throw new InquiryInputException('Ohne Bestellung bitte Mail-Adresse oder Telefon angeben, damit wir antworten können.', InquiryInputException::REQUIRED, 'email');
            }
            $id = $this->inquiries->create($clean, [
                'channel' => $channel, 'orderId' => $orderId, 'email' => $input['email'] ?? null, 'name' => $input['name'] ?? null,
            ], $context);

            return $this->inquiries->detail($id);
        }, Response::HTTP_CREATED);
    }

    #[Route(path: self::PREFIX . '/inquiry/{id}/state', name: 'api.action.ld-ordo.inquiry.state', defaults: ['_acl' => [OrdoAcl::SERVICE]], methods: ['POST'])]
    public function state(string $id, Request $request, Context $context): Response
    {
        return self::run(function () use ($id, $request, $context) {
            $answer = $request->request->get('answerChannel');
            $note = $request->request->get('note');
            $this->inquiries->setState($id, (string) $request->request->get('status', ''), \is_string($answer) && $answer !== '' ? $answer : null, \is_string($note) ? $note : null, $context);

            return $this->inquiries->detail($id);
        });
    }

    private static function run(callable $action, int $status = Response::HTTP_OK): Response
    {
        try {
            $result = $action();
        } catch (\OutOfBoundsException $e) {
            return new JsonResponse(['errors' => [['code' => 'ORDO__INQUIRY_NOT_FOUND', 'detail' => $e->getMessage()]]], Response::HTTP_NOT_FOUND);
        } catch (InquiryInputException $e) {
            return new JsonResponse(['errors' => [['code' => $e->getErrorCode(), 'detail' => $e->getMessage(), 'source' => ['pointer' => '/' . ($e->getField() ?? '')]]]], Response::HTTP_BAD_REQUEST);
        } catch (\DomainException|\InvalidArgumentException $e) {
            return new JsonResponse(['errors' => [['code' => 'LD_ORDO__INVALID', 'detail' => $e->getMessage()]]], Response::HTTP_BAD_REQUEST);
        }

        return new JsonResponse($result, $status);
    }
}
