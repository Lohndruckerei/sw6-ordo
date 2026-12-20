import{a as o}from"./station-api-D-VFP-k_.js";import{g as a,k as r}from"./rights-model-CHzd0v8W.js";import"./ld-ordo-ByHIDsuz.js";const n={template:`
<mt-card v-if="role" class="lo-role-card" :title="$tc('ld-ordo-station.roleCard.title')">
    <template #headerRight>
        <ldd-chip v-if="role.managed" :label="$tc('ld-ordo-station.roles.managed')" color="c1" icon="regular-sync" :title="$tc('ld-ordo-station.roles.managedHelp')" />
        <ldd-chip v-else :label="$tc('ld-ordo-station.roles.manualChip')" color="neutral" icon="regular-pencil-s" :title="$tc('ld-ordo-station.roles.manualChipHelp')" />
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
</mt-card>`,props:{roleId:{type:String,required:!1,default:null}},data(){return{role:null}},computed:{groups(){var t;return a(((t=this.role)==null?void 0:t.keys)||[],e=>r(e,l=>this.$te(l),l=>this.$tc(l)))}},watch:{roleId:{immediate:!0,handler:"load"}},methods:{async load(){if(this.role=null,!!this.roleId)try{const t=await o.setup();this.role=(t.roles||[]).find(e=>e.id===this.roleId)||null}catch{this.role=null}},pluginLabel(t){const e=`ld-ordo-station.plugins.${t}`;return this.$te(e)?this.$tc(e):t}}};export{n as default};
