import api from '../../station-api';
import { apiErrorText, notifyApiError, notifyError, notifySuccess } from '../../../../ld-admin-design/api';
import {
    buildGrid, incompleteCells, reasonChanged, reasonPayload, reasonRows, rulesPayload, SCOPES, stuckWorkspaces,
} from '../../move-setup-model';
import './lo-move-setup.scss';

/**
 * Reiter „Verschieben“ der Ordo-Einrichtung (Vertrag 1.52, admin-api.md 5.34.12, DESIGN.md 7.51): Raster „Von × Nach“ über die aktiven
 * Arbeitsplätze (Zelle „–“, „alle Stationen“, „nur erste Station des Wegs“, „ausgewählte Stationen …“; Diagonale fest „eigene Stationen“),
 * je Zeile „darf zu allen“, je Spalte „Vorgabe für neue Arbeitsplätze“; darunter die Gründe (Name de/en, aktiv, nur für …, Reihenfolge).
 * Speichern warnt, wenn ein Arbeitsplatz danach nirgends hin verschieben darf. Mit `ld_ordo.setup_view` nur lesend (`readonly`).
 * Nichts ist auf Stationen oder Arbeitsplätze verdrahtet: alles kommt aus `GET /move/setup`.
 */
export default {
    template: `
<div class="lo-move-setup" :class="lddDesignClass">
    <ldd-info-card name="move-setup" :title="$tc('ld-ordo-station.moveSetup.infoTitle')">
        <p>{{ $tc('ld-ordo-station.moveSetup.infoText') }}</p>
        <p>{{ $tc('ld-ordo-station.moveSetup.infoRules') }}</p>
    </ldd-info-card>

    <sw-skeleton v-if="loading && !grid" />

    <mt-banner v-else-if="loadError" variant="critical" :title="$tc('ld-ordo-station.moveSetup.loadError')">
        {{ loadError }}
        <mt-button size="small" variant="secondary" @click="load">{{ $tc('ld-ordo-station.setup.reload') }}</mt-button>
    </mt-banner>

    <template v-else-if="grid">
        <mt-card :title="$tc('ld-ordo-station.moveSetup.gridTitle')" class="lo-move-setup__grid-card">
            <template v-if="!readonly" #headerRight>
                <mt-button size="small" variant="primary" :disabled="savingRules || !rulesDirty" :is-loading="savingRules" @click="saveRules(false)">
                    {{ $tc('ld-ordo-station.moveSetup.saveRules') }}
                </mt-button>
            </template>
            <p class="lo-move-setup__lead">{{ $tc('ld-ordo-station.moveSetup.gridLead') }}</p>
            <ldd-empty-state
                v-if="!grid.workspaces.length"
                variant="none-yet"
                icon="regular-layout"
                :title="$tc('ld-ordo-station.moveSetup.noWorkspacesTitle')"
                :text="$tc('ld-ordo-station.moveSetup.noWorkspacesText')"
            />
            <div v-else class="lo-move-setup__scroll">
                <table class="lo-move-setup__grid">
                    <thead>
                        <tr>
                            <th class="lo-move-setup__corner">
                                {{ $tc('ld-ordo-station.moveSetup.fromTo') }}
                                <sw-help-text :text="$tc('ld-ordo-station.moveSetup.fromToHelp')" />
                            </th>
                            <th v-for="to in grid.workspaces" :key="to.id" scope="col">{{ to.name }}</th>
                            <th scope="col" class="lo-move-setup__all">
                                {{ $tc('ld-ordo-station.moveSetup.toAll') }}
                                <sw-help-text :text="$tc('ld-ordo-station.moveSetup.toAllHelp')" />
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="from in grid.workspaces" :key="from.id">
                            <th scope="row">{{ from.name }}</th>
                            <td v-for="to in grid.workspaces" :key="to.id" :class="{ 'is--self': from.id === to.id, 'is--covered': from.id !== to.id && grid.flags[from.id].moveToAll }">
                                <span v-if="from.id === to.id" class="lo-move-setup__self">{{ $tc('ld-ordo-station.moveSetup.self') }}</span>
                                <span v-else-if="grid.flags[from.id].moveToAll" class="lo-move-setup__self">{{ $tc('ld-ordo-station.moveSetup.coveredByAll') }}</span>
                                <template v-else>
                                    <select
                                        class="lo-move-setup__select"
                                        :class="{ 'is--set': grid.cells[from.id][to.id].scope !== 'none' }"
                                        :value="grid.cells[from.id][to.id].scope"
                                        :disabled="readonly"
                                        :aria-label="$tc('ld-ordo-station.moveSetup.cellLabel', 0, { from: from.name, to: to.name })"
                                        @change="setScope(from, to, $event.target.value)"
                                    >
                                        <option v-for="scope in scopes" :key="scope" :value="scope">{{ $tc('ld-ordo-station.moveSetup.scopes.' + scope) }}</option>
                                    </select>
                                    <button
                                        v-if="grid.cells[from.id][to.id].scope === 'stations'"
                                        type="button"
                                        class="lo-move-setup__pick"
                                        :class="{ 'is--missing': !grid.cells[from.id][to.id].stationIds.length }"
                                        @click="openStations(from, to)"
                                    >{{ stationSummary(grid.cells[from.id][to.id], to) }}</button>
                                </template>
                            </td>
                            <td class="lo-move-setup__all">
                                <mt-checkbox
                                    :checked="grid.flags[from.id].moveToAll"
                                    :disabled="readonly"
                                    :aria-label="$tc('ld-ordo-station.moveSetup.toAllFor', 0, { name: from.name })"
                                    @update:checked="setFlag(from, 'moveToAll', $event)"
                                />
                            </td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr>
                            <th scope="row">
                                {{ $tc('ld-ordo-station.moveSetup.defaultTarget') }}
                                <sw-help-text :text="$tc('ld-ordo-station.moveSetup.defaultTargetHelp')" />
                            </th>
                            <td v-for="to in grid.workspaces" :key="to.id">
                                <mt-checkbox
                                    :checked="grid.flags[to.id].moveDefaultTarget"
                                    :disabled="readonly"
                                    :aria-label="$tc('ld-ordo-station.moveSetup.defaultTargetFor', 0, { name: to.name })"
                                    @update:checked="setFlag(to, 'moveDefaultTarget', $event)"
                                />
                            </td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <ul class="lo-move-setup__legend">
                <li v-for="scope in scopes" :key="scope"><b>{{ $tc('ld-ordo-station.moveSetup.scopes.' + scope) }}</b>: {{ $tc('ld-ordo-station.moveSetup.scopeHelp.' + scope) }}</li>
            </ul>
            <p v-if="stuck.length" class="lo-move-setup__warning" role="status">
                <mt-icon name="regular-exclamation-triangle" size="12px" />
                {{ $tc('ld-ordo-station.moveSetup.stuckHint', stuck.length, { names: stuck.map((workspace) => workspace.name).join(', ') }) }}
            </p>
        </mt-card>

        <mt-card :title="$tc('ld-ordo-station.moveSetup.reasonsTitle')" class="lo-move-setup__reasons-card">
            <template v-if="!readonly" #headerRight>
                <mt-button size="small" variant="secondary" @click="addReason">{{ $tc('ld-ordo-station.moveSetup.addReason') }}</mt-button>
                <mt-button size="small" variant="primary" :disabled="savingReasons || !reasonsDirty" :is-loading="savingReasons" @click="saveReasons">
                    {{ $tc('ld-ordo-station.moveSetup.saveReasons') }}
                </mt-button>
            </template>
            <p class="lo-move-setup__lead">{{ $tc('ld-ordo-station.moveSetup.reasonsLead') }}</p>
            <ldd-empty-state
                v-if="!reasons.length"
                variant="none-yet"
                icon="regular-comments"
                :title="$tc('ld-ordo-station.moveSetup.noReasonsTitle')"
                :text="$tc('ld-ordo-station.moveSetup.noReasonsText')"
            />
            <ol v-else class="lo-move-setup__reasons">
                <li v-for="(row, index) in reasons" :key="row.key" :class="{ 'is--inactive': !row.active }">
                    <div class="lo-move-setup__order">
                        <mt-button size="x-small" variant="secondary" :disabled="readonly || index === 0" :aria-label="$tc('ld-ordo-station.moveSetup.up')" @click="moveReason(index, -1)">
                            <mt-icon name="regular-chevron-up-xs" size="10px" />
                        </mt-button>
                        <mt-button size="x-small" variant="secondary" :disabled="readonly || index === reasons.length - 1" :aria-label="$tc('ld-ordo-station.moveSetup.down')" @click="moveReason(index, 1)">
                            <mt-icon name="regular-chevron-down-xs" size="10px" />
                        </mt-button>
                    </div>
                    <mt-text-field
                        v-model="row.de"
                        :label="$tc('ld-ordo-station.moveSetup.reasonDe')"
                        :help-text="$tc('ld-ordo-station.moveSetup.reasonDeHelp')"
                        :maxlength="80"
                        :disabled="readonly"
                        required
                    />
                    <mt-text-field
                        v-model="row.en"
                        :label="$tc('ld-ordo-station.moveSetup.reasonEn')"
                        :help-text="$tc('ld-ordo-station.moveSetup.reasonEnHelp')"
                        :maxlength="80"
                        :disabled="readonly"
                    />
                    <mt-select
                        v-model="row.workspaceIds"
                        :label="$tc('ld-ordo-station.moveSetup.reasonOnly')"
                        :help-text="$tc('ld-ordo-station.moveSetup.reasonOnlyHelp')"
                        :placeholder="$tc('ld-ordo-station.moveSetup.everywhere')"
                        :options="workspaceOptions"
                        :disabled="readonly"
                        enable-multi-selection
                    />
                    <mt-switch
                        v-model="row.active"
                        :label="$tc('ld-ordo-station.moveSetup.reasonActive')"
                        :help-text="$tc(row.used ? 'ld-ordo-station.moveSetup.reasonUsedHelp' : 'ld-ordo-station.moveSetup.reasonActiveHelp')"
                        :disabled="readonly"
                    />
                </li>
            </ol>
        </mt-card>
    </template>

    <sw-modal v-if="picking" :class="lddDesignClass" :title="$tc('ld-ordo-station.moveSetup.stationsTitle', 0, { from: picking.from.name, to: picking.to.name })" variant="small" @modal-close="picking = null">
        <p>{{ $tc('ld-ordo-station.moveSetup.stationsText') }}</p>
        <p v-if="!picking.to.stations.length" class="ldd-muted">{{ $tc('ld-ordo-station.moveSetup.stationsEmpty') }}</p>
        <mt-checkbox
            v-for="station in picking.to.stations"
            :key="station.id"
            :label="station.name"
            :checked="picking.ids.includes(station.id)"
            @update:checked="toggleStation(station.id, $event)"
        />
        <template #modal-footer>
            <mt-button size="small" variant="secondary" @click="picking = null">{{ $tc('global.default.cancel') }}</mt-button>
            <mt-button size="small" variant="primary" :disabled="!picking.ids.length" @click="applyStations">{{ $tc('ld-ordo-station.moveSetup.stationsApply') }}</mt-button>
        </template>
    </sw-modal>

    <sw-modal v-if="confirmStuck" :class="lddDesignClass" :title="$tc('ld-ordo-station.moveSetup.stuckTitle')" variant="small" @modal-close="confirmStuck = false">
        <p>{{ $tc('ld-ordo-station.moveSetup.stuckText', stuck.length, { names: stuck.map((workspace) => workspace.name).join(', ') }) }}</p>
        <template #modal-footer>
            <mt-button size="small" variant="secondary" @click="confirmStuck = false">{{ $tc('ld-ordo-station.moveSetup.stuckBack') }}</mt-button>
            <mt-button size="small" variant="primary" :is-loading="savingRules" @click="saveRules(true)">{{ $tc('ld-ordo-station.moveSetup.stuckSave') }}</mt-button>
        </template>
    </sw-modal>
</div>`,

    mixins: [Shopware.Mixin.getByName('ldd-design')],

    props: {
        /** Nur ansehen (`ld_ordo.setup_view` ohne `ld_ordo.setup`, DESIGN.md 7.46) */
        readonly: { type: Boolean, required: false, default: false },
    },

    data() {
        return {
            loading: false,
            loadError: null,
            grid: null,
            savedRules: '',
            reasons: [],
            savingRules: false,
            savingReasons: false,
            picking: null,
            confirmStuck: false,
            nextKey: 1,
        };
    },

    computed: {
        scopes() {
            return SCOPES;
        },
        stuck() {
            return this.grid ? stuckWorkspaces(this.grid) : [];
        },
        rulesDirty() {
            return !!this.grid && JSON.stringify(rulesPayload(this.grid)) !== this.savedRules;
        },
        reasonsDirty() {
            return this.reasons.some((row, index) => reasonChanged(row, index));
        },
        workspaceOptions() {
            return (this.grid?.workspaces || []).map((workspace) => ({ value: workspace.id, label: workspace.name }));
        },
    },

    created() {
        this.load();
    },

    methods: {
        async load() {
            this.loading = true;
            this.loadError = null;
            try {
                const setup = await api.moveSetup();
                this.grid = buildGrid(setup);
                this.savedRules = JSON.stringify(rulesPayload(this.grid));
                this.reasons = reasonRows(setup.reasons).map((row) => ({ ...row, key: row.id }));
            } catch (error) {
                this.loadError = apiErrorText(error, this.$tc('ld-ordo-station.moveSetup.loadError'));
            } finally {
                this.loading = false;
            }
        },

        setScope(from, to, scope) {
            const cell = this.grid.cells[from.id][to.id];
            cell.scope = scope;
            if (scope !== 'stations') {
                cell.stationIds = [];
            } else if (!cell.stationIds.length) {
                this.openStations(from, to);
            }
        },

        setFlag(workspace, key, value) {
            this.grid.flags[workspace.id][key] = !!value;
        },

        stationSummary(cell, to) {
            if (!cell.stationIds.length) {
                return this.$tc('ld-ordo-station.moveSetup.pickStations');
            }
            const names = to.stations.filter((station) => cell.stationIds.includes(station.id)).map((station) => station.name);

            return names.length <= 2 ? names.join(', ') : this.$tc('ld-ordo-station.moveSetup.stationCount', names.length, { count: names.length });
        },

        openStations(from, to) {
            this.picking = { from, to, ids: [...this.grid.cells[from.id][to.id].stationIds] };
        },

        toggleStation(id, checked) {
            const ids = this.picking.ids.filter((value) => value !== id);
            this.picking.ids = checked ? [...ids, id] : ids;
        },

        applyStations() {
            const { from, to, ids } = this.picking;
            this.grid.cells[from.id][to.id].stationIds = [...ids];
            this.picking = null;
        },

        async saveRules(confirmed) {
            if (this.readonly) {
                return;
            }
            const missing = incompleteCells(this.grid);
            if (missing.length) {
                const { from, to } = missing[0];
                notifyError(this.$tc('ld-ordo-station.moveSetup.missingStations', 0, { from: from.name, to: to.name }));
                return;
            }
            if (this.stuck.length && !confirmed) {
                this.confirmStuck = true;
                return;
            }
            this.savingRules = true;
            try {
                await api.saveMoveRules(rulesPayload(this.grid));
                this.confirmStuck = false;
                notifySuccess(this.$tc('ld-ordo-station.moveSetup.rulesSaved'));
                await this.load();
            } catch (error) {
                notifyApiError(error, this.$tc('ld-ordo-station.setup.saveError'));
            } finally {
                this.savingRules = false;
            }
        },

        addReason() {
            this.reasons.push({ id: null, key: `new-${this.nextKey}`, de: '', en: '', active: true, workspaceIds: [], used: false, position: 0, original: null });
            this.nextKey += 1;
        },

        moveReason(index, step) {
            const list = [...this.reasons];
            const [row] = list.splice(index, 1);
            list.splice(index + step, 0, row);
            this.reasons = list;
        },

        async saveReasons() {
            if (this.readonly) {
                return;
            }
            const pending = this.reasons.map((row, index) => ({ row, index })).filter(({ row, index }) => reasonChanged(row, index));
            if (pending.some(({ row }) => !row.de.trim())) {
                notifyError(this.$tc('ld-ordo-station.moveSetup.reasonMissing'));
                return;
            }
            this.savingReasons = true;
            try {
                for (const { row, index } of pending) {
                    // nacheinander, damit die Reihenfolge stimmt und ein Fehler genau eine Zeile nennt
                    // eslint-disable-next-line no-await-in-loop
                    await api.saveMoveReason(reasonPayload(row, index));
                }
                notifySuccess(this.$tc('ld-ordo-station.moveSetup.reasonsSaved', pending.length, { count: pending.length }));
                await this.load();
            } catch (error) {
                notifyApiError(error, this.$tc('ld-ordo-station.setup.saveError'));
            } finally {
                this.savingReasons = false;
            }
        },
    },
};
