import{i as c}from"./insight-api-AaZO1gua.js";import{y as g}from"./ld-ordo-ByHIDsuz.js";const v="ordo.now";function u(e){return(e||[]).map(t=>({key:t.key,size:String(t.size||"S").toUpperCase(),settings:{...t.settings||{}}}))}function k(e,t={}){return e==="ordo.station"&&t.stationId?`${e}#${t.stationId}`:e}function y(e,t,s=null,i={}){if(!t||t.required)return e;const n=k(t.key,i);if(e.some(o=>o.id===n))return e;const l=String(s||t.size||"S").toUpperCase(),r=(t.sizes||["S"]).map(o=>String(o).toUpperCase());return[...e,{id:n,key:t.key,plugin:t.plugin,area:t.area,label:t.label,description:t.description,kind:t.kind,size:r.includes(l)?l:r[0],sizes:r,required:!1,settings:{...i},settingsSchema:t.settings||[],to:t.to||null,data:null,fresh:!0}]}function b(e,t){return e.filter(s=>s.id!==t||s.required)}function $(e,t,s){const i=String(s||"").toUpperCase();return e.map(n=>n.id===t&&(n.sizes||[]).map(l=>String(l).toUpperCase()).includes(i)?{...n,size:i}:n)}function p(e,t,s){return e.map(i=>i.id===t?{...i,settings:{...i.settings,...s},fresh:!0}:i)}function T(e,t){const s=new Map(e.map(n=>[n.id,n])),i=(t||[]).map(n=>s.get(n.id)).filter(Boolean);return e.forEach(n=>{i.includes(n)||i.push(n)}),[...i.filter(n=>n.required),...i.filter(n=>!n.required)]}function _(e){const t=new Map;return((e==null?void 0:e.workspaces)||[]).forEach(s=>(s.stations||[]).forEach(i=>{t.has(i.id)||t.set(i.id,{count:i.count??null,warn:!!i.warn,to:i.to||null,label:i.label||i.name||"",icon:i.icon||null})})),t}function w(e,t){const s=_(t);return s.size?e.map(i=>{if(i.kind==="station"&&i.stationId){const a=s.get(i.stationId);if(!a)return i;const d=i.data||(a.count===null?null:{value:a.count,format:"number",state:a.warn?"warn":a.count>0?"ok":"muted",rows:[],series:[]});return{...i,to:a.to||i.to,icon:i.icon||a.icon,data:d}}if(i.key!==v||!i.data)return i;const n=(i.data.foreignStations||[]).map(a=>({entry:a,station:s.get(a.id)})).filter(({station:a})=>a&&Number(a.count)>0).map(({entry:a,station:d})=>({label:a.name||d.label,value:Number(d.count),warn:d.warn?1:0,stationId:a.id,to:d.to})),r=[...(i.data.rows||[]).map(a=>{var d;return a.stationId&&((d=s.get(a.stationId))!=null&&d.to)?{...a,to:s.get(a.stationId).to}:a}),...n].sort((a,d)=>+(d.warn>0)-+(a.warn>0)||d.value-a.value),o=r.reduce((a,d)=>a+Number(d.value||0),0),h=r.some(a=>a.warn>0);return{...i,data:{...i.data,rows:r.slice(0,8),value:o,state:h?"warn":o>0?"ok":"muted",hint:o===0&&i.data.hint||null}}}):e}function S(e){const t=new Date(Date.UTC(e.getFullYear(),e.getMonth(),e.getDate())),s=t.getUTCDay()||7;t.setUTCDate(t.getUTCDate()+4-s);const i=new Date(Date.UTC(t.getUTCFullYear(),0,1));return Math.ceil(((t-i)/864e5+1)/7)}function I(e,t,s=!0){if(!e)return null;const i=Math.max(0,Math.floor((new Date(e).getTime()-t.getTime())/6e4));if(i===0)return s?"jetzt":"now";const n=Math.floor(i/1440),l=Math.floor(i%1440/60),r=i%60,o=[];return n&&o.push(s?`${n} ${n===1?"Tag":"Tage"}`:`${n} ${n===1?"day":"days"}`),l&&o.push(s?`${l} Std.`:`${l} h`),!n&&r&&o.push(s?`${r} Min.`:`${r} min`),o.join(" ")}function x(e){const t=String(e||"").trim();return t?/^RT-?\d+$/i.test(t)?{name:"ld.ordo.returns",query:{term:t.toUpperCase()}}:/^AF-?\d+$/i.test(t)?{name:"ld.ordo.inquiries",query:{term:t.toUpperCase()}}:{name:"ld.ordo.list",query:{term:t}}:null}const{Mixin:f}=Shopware,z=6e4,D=15e3,m="Europe/Berlin";function C(){var t,s,i,n;const e=(s=(t=Shopware.Component).getComponentRegistry)==null?void 0:s.call(t);return!!((i=e==null?void 0:e.has)!=null&&i.call(e,"ldd-widget-grid"))&&!!((n=e==null?void 0:e.has)!=null&&n.call(e,"ldd-widget"))}const U={template:`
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
                        <lo-my-tasks v-else-if="item.kind === 'mytasks' && !editing" :key="'my-' + loadedAt" />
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
</ldd-workspace-frame>`,mixins:[f.getByName("ldd-design"),f.getByName("notification")],props:{workspaceId:{type:String,required:!1,default:null}},data(){return{widgetsAvailable:C(),page:null,items:[],nav:null,failed:!1,editing:!1,saving:!1,catalog:null,catalogOpen:!1,settingsItem:null,terms:{},now:new Date,loadedAt:0,timer:null}},computed:{homeRoute(){var e;return((e=this.$route)==null?void 0:e.name)||"ld.ordo.home"},workspace(){var e;return this.workspaceId&&(((e=this.nav)==null?void 0:e.workspaces)||[]).find(t=>t.id===this.workspaceId)||null},pageTitle(){return this.workspace?this.workspace.name:this.$tc("ld-ordo-insight.widgets.title")},templateHelp(){return this.workspace?this.$t("ld-ordo-insight.widgets.templateHelp",{name:this.workspace.name}):this.$tc("ld-ordo-insight.widgets.templateHelpOverall")},activeKeys(){return this.items.filter(e=>e.kind!=="station").map(e=>e.key)},german(){var e;return!String(((e=Shopware.Store.get("session"))==null?void 0:e.currentLocale)||"de-DE").startsWith("en")},clock(){const e=this.german?"de-DE":"en-GB";return{time:this.now.toLocaleTimeString(e,{hour:"2-digit",minute:"2-digit",timeZone:m}),date:this.now.toLocaleDateString(e,{weekday:"long",day:"numeric",month:"long",year:"numeric",timeZone:m}),week:S(new Date(this.now.toLocaleString("en-US",{timeZone:m})))}}},watch:{workspaceId(){this.page=null,this.items=[],this.catalog=null,this.editing=!1,this.load()}},created(){this.widgetsAvailable&&(this.load(),this.timer=window.setInterval(()=>{this.now=new Date,!this.editing&&!this.saving&&Date.now()-this.loadedAt>z&&document.visibilityState!=="hidden"&&this.load()},D))},beforeUnmount(){window.clearInterval(this.timer)},methods:{load(){this.loadedAt=Date.now();const e=this.workspaceId;return c.widgets(e).then(t=>{e===this.workspaceId&&(this.failed=!1,this.page=t,this.items=w(t.items||[],this.nav))}).catch(t=>{e===this.workspaceId&&(this.failed=!this.page,this.page&&this.createNotificationError({message:g(t,this.$tc("ld-ordo-insight.widgets.failedText"))}))})},onNav(e){this.nav=e,this.page&&!this.editing&&(this.items=w(this.page.items||[],e))},custom(e){return["clock","countdown","weather","note","search","mytasks"].includes(e.kind)},emptyText(e){var t;return e.key===v?this.$tc("ld-ordo-insight.widgets.nowEmpty"):((t=e.data)==null?void 0:t.hint)||this.$tc("ld-ordo-insight.widgets.empty")},open(e){e&&!this.editing&&this.$router.push(e).catch(()=>{})},toggleEdit(){if(this.editing){this.editing=!1,this.load();return}this.editing=!0,this.loadCatalog()},loadCatalog(){return this.catalog?Promise.resolve(this.catalog):c.widgetCatalog(this.workspaceId).then(e=>(this.catalog=e,e)).catch(e=>{this.createNotificationError({message:g(e,this.$tc("ld-ordo-insight.widgets.failedText"))})})},openCatalog(){this.loadCatalog().then(()=>{this.catalogOpen=!!this.catalog})},add(e,t){var r;const s=(((r=this.catalog)==null?void 0:r.widgets)||[]).find(o=>o.key===e);if(!s)return;let i={};if(s.kind==="station"){const o=this.items.filter(a=>a.kind==="station").map(a=>{var d;return(d=a.settings)==null?void 0:d.stationId}),h=(this.catalog.stations||[]).find(a=>!o.includes(a.id));if(!h){this.createNotificationInfo({message:this.$tc("ld-ordo-insight.widgets.noStationLeft")});return}i={stationId:h.id}}const n=this.items.length;if(this.items=y(this.items,s,t,i),this.items.length===n)return;const l=this.items[this.items.length-1];this.persist(),s.kind==="station"&&(this.catalogOpen=!1,this.settingsItem=l)},remove(e){this.items=b(this.items,e.id),this.persist()},resize(e,t){this.items=$(this.items,e.id,t),this.persist(!1)},onReorder(e){this.items=T(this.items,e),this.persist(!1)},openSettings(e){this.settingsItem=this.items.find(t=>t.id===e.id)||null},saveSettings({id:e,settings:t}){this.settingsItem=null;const s=this.items.find(i=>i.id===e);this.items=p(this.items,e,t).map(i=>i.id===e&&i.kind==="station"?{...i,id:k(i.key,i.settings),stationId:i.settings.stationId}:i),this.persist((s==null?void 0:s.kind)!=="note")},saveNote(e,t){this.items=p(this.items,e.id,{text:t}).map(s=>s.id===e.id?{...s,fresh:!1}:s),this.persist(!1)},persist(e=!0){return this.saving=!0,c.saveWidgetLayout(this.workspaceId,u(this.items)).then(()=>(this.page&&(this.page={...this.page,custom:!0,items:this.items}),e?this.load():null)).catch(t=>{this.createNotificationError({message:g(t,this.$tc("ld-ordo-insight.widgets.saveFailed"))})}).finally(()=>{this.saving=!1})},resetLayout(){this.saving=!0,c.resetWidgetLayout(this.workspaceId).then(()=>this.load()).then(()=>{this.createNotificationSuccess({message:this.$tc("ld-ordo-insight.widgets.resetDone")})}).catch(e=>{this.createNotificationError({message:g(e,this.$tc("ld-ordo-insight.widgets.saveFailed"))})}).finally(()=>{this.saving=!1})},saveTemplate(){this.saving=!0,c.saveWidgetTemplate(this.workspaceId,u(this.items)).then(()=>this.load()).then(()=>{this.createNotificationSuccess({message:this.templateHelp})}).catch(e=>{this.createNotificationError({message:g(e,this.$tc("ld-ordo-insight.widgets.saveFailed"))})}).finally(()=>{this.saving=!1})},resetTemplate(){this.saving=!0,c.resetWidgetTemplate(this.workspaceId).then(()=>this.load()).then(()=>{this.createNotificationSuccess({message:this.$tc("ld-ordo-insight.widgets.resetTemplateDone")})}).catch(e=>{this.createNotificationError({message:g(e,this.$tc("ld-ordo-insight.widgets.saveFailed"))})}).finally(()=>{this.saving=!1})},search(e){const t=x(this.terms[e.id]);t&&this.open(t)},countdownText(e){return I(e,this.now,this.german)},timeOf(e){return new Date(e).toLocaleTimeString(this.german?"de-DE":"en-GB",{hour:"2-digit",minute:"2-digit",timeZone:m})},weekday(e){return new Date(`${e}T12:00:00Z`).toLocaleDateString(this.german?"de-DE":"en-GB",{weekday:"short",day:"numeric",month:"numeric",timeZone:"UTC"})},degrees(e){return`${Number(e).toLocaleString(this.german?"de-DE":"en-GB",{maximumFractionDigits:1})} °C`},weatherEmpty(e){var s;const t=(s=e.data)==null?void 0:s.status;return this.$tc(t==="setup"?"ld-ordo-insight.widgets.weatherSetup":"ld-ordo-insight.widgets.weatherUnavailable")}}};export{U as default};
