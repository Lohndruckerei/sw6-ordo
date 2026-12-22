<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Station;

use Doctrine\DBAL\Connection;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Ordos Beitrag zu `ordo.station_types.collect` (Vertrag 1.21 Entwurf, admin-api.md 5.12.2), Stufe 1:
 *
 * - Arbeitsplätze, deren `entries` Stationen „Liste“ (`list:<route>/<eintrag>`) werden dürfen: Ordo selbst (die heutigen Bereiche
 *   Leitstand, Kundenservice, Datenprüfung, Produktion, Versand werden Stationen, S3 a; Rechte vom 12.12. gelten weiter) und die
 *   Fach-Plugins Proba, Opus, Vectura, Pecunia, solange sie das nicht selbst melden und nur, wenn sie aktiv sind.
 * - Übergangstyp `opus.station` mit `config.opusStationIds` (eine oder mehrere Opus-Stationen als eine Ordo-Station), bis Opus
 *   den Typ selbst meldet.
 * - Stufe 2 (Vertrag 1.22, 5.13.8): Ordo-Typen Lieferant/INTERN, Bestellen, Wareneingang, Lagerprüfung, Aufgaben, Weg verlassen mit
 *   Vorschlägen (A2): je aktivem Lieferanten und INTERN, je eine Station, Aufgaben je Arbeitsplatz.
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

    /** Ordo-Stationstypen (Stufe 2): Schlüssel => [de, en, Icon, Art, Bearbeiten-Rechte (Vertrag 1.23, 5.14.2)] */
    public const TYPES = [
        'ordo.supplier' => ['Lieferant', 'Supplier', 'regular-truck', StationDefinition::KIND_FLOW, ['ld_ordo.editor']],
        'ordo.order_supplier' => ['Bestellen', 'Order from supplier', 'regular-shopping-cart', StationDefinition::KIND_FLOW, ['ld_ordo.editor']],
        'ordo.goods_in' => ['Wareneingang', 'Goods receipt', 'regular-inbox', StationDefinition::KIND_FLOW, ['ld_ordo.editor']],
        'ordo.stock_check' => ['Lagerprüfung', 'Stock check', 'regular-check-circle', StationDefinition::KIND_FLOW, ['ld_ordo_position:update', 'ld_ordo_event:create']],
        'ordo.tasks' => ['Aufgaben', 'Tasks', 'regular-check-square', StationDefinition::KIND_OVERVIEW, ['ld_ordo_position:update', 'ld_ordo_event:create']],
        'ordo.off_path' => ['Weg verlassen', 'Off path', 'regular-exclamation-triangle', StationDefinition::KIND_OVERVIEW, ['ld_ordo.chef']],
        // Stationen Stufe 4 (Vertrag 1.24, 5.15.9); Ansehen-Rechte in VIEW, ohne Pecunia gelten die Ordo-Rechte (pecuniaFallback)
        'ordo.payment_proof' => ['Nachweise bestätigen', 'Confirm payment proofs', 'regular-file-signature', StationDefinition::KIND_FLOW, ['ld_pecunia.payment']],
        'ordo.handover' => ['Übergabekorb', 'Handover basket', 'regular-inbox', StationDefinition::KIND_FLOW, ['ld_pecunia.payment']],
        'ordo.partial_delivery' => ['Teillieferungen', 'Partial deliveries', 'regular-truck', StationDefinition::KIND_OVERVIEW, ['ld_ordo.service']],
        // Stationen Stufe 5 (Vertrag 1.25, 5.16.8): Chef-Statistik mit Nachkalkulation (EK-Teil nur mit EK-Recht)
        'ordo.statistics' => ['Statistik', 'Statistics', 'regular-chart-bar', StationDefinition::KIND_OVERVIEW, ['ld_ordo.chef']],
        // Stationen Stufe 6 (Vertrag 1.26, 5.17): eigene Seiten statt Positionslisten
        'ordo.offers_open' => ['Angebote nachfassen', 'Quotations to follow up', 'regular-file-text', StationDefinition::KIND_FLOW, ['ld_ordo.service']],
        'ordo.returns' => ['Retouren', 'Returns', 'regular-undo', StationDefinition::KIND_FLOW, ['ld_ordo.complaint']],
        'ordo.inquiries' => ['Kundenanfragen', 'Customer inquiries', 'regular-comments', StationDefinition::KIND_FLOW, ['ld_ordo.service']],
        // F16 (Benutzer 22.12., Vertrag 1.43.5): offene Reklamationen als Station im Kundenservice; die Chefin sieht sie an
        'ordo.complaints' => ['Reklamationen', 'Complaints', 'regular-exclamation-triangle', StationDefinition::KIND_FLOW, ['ld_ordo.complaint']],
    ];

    /** Ansehen-Rechte der Stufe-4-Typen (sonst ld_ordo.viewer); Statistik ab 1.33 nur ld_ordo.viewer (Ansehen macht nicht zum Chef). */
    public const VIEW = ['ordo.payment_proof' => ['ld_pecunia.viewer'], 'ordo.handover' => ['ld_pecunia.viewer'], 'ordo.statistics' => ['ld_ordo.viewer'],
        'ordo.returns' => ['ld_ordo.complaint']];

    /** Ohne Pecunia: Ordo-Rechte statt der Pecunia-Rechte (Vertrag 1.24, 5.15.9). */
    public const PECUNIA_FALLBACK = [
        'ordo.payment_proof' => [['ld_ordo.viewer'], ['ld_ordo.payment_release']],
        'ordo.handover' => [['ld_ordo.viewer'], ['ld_ordo.editor']],
    ];

    private const PROBA_HANDOVER = ['key' => 'handover', 'label' => ['de-DE' => 'Übergeben an die Produktion', 'en-GB' => 'Hand over to production'], 'privileges' => ['ld_proba.release']];

    /**
     * Vorgaben für die Rechte der Stationen „Liste“ (Vertrag 1.23, 5.14.2): Route => Eintrag ('*' = alle) => [Ansehen, Bearbeiten,
     * Zusatzstufen]. Gelten, bis das Plugin selbst `addListPrivileges` meldet (Ordo hört mit Priorität −100).
     */
    public const LIST_PRIVILEGES = [
        self::ORDO_ROUTE => [
            'chef' => [['ld_ordo.viewer'], ['ld_ordo.chef', 'ld_ordo.editor'], []],
            // 1.38.1 (Testtag 20.12.): Kundenservice entscheidet Reklamationen (Benutzer 09.12., Testplan)
            'service' => [['ld_ordo.viewer'], ['ld_ordo.service', 'ld_ordo.editor', 'ld_ordo.stage', 'ld_ordo.complaint', 'ld_ordo.complaint_decide'], []],
            'artwork' => [['ld_ordo.viewer'], ['ld_ordo.artwork'], []],
            'production' => [['ld_ordo.viewer'], ['ld_ordo.production'], []],
            'shipping' => [['ld_ordo.viewer'], ['ld_ordo.shipping'], []],
        ],
        'ld.proba.workspace' => [
            // abgestimmt mit Proba 13.12.: Übergeben nur an Prüfen und Ausgang, Archiv nur lesend
            'pruefung' => [['ld_proba.viewer'], ['ld_proba.editor'], [self::PROBA_HANDOVER]],
            'ausgang' => [['ld_proba.viewer'], ['ld_proba.editor'], [self::PROBA_HANDOVER]],
            'archiv' => [['ld_proba.viewer'], [], []],
            '*' => [['ld_proba.viewer'], ['ld_proba.editor'], []],
        ],
        'ld.opus.workspace' => ['*' => [['ld_opus.viewer'], ['ld_opus.worker'], []]],
        'ld.vectura.dispatch' => ['*' => [['ld_vectura.viewer'], ['ld_vectura.ship'], []]],
        'ld.pecunia.workspace' => [
            // Pecunia „Rechte je Funktion 1.0“ (freigegeben, main 964bfe5): automatisch nur ansehen/übergeben,
            // alle Funktionsrechte (payment, dunning, account, export, invoice_check, setup_flow) nur von Hand
            '*' => [['ld_pecunia.viewer'], ['ld_pecunia.handover'], []],
        ],
    ];

    /** @param array<string, string> $bundles `%kernel.bundles%` (aktive Plugins) */
    public function __construct(
        private readonly array $bundles,
        private readonly ?Connection $connection = null,
    ) {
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

        foreach (self::LIST_PRIVILEGES as $route => $entries) {
            foreach ($entries as $entry => [$view, $edit, $levels]) {
                // Welle 1 O6: Kundenservice übergibt Rechnungsfälle an die Buchhaltung (Übergabekorb, Pecunia `handover`)
                if ($route === self::ORDO_ROUTE && $entry === 'service' && isset($this->bundles['LdPecunia'])) {
                    $edit[] = 'ld_pecunia.handover';
                }
                $event->addListPrivileges(['route' => $route, 'entry' => $entry === '*' ? null : $entry, 'view' => $view, 'edit' => $edit, 'levels' => $levels]);
            }
        }

        foreach (self::TYPES as $key => [$de, $en, $icon, $kind, $edit]) {
            $event->addType([
                'key' => $key,
                'plugin' => 'ordo',
                'kind' => $kind,
                'label' => ['de-DE' => $de, 'en-GB' => $en],
                'icon' => $icon,
                'configSchema' => match ($key) {
                    'ordo.supplier' => [['name' => 'supplierId', 'type' => 'id'], ['name' => 'internal', 'type' => 'bool']],
                    'ordo.order_supplier' => [['name' => 'supplierId', 'type' => 'id']],
                    'ordo.tasks' => [['name' => 'workspaceId', 'type' => 'id']],
                    default => [],
                },
                'privileges' => !isset($this->bundles['LdPecunia']) && isset(self::PECUNIA_FALLBACK[$key])
                    ? ['view' => self::PECUNIA_FALLBACK[$key][0], 'edit' => self::PECUNIA_FALLBACK[$key][1]]
                    : ['view' => self::VIEW[$key] ?? ['ld_ordo.viewer'], 'edit' => $edit],
            ]);
        }
        $event->addOffer(['key' => 'ordo.supplier.internal', 'typeKey' => 'ordo.supplier', 'name' => 'INTERN', 'config' => ['internal' => true]]);
        foreach ($this->suppliers() as $supplier) {
            $event->addOffer(['key' => 'ordo.supplier.' . $supplier['id'], 'typeKey' => 'ordo.supplier', 'name' => $supplier['name'],
                'config' => ['supplierId' => $supplier['id']]]);
        }
        foreach (['ordo.order_supplier' => 'Bestellen', 'ordo.goods_in' => 'Wareneingang', 'ordo.stock_check' => 'Lagerprüfung', 'ordo.off_path' => 'Weg verlassen',
            'ordo.payment_proof' => 'Nachweise bestätigen', 'ordo.handover' => 'Übergabekorb', 'ordo.partial_delivery' => 'Teillieferungen',
            'ordo.statistics' => 'Statistik', 'ordo.offers_open' => 'Angebote nachfassen', 'ordo.returns' => 'Retouren',
            'ordo.inquiries' => 'Kundenanfragen', 'ordo.complaints' => 'Reklamationen'] as $key => $name) {
            $event->addOffer(['key' => $key, 'typeKey' => $key, 'name' => $name, 'config' => []]);
        }
        $event->addOffer(['key' => 'ordo.tasks', 'typeKey' => 'ordo.tasks', 'name' => 'Aufgaben', 'config' => []]);

        if (isset($this->bundles['LdOpus'])) {
            $event->addType([
                'key' => 'opus.station',
                'plugin' => 'opus',
                'kind' => StationDefinition::KIND_FLOW,
                'label' => ['de-DE' => 'Maschine(n) der Produktion', 'en-GB' => 'Production machine(s)'],
                'icon' => 'regular-cog',
                'configSchema' => [['name' => 'opusStationIds', 'type' => 'ids', 'required' => true]],
                'privileges' => ['view' => ['ld_opus.viewer'], 'edit' => ['ld_opus.worker']],
            ]);
        }
    }

    /** @return list<array{id: string, name: string}> aktive Lieferanten aus LieferLotse (ohne INTERN-Lieferanten); leer ohne LieferLotse */
    private function suppliers(): array
    {
        if ($this->connection === null) {
            return [];
        }
        try {
            if ($this->connection->fetchOne('SHOW TABLES LIKE ?', ['ld_supplier']) === false) {
                return [];
            }
            $internal = $this->connection->fetchOne('SHOW COLUMNS FROM `ld_supplier` LIKE ?', ['internal']) !== false ? ' AND `internal` = 0' : '';

            return array_map(static fn (array $row): array => ['id' => (string) $row['id'], 'name' => (string) $row['name']], $this->connection->fetchAllAssociative(
                'SELECT LOWER(HEX(`id`)) AS `id`, `name` FROM `ld_supplier` WHERE `active` = 1' . $internal . ' ORDER BY `name` LIMIT 100',
            ));
        } catch (\Throwable) {
            return [];
        }
    }
}
