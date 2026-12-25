import './lo-widget-home.scss';
import insightApi from '../../insight-api';
import { apiErrorText } from '../../../../ld-admin-design/api';
import {
    addWidget, applySettings, arrangementOf, GROUPED, homeGroups, isoWeek, layoutOf, NOW, otherWork, removeWidget, remaining, reorder, resizeWidget,
    searchTarget, widgetId, withGroups, withNav,
} from '../../widget-model';

const { Mixin } = Shopware;
const RELOAD_MS = 60000;
const TICK_MS = 15000;
/** Sicherheitsnetz: bleibt `drag-end` aus (Widget beim Ziehen verschwunden), gilt das Ziehen nach dieser Zeit als beendet */
const DRAG_STALE_MS = 120000;
/** Zeiten wie im Kopf des Arbeitsplatzes in der Zeitzone des Betriebs, unabhängig vom Rechner */
const ZONE = 'Europe/Berlin';

/** Ist der Baustein der Vorlage da (Admin-Design ab 4.6)? Sonst bleibt die bisherige Startseite. */
function hasWidgets() {
    const registry = Shopware.Component.getComponentRegistry?.();

    return !!registry?.has?.('ldd-widget-grid') && !!registry?.has?.('ldd-widget');
}

/**
 * Startseite aus Widgets (Vertrag 1.32, admin-api.md 5.20; KONZEPT-STATIONEN §11.11, Entscheidung W1 b), Route `ld.ordo.home` (`/ordo/start/:workspaceId?`).
 * E-5 „eine Startseite je Person“ (Admin-Design 4.16/4.17, DESIGN.md 7.20/7.34): ohne `workspaceId` „Mein Tag“ aus Widgets, nach den eigenen
 * Arbeitsplätzen gruppiert (`groups`, Gruppe nur in der Anzeige, gespeichert wird weiter das Layout der Gesamt-Startseite); mit `workspaceId`
 * nur die Stationen-Übersicht des Arbeitsplatzes aus der Vorlage (`ldd-workspace-home`), nicht umstellbar. Daten, Layout und Vorlage vom Server; Raster, Rahmen, Bibliothek und Einstellungen aus
 * Admin-Design 4.6 (`ldd-widget-grid`, `ldd-widget`, `ldd-widget-catalog`, `ldd-widget-settings`). „Jetzt zu tun“ steht immer oben.
 * Zähler der Stationen anderer Plugins kommen aus der Leiste des Rahmens (`@nav`).
 */
export default {
    template: `
<ldd-workspace-home v-if="!widgetsAvailable || workspaceId" :workspace-id="workspaceId" />
<ldd-workspace-frame
    v-else
    :route="homeRoute"
    :title="pageTitle"
    icon="regular-home"
    :home="true"
    :home-workspace="null"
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

        <!-- „Boxen verschieben“ (Admin-Design 4.24): Ziehen auch ohne Bearbeiten, über Gruppen hinweg (dann `free`); Rückgängig und
             „Nach Arbeitsplatz ordnen“ macht das Raster und meldet beide Ereignisse. Zwischen drag-start und drag-end wird nicht neu geladen. -->
        <ldd-widget-grid
            v-else
            :items="shownItems"
            :groups="groups"
            :editing="editing"
            :arrangement="arrangement"
            @update:arrangement="onArrangement"
            @update:items="onReorder"
            @drag-start="onDragStart"
            @drag-end="onDragEnd"
        >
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
                        <lo-my-tasks v-else-if="item.kind === 'mytasks' && !editing" :key="'my-' + loadedAt" :others="otherRows" :workspace-id="null" />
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
        /** Ordo-Arbeitsplatz: nur dessen Stationen-Übersicht (ldd-workspace-home); null = „Mein Tag“ der Person */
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
            /** Anordnung der Seite (`grouped`|`free`), kommt mit dem Layout vom Server und wird mit ihm gespeichert */
            arrangement: GROUPED,
            /** Zeitpunkt von `drag-start` des Rasters, 0 = es wird nicht gezogen */
            draggingSince: 0,
            /** zählt jede eigene Änderung; eine Antwort von `load()`, die älter ist, wird verworfen */
            revision: 0,
            /** laufende Speichervorgänge (nacheinander, damit die letzte Reihenfolge gewinnt) */
            pendingSaves: 0,
            saveQueue: Promise.resolve(),
            /** `update:arrangement` kommt vor `update:items`: Anordnung vor der Änderung, bis die Liste da ist */
            arrangementBefore: null,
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

        pageTitle() {
            // G-F3/F5, E-5 (Benutzer 22.12., DESIGN.md 7.20): eine Startseite je Person, sie heißt für alle „Mein Tag“
            return this.$tc('ld-ordo-insight.widgets.title');
        },

        /** E-5 (Admin-Design 4.17): je eigenem Arbeitsplatz zum Bearbeiten eine Gruppe, dahinter „Allgemein“. */
        groups() {
            return homeGroups(this.nav, this.$tc('ld-ordo-insight.widgets.groupGeneral'));
        },

        /** Widgets mit ihrer Gruppe (nur Anzeige; gespeichert wird `items` ohne Gruppe, bestehende Layouts bleiben gültig). */
        shownItems() {
            return withGroups(this.items, this.groups, this.nav);
        },

        templateHelp() {
            return this.$tc('ld-ordo-insight.widgets.templateHelpOverall');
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
        workspaceId(value) {
            this.page = null;
            this.items = [];
            this.catalog = null;
            this.editing = false;
            if (!value) {
                this.load();
            }
        },
    },

    created() {
        if (!this.widgetsAvailable) {
            return;
        }
        if (!this.workspaceId) {
            this.load();
        }
        this.timer = window.setInterval(() => {
            this.now = new Date();
            if (this.draggingSince && Date.now() - this.draggingSince > DRAG_STALE_MS) {
                this.draggingSince = 0;
            }
            if (!this.workspaceId && !this.editing && !this.saving && !this.draggingSince && Date.now() - this.loadedAt > RELOAD_MS
                && document.visibilityState !== 'hidden') {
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
            const revision = this.revision;

            return insightApi.widgets(wanted).then((page) => {
                if (wanted !== this.workspaceId) {
                    return;
                }
                // „Boxen verschieben“: nicht unter den Händen umbauen – während des Ziehens oder nach einer eigenen Änderung, die die
                // Antwort noch nicht kennt, gilt die Antwort nicht; der nächste Takt lädt dann neu
                if (revision !== this.revision || this.draggingSince) {
                    this.loadedAt = 0;

                    return;
                }
                this.failed = false;
                this.page = page;
                this.arrangement = arrangementOf(page.arrangement);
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
            if (this.page && !this.editing && !this.draggingSince) {
                this.items = this.forView(withNav(this.page.items || [], nav));
            }
        },

        /** „Mein Tag“ zeigt nur eigene Arbeit; fremde Arbeitsplätze zeigt die Stationen-Übersicht (ldd-workspace-home, 7.46). */
        forView(items) {
            return items;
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

        onDragStart() {
            this.draggingSince = Date.now();
        },

        onDragEnd() {
            this.draggingSince = 0;
        },

        /** Das Raster meldet die Anordnung vor der Liste; gespeichert wird beides zusammen in `onReorder`. */
        onArrangement(value) {
            if (this.arrangementBefore === null) {
                this.arrangementBefore = this.arrangement;
            }
            this.arrangement = arrangementOf(value);
            // kommt (wider Erwarten) keine Liste hinterher, die Anordnung allein speichern
            this.$nextTick(() => {
                if (this.arrangementBefore !== null) {
                    const before = { items: this.items, arrangement: this.arrangementBefore };
                    this.arrangementBefore = null;
                    this.persist(false, before);
                }
            });
        },

        /** Nach jedem Ziehen (auch Rückgängig, „Nach Arbeitsplatz ordnen“) sofort speichern; scheitert es, alter Stand zurück. */
        onReorder(ordered) {
            const before = { items: this.items, arrangement: this.arrangementBefore ?? this.arrangement };
            this.arrangementBefore = null;
            this.items = reorder(this.items, ordered);
            this.persist(false, before);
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

        /**
         * Layout mit Anordnung speichern; `reload` = danach Daten neu holen (neue Widgets, geänderte Einstellungen).
         * `before` ({ items, arrangement }): Stand vor der Änderung; scheitert das Speichern, gehen Liste und Anordnung dorthin zurück
         * (das Raster folgt den Props). Speichervorgänge laufen nacheinander, damit die letzte Reihenfolge gewinnt.
         */
        persist(reload = true, before = null) {
            this.revision += 1;
            const revision = this.revision;
            const workspaceId = this.workspaceId;
            const items = this.items;
            const arrangement = this.arrangement;
            // sofort in die Seite übernehmen, damit `@nav` der Leiste nicht den alten Stand zurückholt
            if (this.page) {
                this.page = { ...this.page, items, arrangement };
            }
            this.pendingSaves += 1;
            this.saving = true;
            const run = () => insightApi.saveWidgetLayout(workspaceId, layoutOf(items), arrangement).then(() => {
                if (this.page) {
                    this.page = { ...this.page, custom: true };
                }

                // `load()` verwirft seine Antwort selbst, wenn inzwischen weiter geändert wurde
                return reload ? this.load() : null;
            }).catch((error) => {
                this.createNotificationError({ message: before
                    ? `${this.$tc('ld-ordo-insight.widgets.orderSaveFailed')} ${apiErrorText(error, '')}`.trim()
                    : apiErrorText(error, this.$tc('ld-ordo-insight.widgets.saveFailed')) });
                if (workspaceId !== this.workspaceId) {
                    return null;
                }
                if (before && revision === this.revision) {
                    this.items = before.items;
                    this.arrangement = before.arrangement;
                    if (this.page) {
                        this.page = { ...this.page, items: before.items, arrangement: before.arrangement };
                    }

                    return null;
                }

                // danach schon weiter geändert: den gespeicherten Stand vom Server holen statt einen Zwischenstand herzustellen
                return before ? this.load() : null;
            }).finally(() => {
                this.pendingSaves -= 1;
                this.saving = this.pendingSaves > 0;
            });
            this.saveQueue = this.saveQueue.then(run, run);

            return this.saveQueue;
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
            insightApi.saveWidgetTemplate(this.workspaceId, layoutOf(this.items), this.arrangement).then(() => this.load()).then(() => {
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
