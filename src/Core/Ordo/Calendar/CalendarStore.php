<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Calendar;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Service\HolidayRules;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SystemConfig\SystemConfigService;

/**
 * Ablage des Arbeitstage-Kalenders (Vertrag 1.29, 5.19.4/5.19.5): Einträge in `ld_ordo_calendar_entry`, Bundesland und Wochenende in der
 * Systemkonfiguration (`LdOrdo.calendar.region`, `LdOrdo.calendar.weekend`). Schreiben nur über CalendarSetupService.
 */
class CalendarStore
{
    public const CONFIG_REGION = 'LdOrdo.calendar.region';
    public const CONFIG_WEEKEND = 'LdOrdo.calendar.weekend';

    public function __construct(
        private readonly Connection $connection,
        private readonly SystemConfigService $config,
    ) {
    }

    public function region(): string
    {
        return HolidayRules::region($this->config->get(self::CONFIG_REGION));
    }

    /** @return array<string, list<int>> */
    public function weekend(): array
    {
        return CalendarRules::weekend($this->config->get(self::CONFIG_WEEKEND));
    }

    /** @param array<string, list<int>> $weekend */
    public function saveSettings(string $region, array $weekend): void
    {
        $this->config->set(self::CONFIG_REGION, $region);
        $this->config->set(self::CONFIG_WEEKEND, $weekend);
    }

    /** @return list<array<string, mixed>> */
    public function entries(): array
    {
        try {
            $rows = $this->connection->fetchAllAssociative(
                'SELECT LOWER(HEX(`id`)) AS id, `name`, `date_from`, `date_to`, `yearly`, `kinds`, `carrier`, `note`, `updated_by`, `created_at`, `updated_at`
                 FROM `ld_ordo_calendar_entry` ORDER BY `date_from`, `name`'
            );
        } catch (\Throwable) {
            return []; // vor der Migration
        }

        return array_map(static fn (array $row): array => [
            'id' => $row['id'],
            'name' => (string) $row['name'],
            'from' => (string) $row['date_from'],
            'to' => (string) $row['date_to'],
            'yearly' => (bool) $row['yearly'],
            'kinds' => array_values(array_filter((array) json_decode((string) $row['kinds'], true), static fn ($kind): bool => \is_string($kind) && isset(CalendarRules::KINDS[$kind]))),
            'carrier' => $row['carrier'] !== null ? (string) $row['carrier'] : null,
            'note' => $row['note'],
            'updatedBy' => $row['updated_by'],
            'createdAt' => $row['created_at'],
            'updatedAt' => $row['updated_at'],
        ], $rows);
    }

    /** @param array{name: string, from: string, to: string, yearly: bool, kinds: list<string>, carrier: ?string, note: ?string} $entry */
    public function saveEntry(?string $id, array $entry, ?string $userName): string
    {
        $now = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s.v');
        $data = [
            'name' => $entry['name'],
            'date_from' => $entry['from'],
            'date_to' => $entry['to'],
            'yearly' => $entry['yearly'] ? 1 : 0,
            'kinds' => json_encode($entry['kinds'], \JSON_THROW_ON_ERROR),
            'carrier' => $entry['carrier'],
            'note' => $entry['note'],
            'updated_by' => $userName,
        ];
        if ($id !== null) {
            if (!Uuid::isValid($id) || $this->connection->fetchOne('SELECT 1 FROM `ld_ordo_calendar_entry` WHERE `id` = :id', ['id' => Uuid::fromHexToBytes($id)]) === false) {
                throw new \OutOfBoundsException('Eintrag nicht gefunden.');
            }
            $this->connection->update('ld_ordo_calendar_entry', $data + ['updated_at' => $now], ['id' => Uuid::fromHexToBytes($id)]);

            return strtolower($id);
        }
        $id = Uuid::randomHex();
        $this->connection->insert('ld_ordo_calendar_entry', $data + ['id' => Uuid::fromHexToBytes($id), 'created_at' => $now]);

        return $id;
    }

    public function deleteEntry(string $id): void
    {
        if (!Uuid::isValid($id) || $this->connection->delete('ld_ordo_calendar_entry', ['id' => Uuid::fromHexToBytes($id)]) === 0) {
            throw new \OutOfBoundsException('Eintrag nicht gefunden.');
        }
    }

    /** Sprache der Anfrage → `de-DE` oder `en-GB`. */
    public function locale(string $languageId): string
    {
        try {
            $code = $this->connection->fetchOne(
                'SELECT `locale`.`code` FROM `language` INNER JOIN `locale` ON `locale`.`id` = `language`.`locale_id` WHERE `language`.`id` = :id',
                ['id' => Uuid::fromHexToBytes($languageId)]
            );
        } catch (\Throwable) {
            $code = null;
        }

        return CalendarRules::locale(\is_string($code) ? $code : null);
    }
}
