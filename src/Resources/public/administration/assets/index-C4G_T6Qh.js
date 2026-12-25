import{i as r}from"./insight-api-CXU5rWTN.js";import{n}from"./ld-ordo-DrACa258.js";import{r as k,s as y,l as p,a as u,b,c as _,d as w,e as S,f as $,g as I,N as T,h as f,i as x,j as D,k as E,o as N,G as z}from"./widget-model-vdk0HagP.js";const{Mixin:v}=Shopware,A=6e4,B=15e3,L=12e4,h="Europe/Berlin";function O(){var t,i,s,a;const e=(i=(t=Shopware.Component).getComponentRegistry)==null?void 0:i.call(t);return!!((s=e==null?void 0:e.has)!=null&&s.call(e,"ldd-widget-grid"))&&!!((a=e==null?void 0:e.has)!=null&&a.call(e,"ldd-widget"))}const G={template:`
<ldd-workspace-home v-if="!widgetsAvailable || workspaceId" :workspace-id="workspaceId" />
<ldd-workspace-frame
    v-else
    :route="homeRoute"
    :title="pageTitle"
    icon="regular-home"
    :home="true"
    :home-workspace="null"
    admin-route="sw.dashboard.index"
    @nav="onNav"
>
    <!-- 1.41 W1: eine Suche für alles in der Leiste -->
    <template #search><lo-search /></template>
    <div class="lo-widget-home" :class="[lddDesignClass, { 'is--editing': editing }]">
        <div class="ldd-workspace-frame__head">
            <h1 class="ldd-workspace-frame__heading">{{ pageTitle }}</h1>
            <span class="lo-widget-home__actions">
                <mt-button v-if="editing" variant="secondary" size="small" :disabled="saving" @click="openCatalog">
                    <mt-icon name="regular-plus-xs" size="12px" /> {{ $tc('ld-ordo-insight.widgets.add') }}
                </mt-button>
                <mt-button v-if="editing && page && page.custom" variant="secondary" size="small" :disabled="saving" @click="resetLayout">
                    {{ $tc('ld-ordo-insight.widgets.reset') }}
                </mt-button>
                <mt-button v-if="editing && page && page.mayTemplate" variant="secondary" size="small" :disabled="saving" @click="saveTemplate">
                    {{ $tc('ld-ordo-insight.widgets.saveTemplate') }}
                </mt-button>
                <mt-button v-if="editing && page && page.mayTemplate && page.template" variant="secondary" size="small" :disabled="saving" @click="resetTemplate">
                    {{ $tc('ld-ordo-insight.widgets.resetTemplate') }}
                </mt-button>
                <mt-button :variant="editing ? 'primary' : 'secondary'" size="small" :disabled="saving || !page" @click="toggleEdit">
                    <mt-icon :name="editing ? 'regular-checkmark-xs' : 'regular-pencil-s'" size="12px" />
                    {{ editing ? $tc('ld-ordo-insight.widgets.done') : $tc('ld-ordo-insight.widgets.edit') }}
                </mt-button>
            </span>
        </div>

        <p v-if="editing" class="lo-widget-home__hint">
            {{ $tc('ld-ordo-insight.widgets.editHelp') }}
            <template v-if="page && page.mayTemplate"> {{ templateHelp }}</template>
        </p>

        <mt-empty-state
            v-if="failed"
            :headline="$tc('ld-ordo-insight.widgets.failedTitle')"
            :description="$tc('ld-ordo-insight.widgets.failedText')"
            icon="regular-home"
        />

        <!-- „Boxen verschieben“ (Admin-Design 4.24): Ziehen auch ohne Bearbeiten, über Gruppen hinweg (dann „free“); Rückgängig und
             „Nach Arbeitsplatz ordnen“ macht das Raster und meldet beide Ereignisse. Zwischen drag-start und drag-end wird nicht neu geladen. -->
        <ldd-widget-grid
            v-else
            :items="shownItems"
            :groups="groups"
            :editing="editing"
            :arrangement="arrangement"
            @update:arrangement="onArrangement"
            @update:items="onReorder"
            @drag-start="onDragStart"
            @drag-end="onDragEnd"
        >
            <template #item="{ item }">
                <ldd-widget
                    :widget="item"
                    :editing="editing"
                    :loading="!page || item.fresh"
                    :empty="emptyText(item)"
                    @open="open"
                    @settings="openSettings"
                    @remove="remove"
                    @resize="(size) => resize(item, size)"
                >
                    <template v-if="custom(item)" #default="{ size }">
                        <div v-if="item.kind === 'clock'" class="lo-widget-home__clock">
                            <b class="ldd-widget__value">{{ clock.time }}</b>
                            <span class="ldd-widget__text">{{ clock.date }}</span>
                            <span class="ldd-widget__text">{{ $t('ld-ordo-insight.widgets.week', { week: clock.week }) }}</span>
                        </div>

                        <div v-else-if="item.kind === 'countdown'" class="lo-widget-home__countdown">
                            <template v-if="item.data && item.data.end">
                                <b class="ldd-widget__value">{{ countdownText(item.data.end) }}</b>
                                <span class="ldd-widget__text">{{ $t('ld-ordo-insight.widgets.until', { label: item.data.label, time: item.data.endTime || timeOf(item.data.end) }) }}</span>
                                <span v-if="item.data.weekend" class="ldd-widget__text">
                                    {{ item.data.weekendLabel }}: {{ countdownText(item.data.weekend) }}
                                </span>
                            </template>
                            <p v-else class="ldd-widget__empty">{{ $tc('ld-ordo-insight.widgets.noWorkday') }}</p>
                        </div>

                        <div v-else-if="item.kind === 'weather'" class="lo-widget-home__weather">
                            <template v-if="item.data && item.data.status === 'ok' && item.data.weather">
                                <span class="lo-widget-home__weather-now">
                                    <mt-icon :name="item.data.weather.icon" size="20px" />
                                    <b class="ldd-widget__value">{{ degrees(item.data.weather.temperature) }}</b>
                                </span>
                                <span class="ldd-widget__text">{{ item.data.weather.label }}<template v-if="item.data.place"> · {{ item.data.place }}</template></span>
                                <ul v-if="size !== 's'" class="ldd-widget__rows">
                                    <li v-for="day in item.data.weather.days" :key="day.date">
                                        <span>{{ weekday(day.date) }} · {{ day.label }}</span>
                                        <b>{{ degrees(day.min) }} / {{ degrees(day.max) }}</b>
                                    </li>
                                </ul>
                            </template>
                            <p v-else class="ldd-widget__empty">{{ weatherEmpty(item) }}</p>
                        </div>

                        <div v-else-if="item.kind === 'note'" class="lo-widget-home__note" @click.stop>
                            <textarea
                                :value="item.settings.text || ''"
                                :placeholder="$tc('ld-ordo-insight.widgets.notePlaceholder')"
                                :aria-label="item.label"
                                maxlength="2000"
                                @change="saveNote(item, $event.target.value)"
                            />
                        </div>

                        <!-- A5 „Mein Tag“ (1.39): Meine Aufgaben als Kartenliste, dringendste zuerst -->
                        <lo-my-tasks v-else-if="item.kind === 'mytasks' && !editing" :key="'my-' + loadedAt" :others="otherRows" :workspace-id="null" />
                        <p v-else-if="item.kind === 'mytasks'" class="ldd-muted">{{ item.description }}</p>

                        <form v-else-if="item.kind === 'search'" class="lo-widget-home__search" @submit.prevent="search(item)" @click.stop>
                            <mt-icon name="regular-search" size="14px" />
                            <input
                                v-model="terms[item.id]"
                                type="search"
                                :placeholder="$tc('ld-ordo-insight.widgets.searchPlaceholder')"
                                :aria-label="item.label"
                                :disabled="editing"
                            />
                        </form>
                    </template>
                </ldd-widget>
            </template>
        </ldd-widget-grid>

        <ldd-widget-catalog
            v-if="catalog"
            v-model:open="catalogOpen"
            :widgets="catalog.widgets"
            :areas="catalog.areas"
            :active="activeKeys"
            @add="add"
            @close="catalogOpen = false"
        />

        <ldd-widget-settings
            v-if="settingsItem"
            :widget="settingsItem"
            :item="settingsItem"
            @save="saveSettings"
            @close="settingsItem = null"
        />
    </div>
</ldd-workspace-frame>`,mixins:[v.getByName("ldd-design"),v.getByName("notification")],props:{workspaceId:{type:String,required:!1,default:null}},data(){return{widgetsAvailable:O(),page:null,items:[],nav:null,failed:!1,editing:!1,saving:!1,catalog:null,catalogOpen:!1,settingsItem:null,terms:{},now:new Date,loadedAt:0,timer:null,arrangement:z,draggingSince:0,revision:0,pendingSaves:0,saveQueue:Promise.resolve(),arrangementBefore:null}},computed:{otherRows(){return N(this.items)},homeRoute(){var e;return((e=this.$route)==null?void 0:e.name)||"ld.ordo.home"},pageTitle(){return this.$tc("ld-ordo-insight.widgets.title")},groups(){return E(this.nav,this.$tc("ld-ordo-insight.widgets.groupGeneral"))},shownItems(){return D(this.items,this.groups,this.nav)},templateHelp(){return this.$tc("ld-ordo-insight.widgets.templateHelpOverall")},activeKeys(){return this.items.filter(e=>e.kind!=="station").map(e=>e.key)},german(){var e;return!String(((e=Shopware.Store.get("session"))==null?void 0:e.currentLocale)||"de-DE").startsWith("en")},clock(){const e=this.german?"de-DE":"en-GB";return{time:this.now.toLocaleTimeString(e,{hour:"2-digit",minute:"2-digit",timeZone:h}),date:this.now.toLocaleDateString(e,{weekday:"long",day:"numeric",month:"long",year:"numeric",timeZone:h}),week:x(new Date(this.now.toLocaleString("en-US",{timeZone:h})))}}},watch:{workspaceId(e){this.page=null,this.items=[],this.catalog=null,this.editing=!1,e||this.load()}},created(){this.widgetsAvailable&&(this.workspaceId||this.load(),this.timer=window.setInterval(()=>{this.now=new Date,this.draggingSince&&Date.now()-this.draggingSince>L&&(this.draggingSince=0),!this.workspaceId&&!this.editing&&!this.saving&&!this.draggingSince&&Date.now()-this.loadedAt>A&&document.visibilityState!=="hidden"&&this.load()},B))},beforeUnmount(){window.clearInterval(this.timer)},methods:{load(){this.loadedAt=Date.now();const e=this.workspaceId,t=this.revision;return r.widgets(e).then(i=>{if(e===this.workspaceId){if(t!==this.revision||this.draggingSince){this.loadedAt=0;return}this.failed=!1,this.page=i,this.arrangement=w(i.arrangement),this.items=this.forView(f(i.items||[],this.nav))}}).catch(i=>{e===this.workspaceId&&(this.failed=!this.page,this.page&&this.createNotificationError({message:n(i,this.$tc("ld-ordo-insight.widgets.failedText"))}))})},onNav(e){this.nav=e,this.page&&!this.editing&&!this.draggingSince&&(this.items=this.forView(f(this.page.items||[],e)))},forView(e){return e},custom(e){return["clock","countdown","weather","note","search","mytasks"].includes(e.kind)},emptyText(e){var t;return e.key===T?this.$tc("ld-ordo-insight.widgets.nowEmpty"):((t=e.data)==null?void 0:t.hint)||this.$tc("ld-ordo-insight.widgets.empty")},open(e){e&&!this.editing&&this.$router.push(e).catch(()=>{})},toggleEdit(){if(this.editing){this.editing=!1,this.load();return}this.editing=!0,this.loadCatalog()},loadCatalog(){return this.catalog?Promise.resolve(this.catalog):r.widgetCatalog(this.workspaceId).then(e=>(this.catalog=e,e)).catch(e=>{this.createNotificationError({message:n(e,this.$tc("ld-ordo-insight.widgets.failedText"))})})},openCatalog(){this.loadCatalog().then(()=>{this.catalogOpen=!!this.catalog})},add(e,t){var o;const i=(((o=this.catalog)==null?void 0:o.widgets)||[]).find(d=>d.key===e);if(!i)return;let s={};if(i.kind==="station"){const d=this.items.filter(l=>l.kind==="station").map(l=>{var c;return(c=l.settings)==null?void 0:c.stationId}),m=(this.catalog.stations||[]).find(l=>!d.includes(l.id));if(!m){this.createNotificationInfo({message:this.$tc("ld-ordo-insight.widgets.noStationLeft")});return}s={stationId:m.id}}const a=this.items.length;if(this.items=I(this.items,i,t,s),this.items.length===a)return;const g=this.items[this.items.length-1];this.persist(),i.kind==="station"&&(this.catalogOpen=!1,this.settingsItem=g)},remove(e){this.items=$(this.items,e.id),this.persist()},resize(e,t){this.items=S(this.items,e.id,t),this.persist(!1)},onDragStart(){this.draggingSince=Date.now()},onDragEnd(){this.draggingSince=0},onArrangement(e){this.arrangementBefore===null&&(this.arrangementBefore=this.arrangement),this.arrangement=w(e),this.$nextTick(()=>{if(this.arrangementBefore!==null){const t={items:this.items,arrangement:this.arrangementBefore};this.arrangementBefore=null,this.persist(!1,t)}})},onReorder(e){const t={items:this.items,arrangement:this.arrangementBefore??this.arrangement};this.arrangementBefore=null,this.items=_(this.items,e),this.persist(!1,t)},openSettings(e){this.settingsItem=this.items.find(t=>t.id===e.id)||null},saveSettings({id:e,settings:t}){this.settingsItem=null;const i=this.items.find(s=>s.id===e);this.items=u(this.items,e,t).map(s=>s.id===e&&s.kind==="station"?{...s,id:b(s.key,s.settings),stationId:s.settings.stationId}:s),this.persist((i==null?void 0:i.kind)!=="note")},saveNote(e,t){this.items=u(this.items,e.id,{text:t}).map(i=>i.id===e.id?{...i,fresh:!1}:i),this.persist(!1)},persist(e=!0,t=null){this.revision+=1;const i=this.revision,s=this.workspaceId,a=this.items,g=this.arrangement;this.page&&(this.page={...this.page,items:a,arrangement:g}),this.pendingSaves+=1,this.saving=!0;const o=()=>r.saveWidgetLayout(s,p(a),g).then(()=>(this.page&&(this.page={...this.page,custom:!0}),e?this.load():null)).catch(d=>(this.createNotificationError({message:t?`${this.$tc("ld-ordo-insight.widgets.orderSaveFailed")} ${n(d,"")}`.trim():n(d,this.$tc("ld-ordo-insight.widgets.saveFailed"))}),s!==this.workspaceId?null:t&&i===this.revision?(this.items=t.items,this.arrangement=t.arrangement,this.page&&(this.page={...this.page,items:t.items,arrangement:t.arrangement}),null):t?this.load():null)).finally(()=>{this.pendingSaves-=1,this.saving=this.pendingSaves>0});return this.saveQueue=this.saveQueue.then(o,o),this.saveQueue},resetLayout(){this.saving=!0,r.resetWidgetLayout(this.workspaceId).then(()=>this.load()).then(()=>{this.createNotificationSuccess({message:this.$tc("ld-ordo-insight.widgets.resetDone")})}).catch(e=>{this.createNotificationError({message:n(e,this.$tc("ld-ordo-insight.widgets.saveFailed"))})}).finally(()=>{this.saving=!1})},saveTemplate(){this.saving=!0,r.saveWidgetTemplate(this.workspaceId,p(this.items),this.arrangement).then(()=>this.load()).then(()=>{this.createNotificationSuccess({message:this.templateHelp})}).catch(e=>{this.createNotificationError({message:n(e,this.$tc("ld-ordo-insight.widgets.saveFailed"))})}).finally(()=>{this.saving=!1})},resetTemplate(){this.saving=!0,r.resetWidgetTemplate(this.workspaceId).then(()=>this.load()).then(()=>{this.createNotificationSuccess({message:this.$tc("ld-ordo-insight.widgets.resetTemplateDone")})}).catch(e=>{this.createNotificationError({message:n(e,this.$tc("ld-ordo-insight.widgets.saveFailed"))})}).finally(()=>{this.saving=!1})},search(e){const t=y(this.terms[e.id]);t&&this.open(t)},countdownText(e){return k(e,this.now,this.german)},timeOf(e){return new Date(e).toLocaleTimeString(this.german?"de-DE":"en-GB",{hour:"2-digit",minute:"2-digit",timeZone:h})},weekday(e){return new Date(`${e}T12:00:00Z`).toLocaleDateString(this.german?"de-DE":"en-GB",{weekday:"short",day:"numeric",month:"numeric",timeZone:"UTC"})},degrees(e){return`${Number(e).toLocaleString(this.german?"de-DE":"en-GB",{maximumFractionDigits:1})} °C`},weatherEmpty(e){var i;const t=(i=e.data)==null?void 0:i.status;return this.$tc(t==="setup"?"ld-ordo-insight.widgets.weatherSetup":"ld-ordo-insight.widgets.weatherUnavailable")}}};export{G as default};
