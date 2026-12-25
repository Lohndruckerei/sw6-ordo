import{a as i}from"./station-api-NYGQvmQ0.js";import{n as l,w as c,x as h}from"./ld-ordo-DrACa258.js";import{p,d as f,s as v,a as g,c as b,l as y,b as w}from"./station-model-CHnl2zjp.js";import{b as $,s as k,n as m}from"./rights-model-DU4JxQ5B.js";const{Mixin:u}=Shopware,S=["stations","offers","workspaces","rollen","verschieben","kalender"],x={active:{state:"ok",label:"ld-ordo-station.state.active"},hidden:{state:"warn",label:"ld-ordo-station.state.hidden"},off:{state:"off",label:"ld-ordo-station.state.off"},missing:{state:"err",label:"ld-ordo-station.state.missing"}},R={template:`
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
</ldd-workspace-frame>`,mixins:[u.getByName("notification"),u.getByName("ldd-design")],props:{tab:{type:String,required:!1,default:null}},data(){return{data:null,loading:!1,loadError:null,entries:[],counts:{},saving:!1,editStation:void 0,removeStation:null,hideInstead:null,listOff:null,draft:null,applying:!1,relocating:null}},computed:{canView(){const t=Shopware.Service("acl");return!!(t!=null&&t.can("ld_ordo.setup_view")||t!=null&&t.can("ld_ordo.setup"))},canEdit(){var t,e;return typeof((t=this.data)==null?void 0:t.canEdit)=="boolean"?this.data.canEdit:!!((e=Shopware.Service("acl"))!=null&&e.can("ld_ordo.setup"))},activeTab(){return S.includes(this.tab)?this.tab:"stations"},offers(){return this.data?w({entries:this.entries,stations:this.data.stations,serverOffers:this.data.offers,types:this.data.types}):[]},tabItems(){const t=this.data||{stations:[],workspaces:[]};return[{name:"stations",label:this.$tc("ld-ordo-station.tabs.stations"),icon:"regular-map-marker",count:t.stations.length},{name:"offers",label:this.$tc("ld-ordo-station.tabs.offers"),icon:"regular-lightbulb",count:this.offers.length,warn:this.offers.length>0,warnText:this.$tc("ld-ordo-station.offers.warn")},{name:"workspaces",label:this.$tc("ld-ordo-station.tabs.workspaces"),icon:"regular-layout",count:t.workspaces.length},{name:"rollen",label:this.$tc("ld-ordo-station.tabs.roles"),icon:"regular-users",count:(t.roles||[]).length,warn:m(t.roles),warnText:this.$tc("ld-ordo-station.roles.pending")},{name:"verschieben",label:this.$tc("ld-ordo-station.tabs.move"),icon:"regular-arrows"},{name:"kalender",label:this.$tc("ld-ordo-station.tabs.calendar"),icon:"regular-calendar"}]},relocateOptions(){var e;const t=(e=this.relocating)==null?void 0:e.preview;return t?(t.targets||[]).map(a=>{var o;return{value:a.stationId,title:a.name,meta:(a.workspaceNames||[]).join(", "),tags:[...((o=t.suggestion)==null?void 0:o.stationId)===a.stationId?[this.$tc("ld-ordo-station.relocate.suggestion")]:[],...a.sameType?[this.$tc("ld-ordo-station.relocate.sameType")]:[]]}}):[]},relocateConsequence(){var e,a;const t=(((a=(e=this.relocating)==null?void 0:e.preview)==null?void 0:a.targets)||[]).find(o=>{var s;return o.stationId===((s=this.relocating)==null?void 0:s.toStationId)});return t?this.$tc("ld-ordo-station.relocate.consequence",0,{target:t.name,name:this.relocating.station.name}):this.$tc("ld-ordo-station.relocate.pick")},relocateResultText(){var e;const t=(e=this.relocating)==null?void 0:e.result;return t?t.failed.length?this.$tc("ld-ordo-station.relocate.partial",0,{moved:t.moved,failed:t.failed.length,name:this.relocating.station.name}):this.$tc(t.deactivated?"ld-ordo-station.relocate.doneOff":"ld-ordo-station.relocate.done",t.moved,{count:t.moved,name:this.relocating.station.name}):""}},created(){this.canView&&this.load()},methods:{async load(){this.loading=!0,this.loadError=null;try{const t=await i.setup(),e=c();this.entries=await b(e,t.listWorkspaces,{areaLabel:a=>`ld-ordo.workspace.areas.${a}.tab`,areaIcon:a=>{var o;return(o=h[a])==null?void 0:o.icon}}),this.data=t,this.counts=await y(e,t.stations)}catch(t){this.loadError=l(t,this.$tc("ld-ordo-station.setup.loadError"))}finally{this.loading=!1}},selectTab(t){this.$router.push({name:"ld.ordo.station.setup",params:{tab:t}})},label(t){var e;return t?typeof t=="object"?t[(e=Shopware.Store.get("session"))==null?void 0:e.currentLocale]||t["de-DE"]||Object.values(t)[0]||"":this.$te(t)?this.$tc(t):t:""},pluginLabel(t){const e=`ld-ordo-station.plugins.${t}`;return this.$te(e)?this.$tc(e):t},typeLabel(t){var s,n;const e=p(t.typeKey);if(e){const r=this.entries.find(d=>d.route===e.route&&d.entry===e.entry);return r?this.label(r.label):this.$tc("ld-ordo-station.stations.listMissing")}const a=(((s=this.data)==null?void 0:s.types)||[]).find(r=>r.key===t.typeKey),o=(n=t.config)==null?void 0:n.opusStationIds;return[a?this.label(a.label):t.typeKey,o!=null&&o.length?this.$tc("ld-ordo-station.stations.machines",o.length,{n:o.length}):null].filter(Boolean).join(" · ")},offerTypeLabel(t){var a;if(t.typeKey.startsWith("list:"))return this.$tc("ld-ordo-station.kind.list");const e=(((a=this.data)==null?void 0:a.types)||[]).find(o=>o.key===t.typeKey);return e?this.label(e.label):t.typeKey},typeIcon(t){var e,a;return((a=(((e=this.data)==null?void 0:e.types)||[]).find(o=>o.key===t.typeKey))==null?void 0:a.icon)||"regular-map-marker"},colorValue(t){return/^c[1-4]$/.test(t)?`var(--ldd-${t})`:t==="brand"?"var(--ldd-brand)":t},stateOf(t){return x[g(t)]},countOf(t){return v(t,this.counts)},workspaceNames(t){return t.workspaceIds.map(e=>{var a;return(a=this.data.workspaces.find(o=>o.id===e))==null?void 0:a.name}).filter(Boolean).join(", ")},openStation(t){this.editStation=t},addWorkspace(){this.draft={id:null,name:"",icon:"regular-layout",active:!0,stationIds:[],roles:[]}},async onSaved(){var e;this.draft=null,this.editStation=void 0,await this.load(),this.data&&m(this.data.roles)&&await this.applyRights(!1);const t=c();typeof(t==null?void 0:t.reloadStations)=="function"?t.reloadStations():(e=t==null?void 0:t.refresh)==null||e.call(t)},async applyRights(t){if(this.data){this.applying=!0;try{const{expansion:e,required:a}=$(Shopware.Service("privileges"),k(this.data.stations)),s=((await i.applyRoles({expansion:e,required:a})).roles||[]).filter(n=>n.added.length||n.removed.length);(t||s.length)&&this.createNotificationSuccess({message:s.length?this.$tc("ld-ordo-station.roles.applied",s.length,{n:s.length,names:s.map(n=>n.name).join(", ")}):this.$tc("ld-ordo-station.roles.appliedNothing")}),this.data={...this.data,...await i.setup()}}catch(e){this.createNotificationError({message:l(e,this.$tc("ld-ordo-station.roles.applyError"))})}finally{this.applying=!1}}},async run(t,e){this.saving=!0;try{return await t(),e&&this.createNotificationSuccess({message:e}),await this.onSaved(),!0}catch(a){return this.createNotificationError({message:l(a,this.$tc("ld-ordo-station.setup.saveError"))}),!1}finally{this.saving=!1}},setState(t,e){return this.run(()=>i.stationState(t.id,e),this.$tc(`ld-ordo-station.stations.done.${e}`,0,{name:t.name}))},async deactivate(t){if(p(t.typeKey)){this.listOff=t;return}const e=this.countOf(t),a=f(t,e);if(!((a==="hide"||a==="unknown")&&await this.openRelocate(t))){if(a==="hide"||a==="unknown"){this.hideInstead={station:t,text:a==="hide"?this.$tc("ld-ordo-station.stations.notEmptyText",e.count,{name:t.name,n:e.count}):this.$tc("ld-ordo-station.stations.unknownCountText",0,{name:t.name})};return}this.saving=!0;try{await i.stationState(t.id,"deactivate",a==="deactivate"?e.count:null),this.createNotificationSuccess({message:this.$tc("ld-ordo-station.stations.done.deactivate",0,{name:t.name})}),await this.onSaved()}catch(o){if(this.saving=!1,await this.openRelocate(t))return;this.hideInstead={station:t,text:l(o,this.$tc("ld-ordo-station.setup.saveError"))}}finally{this.saving=!1}}},async deactivateList(){const t=this.listOff;await this.run(()=>i.stationState(t.id,"deactivate"),this.$tc("ld-ordo-station.stations.done.deactivate",0,{name:t.name}))&&(this.listOff=null)},async openRelocate(t){var a;if(!this.canEdit)return!1;let e;try{e=await i.relocatePreview(t.id)}catch{return!1}return!e||!Number(e.count)&&!(e.items||[]).length?!1:(this.relocating={station:t,preview:{count:Number(e.count)||(e.items||[]).length,items:e.items||[],targets:e.targets||[],suggestion:e.suggestion||null},toStationId:((a=e.suggestion)==null?void 0:a.stationId)||null,text:"",result:null},!0)},async runRelocate(){const t=this.relocating;if(!(!(t!=null&&t.toStationId)||this.saving)){this.saving=!0;try{const e=await i.relocate(t.station.id,{toStationId:t.toStationId,...t.text.trim()?{text:t.text.trim()}:{},deactivate:!0});t.result={moved:Number((e==null?void 0:e.moved)||0),failed:(e==null?void 0:e.failed)||[],deactivated:!!(e!=null&&e.deactivated)},await this.onSaved()}catch(e){this.createNotificationError({message:l(e,this.$tc("ld-ordo-station.setup.saveError"))})}finally{this.saving=!1}}},closeRelocate(){this.saving||(this.relocating=null)},async hideFromRelocate(){const{station:t}=this.relocating;this.relocating=null,await this.setState(t,"hide")},itemLabel(t){var a,o;const e=(((o=(a=this.relocating)==null?void 0:a.preview)==null?void 0:o.items)||[]).find(s=>s.positionId===t);return(e==null?void 0:e.positionNumber)||t},async hideFromDialog(){const{station:t}=this.hideInstead;this.hideInstead=null,await this.setState(t,"hide")},async deleteStation(){const t=this.removeStation;await this.run(()=>i.deleteStation(t.id),this.$tc("ld-ordo-station.stations.done.delete",0,{name:t.name}))&&(this.removeStation=null)},offerPayload(t){return{typeKey:t.typeKey,name:this.label(t.name).slice(0,80),icon:t.icon||null,kind:t.kind,config:t.config||{}}},accept(t){return this.run(()=>i.saveStation(this.offerPayload(t)),this.$tc("ld-ordo-station.offers.accepted",0,{name:this.label(t.name)}))},acceptAll(){const t=[...this.offers];return this.run(async()=>{for(const e of t)await i.saveStation(this.offerPayload(e))},this.$tc("ld-ordo-station.offers.acceptedAll",t.length,{n:t.length}))}}};export{R as default};
