import{i as c}from"./insight-api-J7QfdF0q.js";import{y as g}from"./ld-ordo-BPqMzZDr.js";const u="ordo.now";function p(e){return(e||[]).map(t=>({key:t.key,size:String(t.size||"S").toUpperCase(),settings:{...t.settings||{}}}))}function k(e,t={}){return e==="ordo.station"&&t.stationId?`${e}#${t.stationId}`:e}function y(e,t,s=null,i={}){if(!t||t.required)return e;const n=k(t.key,i);if(e.some(r=>r.id===n))return e;const d=String(s||t.size||"S").toUpperCase(),l=(t.sizes||["S"]).map(r=>String(r).toUpperCase());return[...e,{id:n,key:t.key,plugin:t.plugin,area:t.area,label:t.label,description:t.description,kind:t.kind,size:l.includes(d)?d:l[0],sizes:l,required:!1,settings:{...i},settingsSchema:t.settings||[],to:t.to||null,data:null,fresh:!0}]}function b(e,t){return e.filter(s=>s.id!==t||s.required)}function $(e,t,s){const i=String(s||"").toUpperCase();return e.map(n=>n.id===t&&(n.sizes||[]).map(d=>String(d).toUpperCase()).includes(i)?{...n,size:i}:n)}function w(e,t,s){return e.map(i=>i.id===t?{...i,settings:{...i.settings,...s},fresh:!0}:i)}function T(e,t){const s=new Map(e.map(n=>[n.id,n])),i=(t||[]).map(n=>s.get(n.id)).filter(Boolean);return e.forEach(n=>{i.includes(n)||i.push(n)}),[...i.filter(n=>n.required),...i.filter(n=>!n.required)]}function _(e){const t=new Map;return((e==null?void 0:e.workspaces)||[]).forEach(s=>(s.stations||[]).forEach(i=>{t.has(i.id)||t.set(i.id,{count:i.count??null,warn:!i.info&&!!i.warn,info:!!i.info,to:i.to||null,label:i.label||i.name||"",icon:i.icon||null})})),t}function f(e,t){const s=_(t);return s.size?e.map(i=>{if(i.kind==="station"&&i.stationId){const a=s.get(i.stationId);if(!a)return i;const o=i.data||(a.count===null?null:{value:a.count,format:"number",state:!a.info&&a.warn?"warn":a.count>0&&!a.info?"ok":"muted",rows:[],series:[]});return{...i,to:a.to||i.to,icon:i.icon||a.icon,data:o}}if(i.key!==u||!i.data)return i;const n=(i.data.foreignStations||[]).map(a=>({entry:a,station:s.get(a.id)})).filter(({station:a})=>a&&!a.info&&Number(a.count)>0).map(({entry:a,station:o})=>({label:a.name||o.label,value:Number(o.count),warn:o.warn?1:0,stationId:a.id,to:o.to})),l=[...(i.data.rows||[]).map(a=>{var o;return a.stationId&&((o=s.get(a.stationId))!=null&&o.to)?{...a,to:s.get(a.stationId).to}:a}),...n].sort((a,o)=>+(o.warn>0)-+(a.warn>0)||o.value-a.value),r=l.reduce((a,o)=>a+Number(o.value||0),0),h=l.some(a=>a.warn>0);return{...i,data:{...i.data,rows:l.slice(0,8),value:r,state:h?"warn":r>0?"ok":"muted",hint:r===0&&i.data.hint||null}}}):e}function I(e){var i,n;const t=(e||[]).find(d=>d.key===u),s=new Set((((i=t==null?void 0:t.data)==null?void 0:i.foreignStations)||[]).map(d=>d.id));return(((n=t==null?void 0:t.data)==null?void 0:n.rows)||[]).filter(d=>Number(d.value)>0&&(!d.stationId||s.has(d.stationId)))}function S(e){const t=new Date(Date.UTC(e.getFullYear(),e.getMonth(),e.getDate())),s=t.getUTCDay()||7;t.setUTCDate(t.getUTCDate()+4-s);const i=new Date(Date.UTC(t.getUTCFullYear(),0,1));return Math.ceil(((t-i)/864e5+1)/7)}function x(e,t,s=!0){if(!e)return null;const i=Math.max(0,Math.floor((new Date(e).getTime()-t.getTime())/6e4));if(i===0)return s?"jetzt":"now";const n=Math.floor(i/1440),d=Math.floor(i%1440/60),l=i%60,r=[];return n&&r.push(s?`${n} ${n===1?"Tag":"Tage"}`:`${n} ${n===1?"day":"days"}`),d&&r.push(s?`${d} Std.`:`${d} h`),!n&&l&&r.push(s?`${l} Min.`:`${l} min`),r.join(" ")}function z(e){const t=String(e||"").trim();return t?/^RT-?\d+$/i.test(t)?{name:"ld.ordo.returns",query:{term:t.toUpperCase()}}:/^AF-?\d+$/i.test(t)?{name:"ld.ordo.inquiries",query:{term:t.toUpperCase()}}:{name:"ld.ordo.list",query:{term:t}}:null}const{Mixin:v}=Shopware,D=6e4,N=15e3,m="Europe/Berlin";function C(){var t,s,i,n;const e=(s=(t=Shopware.Component).getComponentRegistry)==null?void 0:s.call(t);return!!((i=e==null?void 0:e.has)!=null&&i.call(e,"ldd-widget-grid"))&&!!((n=e==null?void 0:e.has)!=null&&n.call(e,"ldd-widget"))}const U={template:`
<ldd-workspace-home v-if="!widgetsAvailable" :workspace-id="workspaceId" />
<ldd-workspace-frame
    v-else
    :route="homeRoute"
    :title="pageTitle"
    icon="regular-home"
    :home="true"
    :home-workspace="workspaceId"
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

        <!-- Volltest 2 A-7: fremde Startseite = Zahlen dieses Arbeitsplatzes, ohne „Meine Aufgaben“ -->
        <mt-banner v-if="viewOnly && !editing" variant="info" class="lo-widget-home__view">
            {{ $t('ld-ordo-insight.widgets.viewOnly', { name: pageTitle }) }}
        </mt-banner>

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

        <ldd-widget-grid v-else :items="items" :editing="editing" @update:items="onReorder">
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
                        <lo-my-tasks v-else-if="item.kind === 'mytasks' && !editing && !viewOnly" :key="'my-' + loadedAt" :others="otherRows" :workspace-id="workspaceId" />
                        <p v-else-if="item.kind === 'mytasks' && viewOnly" class="ldd-muted">{{ $tc('ld-ordo-insight.widgets.viewOnlyTasks') }}</p>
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
</ldd-workspace-frame>`,mixins:[v.getByName("ldd-design"),v.getByName("notification")],props:{workspaceId:{type:String,required:!1,default:null}},data(){return{widgetsAvailable:C(),page:null,items:[],nav:null,failed:!1,editing:!1,saving:!1,catalog:null,catalogOpen:!1,settingsItem:null,terms:{},now:new Date,loadedAt:0,timer:null}},computed:{otherRows(){return I(this.items)},homeRoute(){var e;return((e=this.$route)==null?void 0:e.name)||"ld.ordo.home"},workspace(){var e;return this.workspaceId&&(((e=this.nav)==null?void 0:e.workspaces)||[]).find(t=>t.id===this.workspaceId)||null},pageTitle(){var t,s;const e=((t=this.workspace)==null?void 0:t.name)||((s=this.page)==null?void 0:s.workspaceName);return this.workspaceId&&e?e:this.$tc("ld-ordo-insight.widgets.title")},viewOnly(){var e,t;return!!this.workspaceId&&(((e=this.page)==null?void 0:e.mode)==="view"||((t=this.workspace)==null?void 0:t.mode)==="view")},templateHelp(){return this.workspace?this.$t("ld-ordo-insight.widgets.templateHelp",{name:this.workspace.name}):this.$tc("ld-ordo-insight.widgets.templateHelpOverall")},activeKeys(){return this.items.filter(e=>e.kind!=="station").map(e=>e.key)},german(){var e;return!String(((e=Shopware.Store.get("session"))==null?void 0:e.currentLocale)||"de-DE").startsWith("en")},clock(){const e=this.german?"de-DE":"en-GB";return{time:this.now.toLocaleTimeString(e,{hour:"2-digit",minute:"2-digit",timeZone:m}),date:this.now.toLocaleDateString(e,{weekday:"long",day:"numeric",month:"long",year:"numeric",timeZone:m}),week:S(new Date(this.now.toLocaleString("en-US",{timeZone:m})))}}},watch:{workspaceId(){this.page=null,this.items=[],this.catalog=null,this.editing=!1,this.load()}},created(){this.widgetsAvailable&&(this.load(),this.timer=window.setInterval(()=>{this.now=new Date,!this.editing&&!this.saving&&Date.now()-this.loadedAt>D&&document.visibilityState!=="hidden"&&this.load()},N))},beforeUnmount(){window.clearInterval(this.timer)},methods:{load(){this.loadedAt=Date.now();const e=this.workspaceId;return c.widgets(e).then(t=>{e===this.workspaceId&&(this.failed=!1,this.page=t,this.items=this.forView(f(t.items||[],this.nav)))}).catch(t=>{e===this.workspaceId&&(this.failed=!this.page,this.page&&this.createNotificationError({message:g(t,this.$tc("ld-ordo-insight.widgets.failedText"))}))})},onNav(e){this.nav=e,this.page&&!this.editing&&(this.items=this.forView(f(this.page.items||[],e)))},forView(e){return this.viewOnly?e.map(t=>t.data?{...t,data:{...t.data,state:"muted"}}:t):e},custom(e){return["clock","countdown","weather","note","search","mytasks"].includes(e.kind)},emptyText(e){var t;return e.key===u?this.$tc("ld-ordo-insight.widgets.nowEmpty"):((t=e.data)==null?void 0:t.hint)||this.$tc("ld-ordo-insight.widgets.empty")},open(e){e&&!this.editing&&this.$router.push(e).catch(()=>{})},toggleEdit(){if(this.editing){this.editing=!1,this.load();return}this.editing=!0,this.loadCatalog()},loadCatalog(){return this.catalog?Promise.resolve(this.catalog):c.widgetCatalog(this.workspaceId).then(e=>(this.catalog=e,e)).catch(e=>{this.createNotificationError({message:g(e,this.$tc("ld-ordo-insight.widgets.failedText"))})})},openCatalog(){this.loadCatalog().then(()=>{this.catalogOpen=!!this.catalog})},add(e,t){var l;const s=(((l=this.catalog)==null?void 0:l.widgets)||[]).find(r=>r.key===e);if(!s)return;let i={};if(s.kind==="station"){const r=this.items.filter(a=>a.kind==="station").map(a=>{var o;return(o=a.settings)==null?void 0:o.stationId}),h=(this.catalog.stations||[]).find(a=>!r.includes(a.id));if(!h){this.createNotificationInfo({message:this.$tc("ld-ordo-insight.widgets.noStationLeft")});return}i={stationId:h.id}}const n=this.items.length;if(this.items=y(this.items,s,t,i),this.items.length===n)return;const d=this.items[this.items.length-1];this.persist(),s.kind==="station"&&(this.catalogOpen=!1,this.settingsItem=d)},remove(e){this.items=b(this.items,e.id),this.persist()},resize(e,t){this.items=$(this.items,e.id,t),this.persist(!1)},onReorder(e){this.items=T(this.items,e),this.persist(!1)},openSettings(e){this.settingsItem=this.items.find(t=>t.id===e.id)||null},saveSettings({id:e,settings:t}){this.settingsItem=null;const s=this.items.find(i=>i.id===e);this.items=w(this.items,e,t).map(i=>i.id===e&&i.kind==="station"?{...i,id:k(i.key,i.settings),stationId:i.settings.stationId}:i),this.persist((s==null?void 0:s.kind)!=="note")},saveNote(e,t){this.items=w(this.items,e.id,{text:t}).map(s=>s.id===e.id?{...s,fresh:!1}:s),this.persist(!1)},persist(e=!0){return this.saving=!0,c.saveWidgetLayout(this.workspaceId,p(this.items)).then(()=>(this.page&&(this.page={...this.page,custom:!0,items:this.items}),e?this.load():null)).catch(t=>{this.createNotificationError({message:g(t,this.$tc("ld-ordo-insight.widgets.saveFailed"))})}).finally(()=>{this.saving=!1})},resetLayout(){this.saving=!0,c.resetWidgetLayout(this.workspaceId).then(()=>this.load()).then(()=>{this.createNotificationSuccess({message:this.$tc("ld-ordo-insight.widgets.resetDone")})}).catch(e=>{this.createNotificationError({message:g(e,this.$tc("ld-ordo-insight.widgets.saveFailed"))})}).finally(()=>{this.saving=!1})},saveTemplate(){this.saving=!0,c.saveWidgetTemplate(this.workspaceId,p(this.items)).then(()=>this.load()).then(()=>{this.createNotificationSuccess({message:this.templateHelp})}).catch(e=>{this.createNotificationError({message:g(e,this.$tc("ld-ordo-insight.widgets.saveFailed"))})}).finally(()=>{this.saving=!1})},resetTemplate(){this.saving=!0,c.resetWidgetTemplate(this.workspaceId).then(()=>this.load()).then(()=>{this.createNotificationSuccess({message:this.$tc("ld-ordo-insight.widgets.resetTemplateDone")})}).catch(e=>{this.createNotificationError({message:g(e,this.$tc("ld-ordo-insight.widgets.saveFailed"))})}).finally(()=>{this.saving=!1})},search(e){const t=z(this.terms[e.id]);t&&this.open(t)},countdownText(e){return x(e,this.now,this.german)},timeOf(e){return new Date(e).toLocaleTimeString(this.german?"de-DE":"en-GB",{hour:"2-digit",minute:"2-digit",timeZone:m})},weekday(e){return new Date(`${e}T12:00:00Z`).toLocaleDateString(this.german?"de-DE":"en-GB",{weekday:"short",day:"numeric",month:"numeric",timeZone:"UTC"})},degrees(e){return`${Number(e).toLocaleString(this.german?"de-DE":"en-GB",{maximumFractionDigits:1})} °C`},weatherEmpty(e){var s;const t=(s=e.data)==null?void 0:s.status;return this.$tc(t==="setup"?"ld-ordo-insight.widgets.weatherSetup":"ld-ordo-insight.widgets.weatherUnavailable")}}};export{U as default};
