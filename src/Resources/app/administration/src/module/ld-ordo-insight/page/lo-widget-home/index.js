import './lo-widget-home.scss';
import insightApi from '../../insight-api';
import { apiErrorText } from '../../../../ld-admin-design/api';
import {
    addWidget, applySettings, isoWeek, layoutOf, NOW, otherWork, removeWidget, remaining, reorder, resizeWidget, searchTarget, widgetId, withNav,
} from '../../widget-model';

const { Mixin } = Shopware;
const RELOAD_MS = 60000;
const TICK_MS = 15000;
/** Zeiten wie im Kopf des Arbeitsplatzes in der Zeitzone des Betriebs, unabhängig vom Rechner */
const ZONE = 'Europe/Berlin';

/** Ist der Baustein der Vorlage da (Admin-Design ab 4.6)? Sonst bleibt die bisherige Startseite. */
function hasWidgets() {
    const registry = Shopware.Component.getComponentRegistry?.();

    return !!registry?.has?.('ldd-widget-grid') && !!registry?.has?.('ldd-widget');
}

/**
 * Startseite aus Widgets (Vertrag 1.32, admin-api.md 5.20; KONZEPT-STATIONEN §11.11, Entscheidung W1 b): je Arbeitsplatz bzw. Gesamt-Startseite,
 * Route `ld.ordo.home` (`/ordo/start/:workspaceId?`). Daten, Layout und Vorlage vom Server; Raster, Rahmen, Bibliothek und Einstellungen aus
 * Admin-Design 4.6 (`ldd-widget-grid`, `ldd-widget`, `ldd-widget-catalog`, `ldd-widget-settings`). „Jetzt zu tun“ steht immer oben.
 * Zähler der Stationen anderer Plugins kommen aus der Leiste des Rahmens (`@nav`).
 */
export default {
    template: `
<ldd-workspace-home v-if="!widgetsAvailable" :workspace-id="workspaceId" />
<ldd-workspace-frame
    v-else
    :route="homeRoute"
    :title="pageTitle"
    icon="regular-home"
    :home="true"
    :home-workspace="workspaceId"
    admin-route="sw.dashboard.index"
    @nav="onNav"
>
    <!-- 1.41 W1: eine Suche für alles in der Leiste -->
    <template #search><lo-search /></template>
    <div class="lo-widget-home" :class="[lddDesignClass, { 'is--editing': editing }]">
        <div class="ldd-workspace-frame__head">
            <h1 class="ldd-workspace-frame__heading">{{ pageTitle }}</h1>
            <span class="lo-widget-home__actions">
                <mt-button v-if="editing" variant="secondary" size="small" :disabled="saving" @click="openCatalog">
                    <mt-icon name="regular-plus-xs" size="12px" /> {{ $tc('ld-ordo-insight.widgets.add') }}
                </mt-button>
                <mt-button v-if="editing && page && page.custom" variant="secondary" size="small" :disabled="saving" @click="resetLayout">
                    {{ $tc('ld-ordo-insight.widgets.reset') }}
                </mt-button>
                <mt-button v-if="editing && page && page.mayTemplate" variant="secondary" size="small" :disabled="saving" @click="saveTemplate">
                    {{ $tc('ld-ordo-insight.widgets.saveTemplate') }}
                </mt-button>
                <mt-button v-if="editing && page && page.mayTemplate && page.template" variant="secondary" size="small" :disabled="saving" @click="resetTemplate">
                    {{ $tc('ld-ordo-insight.widgets.resetTemplate') }}
                </mt-button>
                <mt-button :variant="editing ? 'primary' : 'secondary'" size="small" :disabled="saving || !page" @click="toggleEdit">
                    <mt-icon :name="editing ? 'regular-checkmark-xs' : 'regular-pencil-s'" size="12px" />
                    {{ editing ? $tc('ld-ordo-insight.widgets.done') : $tc('ld-ordo-insight.widgets.edit') }}
                </mt-button>
            </span>
        </div>

        <!-- Volltest 2 A-7: fremde Startseite = Zahlen dieses Arbeitsplatzes, ohne „Meine Aufgaben“ -->
        <mt-banner v-if="viewOnly && !editing" variant="info" class="lo-widget-home__view">
            {{ $t('ld-ordo-insight.widgets.viewOnly', { name: pageTitle }) }}
        </mt-banner>

        <p v-if="editing" class="lo-widget-home__hint">
            {{ $tc('ld-ordo-insight.widgets.editHelp') }}
            <template v-if="page && page.mayTemplate"> {{ templateHelp }}</template>
        </p>

        <mt-empty-state
            v-if="failed"
            :headline="$tc('ld-ordo-insight.widgets.failedTitle')"
            :description="$tc('ld-ordo-insight.widgets.failedText')"
            icon="regular-home"
        />

        <ldd-widget-grid v-else :items="items" :editing="editing" @update:items="onReorder">
            <template #item="{ item }">
                <ldd-widget
                    :widget="item"
                    :editing="editing"
                    :loading="!page || item.fresh"
                    :empty="emptyText(item)"
                    @open="open"
                    @settings="openSettings"
                    @remove="remove"
                    @resize="(size) => resize(item, size)"
                >
                    <template v-if="custom(item)" #default="{ size }">
                        <div v-if="item.kind === 'clock'" class="lo-widget-home__clock">
                            <b class="ldd-widget__value">{{ clock.time }}</b>
                            <span class="ldd-widget__text">{{ clock.date }}</span>
                            <span class="ldd-widget__text">{{ $t('ld-ordo-insight.widgets.week', { week: clock.week }) }}</span>
                        </div>

                        <div v-else-if="item.kind === 'countdown'" class="lo-widget-home__countdown">
                            <template v-if="item.data && item.data.end">
                                <b class="ldd-widget__value">{{ countdownText(item.data.end) }}</b>
                                <span class="ldd-widget__text">{{ $t('ld-ordo-insight.widgets.until', { label: item.data.label, time: item.data.endTime || timeOf(item.data.end) }) }}</span>
                                <span v-if="item.data.weekend" class="ldd-widget__text">
                                    {{ item.data.weekendLabel }}: {{ countdownText(item.data.weekend) }}
                                </span>
                            </template>
                            <p v-else class="ldd-widget__empty">{{ $tc('ld-ordo-insight.widgets.noWorkday') }}</p>
                        </div>

                        <div v-else-if="item.kind === 'weather'" class="lo-widget-home__weather">
                            <template v-if="item.data && item.data.status === 'ok' && item.data.weather">
                                <span class="lo-widget-home__weather-now">
                                    <mt-icon :name="item.data.weather.icon" size="20px" />
                                    <b class="ldd-widget__value">{{ degrees(item.data.weather.temperature) }}</b>
                                </span>
                                <span class="ldd-widget__text">{{ item.data.weather.label }}<template v-if="item.data.place"> · {{ item.data.place }}</template></span>
                                <ul v-if="size !== 's'" class="ldd-widget__rows">
                                    <li v-for="day in item.data.weather.days" :key="day.date">
                                        <span>{{ weekday(day.date) }} · {{ day.label }}</span>
                                        <b>{{ degrees(day.min) }} / {{ degrees(day.max) }}</b>
                                    </li>
                                </ul>
                            </template>
                            <p v-else class="ldd-widget__empty">{{ weatherEmpty(item) }}</p>
                        </div>

                        <div v-else-if="item.kind === 'note'" class="lo-widget-home__note" @click.stop>
                            <textarea
                                :value="item.settings.text || ''"
                                :placeholder="$tc('ld-ordo-insight.widgets.notePlaceholder')"
                                :aria-label="item.label"
                                maxlength="2000"
                                @change="saveNote(item, $event.target.value)"
                            />
                        </div>

                        <!-- A5 „Mein Tag“ (1.39): Meine Aufgaben als Kartenliste, dringendste zuerst -->
                        <lo-my-tasks v-else-if="item.kind === 'mytasks' && !editing && !viewOnly" :key="'my-' + loadedAt" :others="otherRows" :workspace-id="workspaceId" />
                        <p v-else-if="item.kind === 'mytasks' && viewOnly" class="ldd-muted">{{ $tc('ld-ordo-insight.widgets.viewOnlyTasks') }}</p>
                        <p v-else-if="item.kind === 'mytasks'" class="ldd-muted">{{ item.description }}</p>

                        <form v-else-if="item.kind === 'search'" class="lo-widget-home__search" @submit.prevent="search(item)" @click.stop>
                            <mt-icon name="regular-search" size="14px" />
                            <input
                                v-model="terms[item.id]"
                                type="search"
                                :placeholder="$tc('ld-ordo-insight.widgets.searchPlaceholder')"
                                :aria-label="item.label"
                                :disabled="editing"
                            />
                        </form>
                    </template>
                </ldd-widget>
            </template>
        </ldd-widget-grid>

        <ldd-widget-catalog
            v-if="catalog"
            v-model:open="catalogOpen"
            :widgets="catalog.widgets"
            :areas="catalog.areas"
            :active="activeKeys"
            @add="add"
            @close="catalogOpen = false"
        />

        <ldd-widget-settings
            v-if="settingsItem"
            :widget="settingsItem"
            :item="settingsItem"
            @save="saveSettings"
            @close="settingsItem = null"
        />
    </div>
</ldd-workspace-frame>`,

    mixins: [Mixin.getByName('ldd-design'), Mixin.getByName('notification')],

    props: {
        /** Ordo-Arbeitsplatz; null = Gesamt-Startseite der Person */
        workspaceId: { type: String, required: false, default: null },
    },

    data() {
        return {
            widgetsAvailable: hasWidgets(),
            page: null,
            items: [],
            nav: null,
            failed: false,
            editing: false,
            saving: false,
            catalog: null,
            catalogOpen: false,
            settingsItem: null,
            terms: {},
            now: new Date(),
            loadedAt: 0,
            timer: null,
        };
    },

    computed: {
        /**
         * G-5 (Gesamttest 21.12.): Arbeit aus „Jetzt zu tun“, die „Meine Aufgaben“ nicht als Positionskarten zeigt (Stationen von
         * Proba, Opus, Vectura sowie „Mir zugewiesen“), damit Zähler und Liste zusammenpassen.
         */
        otherRows() {
            return otherWork(this.items);
        },

        homeRoute() {
            return this.$route?.name || 'ld.ordo.home';
        },

        workspace() {
            return this.workspaceId ? (this.nav?.workspaces || []).find((item) => item.id === this.workspaceId) || null : null;
        },

        pageTitle() {
            // G-F3/F5 (Benutzer 22.12., DESIGN.md 7.40/7.46): die eigene Startseite heißt für alle „Mein Tag“; nur beim bloßen Ansehen
            // eines fremden Arbeitsplatzes steht dessen Name da (Volltest 2 A-7, auch bevor die Leiste geladen ist)
            const name = this.workspace?.name || this.page?.workspaceName;

            return this.viewOnly && name ? name : this.$tc('ld-ordo-insight.widgets.title');
        },

        /** Volltest 2 A-7: Startseite eines Arbeitsplatzes, den ich nur ansehe. */
        viewOnly() {
            return !!this.workspaceId && (this.page?.mode === 'view' || this.workspace?.mode === 'view');
        },

        templateHelp() {
            return this.workspace
                ? this.$t('ld-ordo-insight.widgets.templateHelp', { name: this.workspace.name })
                : this.$tc('ld-ordo-insight.widgets.templateHelpOverall');
        },

        activeKeys() {
            return this.items.filter((item) => item.kind !== 'station').map((item) => item.key);
        },

        german() {
            return !String(Shopware.Store.get('session')?.currentLocale || 'de-DE').startsWith('en');
        },

        clock() {
            const locale = this.german ? 'de-DE' : 'en-GB';

            return {
                time: this.now.toLocaleTimeString(locale, { hour: '2-digit', minute: '2-digit', timeZone: ZONE }),
                date: this.now.toLocaleDateString(locale, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', timeZone: ZONE }),
                week: isoWeek(new Date(this.now.toLocaleString('en-US', { timeZone: ZONE }))),
            };
        },
    },

    watch: {
        workspaceId() {
            this.page = null;
            this.items = [];
            this.catalog = null;
            this.editing = false;
            this.load();
        },
    },

    created() {
        if (!this.widgetsAvailable) {
            return;
        }
        this.load();
        this.timer = window.setInterval(() => {
            this.now = new Date();
            if (!this.editing && !this.saving && Date.now() - this.loadedAt > RELOAD_MS && document.visibilityState !== 'hidden') {
                this.load();
            }
        }, TICK_MS);
    },

    beforeUnmount() {
        window.clearInterval(this.timer);
    },

    methods: {
        load() {
            this.loadedAt = Date.now();
            const wanted = this.workspaceId;

            return insightApi.widgets(wanted).then((page) => {
                if (wanted !== this.workspaceId) {
                    return;
                }
                this.failed = false;
                this.page = page;
                this.items = this.forView(withNav(page.items || [], this.nav));
            }).catch((error) => {
                if (wanted !== this.workspaceId) {
                    return;
                }
                this.failed = !this.page;
                if (this.page) {
                    this.createNotificationError({ message: apiErrorText(error, this.$tc('ld-ordo-insight.widgets.failedText')) });
                }
            });
        },

        onNav(nav) {
            this.nav = nav;
            if (this.page && !this.editing) {
                this.items = this.forView(withNav(this.page.items || [], nav));
            }
        },

        /** Volltest 2 A-7 (Admin-Design 7.46): im Ansehen-Modus alle Zahlen grau, es ist nicht meine Arbeit. */
        forView(items) {
            return this.viewOnly ? items.map((item) => (item.data ? { ...item, data: { ...item.data, state: 'muted' } } : item)) : items;
        },

        custom(item) {
            return ['clock', 'countdown', 'weather', 'note', 'search', 'mytasks'].includes(item.kind);
        },

        emptyText(item) {
            if (item.key === NOW) {
                return this.$tc('ld-ordo-insight.widgets.nowEmpty');
            }

            return item.data?.hint || this.$tc('ld-ordo-insight.widgets.empty');
        },

        open(to) {
            if (to && !this.editing) {
                this.$router.push(to).catch(() => {});
            }
        },

        toggleEdit() {
            if (this.editing) {
                this.editing = false;
                this.load();

                return;
            }
            this.editing = true;
            this.loadCatalog();
        },

        loadCatalog() {
            if (this.catalog) {
                return Promise.resolve(this.catalog);
            }

            return insightApi.widgetCatalog(this.workspaceId).then((catalog) => {
                this.catalog = catalog;

                return catalog;
            }).catch((error) => {
                this.createNotificationError({ message: apiErrorText(error, this.$tc('ld-ordo-insight.widgets.failedText')) });
            });
        },

        openCatalog() {
            this.loadCatalog().then(() => {
                this.catalogOpen = !!this.catalog;
            });
        },

        add(key, size) {
            const definition = (this.catalog?.widgets || []).find((widget) => widget.key === key);
            if (!definition) {
                return;
            }
            let settings = {};
            if (definition.kind === 'station') {
                // Ein Stations-Widget braucht eine Station: zuerst eine, die noch nicht auf der Seite steht; danach Einstellungen öffnen
                const used = this.items.filter((item) => item.kind === 'station').map((item) => item.settings?.stationId);
                const station = (this.catalog.stations || []).find((entry) => !used.includes(entry.id));
                if (!station) {
                    this.createNotificationInfo({ message: this.$tc('ld-ordo-insight.widgets.noStationLeft') });

                    return;
                }
                settings = { stationId: station.id };
            }
            const before = this.items.length;
            this.items = addWidget(this.items, definition, size, settings);
            if (this.items.length === before) {
                return;
            }
            const added = this.items[this.items.length - 1];
            this.persist();
            if (definition.kind === 'station') {
                this.catalogOpen = false;
                this.settingsItem = added;
            }
        },

        remove(widget) {
            this.items = removeWidget(this.items, widget.id);
            this.persist();
        },

        resize(item, size) {
            this.items = resizeWidget(this.items, item.id, size);
            this.persist(false);
        },

        onReorder(ordered) {
            this.items = reorder(this.items, ordered);
            this.persist(false);
        },

        openSettings(widget) {
            this.settingsItem = this.items.find((item) => item.id === widget.id) || null;
        },

        saveSettings({ id, settings }) {
            this.settingsItem = null;
            const item = this.items.find((entry) => entry.id === id);
            this.items = applySettings(this.items, id, settings).map((entry) => (entry.id === id && entry.kind === 'station'
                ? { ...entry, id: widgetId(entry.key, entry.settings), stationId: entry.settings.stationId } : entry));
            this.persist(item?.kind !== 'note');
        },

        saveNote(item, text) {
            this.items = applySettings(this.items, item.id, { text }).map((entry) => (entry.id === item.id ? { ...entry, fresh: false } : entry));
            this.persist(false);
        },

        /** Layout speichern; `reload` = danach Daten neu holen (neue Widgets, geänderte Einstellungen). */
        persist(reload = true) {
            this.saving = true;

            return insightApi.saveWidgetLayout(this.workspaceId, layoutOf(this.items)).then(() => {
                if (this.page) {
                    this.page = { ...this.page, custom: true, items: this.items };
                }

                return reload ? this.load() : null;
            }).catch((error) => {
                this.createNotificationError({ message: apiErrorText(error, this.$tc('ld-ordo-insight.widgets.saveFailed')) });
            }).finally(() => {
                this.saving = false;
            });
        },

        resetLayout() {
            this.saving = true;
            insightApi.resetWidgetLayout(this.workspaceId).then(() => this.load()).then(() => {
                this.createNotificationSuccess({ message: this.$tc('ld-ordo-insight.widgets.resetDone') });
            }).catch((error) => {
                this.createNotificationError({ message: apiErrorText(error, this.$tc('ld-ordo-insight.widgets.saveFailed')) });
            }).finally(() => {
                this.saving = false;
            });
        },

        saveTemplate() {
            this.saving = true;
            insightApi.saveWidgetTemplate(this.workspaceId, layoutOf(this.items)).then(() => this.load()).then(() => {
                this.createNotificationSuccess({ message: this.templateHelp });
            }).catch((error) => {
                this.createNotificationError({ message: apiErrorText(error, this.$tc('ld-ordo-insight.widgets.saveFailed')) });
            }).finally(() => {
                this.saving = false;
            });
        },

        resetTemplate() {
            this.saving = true;
            insightApi.resetWidgetTemplate(this.workspaceId).then(() => this.load()).then(() => {
                this.createNotificationSuccess({ message: this.$tc('ld-ordo-insight.widgets.resetTemplateDone') });
            }).catch((error) => {
                this.createNotificationError({ message: apiErrorText(error, this.$tc('ld-ordo-insight.widgets.saveFailed')) });
            }).finally(() => {
                this.saving = false;
            });
        },

        search(item) {
            const target = searchTarget(this.terms[item.id]);
            if (target) {
                this.open(target);
            }
        },

        countdownText(iso) {
            return remaining(iso, this.now, this.german);
        },

        timeOf(iso) {
            return new Date(iso).toLocaleTimeString(this.german ? 'de-DE' : 'en-GB', { hour: '2-digit', minute: '2-digit', timeZone: ZONE });
        },

        weekday(date) {
            return new Date(`${date}T12:00:00Z`).toLocaleDateString(this.german ? 'de-DE' : 'en-GB', { weekday: 'short', day: 'numeric', month: 'numeric', timeZone: 'UTC' });
        },

        degrees(value) {
            return `${Number(value).toLocaleString(this.german ? 'de-DE' : 'en-GB', { maximumFractionDigits: 1 })} °C`;
        },

        weatherEmpty(item) {
            const status = item.data?.status;

            return this.$tc(status === 'setup' ? 'ld-ordo-insight.widgets.weatherSetup' : 'ld-ordo-insight.widgets.weatherUnavailable');
        },
    },
};
