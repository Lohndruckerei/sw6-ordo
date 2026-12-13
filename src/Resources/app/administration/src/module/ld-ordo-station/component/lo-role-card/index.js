import api from '../../station-api';
import { groupKeys, keyLabel } from '../../rights-model';

/**
 * Karte „Ordo“ in Shopwares Rolle (Vertrag 1.23, admin-api.md 5.14.7): von Ordo verwaltet oder von Hand gepflegt, „Diese Rolle bekommt
 * dadurch: …“ und ein Link in die Einrichtung. Nur mit `ld_ordo.setup` (Übergang `ld_ordo.admin`), nur lesend.
 */
export default {
    template: `
<mt-card v-if="role" class="lo-role-card" :title="$tc('ld-ordo-station.roleCard.title')">
    <template #headerRight>
        <ldd-chip v-if="role.managed" :label="$tc('ld-ordo-station.roles.managed')" color="c1" icon="regular-sync" :title="$tc('ld-ordo-station.roles.managedHelp')" />
        <ldd-chip v-else :label="$tc('ld-ordo-station.roles.manualChip')" color="neutral" icon="regular-hand-paper" :title="$tc('ld-ordo-station.roles.manualChipHelp')" />
    </template>
    <p>{{ $tc(role.managed ? 'ld-ordo-station.roleCard.managedText' : 'ld-ordo-station.roleCard.manualText') }}</p>
    <template v-if="role.keys.length">
        <h4 class="lo-station-workspace__heading">{{ $tc('ld-ordo-station.roles.gets') }}</h4>
        <dl class="lo-station-roles__keys">
            <template v-for="group in groups" :key="group.plugin">
                <dt>{{ pluginLabel(group.plugin) }}</dt>
                <dd><span v-for="item in group.items" :key="item.key" class="lo-station-roles__key" :title="item.key">{{ item.label }}</span></dd>
            </template>
        </dl>
    </template>
    <p v-else class="lo-station-setup__muted">{{ $tc('ld-ordo-station.roles.getsNothing') }}</p>
    <mt-button size="small" variant="secondary" @click="$router.push({ name: 'ld.ordo.station.setup', params: { tab: 'rollen' } })">{{ $tc('ld-ordo-station.roleCard.open') }}</mt-button>
</mt-card>`,

    props: {
        roleId: { type: String, required: false, default: null },
    },

    data() {
        return { role: null };
    },

    computed: {
        groups() {
            return groupKeys(this.role?.keys || [], (key) => keyLabel(key, (snippet) => this.$te(snippet), (snippet) => this.$tc(snippet)));
        },
    },

    watch: {
        roleId: { immediate: true, handler: 'load' },
    },

    methods: {
        async load() {
            this.role = null;
            if (!this.roleId) {
                return;
            }
            try {
                const data = await api.setup();
                this.role = (data.roles || []).find((role) => role.id === this.roleId) || null;
            } catch {
                this.role = null;
            }
        },

        pluginLabel(plugin) {
            const key = `ld-ordo-station.plugins.${plugin}`;

            return this.$te(key) ? this.$tc(key) : plugin;
        },
    },
};
