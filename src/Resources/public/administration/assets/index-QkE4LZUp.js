import{i as a}from"./insight-api-DjNF3N8h.js";import{y as d}from"./ld-ordo-D0lmn29b.js";import{r as v,s as k,l as c,a as p,b as y,c as b,d as _,e as $,f as I,N as T,g as w,i as x,h as S,j as N,o as E}from"./widget-model-CHsN5G-8.js";const{Mixin:u}=Shopware,D=6e4,z=15e3,l="Europe/Berlin";function L(){var t,i,s,o;const e=(i=(t=Shopware.Component).getComponentRegistry)==null?void 0:i.call(t);return!!((s=e==null?void 0:e.has)!=null&&s.call(e,"ldd-widget-grid"))&&!!((o=e==null?void 0:e.has)!=null&&o.call(e,"ldd-widget"))}const A={template:`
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

        <ldd-widget-grid v-else :items="shownItems" :groups="groups" :editing="editing" @update:items="onReorder">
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
</ldd-workspace-frame>`,mixins:[u.getByName("ldd-design"),u.getByName("notification")],props:{workspaceId:{type:String,required:!1,default:null}},data(){return{widgetsAvailable:L(),page:null,items:[],nav:null,failed:!1,editing:!1,saving:!1,catalog:null,catalogOpen:!1,settingsItem:null,terms:{},now:new Date,loadedAt:0,timer:null}},computed:{otherRows(){return E(this.items)},homeRoute(){var e;return((e=this.$route)==null?void 0:e.name)||"ld.ordo.home"},pageTitle(){return this.$tc("ld-ordo-insight.widgets.title")},groups(){return N(this.nav,this.$tc("ld-ordo-insight.widgets.groupGeneral"))},shownItems(){return S(this.items,this.groups,this.nav)},templateHelp(){return this.$tc("ld-ordo-insight.widgets.templateHelpOverall")},activeKeys(){return this.items.filter(e=>e.kind!=="station").map(e=>e.key)},german(){var e;return!String(((e=Shopware.Store.get("session"))==null?void 0:e.currentLocale)||"de-DE").startsWith("en")},clock(){const e=this.german?"de-DE":"en-GB";return{time:this.now.toLocaleTimeString(e,{hour:"2-digit",minute:"2-digit",timeZone:l}),date:this.now.toLocaleDateString(e,{weekday:"long",day:"numeric",month:"long",year:"numeric",timeZone:l}),week:x(new Date(this.now.toLocaleString("en-US",{timeZone:l})))}}},watch:{workspaceId(e){this.page=null,this.items=[],this.catalog=null,this.editing=!1,e||this.load()}},created(){this.widgetsAvailable&&(this.workspaceId||this.load(),this.timer=window.setInterval(()=>{this.now=new Date,!this.workspaceId&&!this.editing&&!this.saving&&Date.now()-this.loadedAt>D&&document.visibilityState!=="hidden"&&this.load()},z))},beforeUnmount(){window.clearInterval(this.timer)},methods:{load(){this.loadedAt=Date.now();const e=this.workspaceId;return a.widgets(e).then(t=>{e===this.workspaceId&&(this.failed=!1,this.page=t,this.items=this.forView(w(t.items||[],this.nav)))}).catch(t=>{e===this.workspaceId&&(this.failed=!this.page,this.page&&this.createNotificationError({message:d(t,this.$tc("ld-ordo-insight.widgets.failedText"))}))})},onNav(e){this.nav=e,this.page&&!this.editing&&(this.items=this.forView(w(this.page.items||[],e)))},forView(e){return e},custom(e){return["clock","countdown","weather","note","search","mytasks"].includes(e.kind)},emptyText(e){var t;return e.key===T?this.$tc("ld-ordo-insight.widgets.nowEmpty"):((t=e.data)==null?void 0:t.hint)||this.$tc("ld-ordo-insight.widgets.empty")},open(e){e&&!this.editing&&this.$router.push(e).catch(()=>{})},toggleEdit(){if(this.editing){this.editing=!1,this.load();return}this.editing=!0,this.loadCatalog()},loadCatalog(){return this.catalog?Promise.resolve(this.catalog):a.widgetCatalog(this.workspaceId).then(e=>(this.catalog=e,e)).catch(e=>{this.createNotificationError({message:d(e,this.$tc("ld-ordo-insight.widgets.failedText"))})})},openCatalog(){this.loadCatalog().then(()=>{this.catalogOpen=!!this.catalog})},add(e,t){var h;const i=(((h=this.catalog)==null?void 0:h.widgets)||[]).find(r=>r.key===e);if(!i)return;let s={};if(i.kind==="station"){const r=this.items.filter(n=>n.kind==="station").map(n=>{var m;return(m=n.settings)==null?void 0:m.stationId}),g=(this.catalog.stations||[]).find(n=>!r.includes(n.id));if(!g){this.createNotificationInfo({message:this.$tc("ld-ordo-insight.widgets.noStationLeft")});return}s={stationId:g.id}}const o=this.items.length;if(this.items=I(this.items,i,t,s),this.items.length===o)return;const f=this.items[this.items.length-1];this.persist(),i.kind==="station"&&(this.catalogOpen=!1,this.settingsItem=f)},remove(e){this.items=$(this.items,e.id),this.persist()},resize(e,t){this.items=_(this.items,e.id,t),this.persist(!1)},onReorder(e){this.items=b(this.items,e),this.persist(!1)},openSettings(e){this.settingsItem=this.items.find(t=>t.id===e.id)||null},saveSettings({id:e,settings:t}){this.settingsItem=null;const i=this.items.find(s=>s.id===e);this.items=p(this.items,e,t).map(s=>s.id===e&&s.kind==="station"?{...s,id:y(s.key,s.settings),stationId:s.settings.stationId}:s),this.persist((i==null?void 0:i.kind)!=="note")},saveNote(e,t){this.items=p(this.items,e.id,{text:t}).map(i=>i.id===e.id?{...i,fresh:!1}:i),this.persist(!1)},persist(e=!0){return this.saving=!0,a.saveWidgetLayout(this.workspaceId,c(this.items)).then(()=>(this.page&&(this.page={...this.page,custom:!0,items:this.items}),e?this.load():null)).catch(t=>{this.createNotificationError({message:d(t,this.$tc("ld-ordo-insight.widgets.saveFailed"))})}).finally(()=>{this.saving=!1})},resetLayout(){this.saving=!0,a.resetWidgetLayout(this.workspaceId).then(()=>this.load()).then(()=>{this.createNotificationSuccess({message:this.$tc("ld-ordo-insight.widgets.resetDone")})}).catch(e=>{this.createNotificationError({message:d(e,this.$tc("ld-ordo-insight.widgets.saveFailed"))})}).finally(()=>{this.saving=!1})},saveTemplate(){this.saving=!0,a.saveWidgetTemplate(this.workspaceId,c(this.items)).then(()=>this.load()).then(()=>{this.createNotificationSuccess({message:this.templateHelp})}).catch(e=>{this.createNotificationError({message:d(e,this.$tc("ld-ordo-insight.widgets.saveFailed"))})}).finally(()=>{this.saving=!1})},resetTemplate(){this.saving=!0,a.resetWidgetTemplate(this.workspaceId).then(()=>this.load()).then(()=>{this.createNotificationSuccess({message:this.$tc("ld-ordo-insight.widgets.resetTemplateDone")})}).catch(e=>{this.createNotificationError({message:d(e,this.$tc("ld-ordo-insight.widgets.saveFailed"))})}).finally(()=>{this.saving=!1})},search(e){const t=k(this.terms[e.id]);t&&this.open(t)},countdownText(e){return v(e,this.now,this.german)},timeOf(e){return new Date(e).toLocaleTimeString(this.german?"de-DE":"en-GB",{hour:"2-digit",minute:"2-digit",timeZone:l})},weekday(e){return new Date(`${e}T12:00:00Z`).toLocaleDateString(this.german?"de-DE":"en-GB",{weekday:"short",day:"numeric",month:"numeric",timeZone:"UTC"})},degrees(e){return`${Number(e).toLocaleString(this.german?"de-DE":"en-GB",{maximumFractionDigits:1})} °C`},weatherEmpty(e){var i;const t=(i=e.data)==null?void 0:i.status;return this.$tc(t==="setup"?"ld-ordo-insight.widgets.weatherSetup":"ld-ordo-insight.widgets.weatherUnavailable")}}};export{A as default};
