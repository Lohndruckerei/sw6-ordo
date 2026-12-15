<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Storefront;

use Lohndruckerei\Ordo\Core\Ordo\Calendar\WorkCalendar;
use Lohndruckerei\Ordo\Service\ComplaintCustomerService;
use Lohndruckerei\Ordo\Service\ComplaintRules;
use Lohndruckerei\Ordo\Service\ComplaintService;
use Lohndruckerei\Ordo\Service\CustomerProgress;
use Shopware\Core\Framework\Context;
use Shopware\Core\System\SystemConfig\SystemConfigService;

/**
 * Kundenkonto (Storefront): Läuft die Meldefrist einer Position noch? Entscheidet, ob der Knopf „Reklamieren“ erscheint.
 *
 * Der Kunde nennt „erhalten am“ erst im Formular; für den Knopf schätzt Ordo-Frontend das Datum aus dem Auftragsstand
 * (ldOrdoProgress): Stufe `delivered` → Tag des Wechsels; Stufe `shipped` → nächster Werktag nach dem Versand
 * (ein Werktag Paketlaufzeit, {@see self::TRANSIT_WORKDAYS}). Die Frist selbst rechnet nur der Kern
 * (`ordo.complaint_customer::deadline`), hier wird nur die längste Frist aller Schadensarten genommen.
 * Positionen ohne Versand: kein Knopf. Nach der Frist nimmt Ordo Reklamationen trotzdem an (5.7.3) – das Frontend zeigt
 * dann statt des Knopfs einen Hinweis mit Link „trotzdem reklamieren“.
 */
class ComplaintWindow
{
    public const TRANSIT_WORKDAYS = 1;

    public function __construct(
        private readonly ComplaintCustomerService $customer,
        private readonly SystemConfigService $systemConfig,
        private readonly ?WorkCalendar $calendar = null,
    ) {
    }

    /**
     * @param array<string, mixed> $progress Eintrag aus ldOrdoProgress (CustomerProgress::build)
     *
     * @return array{open: bool, expired: bool, until: ?string, positions: array<string, array{open: bool, expired: bool, until: ?string}>}
     */
    public function forOrder(array $progress, Context $context, ?\DateTimeImmutable $now = null): array
    {
        $now ??= new \DateTimeImmutable('now', new \DateTimeZone(ComplaintRules::TIMEZONE));
        $positions = [];
        $open = false;
        $expired = false;
        $latest = null;
        foreach ($progress['positions'] ?? [] as $position) {
            $lineItemId = \is_array($position) && \is_string($position['lineItemId'] ?? null) ? $position['lineItemId'] : null;
            if ($lineItemId === null) {
                continue;
            }
            $until = $this->until($position, $context);
            if ($until === null) {
                continue;
            }
            $isOpen = !ComplaintRules::late($until, $now);
            $positions[$lineItemId] = ['open' => $isOpen, 'expired' => !$isOpen, 'until' => $until];
            $open = $open || $isOpen;
            $expired = $expired || !$isOpen;
            $latest = $latest === null || $until > $latest ? $until : $latest;
        }

        return ['open' => $open, 'expired' => $expired && !$open, 'until' => $latest, 'positions' => $positions];
    }

    /**
     * Fristen in Werktagen für den Fristtext (Snippet-Platzhalter %transportDays%, %defectDays%), wie der Kern sie liest.
     *
     * @return array{transportDays: int, defectDays: int}
     */
    public function days(): array
    {
        return [
            'transportDays' => $this->configDays(ComplaintService::CONFIG_TRANSPORT_DAYS, ComplaintRules::DEFAULT_TRANSPORT_DAYS),
            'defectDays' => $this->configDays(ComplaintService::CONFIG_PRINT_DAYS, ComplaintRules::DEFAULT_PRINT_DAYS),
        ];
    }

    /** @param array<string, mixed> $position */
    private function until(array $position, Context $context): ?string
    {
        $stage = $position['stage'] ?? null;
        $changedAt = $position['changedAt'] ?? null;
        if (!\in_array($stage, [CustomerProgress::SHIPPED, CustomerProgress::DELIVERED], true) || !\is_string($changedAt) || $changedAt === '') {
            return null;
        }
        try {
            $received = (new \DateTimeImmutable($changedAt))->setTimezone(new \DateTimeZone(ComplaintRules::TIMEZONE));
        } catch (\Exception) {
            return null;
        }
        if ($stage === CustomerProgress::SHIPPED) {
            $received = $this->calendar !== null
                ? new \DateTimeImmutable($this->calendar->addDays($received, self::TRANSIT_WORKDAYS, 'delivery'), $received->getTimezone())
                : self::addWorkdays($received, self::TRANSIT_WORKDAYS);
        }
        $receivedAt = $received->format('Y-m-d');

        $latest = null;
        foreach (array_keys(ComplaintRules::DEADLINE_KIND) as $problemType) {
            $until = $this->customer->deadline($problemType, $receivedAt, $context)['until'] ?? null;
            if (\is_string($until) && ($latest === null || $until > $latest)) {
                $latest = $until;
            }
        }

        return $latest;
    }

    private static function addWorkdays(\DateTimeImmutable $date, int $days): \DateTimeImmutable
    {
        while ($days > 0) {
            $date = $date->modify('+1 day');
            if ((int) $date->format('N') <= 5) {
                --$days;
            }
        }

        return $date;
    }

    private function configDays(string $key, int $default): int
    {
        $value = $this->systemConfig->get($key);

        return \is_int($value) || (\is_string($value) && ctype_digit($value)) ? max(0, (int) $value) : $default;
    }
}
