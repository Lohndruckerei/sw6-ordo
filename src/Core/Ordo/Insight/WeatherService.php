<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Insight;

use Psr\Log\LoggerInterface;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Wetter-Widget (Benutzer-Entscheidung 15.12., Vertrag 1.32, 5.20.5): Abruf bei Open-Meteo (kostenlos, ohne Schlüssel) über den Server.
 * Übertragen werden nur die Koordinaten des Betriebsorts aus der Einrichtung (auf 2 Stellen gerundet), keine Kunden- oder Benutzerdaten.
 * Zwischenspeicher 30 Minuten; ein Fehler wird 10 Minuten gemerkt, damit ein Ausfall den Dienst nicht mit Anfragen überhäuft.
 */
class WeatherService
{
    public const ENDPOINT = 'https://api.open-meteo.com/v1/forecast';
    public const TTL = 1800;
    public const ERROR_TTL = 600;

    public function __construct(
        private readonly HttpClientInterface $http,
        private readonly CacheInterface $cache,
        private readonly SystemConfigService $config,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function enabled(): bool
    {
        return $this->config->get('LdOrdo.config.weatherActive') !== false;
    }

    /**
     * @return array{status: string, place: ?string, weather: ?array<string, mixed>}
     *                status: `off` (abgeschaltet), `setup` (Betriebsort fehlt), `error` (Dienst nicht erreichbar), `ok`
     */
    public function current(bool $german): array
    {
        $place = trim((string) $this->config->get('LdOrdo.config.weatherPlace')) ?: null;
        if (!$this->enabled()) {
            return ['status' => 'off', 'place' => $place, 'weather' => null];
        }
        $coordinates = WidgetRules::coordinates($this->config->get('LdOrdo.config.weatherLatitude'), $this->config->get('LdOrdo.config.weatherLongitude'));
        if ($coordinates === null) {
            return ['status' => 'setup', 'place' => $place, 'weather' => null];
        }
        [$lat, $lon] = $coordinates;
        $key = 'ld_ordo_weather_' . md5($lat . ',' . $lon);
        try {
            $json = $this->cache->get($key, function (ItemInterface $item) use ($lat, $lon) {
                $item->expiresAfter(self::TTL);
                try {
                    $response = $this->http->request('GET', self::ENDPOINT, [
                        'query' => [
                            'latitude' => $lat, 'longitude' => $lon,
                            'current' => 'temperature_2m,weather_code,wind_speed_10m',
                            'daily' => 'weather_code,temperature_2m_max,temperature_2m_min,precipitation_probability_max',
                            'timezone' => 'Europe/Berlin', 'forecast_days' => 3,
                        ],
                        'timeout' => 4,
                        'max_duration' => 6,
                    ]);

                    return $response->toArray();
                } catch (\Throwable $e) {
                    $item->expiresAfter(self::ERROR_TTL);
                    $this->logger->warning('Ordo: Wetter bei Open-Meteo nicht abrufbar', ['exception' => $e->getMessage()]);

                    return ['error' => true];
                }
            });
        } catch (\Throwable $e) {
            $this->logger->warning('Ordo: Wetter-Zwischenspeicher nicht lesbar', ['exception' => $e->getMessage()]);
            $json = null;
        }
        $weather = WidgetRules::weather($json, $german);

        return ['status' => $weather === null ? 'error' : 'ok', 'place' => $place, 'weather' => $weather];
    }
}
