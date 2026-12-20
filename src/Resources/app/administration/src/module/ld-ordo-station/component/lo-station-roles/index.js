import api from '../../station-api';
import { groupKeys, keyLabel, needsApply } from '../../rights-model';
import { apiErrorText } from '../../../../ld-admin-design/api';
import * as fmt from '../../../../ld-admin-design/format';

const { Mixin } = Shopware;

/**
 * Reiter „Rollen“ der Einrichtung (Vertrag 1.23, admin-api.md 5.14.7): je Rolle Benutzer, Arbeitsplätze (Bearbeiten/Ansehen,
 * Zusatzstufen, Vertretung bis), „Diese Rolle bekommt dadurch: …“, „Von Hand vergeben (nie automatisch)“ und das Häkchen
 * „Rolle von Hand pflegen“. Ordo schreibt nur in Rollen „von Ordo verwaltet“ (§11.4). Übernehmen macht die Seite (`apply`).
 */
export default {
    template: `
<div class="lo-station-roles">
    <div class="lo-station-setup__toolbar">
        <mt-button variant="primary" @click="newRole = { name: '', description: '' }">{{ $tc('ld-ordo-station.roles.add') }}</mt-button>
        <mt-button :variant="pending ? 'primary' : 'secondary'" :is-loading="applying" @click="$emit('apply')">{{ $tc('ld-ordo-station.roles.apply') }}</mt-button>
    </div>
    <ldd-help-hint :title="$tc('ld-ordo-station.roles.hintTitle')">
        <ol><li>{{ $tc('ld-ordo-station.roles.hint1') }}</li><li>{{ $tc('ld-ordo-station.roles.hint2') }}</li><li>{{ $tc('ld-ordo-station.roles.hint3') }}</li></ol>
    </ldd-help-hint>
    <mt-banner v-if="pending" variant="attention">{{ $tc('ld-ordo-station.roles.pending') }}</mt-banner>

    <mt-card v-if="!roles.length">
        <mt-empty-state icon="regular-users" :headline="$tc('ld-ordo-station.roles.emptyTitle')" :description="$tc('ld-ordo-station.roles.emptyText')" />
    </mt-card>

    <mt-card v-for="role in roles" :key="role.id" class="lo-station-roles__role" :title="role.name">
        <template #headerRight>
            <ldd-chip v-if="role.managed" :label="$tc('ld-ordo-station.roles.managed')" color="c1" icon="regular-sync" :title="$tc('ld-ordo-station.roles.managedHelp')" />
            <ldd-chip v-else :label="$tc('ld-ordo-station.roles.manualChip')" color="neutral" icon="regular-pencil-s" :title="$tc('ld-ordo-station.roles.manualChipHelp')" />
        </template>

        <p v-if="role.description" class="lo-station-roles__description">{{ role.description }}</p>
        <p class="lo-station-roles__users">
            <mt-icon name="regular-users" size="14px" />
            <span v-if="role.users.length">{{ role.users.map((user) => user.name).join(', ') }}</span>
            <span v-else class="lo-station-setup__muted">{{ $tc('ld-ordo-station.roles.noUsers') }}</span>
        </p>

        <h4 class="lo-station-workspace__heading">
            {{ $tc('ld-ordo-station.roles.workspaces') }}
            <sw-help-text :text="$tc('ld-ordo-station.roles.workspacesHelp')" />
        </h4>
        <p v-if="!assignments(role).length" class="lo-station-workspace__empty">{{ $tc('ld-ordo-station.roles.noWorkspaces') }}</p>
        <ul v-else class="lo-station-roles__assignments">
            <li v-for="item in assignments(role)" :key="item.workspace.id" :class="{ 'is--inactive': item.expired }">
                <mt-icon :name="item.workspace.icon || 'regular-layout'" size="14px" />
                <b>{{ item.workspace.name }}</b>
                <ldd-chip :label="$tc('ld-ordo-station.workspaces.modes.' + item.mode)" :color="item.mode === 'edit' ? 'c1' : 'neutral'" :icon="item.mode === 'edit' ? 'regular-pencil-s' : 'regular-eye'" />
                <ldd-chip v-for="level in item.levels" :key="level" :label="levelLabel(item.workspace, level)" color="c2" icon="regular-plus-xs" />
                <ldd-status v-if="item.validUntil" :state="item.expired ? 'off' : 'warn'" :label="$tc(item.expired ? 'ld-ordo-station.roles.expired' : 'ld-ordo-station.roles.until', 0, { date: date(item.validUntil) })" />
            </li>
        </ul>

        <div class="lo-station-roles__add">
            <mt-select v-model="substitute[role.id].workspaceId" :label="$tc('ld-ordo-station.roles.substitute')" :help-text="$tc('ld-ordo-station.roles.substituteHelp')" :options="substituteOptions(role)" />
            <ldd-date-field v-model="substitute[role.id].validUntil" date-type="date" :label="$tc('ld-ordo-station.workspaces.validUntil')" :help-text="$tc('ld-ordo-station.roles.substituteUntilHelp')" />
            <mt-button size="small" variant="secondary" :disabled="!substitute[role.id].workspaceId || saving" @click="addSubstitute(role)">{{ $tc('ld-ordo-station.roles.substituteAdd') }}</mt-button>
        </div>

        <h4 class="lo-station-workspace__heading">
            {{ $tc('ld-ordo-station.roles.gets') }}
            <sw-help-text :text="$tc('ld-ordo-station.roles.getsHelp')" />
        </h4>
        <p v-if="!role.keys.length" class="lo-station-workspace__empty">{{ $tc('ld-ordo-station.roles.getsNothing') }}</p>
        <dl v-else class="lo-station-roles__keys">
            <template v-for="group in groups(role.keys)" :key="group.plugin">
                <dt>{{ pluginLabel(group.plugin) }}</dt>
                <dd><span v-for="item in group.items" :key="item.key" class="lo-station-roles__key" :title="item.key">{{ item.label }}</span></dd>
            </template>
        </dl>
        <p v-if="!role.managed && role.keys.length" class="lo-station-roles__note">{{ $tc('ld-ordo-station.roles.notApplied') }}</p>
        <p v-else-if="role.managed" class="lo-station-roles__note">
            <ldd-status v-if="role.inSync" state="ok" :label="$tc('ld-ordo-station.roles.appliedAt', 0, { date: date(role.appliedAt) })" />
            <ldd-status v-else state="warn" :label="$tc('ld-ordo-station.roles.notYetApplied')" />
        </p>

        <template v-if="role.neverAuto.length">
            <h4 class="lo-station-workspace__heading">
                {{ $tc('ld-ordo-station.roles.never') }}
                <sw-help-text :text="$tc('ld-ordo-station.roles.neverHelp')" />
            </h4>
            <p class="lo-station-roles__keys-inline">
                <span v-for="key in role.neverAuto" :key="key" class="lo-station-roles__key is--manual" :title="key">{{ label(key) }}</span>
            </p>
        </template>

        <div class="lo-station-roles__footer">
            <mt-checkbox
                :checked="!role.managed"
                :disabled="saving"
                :label="$tc('ld-ordo-station.roles.manual')"
                :help-text="$tc('ld-ordo-station.roles.manualHelp')"
                @update:checked="(value) => toggleManual(role, value)"
            />
        </div>
    </mt-card>

    <sw-modal v-if="newRole" :class="lddDesignClass" :title="$tc('ld-ordo-station.roles.add')" variant="small" @modal-close="newRole = null">
        <mt-text-field v-model="newRole.name" :label="$tc('ld-ordo-station.roles.name')" :help-text="$tc('ld-ordo-station.roles.nameHelp')" :maxlength="80" required />
        <mt-textarea v-model="newRole.description" :label="$tc('ld-ordo-station.roles.description')" :help-text="$tc('ld-ordo-station.roles.descriptionHelp')" />
        <p class="lo-station-roles__note">{{ $tc('ld-ordo-station.roles.addNote') }}</p>
        <template #modal-footer>
            <mt-button size="small" variant="secondary" @click="newRole = null">{{ $tc('global.default.cancel') }}</mt-button>
            <mt-button size="small" variant="primary" :disabled="!newRole.name.trim()" :is-loading="saving" @click="createRole">{{ $tc('ld-ordo-station.roles.create') }}</mt-button>
        </template>
    </sw-modal>

    <sw-modal v-if="handOver" :class="lddDesignClass" :title="$tc('ld-ordo-station.roles.handOverTitle')" variant="small" @modal-close="handOver = null">
        <p>{{ $tc('ld-ordo-station.roles.handOverText', 0, { name: handOver.name }) }}</p>
        <template #modal-footer>
            <mt-button size="small" variant="secondary" @click="handOver = null">{{ $tc('global.default.cancel') }}</mt-button>
            <mt-button size="small" variant="primary" :is-loading="saving" @click="saveManual(handOver, false)">{{ $tc('ld-ordo-station.roles.handOverConfirm') }}</mt-button>
        </template>
    </sw-modal>
</div>`,

    mixins: [Mixin.getByName('notification'), Mixin.getByName('ldd-design')],

    props: {
        roles: { type: Array, required: true },
        workspaces: { type: Array, required: true },
        stations: { type: Array, required: true },
        applying: { type: Boolean, required: false, default: false },
        stationLabel: { type: Function, required: true },
    },

    emits: ['changed', 'apply'],

    data() {
        return {
            saving: false,
            newRole: null,
            handOver: null,
            substitute: {},
        };
    },

    computed: {
        pending() {
            return needsApply(this.roles);
        },
    },

    watch: {
        roles: {
            immediate: true,
            handler(roles) {
                const next = {};
                roles.forEach((role) => {
                    next[role.id] = this.substitute[role.id] || { workspaceId: null, validUntil: null };
                });
                this.substitute = next;
            },
        },
    },

    methods: {
        label(key) {
            return keyLabel(key, (snippet) => this.$te(snippet), (snippet) => this.$tc(snippet));
        },

        groups(keys) {
            return groupKeys(keys, (key) => this.label(key));
        },

        pluginLabel(plugin) {
            const key = `ld-ordo-station.plugins.${plugin}`;

            return this.$te(key) ? this.$tc(key) : plugin;
        },

        date(value) {
            if (!value) {
                return '';
            }

            return fmt.formatDate(value);
        },

        assignments(role) {
            return this.workspaces.flatMap((workspace) => (workspace.roles || [])
                .filter((item) => item.aclRoleId === role.id)
                .map((item) => ({ workspace, mode: item.mode, levels: item.levels || [], validUntil: item.validUntil, expired: !!item.expired })));
        },

        levelLabel(workspace, key) {
            for (const id of workspace.stationIds || []) {
                const level = this.stations.find((station) => station.id === id)?.privileges?.levels?.find((item) => item.key === key);
                if (level) {
                    return this.stationLabel(level.label);
                }
            }

            return key;
        },

        /** Vertretung (5.14.6): Arbeitsplätze, die die Rolle noch nicht bearbeitet. */
        substituteOptions(role) {
            return this.workspaces
                .filter((workspace) => !(workspace.roles || []).some((item) => item.aclRoleId === role.id && item.mode === 'edit'))
                .map((workspace) => ({ value: workspace.id, label: workspace.name }));
        },

        async addSubstitute(role) {
            const { workspaceId, validUntil } = this.substitute[role.id];
            const workspace = this.workspaces.find((item) => item.id === workspaceId);
            if (!workspace) {
                return;
            }
            const roles = (workspace.roles || [])
                .filter((item) => item.aclRoleId !== role.id)
                .map((item) => ({ aclRoleId: item.aclRoleId, mode: item.mode, validUntil: item.validUntil || null, levels: item.levels || [] }));
            roles.push({ aclRoleId: role.id, mode: 'edit', validUntil: validUntil || null, levels: [] });
            await this.run(() => api.saveWorkspace({ id: workspace.id, roles }), this.$tc('ld-ordo-station.roles.substituteSaved', 0, { role: role.name, workspace: workspace.name }));
            this.substitute[role.id] = { workspaceId: null, validUntil: null };
        },

        toggleManual(role, manual) {
            if (!manual) {
                // Abgabe an Ordo: Warnung (5.14.1)
                this.handOver = role;

                return;
            }
            this.saveManual(role, true);
        },

        async saveManual(role, manual) {
            const ok = await this.run(() => api.saveRole({ id: role.id, manual }), this.$tc(manual ? 'ld-ordo-station.roles.nowManual' : 'ld-ordo-station.roles.nowManaged', 0, { name: role.name }));
            if (ok) {
                this.handOver = null;
            }
        },

        async createRole() {
            const ok = await this.run(() => api.saveRole({ name: this.newRole.name.trim(), description: this.newRole.description.trim() }), this.$tc('ld-ordo-station.roles.created', 0, { name: this.newRole.name.trim() }));
            if (ok) {
                this.newRole = null;
            }
        },

        async run(action, success) {
            this.saving = true;
            try {
                await action();
                this.createNotificationSuccess({ message: success });
                this.$emit('changed');

                return true;
            } catch (error) {
                this.createNotificationError({ message: apiErrorText(error, this.$tc('ld-ordo-station.setup.saveError')) });

                return false;
            } finally {
                this.saving = false;
            }
        },
    },
};
