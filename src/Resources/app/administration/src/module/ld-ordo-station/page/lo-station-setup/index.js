import api from '../../station-api';
import { workspaces } from '../../../../ld-admin-design/workspace';
import {
    buildOffers, collectEntries, deactivateMode, loadCounts, parseListKey, stationCount, stationState,
} from '../../station-model';
import { AREAS } from '../../../ld-ordo/constants';
import { buildExpansion, needsApply, stationKeys } from '../../rights-model';
import { apiErrorText } from '../../../../ld-admin-design/api';

const { Mixin } = Shopware;
const TABS = ['stations', 'offers', 'workspaces', 'rollen', 'verschieben', 'kalender'];
const STATE = {
    active: { state: 'ok', label: 'ld-ordo-station.state.active' },
    hidden: { state: 'warn', label: 'ld-ordo-station.state.hidden' },
    off: { state: 'off', label: 'ld-ordo-station.state.off' },
    missing: { state: 'err', label: 'ld-ordo-station.state.missing' },
};

/**
 * Einrichtung der Stationen und Arbeitsplätze, Stufe 1 „Baukasten“ (KONZEPT-STATIONEN §7, Vertrag 1.21, admin-api.md 5.12) und
 * Stufe 3 „Rechte“ (Vertrag 1.23, 5.14). Recht `ld_ordo.setup`. Stationen aus vorhandenen Einträgen anlegen,
 * Vorschläge (A2), Arbeitsplätze zusammenstellen (eine Station darf in mehreren stehen, F2), Abschalten nur wenn leer, sonst
 * ausblenden (A3); Reiter „Rollen“. Nach jedem Speichern übernimmt die Seite die Alltagsrechte in die Rollen „von Ordo verwaltet“
 * (`roles/apply` mit der Auflösung der Schlüssel aus Shopwares Rechtedienst). Läuft im Ordo-Rahmen unter „Einrichtung“.
 * Ab 1.52 (5.34.11, 5.34.12): Reiter „Verschieben“ (`lo-move-setup`) und beim Abschalten einer Station mit Arbeit der Dialog „Verlegen“
 * (`relocate-preview`, Vorschlag vorausgewählt, `relocate` mit `deactivate: true`).
 */
export default {
    template: `
<ldd-workspace-frame
    class="lo-station-setup"
    route="ld.ordo.workspace"
    :title="$tc('ld-ordo.workspace.title')"
    icon="regular-clipboard"
    active="station-setup"
    :heading="$tc('ld-ordo-station.setup.title')"
>
    <div class="lo-station-setup__body">
        <!-- F3 (Benutzer 22.12., DESIGN.md 7.46): ohne Recht Hinweiszeile statt der Fehlerseite „Zugriff verweigert“, keine Daten -->
        <ldd-view-note v-if="!canView" :who="$tc('ld-ordo-station.setup.noRightWho')" :action="$tc('ld-ordo-station.setup.noRightAction')" />
        <template v-else>
            <ldd-view-note v-if="!canEdit" :station="$tc('ld-ordo-station.setup.title')" :who="$tc('ld-ordo-station.setup.noRightWho')" />
            <ldd-info-card name="station-setup" :title="$tc('ld-ordo-station.setup.infoTitle')">
                <p>{{ $tc('ld-ordo-station.setup.infoText') }}</p>
                <p>{{ $tc('ld-ordo-station.setup.infoRights') }}</p>
            </ldd-info-card>
            <ldd-help-hint :title="$tc('ld-ordo-station.setup.hintTitle')">
                <ol><li>{{ $tc('ld-ordo-station.setup.hint1') }}</li><li>{{ $tc('ld-ordo-station.setup.hint2') }}</li><li>{{ $tc('ld-ordo-station.setup.hint3') }}</li></ol>
            </ldd-help-hint>

            <ldd-tabs :items="tabItems" :active="activeTab" @select="selectTab" />

            <!-- Mit Ansehen-Recht ohne Bearbeiten-Recht: echte Daten, alle Knöpfe und Felder ausgegraut (DESIGN.md 7.46) -->
            <fieldset class="lo-station-setup__fieldset" :disabled="!canEdit">
                <sw-skeleton v-if="loading && !data" />

                <mt-banner v-else-if="loadError" variant="critical" :title="$tc('ld-ordo-station.setup.loadErrorTitle')">
                    {{ loadError }}
                    <mt-button size="small" variant="secondary" @click="load">{{ $tc('ld-ordo-station.setup.reload') }}</mt-button>
                </mt-banner>

                <template v-else-if="data">
                    <!-- Stationen -->
                    <mt-card v-if="activeTab === 'stations'" :title="$tc('ld-ordo-station.tabs.stations')">
                        <template #headerRight>
                            <mt-button size="small" variant="primary" @click="openStation(null)">{{ $tc('ld-ordo-station.stations.add') }}</mt-button>
                        </template>
                        <mt-empty-state
                            v-if="!data.stations.length"
                            icon="regular-map-marker"
                            :headline="$tc('ld-ordo-station.stations.emptyTitle')"
                            :description="$tc('ld-ordo-station.stations.emptyText')"
                        />
                        <div v-if="!data.stations.length" class="lo-station-setup__empty-action">
                            <mt-button variant="primary" @click="offers.length ? selectTab('offers') : openStation(null)">{{ offers.length ? $tc('ld-ordo-station.offers.title') : $tc('ld-ordo-station.stations.add') }}</mt-button>
                        </div>
                        <table v-else class="lo-station-setup__table">
                            <thead>
                                <tr>
                                    <th>{{ $tc('ld-ordo-station.stations.colName') }}</th>
                                    <th>{{ $tc('ld-ordo-station.stations.colType') }}</th>
                                    <th>{{ $tc('ld-ordo-station.stations.colState') }}</th>
                                    <th class="is--num">{{ $tc('ld-ordo-station.stations.colCount') }}</th>
                                    <th>{{ $tc('ld-ordo-station.stations.colWorkspaces') }}</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="station in data.stations" :key="station.id" :class="{ 'is--inactive': !station.active || station.hidden }">
                                    <td>
                                        <span class="lo-station-setup__name">
                                            <span class="lo-station-setup__icon" :style="station.color ? { '--lo-station-color': colorValue(station.color) } : null">
                                                <mt-icon :name="station.icon || typeIcon(station)" size="16px" />
                                            </span>
                                            <span>
                                                <b>{{ station.name }}</b>
                                                <small v-if="station.shortName"> · {{ station.shortName }}</small>
                                            </span>
                                        </span>
                                    </td>
                                    <td>
                                        <ldd-chip :label="pluginLabel(station.plugin)" color="neutral" icon="regular-plug" :title="station.typeKey" />
                                        <span class="lo-station-setup__type">{{ typeLabel(station) }}</span>
                                        <ldd-chip v-if="station.kind === 'overview'" :label="$tc('ld-ordo-station.kind.overview')" color="neutral" icon="regular-chart-line" />
                                        <ldd-chip v-if="station.hideWhenEmpty" :label="$tc('ld-ordo-station.stations.hideWhenEmptyChip')" color="neutral" icon="regular-eye-slash" />
                                    </td>
                                    <td><ldd-status :state="stateOf(station).state" :label="$tc(stateOf(station).label)" /></td>
                                    <td class="is--num">
                                        <b v-if="countOf(station)" :class="{ 'is--warn': countOf(station).warn }">{{ countOf(station).count }}</b>
                                        <span v-else class="lo-station-setup__muted">–</span>
                                    </td>
                                    <td>
                                        <span v-if="!station.workspaceIds.length" class="lo-station-setup__muted">{{ $tc('ld-ordo-station.stations.noWorkspace') }}</span>
                                        <span v-else>{{ workspaceNames(station) }}</span>
                                    </td>
                                    <td class="is--actions">
                                        <sw-context-button>
                                            <sw-context-menu-item @click="openStation(station)">{{ $tc('ld-ordo-station.stations.edit') }}</sw-context-menu-item>
                                            <sw-context-menu-item v-if="station.active && !station.hidden" @click="setState(station, 'hide')">{{ $tc('ld-ordo-station.stations.hide') }}</sw-context-menu-item>
                                            <sw-context-menu-item v-if="station.active && station.hidden" @click="setState(station, 'show')">{{ $tc('ld-ordo-station.stations.show') }}</sw-context-menu-item>
                                            <sw-context-menu-item v-if="station.active" @click="deactivate(station)">{{ $tc('ld-ordo-station.stations.deactivate') }}</sw-context-menu-item>
                                            <sw-context-menu-item v-else @click="setState(station, 'activate')">{{ $tc('ld-ordo-station.stations.activate') }}</sw-context-menu-item>
                                            <sw-context-menu-item v-if="!station.active" variant="danger" @click="removeStation = station">{{ $tc('ld-ordo-station.stations.delete') }}</sw-context-menu-item>
                                        </sw-context-button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </mt-card>

                    <!-- Vorschläge (A2) -->
                    <mt-card v-if="activeTab === 'offers'" :title="$tc('ld-ordo-station.offers.title')">
                        <template #headerRight>
                            <mt-button v-if="offers.length > 1" size="small" variant="secondary" :is-loading="saving" @click="acceptAll">{{ $tc('ld-ordo-station.offers.acceptAll', offers.length, { n: offers.length }) }}</mt-button>
                        </template>
                        <p class="lo-station-setup__lead">{{ $tc('ld-ordo-station.offers.lead') }}</p>
                        <mt-empty-state
                            v-if="!offers.length"
                            icon="regular-checkmark-s"
                            :headline="$tc('ld-ordo-station.offers.emptyTitle')"
                            :description="$tc('ld-ordo-station.offers.emptyText')"
                        />
                        <ul v-else class="lo-station-setup__offers">
                            <li v-for="offer in offers" :key="offer.key">
                                <span class="lo-station-setup__icon"><mt-icon :name="offer.icon || 'regular-map-marker'" size="16px" /></span>
                                <span class="lo-station-setup__offer-text">
                                    <b>{{ label(offer.name) }}</b>
                                    <small>{{ pluginLabel(offer.plugin) }} · {{ offerTypeLabel(offer) }}<template v-if="offer.reason"> · {{ offer.reason }}</template></small>
                                </span>
                                <mt-button size="small" variant="secondary" :disabled="saving" @click="accept(offer)">{{ $tc('ld-ordo-station.offers.accept') }}</mt-button>
                            </li>
                        </ul>
                    </mt-card>

                    <!-- Arbeitsplätze -->
                    <template v-if="activeTab === 'workspaces'">
                        <div class="lo-station-setup__toolbar">
                            <mt-button variant="primary" @click="addWorkspace">{{ $tc('ld-ordo-station.workspaces.add') }}</mt-button>
                        </div>
                        <mt-card v-if="!data.workspaces.length && !draft">
                            <mt-empty-state
                                icon="regular-layout"
                                :headline="$tc('ld-ordo-station.workspaces.emptyTitle')"
                                :description="$tc('ld-ordo-station.workspaces.emptyText')"
                            />
                        </mt-card>
                        <lo-station-workspace
                            v-if="draft"
                            :workspace="draft"
                            :stations="data.stations"
                            :roles="data.roles"
                            :counts="counts"
                            :station-label="label"
                            @saved="onSaved"
                            @cancel="draft = null"
                        />
                        <lo-station-workspace
                            v-for="workspace in data.workspaces"
                            :key="workspace.id"
                            :workspace="workspace"
                            :stations="data.stations"
                            :roles="data.roles"
                            :counts="counts"
                            :station-label="label"
                            @saved="onSaved"
                            @deleted="onSaved"
                        />
                    </template>

                    <!-- Verschieben (Vertrag 1.52, 5.34.12): Raster „Von × Nach“ und Gründe -->
                    <lo-move-setup v-if="activeTab === 'verschieben'" :readonly="!canEdit" />

                    <!-- Rollen (Stufe 3) -->
                    <!-- Arbeitstage-Kalender (Vertrag 1.29, 5.19) -->
                    <lo-calendar-setup v-if="activeTab === 'kalender'" />

                    <lo-station-roles
                        v-if="activeTab === 'rollen'"
                        :roles="data.roles"
                        :workspaces="data.workspaces"
                        :stations="data.stations"
                        :applying="applying"
                        :station-label="label"
                        @changed="onSaved"
                        @apply="applyRights(true)"
                    />
                </template>
            </fieldset>
        </template>
    </div>

    <lo-station-modal
        v-if="editStation !== undefined"
        :station="editStation"
        :entries="entries"
        :types="data ? data.types : []"
        :stations="data ? data.stations : []"
        :entry-label="label"
        :plugin-label="pluginLabel"
        :offers="data ? data.offers : []"
        @saved="onSaved"
        @close="editStation = undefined"
    />

    <sw-modal v-if="removeStation" :class="lddDesignClass" :title="$tc('ld-ordo-station.stations.deleteTitle')" variant="small" @modal-close="removeStation = null">
        <p>{{ $tc('ld-ordo-station.stations.deleteText', 0, { name: removeStation.name }) }}</p>
        <template #modal-footer>
            <mt-button size="small" variant="secondary" @click="removeStation = null">{{ $tc('global.default.cancel') }}</mt-button>
            <mt-button size="small" variant="critical" :is-loading="saving" @click="deleteStation">{{ $tc('ld-ordo-station.stations.delete') }}</mt-button>
        </template>
    </sw-modal>

    <!-- 1.52 (5.34.11): Station abschalten, auf der noch Arbeit liegt – erst verlegen, nie verwaiste Positionen -->
    <sw-modal v-if="relocating" :class="lddDesignClass" class="lo-station-setup__relocate" :title="$tc('ld-ordo-station.relocate.title', 0, { name: relocating.station.name })" @modal-close="closeRelocate">
        <template v-if="relocating.result">
            <mt-banner :variant="relocating.result.failed.length ? 'attention' : 'positive'">
                {{ relocateResultText }}
            </mt-banner>
            <ul v-if="relocating.result.failed.length" class="lo-station-setup__relocate-items">
                <li v-for="(item, index) in relocating.result.failed" :key="index">
                    <b v-if="item.positionId">{{ itemLabel(item.positionId) }}:</b> {{ item.error }}
                </li>
            </ul>
        </template>
        <template v-else>
            <p>{{ $tc('ld-ordo-station.relocate.text', relocating.preview.count, { name: relocating.station.name, count: relocating.preview.count }) }}</p>
            <ul v-if="relocating.preview.items.length" class="lo-station-setup__relocate-items">
                <li v-for="item in relocating.preview.items.slice(0, 8)" :key="item.positionId">
                    <b>{{ item.positionNumber || '–' }}</b><template v-if="item.label"> · {{ item.label }}</template>
                </li>
                <li v-if="relocating.preview.count > 8" class="ldd-muted">{{ $tc('ld-ordo-station.relocate.more', 0, { count: relocating.preview.count - 8 }) }}</li>
            </ul>
            <ldd-choice-list
                v-model="relocating.toStationId"
                :label="$tc('ld-ordo-station.relocate.where')"
                :options="relocateOptions"
                :empty-text="$tc('ld-ordo-station.relocate.noTargets')"
            />
            <mt-text-field
                v-model="relocating.text"
                :label="$tc('ld-ordo-station.relocate.reason')"
                :help-text="$tc('ld-ordo-station.relocate.reasonHelp')"
                :maxlength="1000"
            />
            <p class="ldd-muted">{{ relocateConsequence }}</p>
        </template>
        <template #modal-footer>
            <template v-if="relocating.result">
                <mt-button size="small" variant="primary" @click="closeRelocate">{{ $tc('ld-ordo-station.relocate.close') }}</mt-button>
            </template>
            <template v-else>
                <mt-button size="small" variant="secondary" :disabled="saving" @click="closeRelocate">{{ $tc('global.default.cancel') }}</mt-button>
                <mt-button v-if="!relocating.station.hidden" size="small" variant="secondary" :disabled="saving" @click="hideFromRelocate">{{ $tc('ld-ordo-station.stations.hide') }}</mt-button>
                <mt-button size="small" variant="primary" :disabled="saving || !relocating.toStationId" :is-loading="saving" @click="runRelocate">
                    {{ $tc('ld-ordo-station.relocate.confirm') }}
                </mt-button>
            </template>
        </template>
    </sw-modal>

    <!-- Shop-Test 25.12.: Stationen vom Typ „Liste“ zeigen nach Stand und sind nie leer → direkt abschalten, ohne Verlegen -->
    <sw-modal v-if="listOff" :class="lddDesignClass" :title="$tc('ld-ordo-station.stations.listOffTitle', 0, { name: listOff.name })" variant="small" @modal-close="listOff = null">
        <p>{{ $tc('ld-ordo-station.stations.listOffText', 0, { name: listOff.name }) }}</p>
        <template #modal-footer>
            <mt-button size="small" variant="secondary" :disabled="saving" @click="listOff = null">{{ $tc('global.default.cancel') }}</mt-button>
            <mt-button size="small" variant="primary" :is-loading="saving" @click="deactivateList">{{ $tc('ld-ordo-station.stations.deactivate') }}</mt-button>
        </template>
    </sw-modal>

    <sw-modal v-if="hideInstead" :class="lddDesignClass" :title="$tc('ld-ordo-station.stations.notEmptyTitle')" variant="small" @modal-close="hideInstead = null">
        <p>{{ hideInstead.text }}</p>
        <template #modal-footer>
            <mt-button size="small" variant="secondary" @click="hideInstead = null">{{ $tc('global.default.cancel') }}</mt-button>
            <mt-button v-if="!hideInstead.station.hidden" size="small" variant="primary" :is-loading="saving" @click="hideFromDialog">{{ $tc('ld-ordo-station.stations.hide') }}</mt-button>
        </template>
    </sw-modal>
</ldd-workspace-frame>`,

    mixins: [Mixin.getByName('notification'), Mixin.getByName('ldd-design')],

    props: {
        tab: { type: String, required: false, default: null },
    },

    data() {
        return {
            data: null,
            loading: false,
            loadError: null,
            entries: [],
            counts: {},
            saving: false,
            editStation: undefined,
            removeStation: null,
            hideInstead: null,
            listOff: null,
            draft: null,
            applying: false,
            /** 1.52: Dialog „Verlegen“ { station, preview, toStationId, text, result } */
            relocating: null,
        };
    },

    computed: {
        /**
         * F3 (Benutzer 22.12., DESIGN.md 7.46): Ansehen mit `ld_ordo.setup_view` (neues Recht von Ordo Kern, Vertrag
         * `contract/einrichtung-ansehen`) oder `ld_ordo.setup`; ohne beides nur die Hinweiszeile, keine Daten.
         */
        canView() {
            const acl = Shopware.Service('acl');

            return !!(acl?.can('ld_ordo.setup_view') || acl?.can('ld_ordo.setup'));
        },
        /** Bearbeiten: `canEdit` aus `stations/setup`, solange der Server es nicht meldet das Recht `ld_ordo.setup`. */
        canEdit() {
            if (typeof this.data?.canEdit === 'boolean') {
                return this.data.canEdit;
            }

            return !!Shopware.Service('acl')?.can('ld_ordo.setup');
        },
        activeTab() {
            return TABS.includes(this.tab) ? this.tab : 'stations';
        },

        offers() {
            if (!this.data) {
                return [];
            }

            return buildOffers({ entries: this.entries, stations: this.data.stations, serverOffers: this.data.offers, types: this.data.types });
        },

        tabItems() {
            const data = this.data || { stations: [], workspaces: [] };

            return [
                { name: 'stations', label: this.$tc('ld-ordo-station.tabs.stations'), icon: 'regular-map-marker', count: data.stations.length },
                { name: 'offers', label: this.$tc('ld-ordo-station.tabs.offers'), icon: 'regular-lightbulb', count: this.offers.length, warn: this.offers.length > 0, warnText: this.$tc('ld-ordo-station.offers.warn') },
                { name: 'workspaces', label: this.$tc('ld-ordo-station.tabs.workspaces'), icon: 'regular-layout', count: data.workspaces.length },
                {
                    name: 'rollen',
                    label: this.$tc('ld-ordo-station.tabs.roles'),
                    icon: 'regular-users',
                    count: (data.roles || []).length,
                    warn: needsApply(data.roles),
                    warnText: this.$tc('ld-ordo-station.roles.pending'),
                },
                { name: 'verschieben', label: this.$tc('ld-ordo-station.tabs.move'), icon: 'regular-arrows' },
                { name: 'kalender', label: this.$tc('ld-ordo-station.tabs.calendar'), icon: 'regular-calendar' },
            ];
        },

        /** 1.52 (5.34.11): Ziele zum Verlegen, Vorschlag des Servers markiert; gleiche Art zuerst (Server sortiert). */
        relocateOptions() {
            const preview = this.relocating?.preview;
            if (!preview) {
                return [];
            }

            return (preview.targets || []).map((target) => ({
                value: target.stationId,
                title: target.name,
                meta: (target.workspaceNames || []).join(', '),
                tags: [
                    ...(preview.suggestion?.stationId === target.stationId ? [this.$tc('ld-ordo-station.relocate.suggestion')] : []),
                    ...(target.sameType ? [this.$tc('ld-ordo-station.relocate.sameType')] : []),
                ],
            }));
        },

        relocateConsequence() {
            const target = (this.relocating?.preview?.targets || []).find((item) => item.stationId === this.relocating?.toStationId);

            return target
                ? this.$tc('ld-ordo-station.relocate.consequence', 0, { target: target.name, name: this.relocating.station.name })
                : this.$tc('ld-ordo-station.relocate.pick');
        },

        relocateResultText() {
            const result = this.relocating?.result;
            if (!result) {
                return '';
            }
            if (result.failed.length) {
                return this.$tc('ld-ordo-station.relocate.partial', 0, { moved: result.moved, failed: result.failed.length, name: this.relocating.station.name });
            }

            return this.$tc(result.deactivated ? 'ld-ordo-station.relocate.doneOff' : 'ld-ordo-station.relocate.done', result.moved, { count: result.moved, name: this.relocating.station.name });
        },
    },

    created() {
        if (this.canView) {
            this.load();
        }
    },

    methods: {
        async load() {
            this.loading = true;
            this.loadError = null;
            try {
                const data = await api.setup();
                const registry = workspaces();
                this.entries = await collectEntries(registry, data.listWorkspaces, {
                    areaLabel: (area) => `ld-ordo.workspace.areas.${area}.tab`,
                    areaIcon: (area) => AREAS[area]?.icon,
                });
                this.data = data;
                this.counts = await loadCounts(registry, data.stations);
            } catch (error) {
                this.loadError = apiErrorText(error, this.$tc('ld-ordo-station.setup.loadError'));
            } finally {
                this.loading = false;
            }
        },

        selectTab(name) {
            this.$router.push({ name: 'ld.ordo.station.setup', params: { tab: name } });
        },

        /** Snippet-Schlüssel oder fertiger Text. */
        label(value) {
            if (!value) {
                return '';
            }
            if (typeof value === 'object') {
                return value[Shopware.Store.get('session')?.currentLocale] || value['de-DE'] || Object.values(value)[0] || '';
            }

            return this.$te(value) ? this.$tc(value) : value;
        },

        pluginLabel(plugin) {
            const key = `ld-ordo-station.plugins.${plugin}`;

            return this.$te(key) ? this.$tc(key) : plugin;
        },

        typeLabel(station) {
            const list = parseListKey(station.typeKey);
            if (list) {
                const entry = this.entries.find((item) => item.route === list.route && item.entry === list.entry);

                return entry ? this.label(entry.label) : this.$tc('ld-ordo-station.stations.listMissing');
            }
            const type = (this.data?.types || []).find((item) => item.key === station.typeKey);
            const ids = station.config?.opusStationIds;

            return [type ? this.label(type.label) : station.typeKey, ids?.length ? this.$tc('ld-ordo-station.stations.machines', ids.length, { n: ids.length }) : null].filter(Boolean).join(' · ');
        },

        offerTypeLabel(offer) {
            if (offer.typeKey.startsWith('list:')) {
                return this.$tc('ld-ordo-station.kind.list');
            }
            const type = (this.data?.types || []).find((item) => item.key === offer.typeKey);

            return type ? this.label(type.label) : offer.typeKey;
        },

        typeIcon(station) {
            return (this.data?.types || []).find((item) => item.key === station.typeKey)?.icon || 'regular-map-marker';
        },

        colorValue(color) {
            return /^c[1-4]$/.test(color) ? `var(--ldd-${color})` : (color === 'brand' ? 'var(--ldd-brand)' : color);
        },

        stateOf(station) {
            return STATE[stationState(station)];
        },

        countOf(station) {
            return stationCount(station, this.counts);
        },

        workspaceNames(station) {
            return station.workspaceIds.map((id) => this.data.workspaces.find((workspace) => workspace.id === id)?.name).filter(Boolean).join(', ');
        },

        openStation(station) {
            this.editStation = station;
        },

        addWorkspace() {
            this.draft = { id: null, name: '', icon: 'regular-layout', active: true, stationIds: [], roles: [] };
        },

        async onSaved() {
            this.draft = null;
            this.editStation = undefined;
            await this.load();
            // Alltagsrechte nachziehen, wenn eine verwaltete Rolle nicht mehr stimmt (5.14.5)
            if (this.data && needsApply(this.data.roles)) {
                await this.applyRights(false);
            }
            // Leiste sofort neu (Admin-Design 4.0: reloadStations; 3.0: refresh)
            const registry = workspaces();
            if (typeof registry?.reloadStations === 'function') {
                registry.reloadStations();
            } else {
                registry?.refresh?.();
            }
        },

        /**
         * Alltagsrechte in die Rollen „von Ordo verwaltet“ übernehmen (5.14.5). Die Auflösung der Schlüssel kommt aus Shopwares
         * Rechtedienst (wie beim Speichern einer Rolle); welche Schlüssel eine Rolle bekommt, bestimmt der Server.
         */
        async applyRights(notify) {
            if (!this.data) {
                return;
            }
            this.applying = true;
            try {
                const { expansion, required } = buildExpansion(Shopware.Service('privileges'), stationKeys(this.data.stations));
                const result = await api.applyRoles({ expansion, required });
                const changed = (result.roles || []).filter((role) => role.added.length || role.removed.length);
                if (notify || changed.length) {
                    this.createNotificationSuccess({
                        message: changed.length
                            ? this.$tc('ld-ordo-station.roles.applied', changed.length, { n: changed.length, names: changed.map((role) => role.name).join(', ') })
                            : this.$tc('ld-ordo-station.roles.appliedNothing'),
                    });
                }
                this.data = { ...this.data, ...(await api.setup()) };
            } catch (error) {
                this.createNotificationError({ message: apiErrorText(error, this.$tc('ld-ordo-station.roles.applyError')) });
            } finally {
                this.applying = false;
            }
        },

        async run(action, success) {
            this.saving = true;
            try {
                await action();
                if (success) {
                    this.createNotificationSuccess({ message: success });
                }
                await this.onSaved();

                return true;
            } catch (error) {
                this.createNotificationError({ message: apiErrorText(error, this.$tc('ld-ordo-station.setup.saveError')) });

                return false;
            } finally {
                this.saving = false;
            }
        },

        setState(station, action) {
            return this.run(() => api.stationState(station.id, action), this.$tc(`ld-ordo-station.stations.done.${action}`, 0, { name: station.name }));
        },

        /**
         * A3: leer → abschalten; nicht leer oder Zähler unbekannt → ab 1.52 Dialog „Verlegen“ (5.34.11), sonst wie bisher „nur ausblenden“.
         * Ordo-Bereiche prüft der Server. Stationen vom Typ „Liste“ sind nie leer: nur bestätigen, kein Verlegen (Shop-Test 25.12.).
         */
        async deactivate(station) {
            if (parseListKey(station.typeKey)) {
                this.listOff = station;

                return;
            }
            const count = this.countOf(station);
            const mode = deactivateMode(station, count);
            if ((mode === 'hide' || mode === 'unknown') && await this.openRelocate(station)) {
                return;
            }
            if (mode === 'hide' || mode === 'unknown') {
                this.hideInstead = {
                    station,
                    text: mode === 'hide'
                        ? this.$tc('ld-ordo-station.stations.notEmptyText', count.count, { name: station.name, n: count.count })
                        : this.$tc('ld-ordo-station.stations.unknownCountText', 0, { name: station.name }),
                };

                return;
            }
            this.saving = true;
            try {
                await api.stationState(station.id, 'deactivate', mode === 'deactivate' ? count.count : null);
                this.createNotificationSuccess({ message: this.$tc('ld-ordo-station.stations.done.deactivate', 0, { name: station.name }) });
                await this.onSaved();
            } catch (error) {
                // Server: nicht leer (Ordo-Bereich) → verlegen (1.52), sonst ausblenden anbieten
                this.saving = false;
                if (await this.openRelocate(station)) {
                    return;
                }
                this.hideInstead = { station, text: apiErrorText(error, this.$tc('ld-ordo-station.setup.saveError')) };
            } finally {
                this.saving = false;
            }
        },

        /** Liste abschalten: der Server prüft bei Listen nicht, ob sie leer sind; die Aufträge bleiben, wo sie sind. */
        async deactivateList() {
            const station = this.listOff;
            if (await this.run(() => api.stationState(station.id, 'deactivate'), this.$tc('ld-ordo-station.stations.done.deactivate', 0, { name: station.name }))) {
                this.listOff = null;
            }
        },

        /** 1.52 (5.34.11): Vorschau holen; nur wenn wirklich Arbeit liegt, öffnet der Dialog „Verlegen“ (Vorschlag vorausgewählt). */
        async openRelocate(station) {
            if (!this.canEdit) {
                return false;
            }
            let preview;
            try {
                preview = await api.relocatePreview(station.id);
            } catch {
                return false;
            }
            if (!preview || (!Number(preview.count) && !(preview.items || []).length)) {
                return false;
            }
            this.relocating = {
                station,
                preview: { count: Number(preview.count) || (preview.items || []).length, items: preview.items || [], targets: preview.targets || [], suggestion: preview.suggestion || null },
                toStationId: preview.suggestion?.stationId || null,
                text: '',
                result: null,
            };

            return true;
        },

        async runRelocate() {
            const relocating = this.relocating;
            if (!relocating?.toStationId || this.saving) {
                return;
            }
            this.saving = true;
            try {
                const result = await api.relocate(relocating.station.id, {
                    toStationId: relocating.toStationId,
                    ...(relocating.text.trim() ? { text: relocating.text.trim() } : {}),
                    deactivate: true,
                });
                relocating.result = { moved: Number(result?.moved || 0), failed: result?.failed || [], deactivated: !!result?.deactivated };
                await this.onSaved();
            } catch (error) {
                this.createNotificationError({ message: apiErrorText(error, this.$tc('ld-ordo-station.setup.saveError')) });
            } finally {
                this.saving = false;
            }
        },

        closeRelocate() {
            if (!this.saving) {
                this.relocating = null;
            }
        },

        async hideFromRelocate() {
            const { station } = this.relocating;
            this.relocating = null;
            await this.setState(station, 'hide');
        },

        itemLabel(positionId) {
            const item = (this.relocating?.preview?.items || []).find((entry) => entry.positionId === positionId);

            return item?.positionNumber || positionId;
        },

        async hideFromDialog() {
            const { station } = this.hideInstead;
            this.hideInstead = null;
            await this.setState(station, 'hide');
        },

        async deleteStation() {
            const station = this.removeStation;
            if (await this.run(() => api.deleteStation(station.id), this.$tc('ld-ordo-station.stations.done.delete', 0, { name: station.name }))) {
                this.removeStation = null;
            }
        },

        offerPayload(offer) {
            return { typeKey: offer.typeKey, name: this.label(offer.name).slice(0, 80), icon: offer.icon || null, kind: offer.kind, config: offer.config || {} };
        },

        accept(offer) {
            return this.run(() => api.saveStation(this.offerPayload(offer)), this.$tc('ld-ordo-station.offers.accepted', 0, { name: this.label(offer.name) }));
        },

        acceptAll() {
            const list = [...this.offers];

            return this.run(async () => {
                for (const offer of list) {
                    // nacheinander: Reihenfolge = Reihenfolge der Vorschläge
                    // eslint-disable-next-line no-await-in-loop
                    await api.saveStation(this.offerPayload(offer));
                }
            }, this.$tc('ld-ordo-station.offers.acceptedAll', list.length, { n: list.length }));
        },
    },
};
