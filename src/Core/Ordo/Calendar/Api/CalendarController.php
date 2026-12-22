<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Calendar\Api;

use Lohndruckerei\Ordo\Core\Ordo\Calendar\CalendarRules;
use Lohndruckerei\Ordo\Core\Ordo\Calendar\CalendarSetupService;
use Lohndruckerei\Ordo\Core\Ordo\Calendar\CalendarStore;
use Lohndruckerei\Ordo\Core\Ordo\Calendar\WorkCalendar;
use Lohndruckerei\Ordo\Core\Ordo\Station\Api\StationController;
use Lohndruckerei\Ordo\Service\OrderFileService;
use Lohndruckerei\Ordo\Service\OrdoAcl;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Arbeitstage-Kalender (Vertrag 1.29, admin-api.md 5.19.4): `calendar/days` für jeden angemeldeten Admin-Benutzer (Kalender-Overlay im
 * Kopf des Arbeitsplatzes, §11.12), Pflege mit `ld_ordo.setup`.
 */
#[Route(defaults: ['_routeScope' => ['api']])]
class CalendarController extends AbstractController
{
    private const PREFIX = '/api/_action/ld-ordo/calendar';

    public function __construct(
        private readonly WorkCalendar $calendar,
        private readonly CalendarSetupService $setup,
        private readonly CalendarStore $store,
        private readonly OrderFileService $orderFileService,
    ) {
    }

    #[Route(path: self::PREFIX . '/days', name: 'api.action.ld-ordo.calendar.days', methods: ['GET'])]
    public function days(Request $request, Context $context): Response
    {
        if (!$context->getSource() instanceof AdminApiSource) {
            return self::forbidden('ld_ordo');
        }

        return self::handle(function () use ($request, $context) {
            $locale = $this->store->locale($context->getLanguageId());
            try {
                $days = $this->calendar->days((string) $request->query->get('from', ''), (string) $request->query->get('to', ''), self::text($request->query->get('carrier')), $locale);
            } catch (\InvalidArgumentException $e) {
                throw new \DomainException($e->getMessage());
            }
            $region = $this->calendar->region();

            return [
                'region' => $region,
                'regionName' => CalendarRules::REGION_NAMES[$region][$locale] ?? $region,
                'today' => CalendarRules::day(new \DateTimeImmutable()),
                'days' => $days,
            ];
        });
    }

    #[Route(path: self::PREFIX . '/setup', name: 'api.action.ld-ordo.calendar.setup', methods: ['GET'])]
    public function setup(Request $request, Context $context): Response
    {
        // F3 (Vertrag 1.46, 5.29): ansehen auch mit `ld_ordo.setup_view`, ändern weiter nur mit `ld_ordo.setup`
        if (!StationController::mayViewSetup($context)) {
            return self::forbidden(OrdoAcl::SETUP_VIEW);
        }
        $year = (int) $request->query->get('year', (new \DateTimeImmutable('now', new \DateTimeZone(CalendarRules::TIMEZONE)))->format('Y'));

        return self::handle(fn () => $this->setup->setup($year, $this->store->locale($context->getLanguageId())));
    }

    #[Route(path: self::PREFIX . '/settings', name: 'api.action.ld-ordo.calendar.settings', methods: ['POST'])]
    public function settings(Request $request, Context $context): Response
    {
        if (!StationController::maySetup($context)) {
            return self::forbidden(OrdoAcl::SETUP);
        }

        return self::handle(fn () => $this->setup->saveSettings($request->request->get('region'), $request->request->all()['weekend'] ?? null));
    }

    #[Route(path: self::PREFIX . '/entry', name: 'api.action.ld-ordo.calendar.entry.save', methods: ['POST'])]
    public function saveEntry(Request $request, Context $context): Response
    {
        if (!StationController::maySetup($context)) {
            return self::forbidden(OrdoAcl::SETUP);
        }

        return self::handle(fn () => ['id' => $this->setup->saveEntry($request->request->all(), $this->orderFileService->userName($context))]);
    }

    #[Route(path: self::PREFIX . '/entry/{id}', name: 'api.action.ld-ordo.calendar.entry.delete', methods: ['DELETE'])]
    public function deleteEntry(string $id, Context $context): Response
    {
        if (!StationController::maySetup($context)) {
            return self::forbidden(OrdoAcl::SETUP);
        }

        return self::handle(function () use ($id) {
            $this->setup->deleteEntry($id);

            return null;
        });
    }

    private static function text(mixed $value): ?string
    {
        return \is_string($value) && $value !== '' ? $value : null;
    }

    private static function forbidden(string $privilege): JsonResponse
    {
        return new JsonResponse(['errors' => [['status' => '403', 'code' => 'FRAMEWORK__MISSING_PRIVILEGE_ERROR', 'title' => 'Forbidden',
            'detail' => json_encode(['message' => 'Missing privilege', 'missingPrivileges' => [$privilege]])]]], Response::HTTP_FORBIDDEN);
    }

    private static function handle(callable $action): Response
    {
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
