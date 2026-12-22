import api from '../../insight-api';
import {
    canSeePurchase, contradictionChecks, contradictionRows, duration, maxOf, percent, isoDay,
} from '../../insight-model';
import './lo-statistics.scss';
import { apiErrorText } from '../../../../ld-admin-design/api';
import * as fmt from '../../../../ld-admin-design/format';

const { Mixin } = Shopware;

/**
 * Chef-Statistik (Vertrag 1.25, admin-api.md 5.16.5/5.16.6), Station `ordo.statistics`, Route `ld.ordo.statistics` (`/ordo/statistik`)
 * im Ordo-Rahmen. Reiter: Umsatz, Durchlauf und Liegezeiten je Stand, „Weg verlassen“, „Hängt“, „Widersprüche“ (1.50, 5.33), Reklamationen und – nur mit EK-Recht
 * (`ld_ordo.purchase` + `ld_mensura.purchase`) – Nachkalkulation (Plan aus Mensura gegen Ist).
 */
export default {
    template: `
<ldd-workspace-frame
    class="lo-statistics"
    route="ld.ordo.workspace"
    active="statistics"
    :title="$tc('ld-ordo.workspace.title')"
    icon="regular-chart-bar"
    :heading="$tc('ld-ordo-insight.statistics.title')"
    :info="$tc('ld-ordo-insight.statistics.info')"
>
    <!-- 1.41 W1: eine Suche für alles in der Leiste -->
    <template #search><lo-search /></template>
    <div class="lo-statistics__body">
        <ldd-tabs :items="tabs" :active="tab" :aria-label="$tc('ld-ordo-insight.statistics.title')" @select="select" />

        <div v-if="tab !== 'stale' && tab !== 'contradictions'" class="lo-statistics__filters">
            <ldd-date-field
                v-model="from"
                date-type="date"
                :label="$tc('ld-ordo-insight.statistics.from')"
                :help-text="$tc('ld-ordo-insight.statistics.fromHelp')"
                @update:model-value="load"
            />
            <ldd-date-field
                v-model="to"
                date-type="date"
                :label="$tc('ld-ordo-insight.statistics.to')"
                :help-text="$tc('ld-ordo-insight.statistics.toHelp')"
                @update:model-value="load"
            />
            <mt-select
                v-if="tab === 'revenue'"
                v-model="group"
                :label="$tc('ld-ordo-insight.statistics.group')"
                :help-text="$tc('ld-ordo-insight.statistics.groupHelp')"
                :options="groupOptions"
                @update:model-value="load"
            />
            <mt-select
                v-if="tab === 'revenue' || tab === 'costing'"
                v-model="by"
                :label="$tc('ld-ordo-insight.statistics.by')"
                :help-text="$tc('ld-ordo-insight.statistics.byHelp')"
                :options="byOptions"
                @update:model-value="load"
            />
            <mt-switch
                v-if="tab === 'offPath'"
                v-model="openOnly"
                :label="$tc('ld-ordo-insight.statistics.openOnly')"
                :help-text="$tc('ld-ordo-insight.statistics.openOnlyHelp')"
                @update:model-value="load"
            />
            <mt-switch
                v-if="tab === 'costing'"
                v-model="onlyDeviation"
                :label="$tc('ld-ordo-insight.costing.onlyDeviation')"
                :help-text="$tc('ld-ordo-insight.costing.onlyDeviationHelp')"
                @update:model-value="load"
            />
        </div>

        <sw-skeleton v-if="loading && !data" />
        <mt-banner v-else-if="error" variant="critical">{{ error }}</mt-banner>

        <!-- Umsatz -->
        <template v-else-if="data && tab === 'revenue'">
            <div class="lo-statistics__kpis">
                <div class="lo-statistics__kpi">
                    <span class="ldd-muted">{{ $tc('ld-ordo-insight.statistics.revenueTotal') }}</span>
                    <b>{{ money(data.total, data.currency) }}</b>
                </div>
                <div class="lo-statistics__kpi">
                    <span class="ldd-muted">{{ $tc('ld-ordo-insight.statistics.orders') }}</span>
                    <b>{{ data.count }}</b>
                </div>
                <div class="lo-statistics__kpi">
                    <span class="ldd-muted">{{ $tc('ld-ordo-insight.statistics.average') }}</span>
                    <b>{{ data.count ? money(data.total / data.count, data.currency) : '–' }}</b>
                </div>
            </div>
            <div class="lo-statistics__bars" role="img" :aria-label="$tc('ld-ordo-insight.statistics.revenueChart')">
                <div v-for="point in data.series" :key="point.period" class="lo-statistics__bar" :title="point.period + ': ' + money(point.net, data.currency) + ' · ' + point.count">
                    <span class="lo-statistics__bar-fill" :style="{ height: barHeight(point.net, seriesMax) }" />
                    <span class="lo-statistics__bar-label">{{ periodLabel(point.period) }}</span>
                </div>
            </div>
            <table v-if="by !== 'total' && data.top.length" class="lo-statistics__table">
                <thead><tr>
                    <th>{{ by === 'customer' ? $tc('ld-ordo-insight.statistics.customer') : $tc('ld-ordo-insight.statistics.product') }}</th>
                    <th class="is--num">{{ $tc('ld-ordo-insight.statistics.count') }}</th>
                    <th class="is--num">{{ $tc('ld-ordo-insight.statistics.net') }}</th>
                </tr></thead>
                <tbody>
                    <tr v-for="row in data.top" :key="row.key">
                        <td>{{ row.label }}</td>
                        <td class="is--num">{{ row.count }}</td>
                        <td class="is--num">{{ money(row.net, data.currency) }}</td>
                    </tr>
                </tbody>
            </table>
        </template>

        <!-- Durchlauf -->
        <template v-else-if="data && tab === 'flow'">
            <div class="lo-statistics__kpis">
                <div class="lo-statistics__kpi">
                    <span class="ldd-muted">{{ $tc('ld-ordo-insight.statistics.ordersShipped') }}</span>
                    <b>{{ data.orders.count }}</b>
                </div>
                <div class="lo-statistics__kpi">
                    <span class="ldd-muted">{{ $tc('ld-ordo-insight.statistics.leadMedian') }}</span>
                    <b>{{ duration(data.orders.medianSeconds) }}</b>
                </div>
                <div class="lo-statistics__kpi">
                    <span class="ldd-muted">{{ $tc('ld-ordo-insight.statistics.leadAverage') }}</span>
                    <b>{{ duration(data.orders.avgSeconds) }}</b>
                </div>
            </div>
            <mt-empty-state
                v-if="!data.stations.length"
                :headline="$tc('ld-ordo-insight.statistics.noFlow')"
                :description="$tc('ld-ordo-insight.statistics.noFlowText')"
                icon="regular-clock"
            />
            <table v-else class="lo-statistics__table">
                <thead><tr>
                    <th>{{ $tc('ld-ordo-insight.statistics.stage') }}</th>
                    <th class="is--num">{{ $tc('ld-ordo-insight.statistics.passed') }}</th>
                    <th class="is--num">{{ $tc('ld-ordo-insight.statistics.median') }}</th>
                    <th class="is--num">{{ $tc('ld-ordo-insight.statistics.p90') }}</th>
                    <th class="lo-statistics__dwell" />
                    <th class="is--num">{{ $tc('ld-ordo-insight.statistics.now') }}</th>
                    <th class="is--num">{{ $tc('ld-ordo-insight.statistics.oldest') }}</th>
                </tr></thead>
                <tbody>
                    <tr v-for="row in data.stations" :key="row.stageId">
                        <td>{{ row.label }}<div v-if="row.section" class="ldd-muted">{{ sectionLabel(row.section) }}</div></td>
                        <td class="is--num">{{ row.count }}</td>
                        <td class="is--num">{{ duration(row.medianSeconds) }}</td>
                        <td class="is--num">{{ duration(row.p90Seconds) }}</td>
                        <td class="lo-statistics__dwell"><span class="lo-statistics__hbar" :style="{ width: barWidth(row.medianSeconds, dwellMax) }" /></td>
                        <td class="is--num">{{ row.currentCount }}</td>
                        <td class="is--num">{{ duration(row.currentOldestSeconds) }}</td>
                    </tr>
                </tbody>
            </table>
            <p class="ldd-muted lo-statistics__note">{{ $tc('ld-ordo-insight.statistics.flowNote') }}</p>
        </template>

        <!-- Weg verlassen -->
        <template v-else-if="data && tab === 'offPath'">
            <div class="lo-statistics__kpis">
                <div class="lo-statistics__kpi">
                    <span class="ldd-muted">{{ $tc('ld-ordo-insight.statistics.offPathPeriod') }}</span>
                    <b>{{ data.count }}</b>
                </div>
                <div class="lo-statistics__kpi">
                    <span class="ldd-muted">{{ $tc('ld-ordo-insight.statistics.offPathOpen') }}</span>
                    <b :class="{ 'is--warn': data.openCount > 0 }">{{ data.openCount }}</b>
                </div>
            </div>
            <mt-empty-state
                v-if="!data.items.length"
                :headline="$tc('ld-ordo-insight.statistics.noOffPath')"
                :description="$tc('ld-ordo-insight.statistics.noOffPathText')"
                icon="regular-check-circle"
            />
            <table v-else class="lo-statistics__table">
                <thead><tr>
                    <th>{{ $tc('ld-ordo-insight.statistics.position') }}</th>
                    <th>{{ $tc('ld-ordo-insight.statistics.action') }}</th>
                    <th>{{ $tc('ld-ordo-insight.statistics.reason') }}</th>
                    <th>{{ $tc('ld-ordo-insight.statistics.who') }}</th>
                    <th />
                </tr></thead>
                <tbody>
                    <tr v-for="item in data.items" :key="item.positionId + item.at">
                        <td><b>{{ item.positionNumber || '–' }}</b><div class="ldd-muted">{{ item.label }}</div></td>
                        <td>
                            {{ actionLabel(item.action) }}
                            <ldd-chip v-if="item.open" color="neutral" icon="regular-exclamation-triangle" :label="$tc('ld-ordo.path.offPath')" :title="$tc('ld-ordo.path.offPathHelp')" />
                        </td>
                        <td>{{ item.reason || '–' }}</td>
                        <td>{{ item.userName || '–' }}<div class="ldd-muted">{{ dateTime(item.at) }}</div></td>
                        <td><router-link v-if="item.orderId" :to="{ name: 'sw.order.detail', params: { id: item.orderId }, query: { ordoPosition: item.positionId } }">{{ $tc('ld-ordo-insight.statistics.open') }}</router-link></td>
                    </tr>
                </tbody>
            </table>
        </template>

        <!-- B1 (1.40): Hängt seit mehr als 2 Arbeitstagen – ohne Zeitraum, älteste zuerst, Klick in die Akte -->
        <template v-else-if="data && tab === 'stale'">
            <div class="lo-statistics__kpis">
                <div class="lo-statistics__kpi">
                    <span class="ldd-muted">{{ $tc('ld-ordo-insight.statistics.staleCount', 0, { days: data.days }) }}</span>
                    <b :class="{ 'is--warn': data.count > 0 }">{{ data.count }}</b>
                </div>
            </div>
            <mt-empty-state
                v-if="!data.items.length"
                :headline="$tc('ld-ordo-insight.statistics.noStale')"
                :description="$tc('ld-ordo-insight.statistics.noStaleText')"
                icon="regular-check-circle"
            />
            <table v-else class="lo-statistics__table">
                <thead><tr>
                    <th>{{ $tc('ld-ordo-insight.statistics.staleWhat') }}</th>
                    <th>{{ $tc('ld-ordo-insight.statistics.staleState') }}</th>
                    <th>{{ $tc('ld-ordo-insight.statistics.staleLast') }}</th>
                    <th>{{ $tc('ld-ordo-insight.statistics.staleDays') }}</th>
                    <th />
                </tr></thead>
                <tbody>
                    <tr v-for="item in data.items" :key="item.kind + item.id">
                        <td>
                            <b>{{ item.number || item.orderNumber || '–' }}</b>
                            <div class="ldd-muted">{{ item.label || $tc('ld-ordo-insight.statistics.staleKinds.' + item.kind) }}</div>
                        </td>
                        <td>{{ staleState(item) }}</td>
                        <td>{{ item.lastText || '–' }}<div class="ldd-muted">{{ dateTime(item.lastAt) }}</div></td>
                        <td><b :class="{ 'is--warn': item.days > 4 }">{{ $tc('ld-ordo-insight.statistics.staleDaysValue', item.days, { count: item.days }) }}</b></td>
                        <td><router-link v-if="staleTarget(item)" :to="staleTarget(item)">{{ $tc('ld-ordo-insight.statistics.open') }}</router-link></td>
                    </tr>
                </tbody>
            </table>
            <p class="ldd-muted lo-statistics__note">{{ $tc('ld-ordo-insight.statistics.staleNote') }}</p>
        </template>

        <!-- E-4a (Vertrag 1.50, 5.33): Widersprüche zwischen Ordo und den Partnern aus der nächtlichen Prüfung, ohne Zeitraum -->
        <template v-else-if="data && tab === 'contradictions'">
            <ldd-help-hint :title="$tc('ld-ordo-insight.statistics.contradictionsHintTitle')">{{ $tc('ld-ordo-insight.statistics.contradictionsHint') }}</ldd-help-hint>
            <div class="lo-statistics__kpis">
                <div class="lo-statistics__kpi">
                    <span class="ldd-muted">{{ $tc('ld-ordo-insight.statistics.contradictionsCount') }}</span>
                    <b :class="{ 'is--warn': data.count > 0 }">{{ data.count || 0 }}</b>
                </div>
                <div class="lo-statistics__kpi">
                    <span class="ldd-muted">{{ $tc('ld-ordo-insight.statistics.contradictionsCheckedAt') }}</span>
                    <b>{{ data.checkedAt ? dateTime(data.checkedAt) : $tc('ld-ordo-insight.statistics.contradictionsNever') }}</b>
                </div>
                <mt-button variant="secondary" size="small" :disabled="running" :is-loading="running" @click="runContradictions">
                    {{ $tc('ld-ordo-insight.statistics.contradictionsRun') }}
                </mt-button>
            </div>
            <ldd-empty-state
                v-if="!contradictions.length"
                :title="$tc('ld-ordo-insight.statistics.noContradictionsTitle')"
                :text="data.checkedAt ? $tc('ld-ordo-insight.statistics.noContradictionsText') : $tc('ld-ordo-insight.statistics.contradictionsNotYet')"
                :loading="running"
            />
            <table v-else class="lo-statistics__table">
                <thead><tr>
                    <th>{{ $tc('ld-ordo-insight.statistics.contradictionsWhat') }}</th>
                    <th>{{ $tc('ld-ordo-insight.statistics.contradictionsKind') }}</th>
                    <th>{{ $tc('ld-ordo-insight.statistics.contradictionsPartner') }}</th>
                    <th>{{ $tc('ld-ordo-insight.statistics.contradictionsDetail') }}</th>
                    <th />
                </tr></thead>
                <tbody>
                    <tr v-for="item in contradictions" :key="item.key">
                        <td>
                            <b>{{ item.number }}</b>
                            <div v-if="item.label" class="ldd-muted">{{ item.label }}</div>
                        </td>
                        <td>{{ item.kindLabel }}</td>
                        <td>{{ item.partner || '–' }}</td>
                        <td>{{ item.detail || '–' }}</td>
                        <td><router-link v-if="item.to" :to="item.to">{{ $tc('ld-ordo-insight.statistics.open') }}</router-link></td>
                    </tr>
                </tbody>
            </table>
            <p v-if="contradictionChecks.length" class="ldd-muted lo-statistics__note">
                {{ $tc('ld-ordo-insight.statistics.contradictionsChecks', 0, { checks: contradictionChecks.join(', ') }) }}
            </p>
        </template>

        <!-- Reklamationen -->
        <template v-else-if="data && tab === 'complaints'">
            <div class="lo-statistics__kpis">
                <div class="lo-statistics__kpi">
                    <span class="ldd-muted">{{ $tc('ld-ordo-insight.statistics.complaintsPeriod') }}</span>
                    <b>{{ data.count }}</b>
                </div>
                <div class="lo-statistics__kpi">
                    <span class="ldd-muted">{{ $tc('ld-ordo-insight.statistics.complaintsOpen') }}</span>
                    <b :class="{ 'is--warn': data.openTotal > 0 }">{{ data.openTotal }}</b>
                </div>
                <div class="lo-statistics__kpi">
                    <span class="ldd-muted">{{ $tc('ld-ordo-insight.statistics.complaintRate') }}</span>
                    <b>{{ data.rate === null ? '–' : fmtNumber(data.rate) }}</b>
                    <span class="ldd-muted">{{ $tc('ld-ordo-insight.statistics.complaintRateUnit') }}</span>
                </div>
            </div>
            <div class="lo-statistics__split">
                <table class="lo-statistics__table">
                    <thead><tr><th>{{ $tc('ld-ordo-insight.statistics.byReason') }}</th><th class="is--num">{{ $tc('ld-ordo-insight.statistics.count') }}</th></tr></thead>
                    <tbody>
                        <tr v-for="row in data.byReason" :key="row.key"><td>{{ $tc('ld-ordo.complaint.problemTypes.' + row.key) }}</td><td class="is--num">{{ row.count }}</td></tr>
                        <tr v-if="!data.byReason.length"><td colspan="2" class="ldd-muted">{{ $tc('ld-ordo-insight.statistics.none') }}</td></tr>
                    </tbody>
                </table>
                <table class="lo-statistics__table">
                    <thead><tr><th>{{ $tc('ld-ordo-insight.statistics.byDecision') }}</th><th class="is--num">{{ $tc('ld-ordo-insight.statistics.count') }}</th></tr></thead>
                    <tbody>
                        <tr v-for="row in data.byDecision" :key="row.key"><td>{{ $tc('ld-ordo.complaint.resolutions.' + row.key) }}</td><td class="is--num">{{ row.count }}</td></tr>
                        <tr v-if="!data.byDecision.length"><td colspan="2" class="ldd-muted">{{ $tc('ld-ordo-insight.statistics.none') }}</td></tr>
                    </tbody>
                </table>
            </div>
        </template>

        <!-- Nachkalkulation (nur mit EK-Recht) -->
        <template v-else-if="data && tab === 'costing'">
            <ldd-help-hint :title="$tc('ld-ordo-insight.costing.hintTitle')">{{ $tc('ld-ordo-insight.costing.hint') }}</ldd-help-hint>
            <mt-banner v-if="!data.available.mensura" variant="attention">{{ $tc('ld-ordo-insight.costing.noMensura') }}</mt-banner>
            <mt-banner v-if="!data.available.shipping" variant="info">{{ $tc('ld-ordo-insight.costing.noShipping') }}</mt-banner>
            <div class="lo-statistics__kpis">
                <div class="lo-statistics__kpi">
                    <span class="ldd-muted">{{ $tc('ld-ordo-insight.costing.sale') }}</span>
                    <b>{{ money(data.totals.sale, data.currency) }}</b>
                </div>
                <div class="lo-statistics__kpi">
                    <span class="ldd-muted">{{ $tc('ld-ordo-insight.costing.planMargin') }}</span>
                    <b>{{ money(data.totals.planMargin, data.currency) }}</b>
                </div>
                <div class="lo-statistics__kpi">
                    <span class="ldd-muted">{{ $tc('ld-ordo-insight.costing.actualMargin') }}</span>
                    <b :class="{ 'is--warn': data.totals.actualMargin < data.totals.planMargin }">{{ money(data.totals.actualMargin, data.currency) }}</b>
                </div>
                <div class="lo-statistics__kpi">
                    <span class="ldd-muted">{{ $tc('ld-ordo-insight.costing.actualShare') }}</span>
                    <b>{{ percent(data.totals.actualShare) }}</b>
                </div>
            </div>
            <table class="lo-statistics__table lo-statistics__parts">
                <thead><tr>
                    <th>{{ $tc('ld-ordo-insight.costing.part') }}</th>
                    <th class="is--num">{{ $tc('ld-ordo-insight.costing.plan') }}</th>
                    <th class="is--num">{{ $tc('ld-ordo-insight.costing.actual') }}</th>
                    <th class="lo-statistics__compare" />
                    <th>{{ $tc('ld-ordo-insight.costing.kind') }}</th>
                </tr></thead>
                <tbody>
                    <tr v-for="part in data.parts" :key="part.key">
                        <td>{{ part.label }}</td>
                        <td class="is--num">{{ money(part.plan, data.currency) }}</td>
                        <td class="is--num">{{ money(part.actual, data.currency) }}</td>
                        <td class="lo-statistics__compare">
                            <span class="lo-statistics__hbar is--plan" :style="{ width: barWidth(part.plan, partsMax) }" />
                            <span class="lo-statistics__hbar is--actual" :class="{ 'is--warn': (part.actual || 0) > (part.plan || 0) }" :style="{ width: barWidth(part.actual, partsMax) }" />
                        </td>
                        <td><ldd-status :state="kindState(part.actualKind)" :label="$tc('ld-ordo-insight.costing.kinds.' + part.actualKind)" /></td>
                    </tr>
                </tbody>
            </table>
            <table v-if="data.planGroups" class="lo-statistics__table lo-statistics__plan-groups">
                <caption>{{ $tc('ld-ordo-insight.costing.planGroupsTitle') }}</caption>
                <thead><tr>
                    <th>{{ $tc('ld-ordo-insight.costing.planGroup') }}</th>
                    <th class="is--num">{{ $tc('ld-ordo-insight.costing.plan') }}</th>
                </tr></thead>
                <tbody>
                    <tr v-for="group in planGroupRows" :key="group.key">
                        <td>{{ $tc('ld-ordo-insight.costing.planGroups.' + group.key) }}</td>
                        <td class="is--num">{{ money(group.value, data.currency) }}</td>
                    </tr>
                </tbody>
            </table>
            <mt-empty-state
                v-if="!data.rows.length"
                :headline="$tc('ld-ordo-insight.costing.empty')"
                :description="$tc('ld-ordo-insight.costing.emptyText')"
                icon="regular-money-bill"
            />
            <table v-else class="lo-statistics__table">
                <thead><tr>
                    <th>{{ $tc('ld-ordo-insight.costing.by.' + by) }}</th>
                    <th class="is--num">{{ $tc('ld-ordo-insight.costing.sale') }}</th>
                    <th class="is--num">{{ $tc('ld-ordo-insight.costing.planCost') }}</th>
                    <th class="is--num">{{ $tc('ld-ordo-insight.costing.actualCost') }}</th>
                    <th class="is--num">{{ $tc('ld-ordo-insight.costing.deviation') }}</th>
                    <th class="is--num">{{ $tc('ld-ordo-insight.costing.actualMargin') }}</th>
                </tr></thead>
                <tbody>
                    <tr v-for="row in data.rows" :key="row.key">
                        <td>
                            <router-link v-if="row.orderId" :to="{ name: 'sw.order.detail', params: { id: row.orderId } }">{{ row.label }}</router-link>
                            <template v-else>{{ row.label }}</template>
                            <div v-if="row.count > 1" class="ldd-muted">{{ $tc('ld-ordo-insight.costing.orders', row.count, { count: row.count }) }}</div>
                            <div v-if="row.missingPlan" class="ldd-muted">{{ $tc('ld-ordo-insight.costing.missingPlan', row.missingPlan, { count: row.missingPlan }) }}</div>
                        </td>
                        <td class="is--num">{{ money(row.sale, data.currency) }}</td>
                        <td class="is--num">{{ money(row.planCost, data.currency) }}</td>
                        <td class="is--num">{{ money(row.actualCost, data.currency) }}</td>
                        <td class="is--num" :class="{ 'is--warn': row.deviation > 0 }">{{ money(row.deviation, data.currency) }}</td>
                        <td class="is--num">{{ money(row.actualMargin, data.currency) }}</td>
                    </tr>
                </tbody>
            </table>
            <p v-if="data.limited" class="ldd-muted lo-statistics__note">{{ $tc('ld-ordo-insight.costing.limited') }}</p>
        </template>
    </div>
</ldd-workspace-frame>`,

    inject: ['acl'],

    mixins: [Mixin.getByName('notification')],

    data() {
        const today = new Date();
        const start = new Date(today.getTime() - 29 * 86400000);

        return {
            tab: this.$route?.query?.tab || 'revenue',
            from: isoDay(start), to: isoDay(today), group: 'day', by: 'total', openOnly: false, onlyDeviation: false,
            data: null, loading: false, error: null, requestId: 0, running: false,
        };
    },

    computed: {
        purchase() {
            return canSeePurchase(this.acl);
        },
        tabs() {
            const items = [
                { name: 'revenue', label: this.$tc('ld-ordo-insight.statistics.tabs.revenue'), icon: 'regular-euro' },
                { name: 'flow', label: this.$tc('ld-ordo-insight.statistics.tabs.flow'), icon: 'regular-clock' },
                { name: 'offPath', label: this.$tc('ld-ordo-insight.statistics.tabs.offPath'), icon: 'regular-exclamation-triangle' },
                { name: 'stale', label: this.$tc('ld-ordo-insight.statistics.tabs.stale'), icon: 'regular-hourglass' },
                { name: 'contradictions', label: this.$tc('ld-ordo-insight.statistics.tabs.contradictions'), icon: 'regular-times-circle' },
                { name: 'complaints', label: this.$tc('ld-ordo-insight.statistics.tabs.complaints'), icon: 'regular-comment' },
            ];

            return this.purchase
                ? [...items, { name: 'costing', label: this.$tc('ld-ordo-insight.statistics.tabs.costing'), icon: 'regular-money-bill' }]
                : items;
        },
        groupOptions() {
            return ['day', 'month', 'year'].map((value) => ({ value, label: this.$tc(`ld-ordo-insight.statistics.groups.${value}`) }));
        },
        byOptions() {
            const values = this.tab === 'costing' ? ['order', 'customer', 'product', 'material'] : ['total', 'customer', 'product'];

            return values.map((value) => ({ value, label: this.$tc(`ld-ordo-insight.statistics.byValues.${value}`) }));
        },
        seriesMax() {
            return maxOf((this.data?.series || []).map((point) => point.net));
        },
        dwellMax() {
            return maxOf((this.data?.stations || []).map((row) => row.medianSeconds || 0));
        },
        /** Plan-Gruppen aus Mensura (Material, Veredelung, Rüsten, Rest) und Summe; Veredelung nur, wenn Optionen da sind. */
        planGroupRows() {
            const groups = this.data?.planGroups;
            if (!groups) {
                return [];
            }
            const rows = ['material', 'finishing', 'setup', 'other']
                .filter((key) => groups[key] !== null && groups[key] !== undefined && (key !== 'finishing' || groups[key] > 0))
                .map((key) => ({ key, value: groups[key] }));
            rows.push({ key: 'total', value: Object.values(groups).reduce((sum, value) => sum + (Number(value) || 0), 0) });

            return rows;
        },

        german() {
            return fmt.locale().startsWith('de');
        },

        contradictions() {
            return this.tab === 'contradictions' ? contradictionRows(this.data, this.german) : [];
        },

        contradictionChecks() {
            return this.tab === 'contradictions' ? contradictionChecks(this.data, this.german) : [];
        },

        partsMax() {
            return maxOf((this.data?.parts || []).flatMap((part) => [part.plan || 0, part.actual || 0]));
        },
    },

    created() {
        if (!this.tabs.some((tab) => tab.name === this.tab)) {
            this.tab = 'revenue';
        }
        this.by = this.tab === 'costing' ? 'order' : 'total';
        this.load();
    },

    methods: {
        /** Geld über die Vorlage (DESIGN.md 7.26): Sprache des Benutzers, Währung der Auswertung. */
        money(value, currency = null) {
            return fmt.formatMoney(value, { currency });
        },
        fmtNumber(value) {
            return fmt.formatNumber(value);
        },
        duration(seconds) {
            return duration(seconds, fmt.locale().startsWith('de'));
        },
        percent,

        select(name) {
            if (name === this.tab) {
                return;
            }
            this.tab = name;
            this.by = name === 'costing' ? 'order' : 'total';
            this.data = null;
            this.$router.replace({ query: { ...this.$route.query, tab: name } }).catch(() => null);
            this.load();
        },

        /** Stand eines hängenden Eintrags: Positionsstatus bzw. Status der Reklamation/Retoure (B1). */
        staleState(item) {
            if (item.kind === 'position') {
                return item.stateName || item.state;
            }
            const key = item.kind === 'complaint' ? `ld-ordo.complaint.states.${item.state}` : `ld-ordo-service.returns.states.${item.state}`;
            return this.$te(key) ? this.$tc(key) : item.state;
        },

        /** Klick in die Akte (Position markiert), Reklamationen in die Reklamation. */
        staleTarget(item) {
            if (item.kind === 'complaint') {
                return { name: 'ld.ordo.complaint', params: { id: item.id } };
            }
            if (!item.orderId) {
                return null;
            }
            return item.kind === 'position'
                ? { name: 'sw.order.detail', params: { id: item.orderId }, query: { ordoPosition: item.id } }
                : { name: 'sw.order.detail', params: { id: item.orderId } };
        },

        params() {
            return { from: isoDay(this.from), to: isoDay(this.to) };
        },

        async load() {
            const id = ++this.requestId;
            this.loading = true;
            this.error = null;
            try {
                const params = this.params();
                let data;
                if (this.tab === 'costing') {
                    data = await api.costing({ ...params, by: this.by, onlyDeviation: this.onlyDeviation ? '1' : '0' });
                } else if (this.tab === 'revenue') {
                    data = await api.statistics('revenue', { ...params, group: this.group, by: this.by });
                } else if (this.tab === 'stale') {
                    data = await api.statistics('stale', {});
                } else if (this.tab === 'contradictions') {
                    data = await api.statistics('contradictions', {});
                } else if (this.tab === 'offPath') {
                    data = await api.statistics('off-path', { ...params, open: this.openOnly ? '1' : '0' });
                } else {
                    data = await api.statistics(this.tab, params);
                }
                if (id === this.requestId) {
                    this.data = data;
                }
            } catch (error) {
                if (id === this.requestId) {
                    this.error = apiErrorText(error, this.$tc('ld-ordo-insight.statistics.loadError'));
                }
            } finally {
                if (id === this.requestId) {
                    this.loading = false;
                }
            }
        },

        /** „Jetzt prüfen“ (5.33, POST …/contradictions/run): prüft sofort und zeigt das neue Ergebnis. */
        async runContradictions() {
            if (this.running) {
                return;
            }
            this.running = true;
            const id = ++this.requestId;
            try {
                const data = await api.runContradictions();
                if (id === this.requestId && this.tab === 'contradictions') {
                    this.data = data;
                    this.createNotificationSuccess({
                        message: this.$tc('ld-ordo-insight.statistics.contradictionsRunDone', data?.count || 0, { count: data?.count || 0 }),
                    });
                }
            } catch (error) {
                this.createNotificationError({ message: apiErrorText(error, this.$tc('ld-ordo-insight.statistics.loadError')) });
            } finally {
                this.running = false;
            }
        },

        barHeight(value, max) {
            return `${max > 0 ? Math.max(2, Math.round((Math.max(0, value) / max) * 100)) : 0}%`;
        },

        barWidth(value, max) {
            return `${max > 0 ? Math.round((Math.max(0, value || 0) / max) * 100) : 0}%`;
        },

        periodLabel(period) {
            if (this.group === 'day') {
                return period.slice(8, 10) + '.' + period.slice(5, 7) + '.';
            }

            return this.group === 'month' ? period.slice(5, 7) + '/' + period.slice(2, 4) : period;
        },

        sectionLabel(section) {
            const key = `ld-ordo-insight.statistics.sections.${section}`;
            const text = this.$tc(key);

            return text === key ? section : text;
        },

        actionLabel(action) {
            const key = `ld-ordo-insight.statistics.actions.${action}`;
            const text = this.$tc(key);

            return text === key ? (action || '–') : text;
        },

        kindState(kind) {
            return { actual: 'ok', estimate: 'warn', plan: 'off', none: 'off' }[kind] || 'off';
        },

        dateTime(value) {
            return value ? fmt.formatDateTime(value, { short: true }) : '';
        },
    },
};
