import{a as n}from"./station-api-C94SDrvD.js";import{au as p,ag as m,z as u,n as h}from"./ld-ordo-CFlk1Tnz.js";const f=["none","all","path","stations"];function k(t){const e=((t==null?void 0:t.workspaces)||[]).map(a=>({...a,stations:a.stations||[]})),o=new Set(e.map(a=>a.id)),s={},i={};return e.forEach(a=>{s[a.id]={},i[a.id]={moveToAll:!!a.moveToAll,moveDefaultTarget:!!a.moveDefaultTarget},e.forEach(l=>{l.id!==a.id&&(s[a.id][l.id]={scope:"none",stationIds:[]})})}),((t==null?void 0:t.rules)||[]).forEach(a=>{if(!o.has(a.fromWorkspaceId)||!o.has(a.toWorkspaceId)||a.fromWorkspaceId===a.toWorkspaceId)return;const l=f.includes(a.scope)?a.scope:"none";s[a.fromWorkspaceId][a.toWorkspaceId]={scope:l,stationIds:l==="stations"?[...a.stationIds||[]]:[]}}),{workspaces:e,cells:s,flags:i}}function d(t){const e=[];t.workspaces.forEach(s=>t.workspaces.forEach(i=>{var l;const a=(l=t.cells[s.id])==null?void 0:l[i.id];!a||s.id===i.id||a.scope==="none"||e.push({fromWorkspaceId:s.id,toWorkspaceId:i.id,scope:a.scope,...a.scope==="stations"?{stationIds:[...a.stationIds]}:{}})}));const o=t.workspaces.map(s=>({id:s.id,...t.flags[s.id]}));return{rules:e,workspaces:o}}function S(t){const e=[];return t.workspaces.forEach(o=>t.workspaces.forEach(s=>{var a;const i=(a=t.cells[o.id])==null?void 0:a[s.id];i&&i.scope==="stations"&&!i.stationIds.length&&e.push({from:o,to:s})})),e}function y(t){return t.workspaces.filter(e=>{var o;return!((o=t.flags[e.id])!=null&&o.moveToAll)&&!t.workspaces.some(s=>{var i,a;return s.id!==e.id&&(((a=(i=t.cells[e.id])==null?void 0:i[s.id])==null?void 0:a.scope)||"none")!=="none"})})}function b(t){return[...t||[]].sort((e,o)=>(Number(e.position)||0)-(Number(o.position)||0)).map(e=>{var o,s;return{id:e.id,de:((o=e.label)==null?void 0:o["de-DE"])||"",en:((s=e.label)==null?void 0:s["en-GB"])||"",active:e.active!==!1,workspaceIds:Array.isArray(e.workspaceIds)?[...e.workspaceIds]:[],used:!!e.used,position:Number(e.position)||0,original:e}})}function g(t,e){return{...t.id?{id:t.id}:{},label:{"de-DE":t.de.trim(),"en-GB":t.en.trim()||t.de.trim()},active:!!t.active,workspaceIds:t.workspaceIds.length?[...t.workspaceIds]:null,position:(e+1)*10}}function v(t,e){var l,r,c;const o=t.original;if(!t.id||!o)return t.de.trim()!=="";const s=g(t,e),i=Array.isArray(o.workspaceIds)?[...o.workspaceIds].sort().join(","):"",a=s.workspaceIds?[...s.workspaceIds].sort().join(","):"";return s.label["de-DE"]!==(((l=o.label)==null?void 0:l["de-DE"])||"")||s.label["en-GB"]!==(((r=o.label)==null?void 0:r["en-GB"])||((c=o.label)==null?void 0:c["de-DE"])||"")||s.active!==(o.active!==!1)||i!==a||s.position!==(Number(o.position)||0)}const x={template:`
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
</div>`,mixins:[Shopware.Mixin.getByName("ldd-design")],props:{readonly:{type:Boolean,required:!1,default:!1}},data(){return{loading:!1,loadError:null,grid:null,savedRules:"",reasons:[],savingRules:!1,savingReasons:!1,picking:null,confirmStuck:!1,nextKey:1}},computed:{scopes(){return f},stuck(){return this.grid?y(this.grid):[]},rulesDirty(){return!!this.grid&&JSON.stringify(d(this.grid))!==this.savedRules},reasonsDirty(){return this.reasons.some((t,e)=>v(t,e))},workspaceOptions(){var t;return(((t=this.grid)==null?void 0:t.workspaces)||[]).map(e=>({value:e.id,label:e.name}))}},created(){this.load()},methods:{async load(){this.loading=!0,this.loadError=null;try{const t=await n.moveSetup();this.grid=k(t),this.savedRules=JSON.stringify(d(this.grid)),this.reasons=b(t.reasons).map(e=>({...e,key:e.id}))}catch(t){this.loadError=h(t,this.$tc("ld-ordo-station.moveSetup.loadError"))}finally{this.loading=!1}},setScope(t,e,o){const s=this.grid.cells[t.id][e.id];s.scope=o,o!=="stations"?s.stationIds=[]:s.stationIds.length||this.openStations(t,e)},setFlag(t,e,o){this.grid.flags[t.id][e]=!!o},stationSummary(t,e){if(!t.stationIds.length)return this.$tc("ld-ordo-station.moveSetup.pickStations");const o=e.stations.filter(s=>t.stationIds.includes(s.id)).map(s=>s.name);return o.length<=2?o.join(", "):this.$tc("ld-ordo-station.moveSetup.stationCount",o.length,{count:o.length})},openStations(t,e){this.picking={from:t,to:e,ids:[...this.grid.cells[t.id][e.id].stationIds]}},toggleStation(t,e){const o=this.picking.ids.filter(s=>s!==t);this.picking.ids=e?[...o,t]:o},applyStations(){const{from:t,to:e,ids:o}=this.picking;this.grid.cells[t.id][e.id].stationIds=[...o],this.picking=null},async saveRules(t){if(this.readonly)return;const e=S(this.grid);if(e.length){const{from:o,to:s}=e[0];p(this.$tc("ld-ordo-station.moveSetup.missingStations",0,{from:o.name,to:s.name}));return}if(this.stuck.length&&!t){this.confirmStuck=!0;return}this.savingRules=!0;try{await n.saveMoveRules(d(this.grid)),this.confirmStuck=!1,m(this.$tc("ld-ordo-station.moveSetup.rulesSaved")),await this.load()}catch(o){u(o,this.$tc("ld-ordo-station.setup.saveError"))}finally{this.savingRules=!1}},addReason(){this.reasons.push({id:null,key:`new-${this.nextKey}`,de:"",en:"",active:!0,workspaceIds:[],used:!1,position:0,original:null}),this.nextKey+=1},moveReason(t,e){const o=[...this.reasons],[s]=o.splice(t,1);o.splice(t+e,0,s),this.reasons=o},async saveReasons(){if(this.readonly)return;const t=this.reasons.map((e,o)=>({row:e,index:o})).filter(({row:e,index:o})=>v(e,o));if(t.some(({row:e})=>!e.de.trim())){p(this.$tc("ld-ordo-station.moveSetup.reasonMissing"));return}this.savingReasons=!0;try{for(const{row:e,index:o}of t)await n.saveMoveReason(g(e,o));m(this.$tc("ld-ordo-station.moveSetup.reasonsSaved",t.length,{count:t.length})),await this.load()}catch(e){u(e,this.$tc("ld-ordo-station.setup.saveError"))}finally{this.savingReasons=!1}}}};export{x as default};
