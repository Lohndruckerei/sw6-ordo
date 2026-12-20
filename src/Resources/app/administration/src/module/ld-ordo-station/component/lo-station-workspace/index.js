import api from '../../station-api';
import { move, stationCount } from '../../station-model';
import { levelsOf } from '../../rights-model';
import { apiErrorText } from '../../../../ld-admin-design/api';

const { Mixin } = Shopware;

/**
 * Ein Arbeitsplatz in der Einrichtung (Vertrag 1.21, 5.12.3): Name, Symbol, aktiv; Stationen in Reihenfolge (eine Station darf
 * in mehreren Arbeitsplätzen stehen, F2); Rollen zum Bearbeiten oder Ansehen, optional bis zu einem Datum (Vertretung). Ab Stufe 3
 * (Vertrag 1.23, 5.14) setzt Ordo daraus die Alltagsrechte in Rollen „von Ordo verwaltet“; Zusatzstufen der Stationen (z. B. Proba
 * „Übergeben an die Produktion“) als Häkchen bei Bearbeiten. „Rolle von Hand pflegen“ steht jetzt je Rolle im Reiter „Rollen“.
 */
export default {
    template: `
<mt-card class="lo-station-workspace" :title="form.name || $tc('ld-ordo-station.workspaces.new')">
    <template #headerRight>
        <ldd-status v-if="workspace.id" :state="form.active ? 'ok' : 'off'" :label="$tc(form.active ? 'ld-ordo-station.workspaces.active' : 'ld-ordo-station.workspaces.inactive')" />
    </template>

    <div class="lo-station-workspace__grid">
        <mt-text-field v-model="form.name" :label="$tc('ld-ordo-station.workspaces.name')" :help-text="$tc('ld-ordo-station.workspaces.nameHelp')" :maxlength="80" required />
        <mt-text-field v-model="form.icon" :label="$tc('ld-ordo-station.modal.icon')" :help-text="$tc('ld-ordo-station.workspaces.iconHelp')" :maxlength="64">
            <template #suffix><mt-icon v-if="form.icon" :name="form.icon" size="16px" /></template>
        </mt-text-field>
        <mt-switch v-model="form.active" :label="$tc('ld-ordo-station.workspaces.activeLabel')" :help-text="$tc('ld-ordo-station.workspaces.activeHelp')" />
    </div>

    <h4 class="lo-station-workspace__heading">
        {{ $tc('ld-ordo-station.workspaces.stations') }}
        <sw-help-text :text="$tc('ld-ordo-station.workspaces.stationsHelp')" />
    </h4>
    <p v-if="!form.stationIds.length" class="lo-station-workspace__empty">{{ $tc('ld-ordo-station.workspaces.noStations') }}</p>
    <ol v-else class="lo-station-workspace__stations">
        <li v-for="(stationId, index) in form.stationIds" :key="stationId" :class="{ 'is--inactive': !isVisible(stationId) }">
            <mt-icon :name="stationOf(stationId)?.icon || 'regular-map-marker'" size="16px" />
            <span class="lo-station-workspace__station-name">{{ stationOf(stationId)?.name || stationId }}</span>
            <ldd-status v-if="!isVisible(stationId)" state="warn" :label="$tc('ld-ordo-station.workspaces.notShown')" :title="$tc('ld-ordo-station.workspaces.notShownHelp')" />
            <b v-if="countOf(stationId)" class="lo-station-workspace__count" :class="{ 'is--warn': countOf(stationId).warn }">{{ countOf(stationId).count }}</b>
            <span class="lo-station-workspace__move">
                <mt-button size="x-small" variant="secondary" square :disabled="index === 0" :aria-label="$tc('ld-ordo-station.workspaces.up')" @click="form.stationIds = move(form.stationIds, index, -1)"><mt-icon name="regular-chevron-up-xs" size="12px" /></mt-button>
                <mt-button size="x-small" variant="secondary" square :disabled="index === form.stationIds.length - 1" :aria-label="$tc('ld-ordo-station.workspaces.down')" @click="form.stationIds = move(form.stationIds, index, 1)"><mt-icon name="regular-chevron-down-xs" size="12px" /></mt-button>
                <mt-button size="x-small" variant="secondary" square :aria-label="$tc('ld-ordo-station.workspaces.removeStation')" @click="form.stationIds = form.stationIds.filter((id) => id !== stationId)"><mt-icon name="regular-times-s" size="12px" /></mt-button>
            </span>
        </li>
    </ol>
    <div class="lo-station-workspace__add">
        <mt-select v-model="addStationId" :label="$tc('ld-ordo-station.workspaces.addStation')" :help-text="$tc('ld-ordo-station.workspaces.addStationHelp')" :options="stationOptions" />
        <mt-button size="small" variant="secondary" :disabled="!addStationId" @click="addStation">{{ $tc('ld-ordo-station.workspaces.addStationButton') }}</mt-button>
    </div>

    <h4 class="lo-station-workspace__heading">
        {{ $tc('ld-ordo-station.workspaces.roles') }}
        <sw-help-text :text="$tc('ld-ordo-station.workspaces.rolesHelp')" />
    </h4>
    <mt-banner variant="info" class="lo-station-workspace__stage">{{ $tc('ld-ordo-station.workspaces.rolesRights') }}</mt-banner>
    <p v-if="!form.roles.length" class="lo-station-workspace__empty">{{ $tc('ld-ordo-station.workspaces.noRoles') }}</p>
    <table v-else class="lo-station-workspace__roles">
        <tbody>
            <tr v-for="(role, index) in form.roles" :key="role.aclRoleId">
                <td><b>{{ roleName(role.aclRoleId) }}</b></td>
                <td><mt-select v-model="role.mode" :label="$tc('ld-ordo-station.workspaces.mode')" :help-text="$tc('ld-ordo-station.workspaces.modeHelp')" :options="modeOptions" /></td>
                <td><ldd-date-field v-model="role.validUntil" date-type="date" :label="$tc('ld-ordo-station.workspaces.validUntil')" :help-text="$tc('ld-ordo-station.workspaces.validUntilHelp')" /></td>
                <td>
                    <template v-if="role.mode === 'edit'">
                        <mt-checkbox
                            v-for="level in levels"
                            :key="level.key"
                            :checked="role.levels.includes(level.key)"
                            :label="'+ ' + stationLabel(level.label)"
                            :help-text="$tc('ld-ordo-station.workspaces.levelHelp', 0, { stations: level.stations.join(', ') })"
                            @update:checked="(value) => toggleLevel(role, level.key, value)"
                        />
                    </template>
                    <ldd-chip v-if="roleInfo(role.aclRoleId)" :label="$tc(roleInfo(role.aclRoleId).managed ? 'ld-ordo-station.roles.managed' : 'ld-ordo-station.roles.manualChip')" :color="roleInfo(role.aclRoleId).managed ? 'c1' : 'neutral'" :title="$tc(roleInfo(role.aclRoleId).managed ? 'ld-ordo-station.roles.managedHelp' : 'ld-ordo-station.roles.manualChipHelp')" />
                </td>
                <td><mt-button size="x-small" variant="secondary" square :aria-label="$tc('ld-ordo-station.workspaces.removeRole')" @click="form.roles.splice(index, 1)"><mt-icon name="regular-times-s" size="12px" /></mt-button></td>
            </tr>
        </tbody>
    </table>
    <div class="lo-station-workspace__add">
        <mt-select v-model="addRoleId" :label="$tc('ld-ordo-station.workspaces.addRole')" :help-text="$tc('ld-ordo-station.workspaces.addRoleHelp')" :options="roleOptions" />
        <mt-button size="small" variant="secondary" :disabled="!addRoleId" @click="addRole">{{ $tc('ld-ordo-station.workspaces.addRoleButton') }}</mt-button>
    </div>

    <mt-banner v-if="warning" variant="attention" class="lo-station-workspace__warning">{{ warning }}</mt-banner>

    <div class="lo-station-workspace__footer">
        <mt-button v-if="workspace.id" size="small" variant="critical" :disabled="saving" @click="confirmDelete = true">{{ $tc('ld-ordo-station.workspaces.delete') }}</mt-button>
        <mt-button v-else size="small" variant="secondary" @click="$emit('cancel')">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button size="small" variant="primary" :disabled="!form.name.trim()" :is-loading="saving" @click="save">{{ $tc('ld-ordo-station.workspaces.save') }}</mt-button>
    </div>

    <sw-modal v-if="confirmDelete" :class="lddDesignClass" :title="$tc('ld-ordo-station.workspaces.deleteTitle')" variant="small" @modal-close="confirmDelete = false">
        <p>{{ $tc('ld-ordo-station.workspaces.deleteText', 0, { name: workspace.name }) }}</p>
        <template #modal-footer>
            <mt-button size="small" variant="secondary" @click="confirmDelete = false">{{ $tc('global.default.cancel') }}</mt-button>
            <mt-button size="small" variant="critical" :is-loading="saving" @click="remove">{{ $tc('ld-ordo-station.workspaces.delete') }}</mt-button>
        </template>
    </sw-modal>
</mt-card>`,

    mixins: [Mixin.getByName('notification'), Mixin.getByName('ldd-design')],

    props: {
        workspace: { type: Object, required: true },
        stations: { type: Array, required: true },
        roles: { type: Array, required: true },
        counts: { type: Object, required: true },
        stationLabel: { type: Function, required: true },
    },

    emits: ['saved', 'deleted', 'cancel'],

    data() {
        return {
            form: this.formFrom(this.workspace),
            addStationId: null,
            addRoleId: null,
            saving: false,
            confirmDelete: false,
        };
    },

    computed: {
        stationOptions() {
            return this.stations
                .filter((station) => !this.form.stationIds.includes(station.id))
                .map((station) => ({ value: station.id, label: station.name + (this.shown(station) ? '' : ` (${this.$tc('ld-ordo-station.workspaces.notShown')})`) }));
        },

        roleOptions() {
            return this.roles.filter((role) => !this.form.roles.some((item) => item.aclRoleId === role.id)).map((role) => ({ value: role.id, label: role.name }));
        },

        /** Zusatzstufen der Stationen dieses Arbeitsplatzes (Vertrag 1.23, 5.14.2). */
        levels() {
            return levelsOf(this.stations, this.form.stationIds);
        },

        modeOptions() {
            return ['edit', 'view'].map((mode) => ({ value: mode, label: this.$tc(`ld-ordo-station.workspaces.modes.${mode}`) }));
        },

        /** Warnung beim Speichern (DESIGN 7.9): was fehlt, damit der Arbeitsplatz in der Leiste erscheint. */
        warning() {
            if (!this.form.active) {
                return null;
            }
            if (!this.form.stationIds.some((id) => this.isVisible(id))) {
                return this.$tc('ld-ordo-station.workspaces.warnNoStation');
            }
            if (!this.form.roles.length) {
                return this.$tc('ld-ordo-station.workspaces.warnNoRole');
            }

            return null;
        },
    },

    watch: {
        workspace(value) {
            this.form = this.formFrom(value);
        },
    },

    methods: {
        move,

        formFrom(workspace) {
            return {
                name: workspace.name || '',
                icon: workspace.icon || '',
                active: workspace.active !== false,
                stationIds: [...(workspace.stationIds || [])],
                roles: (workspace.roles || []).map((role) => ({ ...role, validUntil: role.validUntil || null, levels: [...(role.levels || [])] })),
            };
        },

        stationOf(id) {
            return this.stations.find((station) => station.id === id) || null;
        },

        shown(station) {
            return station.available && station.active && !station.hidden;
        },

        isVisible(id) {
            const station = this.stationOf(id);

            return !!station && this.shown(station);
        },

        countOf(id) {
            const station = this.stationOf(id);

            return station ? stationCount(station, this.counts) : null;
        },

        roleName(id) {
            return this.roles.find((role) => role.id === id)?.name || id;
        },

        addStation() {
            this.form.stationIds = [...this.form.stationIds, this.addStationId];
            this.addStationId = null;
        },

        roleInfo(id) {
            return this.roles.find((role) => role.id === id) || null;
        },

        toggleLevel(role, key, value) {
            role.levels = value ? [...new Set([...role.levels, key])] : role.levels.filter((item) => item !== key);
        },

        addRole() {
            this.form.roles.push({ aclRoleId: this.addRoleId, mode: 'edit', validUntil: null, levels: [] });
            this.addRoleId = null;
        },

        async save() {
            this.saving = true;
            try {
                await api.saveWorkspace({
                    id: this.workspace.id || null,
                    name: this.form.name.trim(),
                    icon: this.form.icon.trim(),
                    active: this.form.active,
                    stationIds: this.form.stationIds,
                    roles: this.form.roles.map((role) => ({
                        aclRoleId: role.aclRoleId,
                        mode: role.mode,
                        validUntil: role.validUntil || null,
                        levels: role.mode === 'edit' ? role.levels.filter((key) => this.levels.some((level) => level.key === key)) : [],
                    })),
                });
                this.createNotificationSuccess({ message: this.$tc('ld-ordo-station.workspaces.saved', 0, { name: this.form.name.trim() }) });
                this.$emit('saved');
            } catch (error) {
                this.createNotificationError({ message: apiErrorText(error, this.$tc('ld-ordo-station.setup.saveError')) });
            } finally {
                this.saving = false;
            }
        },

        async remove() {
            this.saving = true;
            try {
                await api.deleteWorkspace(this.workspace.id);
                this.confirmDelete = false;
                this.createNotificationSuccess({ message: this.$tc('ld-ordo-station.workspaces.deleted', 0, { name: this.workspace.name }) });
                this.$emit('deleted');
            } catch (error) {
                this.createNotificationError({ message: apiErrorText(error, this.$tc('ld-ordo-station.setup.saveError')) });
            } finally {
                this.saving = false;
            }
        },
    },
};
