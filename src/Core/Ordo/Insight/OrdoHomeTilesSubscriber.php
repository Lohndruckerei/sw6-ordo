<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Insight;

use Lohndruckerei\Ordo\Core\Ordo\Path\StationQueueService;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Core\Ordo\Shipping\ShippingService;
use Lohndruckerei\Ordo\Service\ComplaintRules;
use Lohndruckerei\Ordo\Service\OrdoAcl;
use Lohndruckerei\Ordo\Service\PositionState;
use Lohndruckerei\Ordo\Service\TaskRules;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Ordos eigene Kacheln der Startseiten je Rollengruppe (Vertrag 1.25, 5.16.4; KONZEPT-STATIONEN §5). Echte Zahlen, je Kachelart
 * eine Abfrage. Die Kacheln der Fach-Plugins (Proba, Opus, Vectura, Pecunia) kommen über dasselbe Ereignis aus deren Code.
 */
class OrdoHomeTilesSubscriber implements EventSubscriberInterface
{
    private const OPEN_STATES = [PositionState::SHIPPED, PositionState::DELIVERED, PositionState::CANCELLED];
    private const DUE_SQL = "LEFT(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(li.`payload`, '$.ldDeliveryDate')),
                                           JSON_UNQUOTE(JSON_EXTRACT(o.`custom_fields`, '$.ld_delivery_date'))), 10)";

    public function __construct(
        private readonly Connection $connection,
        private readonly StatisticsService $statistics,
        private readonly ?ShippingService $shipping = null,
        private readonly ?SystemConfigService $config = null,
        private readonly ?ContradictionService $contradictions = null,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [HomeTilesCollectEvent::NAME => ['collect', 100]];
    }

    public function collect(HomeTilesCollectEvent $event): void
    {
        $de = $this->german($event);
        $widgetMode = $event->getMode() !== HomeTilesCollectEvent::MODE_TILES;
        if ($widgetMode) {
            // Ab 1.32 (5.20): Ordos Widgets für die Bibliothek; Ordo filtert danach nach Recht und Rollengruppe
            foreach (OrdoWidgetCatalog::definitions($de) as $definition) {
                $event->addWidget($definition);
            }
            if ($event->isCatalog()) {
                return;
            }
        }
        $groups = array_flip($event->getRoleGroups());
        if ($groups === []) {
            return;
        }
        $zone = $event->getTimeZone();
        $today = (new \DateTimeImmutable('now', $zone))->setTime(0, 0);
        $t = static fn (string $deText, string $enText): string => $de ? $deText : $enText;
        $want = static fn (string $key): bool => $event->wants('ordo', $key);
        if ($widgetMode) {
            $this->widgets($event, $today, $t, $want);
        }

        if (isset($groups['chef'])) {
            $this->chef($event, $today, $t);
        }
        if (isset($groups['service'])) {
            $this->service($event, $today, $t);
        }
        if (isset($groups['artwork']) && $want('artwork_requests')) {
            $requests = $this->openTasks([TaskRules::ARTWORK_REQUEST]);
            $event->addTile(['key' => 'artwork_requests', 'plugin' => 'ordo', 'label' => $t('Anfragen an die Datenprüfung', 'Requests to artwork check'),
                'value' => $requests, 'state' => $requests > 0 ? 'warn' : 'muted', 'order' => 30,
                'hint' => $t('Positionen, die jemand zurück in die Datenprüfung schicken möchte', 'Positions someone wants to send back to artwork check')]);
        }
        if (isset($groups['production']) && $want('production_due_today')) {
            [$dueToday, $late] = $this->due([PositionState::RELEASED, PositionState::IN_PRODUCTION], $today);
            // Welle 1 O11: in den Bereichen nur „heute fällig“; Überfälliges zeigt eine Kachel (Chef) bzw. der Hinweis
            $event->addTile(['key' => 'production_due_today', 'plugin' => 'ordo', 'label' => $t('Heute fällig (Produktion)', 'Due today (production)'),
                'value' => $dueToday, 'state' => $dueToday > 0 ? 'warn' : 'ok', 'order' => 40,
                'hint' => !isset($groups['chef']) && $late > 0 ? $t($late . ' schon überfällig', $late . ' already overdue') : null]);
        }
        if (isset($groups['production']) && $want('on_hold')) {
            $held = $this->countPositions([PositionState::ON_HOLD]);
            $event->addTile(['key' => 'on_hold', 'plugin' => 'ordo', 'label' => $t('Angehalten', 'On hold'), 'value' => $held,
                'state' => $held > 0 ? 'warn' : 'muted', 'order' => 41], null, $held > 0 ? HomeTilesCollectEvent::SECTION_ATTENTION : HomeTilesCollectEvent::SECTION_METRICS);
        }
        if (isset($groups['logistics'])) {
            $this->logistics($event, $today, $t, isset($groups['chef']) || $widgetMode, $want);
        }
        if (isset($groups['accounting'])) {
            $this->accounting($event, $t, $want);
        }
    }

    /**
     * Ab 1.32 (5.20.3): Widgets, die es als Kachel nicht gibt oder die Einstellungen kennen (Zeitraum, nur meine). Die übrigen Kacheln
     * rechnen die Bereichs-Methoden unten, jede nur, wenn das Widget auf der Startseite steht.
     */
    private function widgets(HomeTilesCollectEvent $event, \DateTimeImmutable $today, \Closure $t, \Closure $want): void
    {
        $userId = $event->getUserId();
        $now = new \DateTimeImmutable('now', $event->getTimeZone());
        $periodLabel = static fn (string $period): string => match ($period) {
            'tomorrow' => $t('morgen', 'tomorrow'), 'week' => $t('diese Woche', 'this week'), 'month' => $t('dieser Monat', 'this month'),
            default => $t('heute', 'today'),
        };

        if ($want('follow_ups_today')) {
            $settings = $event->getWidgetSettings('ordo', 'follow_ups_today');
            $period = (string) ($settings['period'] ?? 'today');
            [$from, $to] = WidgetRules::period($period, $now);
            $mine = (bool) ($settings['mine'] ?? true) && $userId !== null;
            $count = (int) $this->connection->fetchOne(
                'SELECT COUNT(*) FROM `ld_ordo_task` WHERE `status` = :open AND `snoozed_until` >= :from AND `snoozed_until` < :to'
                . ($mine ? ' AND `assigned_user_id` = :user' : ''),
                ['open' => TaskRules::STATUS_OPEN, 'from' => $this->utc($from)->format(Defaults::STORAGE_DATE_TIME_FORMAT),
                    'to' => $this->utc($to)->format(Defaults::STORAGE_DATE_TIME_FORMAT)] + ($mine ? ['user' => Uuid::fromHexToBytes($userId)] : [])
            );
            $event->addTile(['key' => 'follow_ups_today', 'plugin' => 'ordo', 'label' => $t('Wiedervorlagen', 'Follow-ups') . ' ' . $periodLabel($period),
                'value' => $count, 'state' => $count > 0 ? 'warn' : 'muted', 'hint' => $mine ? $t('nur meine', 'only mine') : null]);
        }

        if ($want('problems_open')) {
            $mine = (bool) ($event->getWidgetSettings('ordo', 'problems_open')['mine'] ?? false) && $userId !== null;
            $problems = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM `ld_ordo_task` WHERE `status` = :open AND `type` = :type'
                . ($mine ? ' AND `assigned_user_id` = :user' : ''),
                ['open' => TaskRules::STATUS_OPEN, 'type' => TaskRules::PROBLEM] + ($mine ? ['user' => Uuid::fromHexToBytes($userId)] : []));
            $held = $this->countPositions([PositionState::ON_HOLD]);
            $event->addTile(['key' => 'problems_open', 'plugin' => 'ordo', 'label' => $t('Problem gemeldet/angehalten', 'Problem reported/on hold'),
                'value' => $problems + $held, 'state' => $problems + $held > 0 ? 'warn' : 'ok',
                'rows' => [['label' => $t('Gemeldete Probleme', 'Reported problems'), 'value' => $problems],
                    ['label' => $t('Angehaltene Positionen', 'Positions on hold'), 'value' => $held]]]);
        }

        if ($want('deadlines_today')) {
            $period = (string) ($event->getWidgetSettings('ordo', 'deadlines_today')['period'] ?? 'today');
            $day = $period === 'tomorrow' ? $today->modify('+1 day') : $today;
            $due = $this->due(null, $day)[0];
            $event->addTile(['key' => 'deadlines_today', 'plugin' => 'ordo', 'label' => $t('Termine', 'Deadlines') . ' ' . $periodLabel($period),
                'value' => $due, 'state' => $due > 0 ? 'warn' : 'ok', 'hint' => $t('noch nicht versendet', 'not shipped yet')]);
        }

        if ($want('overdue')) {
            $this->overdueTile($event, $today, $t, false);
        }

        if ($want('ready_to_ship')) {
            $ready = $this->countPositions([PositionState::READY_TO_SHIP]);
            $event->addTile(['key' => 'ready_to_ship', 'plugin' => 'ordo', 'label' => $t('Versandbereit', 'Ready to ship'), 'value' => $ready,
                'state' => $ready > 0 ? 'ok' : 'muted', 'hint' => $t('Positionen', 'positions')]);
        }

        foreach (['orders_today' => 'today', 'revenue_today' => 'today', 'revenue_month' => 'month'] as $key => $default) {
            if (!$want($key)) {
                continue;
            }
            $period = (string) ($event->getWidgetSettings('ordo', $key)['period'] ?? $default);
            [$from] = WidgetRules::period($period, $now);
            // Vergleich: gleich langer Zeitraum davor bis zur gleichen Uhrzeit
            $shift = match ($period) { 'week' => '-7 days', 'month' => '-1 month', default => '-1 day' };
            $current = $this->statistics->revenueBetween($this->utc($from), $this->utc($now));
            $previous = $this->statistics->revenueBetween($this->utc($from->modify($shift)), $this->utc(min($now->modify($shift), $from)));
            $compareLabel = match ($period) {
                'week' => $t('Vorwoche bis zur gleichen Zeit', 'last week until the same time'),
                'month' => $t('gleicher Zeitraum Vormonat', 'same period last month'),
                default => $t('gestern bis zur gleichen Uhrzeit', 'yesterday until the same time'),
            };
            if ($key === 'orders_today') {
                $event->addTile(['key' => $key, 'plugin' => 'ordo', 'label' => $t('Bestellungen', 'Orders') . ' ' . $periodLabel($period), 'value' => $current['count'],
                    'compare' => StatisticsRules::compare($current['count'], $previous['count'], $compareLabel)]);
                continue;
            }
            $event->addTile(['key' => $key, 'plugin' => 'ordo', 'label' => $t('Umsatz', 'Revenue') . ' ' . $periodLabel($period) . ' ' . $t('(netto)', '(net)'),
                'value' => $current['net'], 'format' => 'currency', 'currency' => $this->currency(),
                'privilege' => $key === 'revenue_month' ? OrdoAcl::CHEF : null,
                'hint' => $t($current['count'] . ' Bestellungen', $current['count'] . ' orders'),
                'compare' => StatisticsRules::compare($current['net'], $previous['net'], $compareLabel)]);
        }

        if ($want('order_intake')) {
            $from = $today->modify('-13 days');
            $series = $this->statistics->revenue($this->utc($from), $this->utc($now), 'day', 'total', $event->getTimeZone())['series'] ?? [];
            $points = array_map(static fn (array $p): array => ['label' => substr((string) $p['period'], 8, 2) . '.' . substr((string) $p['period'], 5, 2) . '.',
                'value' => (int) $p['count']], $series);
            $event->addTile(['key' => 'order_intake', 'plugin' => 'ordo', 'label' => $t('Auftragseingang (14 Tage)', 'Order intake (14 days)'),
                'value' => array_sum(array_column($points, 'value')), 'series' => $points, 'privilege' => OrdoAcl::CHEF,
                'hint' => $t('Bestellungen je Tag', 'orders per day')]);
        }
    }

    private function chef(HomeTilesCollectEvent $event, \DateTimeImmutable $today, \Closure $t): void
    {
        $widgetMode = $event->getMode() !== HomeTilesCollectEvent::MODE_TILES;
        if (!$widgetMode) {
            $this->revenueMonth($event, $today, $t);
            $this->overdueTile($event, $today, $t, true);
        }
        if ($event->wants('ordo', 'complaints_open')) {
            $complaints = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM `ld_ordo_complaint` WHERE `state` <> :resolved', ['resolved' => ComplaintRules::RESOLVED]);
            $event->addTile(['key' => 'complaints_open', 'plugin' => 'ordo', 'label' => $t('Offene Reklamationen', 'Open complaints'), 'value' => $complaints,
                'state' => $complaints > 0 ? 'warn' : 'ok', 'order' => 3, 'privilege' => $widgetMode ? 'ld_ordo_complaint:read' : OrdoAcl::CHEF,
                // F16 (1.43.5): Ziel ist die Station „Reklamationen“ im Rahmen (auch für reine Arbeitsplatz-Benutzer)
                'to' => ['name' => 'ld.ordo.complaints-open']], null, HomeTilesCollectEvent::SECTION_ATTENTION);
        }

        if (!$widgetMode) {
            $problems = $this->openTasks([TaskRules::PROBLEM]);
            $event->addTile(['key' => 'problems_open', 'plugin' => 'ordo', 'label' => $t('Gemeldete Probleme', 'Reported problems'), 'value' => $problems,
                'state' => $problems > 0 ? 'warn' : 'ok', 'order' => 4, 'privilege' => OrdoAcl::CHEF], null, HomeTilesCollectEvent::SECTION_ATTENTION);
        }

        if ($event->wants('ordo', 'stale')) {
            $stale = $this->statistics->stale($event->getTimeZone(), 5);
            $event->addTile(['key' => 'stale', 'plugin' => 'ordo', 'label' => $t('Hängt seit mehr als 2 Tagen', 'Stuck for more than 2 days'), 'value' => $stale['count'],
                'state' => $stale['count'] > 0 ? 'warn' : 'ok', 'order' => 2, 'privilege' => OrdoAcl::CHEF,
                'hint' => $t('Arbeitstage ohne Bewegung', 'working days without movement'),
                'rows' => array_map(static fn (array $item): array => StaleRules::row($item, $t),
                    \array_slice($stale['items'], 0, 5)),
                'to' => ['name' => 'ld.ordo.statistics', 'query' => ['tab' => 'stale']]], null, HomeTilesCollectEvent::SECTION_ATTENTION);
        }

        if ($event->wants('ordo', 'contradictions') && $this->contradictions !== null) {
            // E-4a (1.50, 5.33): Ergebnis der nächtlichen Prüfung, ohne Prüfung beim Aufruf
            $found = $this->contradictions->last();
            $event->addTile(['key' => 'contradictions', 'plugin' => 'ordo', 'label' => $t('Widersprüche', 'Contradictions'), 'value' => $found['count'],
                'state' => $found['count'] > 0 ? 'warn' : 'ok', 'order' => 2, 'privilege' => OrdoAcl::CHEF,
                'hint' => $t('aus der nächtlichen Prüfung', 'from the nightly check'),
                'rows' => array_map(static fn (array $item): array => ContradictionRules::row($item, $t), \array_slice($found['items'], 0, 5)),
                'to' => ['name' => 'ld.ordo.statistics', 'query' => ['tab' => 'contradictions']]], null, HomeTilesCollectEvent::SECTION_ATTENTION);
        }

        if ($event->wants('ordo', 'off_path')) {
            $now = new \DateTimeImmutable('now', $event->getTimeZone());
            $offPath = $this->statistics->offPath($this->utc($today->modify('-90 days')), $this->utc($now->modify('+1 minute')), true);
            $event->addTile(['key' => 'off_path', 'plugin' => 'ordo', 'label' => $t('Weg verlassen', 'Off path'), 'value' => $offPath['openCount'],
                'state' => $offPath['openCount'] > 0 ? 'warn' : 'ok', 'order' => 5, 'privilege' => OrdoAcl::CHEF,
                'rows' => array_map(static fn (array $item): array => ['label' => (string) ($item['positionNumber'] ?? $item['label'] ?? '–'),
                    'value' => $item['reason'], 'hint' => $item['userName'],
                    'to' => $item['orderId'] ? ['name' => 'sw.order.detail', 'params' => ['id' => $item['orderId']], 'query' => ['ordoPosition' => $item['positionId']]] : null],
                    \array_slice($offPath['items'], 0, 5)),
                'to' => ['name' => 'ld.ordo.statistics', 'query' => ['tab' => 'offPath']]], null, HomeTilesCollectEvent::SECTION_ATTENTION);
        }
    }

    private function revenueMonth(HomeTilesCollectEvent $event, \DateTimeImmutable $today, \Closure $t): void
    {
        $currency = $this->currency();
        $now = new \DateTimeImmutable('now', $event->getTimeZone());
        $monthStart = $today->setDate((int) $today->format('Y'), (int) $today->format('m'), 1);
        $month = $this->statistics->revenueBetween($this->utc($monthStart), $this->utc($now));
        $prevStart = $monthStart->modify('-1 month');
        $prevEnd = min($prevStart->add($monthStart->diff($now)), $monthStart);
        $previous = $this->statistics->revenueBetween($this->utc($prevStart), $this->utc($prevEnd));
        $event->addTile(['key' => 'revenue_month', 'plugin' => 'ordo', 'label' => $t('Umsatz Monat (netto)', 'Revenue month (net)'),
            'value' => $month['net'], 'format' => 'currency', 'currency' => $currency, 'order' => 1, 'privilege' => OrdoAcl::CHEF,
            'compare' => StatisticsRules::compare($month['net'], $previous['net'], $t('gleicher Zeitraum Vormonat', 'same period last month')),
            'hint' => $t($month['count'] . ' Bestellungen', $month['count'] . ' orders'),
            'to' => ['name' => 'ld.ordo.statistics', 'query' => ['tab' => 'revenue']]]);
    }

    /** Welle 1 O11: eine Kachel „Überfällig“ mit Aufteilung nach Bereich statt dreier ähnlicher Kacheln; ab 1.32 als Widget für alle. */
    private function overdueTile(HomeTilesCollectEvent $event, \DateTimeImmutable $today, \Closure $t, bool $chefOnly): void
    {
        $overdue = $this->overdue($today);
        $byArea = [];
        if ($overdue > 0) {
            foreach (['artwork' => ['Datenprüfung', 'Artwork'], 'production' => ['Produktion', 'Production'], 'shipping' => ['Versand', 'Shipping']] as $area => [$deName, $enName]) {
                $late = $this->due(PositionState::AREAS[$area], $today)[1];
                if ($late > 0) {
                    $byArea[] = ['label' => $t($deName, $enName), 'value' => $late];
                }
            }
            $rest = $overdue - array_sum(array_column($byArea, 'value'));
            if ($rest > 0) {
                $byArea[] = ['label' => $t('Kundenservice und übrige', 'Customer service and other'), 'value' => $rest];
            }
        }
        $event->addTile(['key' => 'overdue', 'plugin' => 'ordo', 'label' => $t('Überfällige Positionen', 'Overdue positions'), 'value' => $overdue,
            'state' => $overdue > 0 ? 'err' : 'ok', 'order' => 2, 'privilege' => $chefOnly ? OrdoAcl::CHEF : null, 'rows' => $byArea,
            'to' => ['name' => 'ld.ordo.workspace', 'params' => ['area' => 'chef']]], null, HomeTilesCollectEvent::SECTION_ATTENTION);
    }

    private function service(HomeTilesCollectEvent $event, \DateTimeImmutable $today, \Closure $t): void
    {
        $now = new \DateTimeImmutable('now', $event->getTimeZone());
        if ($event->getMode() === HomeTilesCollectEvent::MODE_TILES) {
            $this->serviceTiles($event, $today, $now, $t);
        }

        if ($event->wants('ordo', 'who_ordered')) {
            $latest = $this->statistics->latestOrders($this->utc($today), $this->utc($now), 5);
            $event->addTile(['key' => 'who_ordered', 'plugin' => 'ordo', 'label' => $t('Wer hat bestellt', 'Who ordered'), 'value' => \count($latest),
                'format' => 'number', 'order' => 12, 'state' => $latest === [] ? 'muted' : 'ok',
                'rows' => array_map(static fn (array $row): array => ['label' => StatisticsService::customerName($row),
                    'value' => $row['orderNumber'], 'hint' => (new \DateTimeImmutable((string) $row['at'], new \DateTimeZone('UTC')))->setTimezone($now->getTimezone())->format('H:i'),
                    'to' => ['name' => 'sw.order.detail', 'params' => ['id' => $row['orderId']]]], $latest)]);
        }

        if ($event->wants('ordo', 'carts_today')) {
            $carts = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM `cart` WHERE `created_at` >= :from',
                ['from' => $this->utc($today)->format(Defaults::STORAGE_DATE_TIME_FORMAT)]);
            $event->addTile(['key' => 'carts_today', 'plugin' => 'ordo', 'label' => $t('Offene Warenkörbe (heute angelegt)', 'Open carts (created today)'),
                'value' => $carts, 'state' => $carts > 0 ? 'ok' : 'muted', 'order' => 13]);
        }

        // Stufe 6 (Vertrag 1.26, 5.17): Angebote nachfassen, offene Anfragen, offene Retouren (Tabellen ab Migration 1795003200 ff.)
        foreach ([
            ['offers_follow_up', 'Angebote nachfassen', 'Quotations to follow up', 'ordo.offers_open', 'ld.ordo.offers-open', 15],
            ['inquiries_open', 'Offene Kundenanfragen', 'Open customer inquiries', 'ordo.inquiries', 'ld.ordo.inquiries', 16],
            ['returns_open', 'Offene Retouren', 'Open returns', 'ordo.returns', 'ld.ordo.returns', 17],
        ] as [$key, $de, $en, $type, $route, $order]) {
            if (!$event->wants('ordo', $key)) {
                continue;
            }
            try {
                $value = (int) $this->connection->fetchOne(StationQueueService::SERVICE6_COUNTS[$type][$key === 'offers_follow_up' ? 1 : 0]);
                $warn = $key === 'offers_follow_up' ? $value : (int) $this->connection->fetchOne(StationQueueService::SERVICE6_COUNTS[$type][1]);
            } catch (\Throwable) {
                continue;
            }
            $event->addTile(['key' => $key, 'plugin' => 'ordo', 'label' => $t($de, $en), 'value' => $value,
                'state' => $warn > 0 ? 'warn' : ($value > 0 ? 'ok' : 'muted'), 'order' => $order, 'to' => ['name' => $route]]);
        }
    }

    /** Kacheln des Kundenservice nur für `GET /home` (1.25); in den Widgets mit Zeitraum und „nur meine“ (widgets()). */
    private function serviceTiles(HomeTilesCollectEvent $event, \DateTimeImmutable $today, \DateTimeImmutable $now, \Closure $t): void
    {
        $currency = $this->currency();
        $todayRevenue = $this->statistics->revenueBetween($this->utc($today), $this->utc($now));
        $yesterday = $this->statistics->revenueBetween($this->utc($today->modify('-1 day')), $this->utc($now->modify('-1 day')));
        $event->addTile(['key' => 'revenue_today', 'plugin' => 'ordo', 'label' => $t('Umsatz heute (netto)', 'Revenue today (net)'),
            'value' => $todayRevenue['net'], 'format' => 'currency', 'currency' => $currency, 'order' => 10,
            'compare' => StatisticsRules::compare($todayRevenue['net'], $yesterday['net'], $t('gestern bis zur gleichen Uhrzeit', 'yesterday until the same time'))]);
        $event->addTile(['key' => 'orders_today', 'plugin' => 'ordo', 'label' => $t('Bestellungen heute', 'Orders today'), 'value' => $todayRevenue['count'],
            'order' => 11, 'compare' => StatisticsRules::compare($todayRevenue['count'], $yesterday['count'], $t('gestern bis zur gleichen Uhrzeit', 'yesterday until the same time'))]);

        $followUps = (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM `ld_ordo_task` WHERE `status` = :open AND `snoozed_until` >= :from AND `snoozed_until` < :to',
            ['open' => TaskRules::STATUS_OPEN, 'from' => $this->utc($today)->format(Defaults::STORAGE_DATE_TIME_FORMAT),
                'to' => $this->utc($today->modify('+1 day'))->format(Defaults::STORAGE_DATE_TIME_FORMAT)]
        );
        $event->addTile(['key' => 'follow_ups_today', 'plugin' => 'ordo', 'label' => $t('Wiedervorlagen heute', 'Follow-ups today'), 'value' => $followUps,
            'state' => $followUps > 0 ? 'warn' : 'muted', 'order' => 14, 'to' => ['name' => 'ld.ordo.workspace', 'params' => ['area' => 'service']]]);
    }

    private function logistics(HomeTilesCollectEvent $event, \DateTimeImmutable $today, \Closure $t, bool $chef, \Closure $want): void
    {
        // Welle 1 O11: mit der Chef-Kachel „Überfällig“ zählt hier nur heute fällig; in den Widgets rechnet widgets() die Termine
        if ($event->getMode() === HomeTilesCollectEvent::MODE_TILES) {
            [$dueToday, $late] = $this->due(null, $today);
            $late = $chef ? 0 : $late;
            $event->addTile(['key' => 'deadlines_today', 'plugin' => 'ordo', 'label' => $t('Deadlines heute', 'Deadlines today'), 'value' => $dueToday,
            'state' => $late > 0 ? 'err' : ($dueToday > 0 ? 'warn' : 'ok'), 'order' => 50,
            'hint' => $late > 0 ? $t($late . ' überfällig', $late . ' overdue') : $t('noch nicht versendet', 'not shipped yet')],
            null, $late > 0 ? HomeTilesCollectEvent::SECTION_ATTENTION : HomeTilesCollectEvent::SECTION_METRICS);
        }
        if (!$want('incomplete_orders') && !$want('bundle_hints')) {
            return;
        }

        $orders = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(oo.`order_id`)) AS orderId,
                    SUM(s.`technical_name` = :ready) AS ready, SUM(s.`technical_name` NOT IN (:done) AND s.`technical_name` <> :ready) AS missing
             FROM `ld_ordo_position` p JOIN `ld_ordo_order` oo ON oo.`id` = p.`ordo_order_id`
             JOIN `state_machine_state` s ON s.`id` = p.`state_id`
             GROUP BY oo.`id`, oo.`order_id` HAVING ready > 0',
            ['ready' => PositionState::READY_TO_SHIP, 'done' => self::OPEN_STATES], ['done' => ArrayParameterType::STRING]
        );
        $incomplete = \count(array_filter($orders, static fn (array $r): bool => (int) $r['missing'] > 0));
        if ($want('incomplete_orders')) {
            $event->addTile(['key' => 'incomplete_orders', 'plugin' => 'ordo', 'label' => $t('Unvollständige Bestellungen', 'Incomplete orders'),
                'value' => $incomplete, 'state' => $incomplete > 0 ? 'warn' : 'muted', 'order' => 51,
                'hint' => $t('teils versandbereit, Rest noch in Arbeit', 'partly ready, rest still in progress')]);
        }

        if (!$want('bundle_hints')) {
            return;
        }
        $hints = 0;
        if ($this->shipping !== null && $orders !== []) {
            try {
                $hints = \count(array_filter($this->shipping->bundleHints(\array_slice(array_column($orders, 'orderId'), 0, 200)), static fn (array $h): bool => $h !== []));
            } catch (\Throwable) {
                $hints = 0;
            }
        }
        $event->addTile(['key' => 'bundle_hints', 'plugin' => 'ordo', 'label' => $t('Sammelhinweise', 'Bundle hints'), 'value' => $hints,
            'state' => $hints > 0 ? 'ok' : 'muted', 'order' => 52,
            'hint' => $t('Kunden mit weiteren versandbereiten Bestellungen', 'customers with more orders ready to ship')]);
    }

    private function accounting(HomeTilesCollectEvent $event, \Closure $t, \Closure $want): void
    {
        if ($want('handover_open')) {
            $handover = $this->openTasks([TaskRules::ACCOUNTING_HANDOVER]);
            $event->addTile(['key' => 'handover_open', 'plugin' => 'ordo', 'label' => $t('Übergaben an die Buchhaltung', 'Handovers to accounting'),
            'value' => $handover, 'state' => $handover > 0 ? 'warn' : 'muted', 'order' => 60]);
        }
        if (!$want('proofs_unconfirmed')) {
            return;
        }

        $days = max(0, (int) ($this->config?->get('LdOrdo.config.paymentProofConfirmDays') ?? 7));
        $row = $this->connection->fetchAssociative(
            "SELECT COUNT(*) AS open, SUM(:days > 0 AND JSON_UNQUOTE(JSON_EXTRACT(`payment_proof`, '$.at')) < :limit) AS late
             FROM `ld_ordo_order` WHERE JSON_UNQUOTE(JSON_EXTRACT(`payment_proof`, '$.status')) = 'unconfirmed'",
            ['days' => $days, 'limit' => (new \DateTimeImmutable('-' . $days . ' days'))->format(\DATE_ATOM)]
        ) ?: ['open' => 0, 'late' => 0];
        $open = (int) $row['open'];
        $late = (int) $row['late'];
        $event->addTile(['key' => 'proofs_unconfirmed', 'plugin' => 'ordo', 'label' => $t('Nachweise unbestätigt', 'Unconfirmed payment proofs'),
            'value' => $open, 'state' => $late > 0 ? 'warn' : ($open > 0 ? 'ok' : 'muted'), 'order' => 61,
            'hint' => $late > 0 ? $t($late . ' über der Frist', $late . ' past the deadline') : null]);
    }

    /** Offene Aufgaben einer Art. */
    private function openTasks(array $types): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM `ld_ordo_task` WHERE `status` = :open AND `type` IN (:types)',
            ['open' => TaskRules::STATUS_OPEN, 'types' => $types], ['types' => ArrayParameterType::STRING]);
    }

    private function countPositions(array $states): int
    {
        return (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM `ld_ordo_position` p JOIN `state_machine_state` s ON s.`id` = p.`state_id` WHERE s.`technical_name` IN (:states)',
            ['states' => $states], ['states' => ArrayParameterType::STRING]
        );
    }

    /**
     * Fällige offene Positionen: [heute fällig, überfällig]; `$states` null = alle nicht versendeten.
     *
     * @return array{0: int, 1: int}
     */
    private function due(?array $states, \DateTimeImmutable $today): array
    {
        $filter = $states !== null ? 's.`technical_name` IN (:states)' : 's.`technical_name` NOT IN (:done)';
        $row = $this->connection->fetchAssociative(
            'SELECT SUM(d.due = :today) AS today, SUM(d.due < :today) AS late FROM (
                SELECT ' . self::DUE_SQL . ' AS due
                FROM `ld_ordo_position` p
                JOIN `ld_ordo_order` oo ON oo.`id` = p.`ordo_order_id`
                JOIN `state_machine_state` s ON s.`id` = p.`state_id`
                LEFT JOIN `order_line_item` li ON li.`id` = p.`order_line_item_id` AND li.`version_id` = :live
                LEFT JOIN `order` o ON o.`id` = oo.`order_id` AND o.`version_id` = :live
                WHERE ' . $filter . '
             ) d WHERE d.due IS NOT NULL',
            ['today' => $today->format('Y-m-d'), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION),
                'states' => $states ?? [], 'done' => self::OPEN_STATES],
            ['states' => ArrayParameterType::STRING, 'done' => ArrayParameterType::STRING]
        ) ?: [];

        return [(int) ($row['today'] ?? 0), (int) ($row['late'] ?? 0)];
    }

    private function overdue(\DateTimeImmutable $today): int
    {
        return $this->due(null, $today)[1];
    }

    private function utc(\DateTimeImmutable $at): \DateTimeImmutable
    {
        return $at->setTimezone(new \DateTimeZone('UTC'));
    }

    private function german(HomeTilesCollectEvent $event): bool
    {
        $locale = $this->statistics->userLocale($event->getContext());

        return $locale === null || str_starts_with(strtolower($locale), 'de');
    }

    private function currency(): string
    {
        $iso = $this->connection->fetchOne('SELECT `iso_code` FROM `currency` WHERE `id` = :id', ['id' => Uuid::fromHexToBytes(Defaults::CURRENCY)]);

        return \is_string($iso) && $iso !== '' ? $iso : 'EUR';
    }
}
