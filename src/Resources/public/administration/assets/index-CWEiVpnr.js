import{e as c,a as r}from"./station-api-BdpNq-2P.js";import{g as p,k as u,n as m}from"./rights-model-D4kzcYSq.js";const{Mixin:d}=Shopware,g={template:`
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
            <ldd-chip v-else :label="$tc('ld-ordo-station.roles.manualChip')" color="neutral" icon="regular-hand-paper" :title="$tc('ld-ordo-station.roles.manualChipHelp')" />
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
            <mt-datepicker v-model="substitute[role.id].validUntil" date-type="date" :label="$tc('ld-ordo-station.workspaces.validUntil')" :help-text="$tc('ld-ordo-station.roles.substituteUntilHelp')" />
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
</div>`,mixins:[d.getByName("notification"),d.getByName("ldd-design")],props:{roles:{type:Array,required:!0},workspaces:{type:Array,required:!0},stations:{type:Array,required:!0},applying:{type:Boolean,required:!1,default:!1},stationLabel:{type:Function,required:!0}},emits:["changed","apply"],data(){return{saving:!1,newRole:null,handOver:null,substitute:{}}},computed:{pending(){return m(this.roles)}},watch:{roles:{immediate:!0,handler(e){const t={};e.forEach(l=>{t[l.id]=this.substitute[l.id]||{workspaceId:null,validUntil:null}}),this.substitute=t}}},methods:{label(e){return u(e,t=>this.$te(t),t=>this.$tc(t))},groups(e){return p(e,t=>this.label(t))},pluginLabel(e){const t=`ld-ordo-station.plugins.${e}`;return this.$te(t)?this.$tc(t):e},date(e){return e?Shopware.Utils.format.date(e,{hour:void 0,minute:void 0}):""},assignments(e){return this.workspaces.flatMap(t=>(t.roles||[]).filter(l=>l.aclRoleId===e.id).map(l=>({workspace:t,mode:l.mode,levels:l.levels||[],validUntil:l.validUntil,expired:!!l.expired})))},levelLabel(e,t){var l,s,a;for(const o of e.stationIds||[]){const n=(a=(s=(l=this.stations.find(i=>i.id===o))==null?void 0:l.privileges)==null?void 0:s.levels)==null?void 0:a.find(i=>i.key===t);if(n)return this.stationLabel(n.label)}return t},substituteOptions(e){return this.workspaces.filter(t=>!(t.roles||[]).some(l=>l.aclRoleId===e.id&&l.mode==="edit")).map(t=>({value:t.id,label:t.name}))},async addSubstitute(e){const{workspaceId:t,validUntil:l}=this.substitute[e.id],s=this.workspaces.find(o=>o.id===t);if(!s)return;const a=(s.roles||[]).filter(o=>o.aclRoleId!==e.id).map(o=>({aclRoleId:o.aclRoleId,mode:o.mode,validUntil:o.validUntil||null,levels:o.levels||[]}));a.push({aclRoleId:e.id,mode:"edit",validUntil:l||null,levels:[]}),await this.run(()=>r.saveWorkspace({id:s.id,roles:a}),this.$tc("ld-ordo-station.roles.substituteSaved",0,{role:e.name,workspace:s.name})),this.substitute[e.id]={workspaceId:null,validUntil:null}},toggleManual(e,t){if(!t){this.handOver=e;return}this.saveManual(e,!0)},async saveManual(e,t){await this.run(()=>r.saveRole({id:e.id,manual:t}),this.$tc(t?"ld-ordo-station.roles.nowManual":"ld-ordo-station.roles.nowManaged",0,{name:e.name}))&&(this.handOver=null)},async createRole(){await this.run(()=>r.saveRole({name:this.newRole.name.trim(),description:this.newRole.description.trim()}),this.$tc("ld-ordo-station.roles.created",0,{name:this.newRole.name.trim()}))&&(this.newRole=null)},async run(e,t){this.saving=!0;try{return await e(),this.createNotificationSuccess({message:t}),this.$emit("changed"),!0}catch(l){return this.createNotificationError({message:c(l,this.$tc("ld-ordo-station.setup.saveError"))}),!1}finally{this.saving=!1}}}};export{g as default};
