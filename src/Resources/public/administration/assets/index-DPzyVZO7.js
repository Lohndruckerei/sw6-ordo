import{a as i}from"./station-api-DX7j52IC.js";import{au as h,y as r,av as f,aw as m,ax as v,w as c,ay as b,u as y,az as g,aA as w}from"./ld-ordo-CaSpetmA.js";import{b as $,s as k,n as p}from"./rights-model-CHzd0v8W.js";const{Mixin:u}=Shopware,S=["stations","offers","workspaces","rollen","kalender"],x={active:{state:"ok",label:"ld-ordo-station.state.active"},hidden:{state:"warn",label:"ld-ordo-station.state.hidden"},off:{state:"off",label:"ld-ordo-station.state.off"},missing:{state:"err",label:"ld-ordo-station.state.missing"}},I={template:`
<ldd-workspace-frame
    class="lo-station-setup"
    route="ld.ordo.workspace"
    :title="$tc('ld-ordo.workspace.title')"
    icon="regular-clipboard"
    active="station-setup"
    :heading="$tc('ld-ordo-station.setup.title')"
>
    <div class="lo-station-setup__body">
        <ldd-info-card name="station-setup" :title="$tc('ld-ordo-station.setup.infoTitle')">
            <p>{{ $tc('ld-ordo-station.setup.infoText') }}</p>
            <p>{{ $tc('ld-ordo-station.setup.infoRights') }}</p>
        </ldd-info-card>
        <ldd-help-hint :title="$tc('ld-ordo-station.setup.hintTitle')">
            <ol><li>{{ $tc('ld-ordo-station.setup.hint1') }}</li><li>{{ $tc('ld-ordo-station.setup.hint2') }}</li><li>{{ $tc('ld-ordo-station.setup.hint3') }}</li></ol>
        </ldd-help-hint>

        <ldd-tabs :items="tabItems" :active="activeTab" @select="selectTab" />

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

    <sw-modal v-if="hideInstead" :class="lddDesignClass" :title="$tc('ld-ordo-station.stations.notEmptyTitle')" variant="small" @modal-close="hideInstead = null">
        <p>{{ hideInstead.text }}</p>
        <template #modal-footer>
            <mt-button size="small" variant="secondary" @click="hideInstead = null">{{ $tc('global.default.cancel') }}</mt-button>
            <mt-button v-if="!hideInstead.station.hidden" size="small" variant="primary" :is-loading="saving" @click="hideFromDialog">{{ $tc('ld-ordo-station.stations.hide') }}</mt-button>
        </template>
    </sw-modal>
</ldd-workspace-frame>`,mixins:[u.getByName("notification"),u.getByName("ldd-design")],props:{tab:{type:String,required:!1,default:null}},data(){return{data:null,loading:!1,loadError:null,entries:[],counts:{},saving:!1,editStation:void 0,removeStation:null,hideInstead:null,draft:null,applying:!1}},computed:{activeTab(){return S.includes(this.tab)?this.tab:"stations"},offers(){return this.data?w({entries:this.entries,stations:this.data.stations,serverOffers:this.data.offers,types:this.data.types}):[]},tabItems(){const t=this.data||{stations:[],workspaces:[]};return[{name:"stations",label:this.$tc("ld-ordo-station.tabs.stations"),icon:"regular-map-marker",count:t.stations.length},{name:"offers",label:this.$tc("ld-ordo-station.tabs.offers"),icon:"regular-lightbulb",count:this.offers.length,warn:this.offers.length>0,warnText:this.$tc("ld-ordo-station.offers.warn")},{name:"workspaces",label:this.$tc("ld-ordo-station.tabs.workspaces"),icon:"regular-layout",count:t.workspaces.length},{name:"rollen",label:this.$tc("ld-ordo-station.tabs.roles"),icon:"regular-users",count:(t.roles||[]).length,warn:p(t.roles),warnText:this.$tc("ld-ordo-station.roles.pending")},{name:"kalender",label:this.$tc("ld-ordo-station.tabs.calendar"),icon:"regular-calendar"}]}},created(){this.load()},methods:{async load(){this.loading=!0,this.loadError=null;try{const t=await i.setup(),a=c();this.entries=await b(a,t.listWorkspaces,{areaLabel:e=>`ld-ordo.workspace.areas.${e}.tab`,areaIcon:e=>{var s;return(s=y[e])==null?void 0:s.icon}}),this.data=t,this.counts=await g(a,t.stations)}catch(t){this.loadError=r(t,this.$tc("ld-ordo-station.setup.loadError"))}finally{this.loading=!1}},selectTab(t){this.$router.push({name:"ld.ordo.station.setup",params:{tab:t}})},label(t){var a;return t?typeof t=="object"?t[(a=Shopware.Store.get("session"))==null?void 0:a.currentLocale]||t["de-DE"]||Object.values(t)[0]||"":this.$te(t)?this.$tc(t):t:""},pluginLabel(t){const a=`ld-ordo-station.plugins.${t}`;return this.$te(a)?this.$tc(a):t},typeLabel(t){var o,n;const a=v(t.typeKey);if(a){const l=this.entries.find(d=>d.route===a.route&&d.entry===a.entry);return l?this.label(l.label):this.$tc("ld-ordo-station.stations.listMissing")}const e=(((o=this.data)==null?void 0:o.types)||[]).find(l=>l.key===t.typeKey),s=(n=t.config)==null?void 0:n.opusStationIds;return[e?this.label(e.label):t.typeKey,s!=null&&s.length?this.$tc("ld-ordo-station.stations.machines",s.length,{n:s.length}):null].filter(Boolean).join(" · ")},offerTypeLabel(t){var e;if(t.typeKey.startsWith("list:"))return this.$tc("ld-ordo-station.kind.list");const a=(((e=this.data)==null?void 0:e.types)||[]).find(s=>s.key===t.typeKey);return a?this.label(a.label):t.typeKey},typeIcon(t){var a,e;return((e=(((a=this.data)==null?void 0:a.types)||[]).find(s=>s.key===t.typeKey))==null?void 0:e.icon)||"regular-map-marker"},colorValue(t){return/^c[1-4]$/.test(t)?`var(--ldd-${t})`:t==="brand"?"var(--ldd-brand)":t},stateOf(t){return x[m(t)]},countOf(t){return f(t,this.counts)},workspaceNames(t){return t.workspaceIds.map(a=>{var e;return(e=this.data.workspaces.find(s=>s.id===a))==null?void 0:e.name}).filter(Boolean).join(", ")},openStation(t){this.editStation=t},addWorkspace(){this.draft={id:null,name:"",icon:"regular-layout",active:!0,stationIds:[],roles:[]}},async onSaved(){var a;this.draft=null,this.editStation=void 0,await this.load(),this.data&&p(this.data.roles)&&await this.applyRights(!1);const t=c();typeof(t==null?void 0:t.reloadStations)=="function"?t.reloadStations():(a=t==null?void 0:t.refresh)==null||a.call(t)},async applyRights(t){if(this.data){this.applying=!0;try{const{expansion:a,required:e}=$(Shopware.Service("privileges"),k(this.data.stations)),o=((await i.applyRoles({expansion:a,required:e})).roles||[]).filter(n=>n.added.length||n.removed.length);(t||o.length)&&this.createNotificationSuccess({message:o.length?this.$tc("ld-ordo-station.roles.applied",o.length,{n:o.length,names:o.map(n=>n.name).join(", ")}):this.$tc("ld-ordo-station.roles.appliedNothing")}),this.data={...this.data,...await i.setup()}}catch(a){this.createNotificationError({message:r(a,this.$tc("ld-ordo-station.roles.applyError"))})}finally{this.applying=!1}}},async run(t,a){this.saving=!0;try{return await t(),a&&this.createNotificationSuccess({message:a}),await this.onSaved(),!0}catch(e){return this.createNotificationError({message:r(e,this.$tc("ld-ordo-station.setup.saveError"))}),!1}finally{this.saving=!1}},setState(t,a){return this.run(()=>i.stationState(t.id,a),this.$tc(`ld-ordo-station.stations.done.${a}`,0,{name:t.name}))},async deactivate(t){const a=this.countOf(t),e=h(t,a);if(e==="hide"||e==="unknown"){this.hideInstead={station:t,text:e==="hide"?this.$tc("ld-ordo-station.stations.notEmptyText",a.count,{name:t.name,n:a.count}):this.$tc("ld-ordo-station.stations.unknownCountText",0,{name:t.name})};return}this.saving=!0;try{await i.stationState(t.id,"deactivate",e==="deactivate"?a.count:null),this.createNotificationSuccess({message:this.$tc("ld-ordo-station.stations.done.deactivate",0,{name:t.name})}),await this.onSaved()}catch(s){this.hideInstead={station:t,text:r(s,this.$tc("ld-ordo-station.setup.saveError"))}}finally{this.saving=!1}},async hideFromDialog(){const{station:t}=this.hideInstead;this.hideInstead=null,await this.setState(t,"hide")},async deleteStation(){const t=this.removeStation;await this.run(()=>i.deleteStation(t.id),this.$tc("ld-ordo-station.stations.done.delete",0,{name:t.name}))&&(this.removeStation=null)},offerPayload(t){return{typeKey:t.typeKey,name:this.label(t.name).slice(0,80),icon:t.icon||null,kind:t.kind,config:t.config||{}}},accept(t){return this.run(()=>i.saveStation(this.offerPayload(t)),this.$tc("ld-ordo-station.offers.accepted",0,{name:this.label(t.name)}))},acceptAll(){const t=[...this.offers];return this.run(async()=>{for(const a of t)await i.saveStation(this.offerPayload(a))},this.$tc("ld-ordo-station.offers.acceptedAll",t.length,{n:t.length}))}}};export{I as default};
