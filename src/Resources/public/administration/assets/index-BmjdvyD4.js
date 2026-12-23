import{i as o}from"./insight-api-BBZXb5Tx.js";import{p as r,i as d,d as h,m as e,a as u,b as p,c as m}from"./insight-model-C3DOs9Gw.js";import{f as g,y as n,l,n as b,r as v}from"./ld-ordo-DrUT6i_K.js";const{Mixin:y}=Shopware,w={template:`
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
</ldd-workspace-frame>`,inject:["acl"],mixins:[y.getByName("notification")],data(){var i,a;const t=new Date,s=new Date(t.getTime()-29*864e5);return{tab:((a=(i=this.$route)==null?void 0:i.query)==null?void 0:a.tab)||"revenue",from:d(s),to:d(t),group:"day",by:"total",openOnly:!1,onlyDeviation:!1,data:null,loading:!1,error:null,requestId:0,running:!1}},computed:{purchase(){return m(this.acl)},tabs(){const t=[{name:"revenue",label:this.$tc("ld-ordo-insight.statistics.tabs.revenue"),icon:"regular-euro"},{name:"flow",label:this.$tc("ld-ordo-insight.statistics.tabs.flow"),icon:"regular-clock"},{name:"offPath",label:this.$tc("ld-ordo-insight.statistics.tabs.offPath"),icon:"regular-exclamation-triangle"},{name:"stale",label:this.$tc("ld-ordo-insight.statistics.tabs.stale"),icon:"regular-hourglass"},{name:"contradictions",label:this.$tc("ld-ordo-insight.statistics.tabs.contradictions"),icon:"regular-times-circle"},{name:"complaints",label:this.$tc("ld-ordo-insight.statistics.tabs.complaints"),icon:"regular-comment"}];return this.purchase?[...t,{name:"costing",label:this.$tc("ld-ordo-insight.statistics.tabs.costing"),icon:"regular-money-bill"}]:t},groupOptions(){return["day","month","year"].map(t=>({value:t,label:this.$tc(`ld-ordo-insight.statistics.groups.${t}`)}))},byOptions(){return(this.tab==="costing"?["order","customer","product","material"]:["total","customer","product"]).map(s=>({value:s,label:this.$tc(`ld-ordo-insight.statistics.byValues.${s}`)}))},seriesMax(){var t;return e((((t=this.data)==null?void 0:t.series)||[]).map(s=>s.net))},dwellMax(){var t;return e((((t=this.data)==null?void 0:t.stations)||[]).map(s=>s.medianSeconds||0))},planGroupRows(){var i;const t=(i=this.data)==null?void 0:i.planGroups;if(!t)return[];const s=["material","finishing","setup","other"].filter(a=>t[a]!==null&&t[a]!==void 0&&(a!=="finishing"||t[a]>0)).map(a=>({key:a,value:t[a]}));return s.push({key:"total",value:Object.values(t).reduce((a,c)=>a+(Number(c)||0),0)}),s},german(){return l().startsWith("de")},contradictions(){return this.tab==="contradictions"?p(this.data,this.german):[]},contradictionChecks(){return this.tab==="contradictions"?u(this.data,this.german):[]},partsMax(){var t;return e((((t=this.data)==null?void 0:t.parts)||[]).flatMap(s=>[s.plan||0,s.actual||0]))}},created(){this.tabs.some(t=>t.name===this.tab)||(this.tab="revenue"),this.by=this.tab==="costing"?"order":"total",this.load()},methods:{money(t,s=null){return v(t,{currency:s})},fmtNumber(t){return b(t)},duration(t){return h(t,l().startsWith("de"))},percent:r,select(t){t!==this.tab&&(this.tab=t,this.by=t==="costing"?"order":"total",this.data=null,this.$router.replace({query:{...this.$route.query,tab:t}}).catch(()=>null),this.load())},staleState(t){if(t.kind==="position")return t.stateName||t.state;const s=t.kind==="complaint"?`ld-ordo.complaint.states.${t.state}`:`ld-ordo-service.returns.states.${t.state}`;return this.$te(s)?this.$tc(s):t.state},staleTarget(t){return t.kind==="complaint"?{name:"ld.ordo.complaint",params:{id:t.id}}:t.orderId?t.kind==="position"?{name:"sw.order.detail",params:{id:t.orderId},query:{ordoPosition:t.id}}:{name:"sw.order.detail",params:{id:t.orderId}}:null},params(){return{from:d(this.from),to:d(this.to)}},async load(){const t=++this.requestId;this.loading=!0,this.error=null;try{const s=this.params();let i;this.tab==="costing"?i=await o.costing({...s,by:this.by,onlyDeviation:this.onlyDeviation?"1":"0"}):this.tab==="revenue"?i=await o.statistics("revenue",{...s,group:this.group,by:this.by}):this.tab==="stale"?i=await o.statistics("stale",{}):this.tab==="contradictions"?i=await o.statistics("contradictions",{}):this.tab==="offPath"?i=await o.statistics("off-path",{...s,open:this.openOnly?"1":"0"}):i=await o.statistics(this.tab,s),t===this.requestId&&(this.data=i)}catch(s){t===this.requestId&&(this.error=n(s,this.$tc("ld-ordo-insight.statistics.loadError")))}finally{t===this.requestId&&(this.loading=!1)}},async runContradictions(){if(this.running)return;this.running=!0;const t=++this.requestId;try{const s=await o.runContradictions();t===this.requestId&&this.tab==="contradictions"&&(this.data=s,this.createNotificationSuccess({message:this.$tc("ld-ordo-insight.statistics.contradictionsRunDone",(s==null?void 0:s.count)||0,{count:(s==null?void 0:s.count)||0})}))}catch(s){this.createNotificationError({message:n(s,this.$tc("ld-ordo-insight.statistics.loadError"))})}finally{this.running=!1}},barHeight(t,s){return`${s>0?Math.max(2,Math.round(Math.max(0,t)/s*100)):0}%`},barWidth(t,s){return`${s>0?Math.round(Math.max(0,t||0)/s*100):0}%`},periodLabel(t){return this.group==="day"?t.slice(8,10)+"."+t.slice(5,7)+".":this.group==="month"?t.slice(5,7)+"/"+t.slice(2,4):t},sectionLabel(t){const s=`ld-ordo-insight.statistics.sections.${t}`,i=this.$tc(s);return i===s?t:i},actionLabel(t){const s=`ld-ordo-insight.statistics.actions.${t}`,i=this.$tc(s);return i===s?t||"–":i},kindState(t){return{actual:"ok",estimate:"warn",plan:"off",none:"off"}[t]||"off"},dateTime(t){return t?g(t,{short:!0}):""}}};export{w as default};
