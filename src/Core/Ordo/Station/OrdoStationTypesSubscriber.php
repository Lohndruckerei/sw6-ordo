<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Station;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Ordos Beitrag zu `ordo.station_types.collect` (Vertrag 1.21 Entwurf, admin-api.md 5.12.2), Stufe 1:
 *
 * - Arbeitsplätze, deren `entries` Stationen „Liste“ (`list:<route>/<eintrag>`) werden dürfen: Ordo selbst (die heutigen Bereiche
 *   Leitstand, Kundenservice, Datenprüfung, Produktion, Versand werden Stationen, S3 a; Rechte vom 12.12. gelten weiter) und die
 *   Fach-Plugins Proba, Opus, Vectura, Pecunia, solange sie das nicht selbst melden und nur, wenn sie aktiv sind.
 * - Übergangstyp `opus.station` mit `config.opusStationIds` (eine oder mehrere Opus-Stationen als eine Ordo-Station), bis Opus
 *   den Typ selbst meldet. Weitere eigene Ordo-Typen (Lieferant, INTERN, Bestellen, Wareneingang …) folgen in Stufe 2.
 *
 * Niedrige Priorität: Meldet ein Plugin denselben Schlüssel selbst, gewinnt seiner.
 */
class OrdoStationTypesSubscriber implements EventSubscriberInterface
{
    /** Ordo-Bereiche (gleich wie Admin constants.js AREAS; chef sieht alles Offene). */
    public const AREAS = ['chef', 'service', 'artwork', 'production', 'shipping'];

    public const ORDO_ROUTE = 'ld.ordo.workspace';

    /** @var array<string, array{0: string, 1: string}> Bundle => [Route des Arbeitsplatzes, Plugin] */
    public const LIST_WORKSPACES = [
        'LdProba' => ['ld.proba.workspace', 'proba'],
        'LdOpus' => ['ld.opus.workspace', 'opus'],
        'LdVectura' => ['ld.vectura.dispatch', 'vectura'],
        'LdPecunia' => ['ld.pecunia.workspace', 'pecunia'],
    ];

    /** @param array<string, string> $bundles `%kernel.bundles%` (aktive Plugins) */
    public function __construct(private readonly array $bundles)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [StationTypesCollectEvent::NAME => ['collect', -100]];
    }

    public function collect(StationTypesCollectEvent $event): void
    {
        $event->addListWorkspace(['route' => self::ORDO_ROUTE, 'plugin' => 'ordo']);
        foreach (self::LIST_WORKSPACES as $bundle => [$route, $plugin]) {
            if (isset($this->bundles[$bundle])) {
                $event->addListWorkspace(['route' => $route, 'plugin' => $plugin]);
            }
        }

        if (isset($this->bundles['LdOpus'])) {
            $event->addType([
                'key' => 'opus.station',
                'plugin' => 'opus',
                'kind' => StationDefinition::KIND_FLOW,
                'label' => ['de-DE' => 'Opus-Station(en)', 'en-GB' => 'Opus station(s)'],
                'icon' => 'regular-cog',
                'configSchema' => [['name' => 'opusStationIds', 'type' => 'ids', 'required' => true]],
                'privileges' => ['view' => ['ld_opus.viewer'], 'edit' => ['ld_opus.worker']],
            ]);
        }
    }
}
