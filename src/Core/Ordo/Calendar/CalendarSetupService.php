<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Calendar;

use Lohndruckerei\Ordo\Service\HolidayRules;

/** Pflege des Arbeitstage-Kalenders in der Einrichtung (Vertrag 1.29, 5.19.4), Recht `ld_ordo.setup` prüft der Controller. */
class CalendarSetupService
{
    public function __construct(
        private readonly CalendarStore $store,
        private readonly WorkCalendar $calendar,
    ) {
    }

    /** @return array<string, mixed> */
    public function setup(int $year, string $locale): array
    {
        if ($year < 2000 || $year > 2100) {
            throw new \DomainException('Ungültiges Jahr.');
        }

        return [
            'year' => $year,
            'region' => $this->calendar->region(),
            'regions' => array_map(static fn (string $id, array $names): array => ['id' => $id, 'name' => $names[$locale] ?? $names['de-DE']], array_keys(CalendarRules::REGION_NAMES), CalendarRules::REGION_NAMES),
            'weekend' => $this->calendar->weekend(),
            'types' => CalendarRules::TYPES,
            'kinds' => array_keys(CalendarRules::KINDS),
            'carrierKinds' => CalendarRules::CARRIER_KINDS,
            'carriers' => CalendarRules::CARRIERS,
            'entries' => $this->calendar->entries(),
            'today' => CalendarRules::day(new \DateTimeImmutable()),
            'days' => $this->calendar->days(\sprintf('%04d-01-01', $year), \sprintf('%04d-12-31', $year), null, $locale),
        ];
    }

    /** @return array{region: string, weekend: array<string, list<int>>} */
    public function saveSettings(mixed $region, mixed $weekend): array
    {
        $region = strtoupper(trim(\is_string($region) ? $region : ''));
        if ($region !== HolidayRules::NATIONWIDE && !isset(HolidayRules::REGIONS[$region])) {
            throw new \DomainException('Bitte ein Bundesland wählen (oder „nur bundesweite Feiertage“).');
        }
        $weekend = CalendarRules::validateWeekend($weekend);
        $this->store->saveSettings($region, $weekend);
        $this->calendar->reset();

        return ['region' => $region, 'weekend' => $weekend];
    }

    /** @param array<string, mixed> $input */
    public function saveEntry(array $input, ?string $userName): string
    {
        $id = isset($input['id']) && \is_string($input['id']) && $input['id'] !== '' ? $input['id'] : null;
        $id = $this->store->saveEntry($id, CalendarRules::validateEntry($input), $userName);
        $this->calendar->reset();

        return $id;
    }

    public function deleteEntry(string $id): void
    {
        $this->store->deleteEntry($id);
        $this->calendar->reset();
    }
}
