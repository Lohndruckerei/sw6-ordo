import{i as g}from"./insight-api-YelG2LRr.js";import{y as h}from"./ld-ordo-cxh2G_aS.js";const u="ordo.now";function w(t){return(t||[]).map(e=>({key:e.key,size:String(e.size||"S").toUpperCase(),settings:{...e.settings||{}}}))}function y(t,e={}){return t==="ordo.station"&&e.stationId?`${t}#${e.stationId}`:t}function I(t,e,s=null,i={}){if(!e||e.required)return t;const n=y(e.key,i);if(t.some(l=>l.id===n))return t;const d=String(s||e.size||"S").toUpperCase(),r=(e.sizes||["S"]).map(l=>String(l).toUpperCase());return[...t,{id:n,key:e.key,plugin:e.plugin,area:e.area,label:e.label,description:e.description,kind:e.kind,size:r.includes(d)?d:r[0],sizes:r,required:!1,settings:{...i},settingsSchema:e.settings||[],to:e.to||null,data:null,fresh:!0}]}function $(t,e){return t.filter(s=>s.id!==e||s.required)}function S(t,e,s){const i=String(s||"").toUpperCase();return t.map(n=>n.id===e&&(n.sizes||[]).map(d=>String(d).toUpperCase()).includes(i)?{...n,size:i}:n)}function f(t,e,s){return t.map(i=>i.id===e?{...i,settings:{...i.settings,...s},fresh:!0}:i)}function _(t,e){const s=new Map(t.map(n=>[n.id,n])),i=(e||[]).map(n=>s.get(n.id)).filter(Boolean);return t.forEach(n=>{i.includes(n)||i.push(n)}),[...i.filter(n=>n.required),...i.filter(n=>!n.required)]}function T(t){const e=new Map;return((t==null?void 0:t.workspaces)||[]).forEach(s=>(s.stations||[]).forEach(i=>{e.has(i.id)||e.set(i.id,{count:i.count??null,warn:!i.info&&!!i.warn,info:!!i.info,to:i.to||null,label:i.label||i.name||"",icon:i.icon||null})})),e}function v(t,e){const s=T(e);return s.size?t.map(i=>{if(i.kind==="station"&&i.stationId){const a=s.get(i.stationId);if(!a)return i;const o=i.data||(a.count===null?null:{value:a.count,format:"number",state:!a.info&&a.warn?"warn":a.count>0&&!a.info?"ok":"muted",rows:[],series:[]});return{...i,to:a.to||i.to,icon:i.icon||a.icon,data:o}}if(i.key!==u||!i.data)return i;const n=(i.data.foreignStations||[]).map(a=>({entry:a,station:s.get(a.id)})).filter(({station:a})=>a&&!a.info&&Number(a.count)>0).map(({entry:a,station:o})=>({label:a.name||o.label,value:Number(o.count),warn:o.warn?1:0,stationId:a.id,to:o.to})),r=[...(i.data.rows||[]).map(a=>{var o;return a.stationId&&((o=s.get(a.stationId))!=null&&o.to)?{...a,to:s.get(a.stationId).to}:a}),...n].sort((a,o)=>+(o.warn>0)-+(a.warn>0)||o.value-a.value),l=r.reduce((a,o)=>a+Number(o.value||0),0),c=r.some(a=>a.warn>0);return{...i,data:{...i.data,rows:r.slice(0,8),value:l,state:c?"warn":l>0?"ok":"muted",hint:l===0&&i.data.hint||null}}}):t}function x(t){var i,n;const e=(t||[]).find(d=>d.key===u),s=new Set((((i=e==null?void 0:e.data)==null?void 0:i.foreignStations)||[]).map(d=>d.id));return(((n=e==null?void 0:e.data)==null?void 0:n.rows)||[]).filter(d=>Number(d.value)>0&&(!d.stationId||s.has(d.stationId)))}const b="general";function z(t,e){const s=((t==null?void 0:t.workspaces)||[]).filter(i=>i.mode!=="view"&&i.id);return s.length?[...s.map(i=>({id:i.id,title:i.name||i.label||"",icon:i.icon||null})),{id:b,title:e,icon:null}]:[]}function D(t,e,s=null){if(!(e!=null&&e.length))return t;const i=new Set(e.map(d=>d.id)),n=new Map;return((s==null?void 0:s.workspaces)||[]).forEach(d=>(d.stations||[]).forEach(r=>{i.has(d.id)&&!n.has(r.id)&&n.set(r.id,d.id)})),(t||[]).map(d=>{var c,a,o;if(d.required)return{...d,group:null};const l=[d.workspaceId,(a=(c=d.to)==null?void 0:c.query)==null?void 0:a.ws,n.get(d.stationId||((o=d.settings)==null?void 0:o.stationId))].find(p=>p&&i.has(p))||b;return{...d,group:l}})}function E(t){const e=new Date(Date.UTC(t.getFullYear(),t.getMonth(),t.getDate())),s=e.getUTCDay()||7;e.setUTCDate(e.getUTCDate()+4-s);const i=new Date(Date.UTC(e.getUTCFullYear(),0,1));return Math.ceil(((e-i)/864e5+1)/7)}function N(t,e,s=!0){if(!t)return null;const i=Math.max(0,Math.floor((new Date(t).getTime()-e.getTime())/6e4));if(i===0)return s?"jetzt":"now";const n=Math.floor(i/1440),d=Math.floor(i%1440/60),r=i%60,l=[];return n&&l.push(s?`${n} ${n===1?"Tag":"Tage"}`:`${n} ${n===1?"day":"days"}`),d&&l.push(s?`${d} Std.`:`${d} h`),!n&&r&&l.push(s?`${r} Min.`:`${r} min`),l.join(" ")}function C(t){const e=String(t||"").trim();return e?/^RT-?\d+$/i.test(e)?{name:"ld.ordo.returns",query:{term:e.toUpperCase()}}:/^AF-?\d+$/i.test(e)?{name:"ld.ordo.inquiries",query:{term:e.toUpperCase()}}:{name:"ld.ordo.list",query:{term:e}}:null}const{Mixin:k}=Shopware,U=6e4,L=15e3,m="Europe/Berlin";function M(){var e,s,i,n;const t=(s=(e=Shopware.Component).getComponentRegistry)==null?void 0:s.call(e);return!!((i=t==null?void 0:t.has)!=null&&i.call(t,"ldd-widget-grid"))&&!!((n=t==null?void 0:t.has)!=null&&n.call(t,"ldd-widget"))}const O={template:`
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
</ldd-workspace-frame>`,mixins:[k.getByName("ldd-design"),k.getByName("notification")],props:{workspaceId:{type:String,required:!1,default:null}},data(){return{widgetsAvailable:M(),page:null,items:[],nav:null,failed:!1,editing:!1,saving:!1,catalog:null,catalogOpen:!1,settingsItem:null,terms:{},now:new Date,loadedAt:0,timer:null}},computed:{otherRows(){return x(this.items)},homeRoute(){var t;return((t=this.$route)==null?void 0:t.name)||"ld.ordo.home"},pageTitle(){return this.$tc("ld-ordo-insight.widgets.title")},groups(){return z(this.nav,this.$tc("ld-ordo-insight.widgets.groupGeneral"))},shownItems(){return D(this.items,this.groups,this.nav)},templateHelp(){return this.$tc("ld-ordo-insight.widgets.templateHelpOverall")},activeKeys(){return this.items.filter(t=>t.kind!=="station").map(t=>t.key)},german(){var t;return!String(((t=Shopware.Store.get("session"))==null?void 0:t.currentLocale)||"de-DE").startsWith("en")},clock(){const t=this.german?"de-DE":"en-GB";return{time:this.now.toLocaleTimeString(t,{hour:"2-digit",minute:"2-digit",timeZone:m}),date:this.now.toLocaleDateString(t,{weekday:"long",day:"numeric",month:"long",year:"numeric",timeZone:m}),week:E(new Date(this.now.toLocaleString("en-US",{timeZone:m})))}}},watch:{workspaceId(t){this.page=null,this.items=[],this.catalog=null,this.editing=!1,t||this.load()}},created(){this.widgetsAvailable&&(this.workspaceId||this.load(),this.timer=window.setInterval(()=>{this.now=new Date,!this.workspaceId&&!this.editing&&!this.saving&&Date.now()-this.loadedAt>U&&document.visibilityState!=="hidden"&&this.load()},L))},beforeUnmount(){window.clearInterval(this.timer)},methods:{load(){this.loadedAt=Date.now();const t=this.workspaceId;return g.widgets(t).then(e=>{t===this.workspaceId&&(this.failed=!1,this.page=e,this.items=this.forView(v(e.items||[],this.nav)))}).catch(e=>{t===this.workspaceId&&(this.failed=!this.page,this.page&&this.createNotificationError({message:h(e,this.$tc("ld-ordo-insight.widgets.failedText"))}))})},onNav(t){this.nav=t,this.page&&!this.editing&&(this.items=this.forView(v(this.page.items||[],t)))},forView(t){return t},custom(t){return["clock","countdown","weather","note","search","mytasks"].includes(t.kind)},emptyText(t){var e;return t.key===u?this.$tc("ld-ordo-insight.widgets.nowEmpty"):((e=t.data)==null?void 0:e.hint)||this.$tc("ld-ordo-insight.widgets.empty")},open(t){t&&!this.editing&&this.$router.push(t).catch(()=>{})},toggleEdit(){if(this.editing){this.editing=!1,this.load();return}this.editing=!0,this.loadCatalog()},loadCatalog(){return this.catalog?Promise.resolve(this.catalog):g.widgetCatalog(this.workspaceId).then(t=>(this.catalog=t,t)).catch(t=>{this.createNotificationError({message:h(t,this.$tc("ld-ordo-insight.widgets.failedText"))})})},openCatalog(){this.loadCatalog().then(()=>{this.catalogOpen=!!this.catalog})},add(t,e){var r;const s=(((r=this.catalog)==null?void 0:r.widgets)||[]).find(l=>l.key===t);if(!s)return;let i={};if(s.kind==="station"){const l=this.items.filter(a=>a.kind==="station").map(a=>{var o;return(o=a.settings)==null?void 0:o.stationId}),c=(this.catalog.stations||[]).find(a=>!l.includes(a.id));if(!c){this.createNotificationInfo({message:this.$tc("ld-ordo-insight.widgets.noStationLeft")});return}i={stationId:c.id}}const n=this.items.length;if(this.items=I(this.items,s,e,i),this.items.length===n)return;const d=this.items[this.items.length-1];this.persist(),s.kind==="station"&&(this.catalogOpen=!1,this.settingsItem=d)},remove(t){this.items=$(this.items,t.id),this.persist()},resize(t,e){this.items=S(this.items,t.id,e),this.persist(!1)},onReorder(t){this.items=_(this.items,t),this.persist(!1)},openSettings(t){this.settingsItem=this.items.find(e=>e.id===t.id)||null},saveSettings({id:t,settings:e}){this.settingsItem=null;const s=this.items.find(i=>i.id===t);this.items=f(this.items,t,e).map(i=>i.id===t&&i.kind==="station"?{...i,id:y(i.key,i.settings),stationId:i.settings.stationId}:i),this.persist((s==null?void 0:s.kind)!=="note")},saveNote(t,e){this.items=f(this.items,t.id,{text:e}).map(s=>s.id===t.id?{...s,fresh:!1}:s),this.persist(!1)},persist(t=!0){return this.saving=!0,g.saveWidgetLayout(this.workspaceId,w(this.items)).then(()=>(this.page&&(this.page={...this.page,custom:!0,items:this.items}),t?this.load():null)).catch(e=>{this.createNotificationError({message:h(e,this.$tc("ld-ordo-insight.widgets.saveFailed"))})}).finally(()=>{this.saving=!1})},resetLayout(){this.saving=!0,g.resetWidgetLayout(this.workspaceId).then(()=>this.load()).then(()=>{this.createNotificationSuccess({message:this.$tc("ld-ordo-insight.widgets.resetDone")})}).catch(t=>{this.createNotificationError({message:h(t,this.$tc("ld-ordo-insight.widgets.saveFailed"))})}).finally(()=>{this.saving=!1})},saveTemplate(){this.saving=!0,g.saveWidgetTemplate(this.workspaceId,w(this.items)).then(()=>this.load()).then(()=>{this.createNotificationSuccess({message:this.templateHelp})}).catch(t=>{this.createNotificationError({message:h(t,this.$tc("ld-ordo-insight.widgets.saveFailed"))})}).finally(()=>{this.saving=!1})},resetTemplate(){this.saving=!0,g.resetWidgetTemplate(this.workspaceId).then(()=>this.load()).then(()=>{this.createNotificationSuccess({message:this.$tc("ld-ordo-insight.widgets.resetTemplateDone")})}).catch(t=>{this.createNotificationError({message:h(t,this.$tc("ld-ordo-insight.widgets.saveFailed"))})}).finally(()=>{this.saving=!1})},search(t){const e=C(this.terms[t.id]);e&&this.open(e)},countdownText(t){return N(t,this.now,this.german)},timeOf(t){return new Date(t).toLocaleTimeString(this.german?"de-DE":"en-GB",{hour:"2-digit",minute:"2-digit",timeZone:m})},weekday(t){return new Date(`${t}T12:00:00Z`).toLocaleDateString(this.german?"de-DE":"en-GB",{weekday:"short",day:"numeric",month:"numeric",timeZone:"UTC"})},degrees(t){return`${Number(t).toLocaleString(this.german?"de-DE":"en-GB",{maximumFractionDigits:1})} °C`},weatherEmpty(t){var s;const e=(s=t.data)==null?void 0:s.status;return this.$tc(e==="setup"?"ld-ordo-insight.widgets.weatherSetup":"ld-ordo-insight.widgets.weatherUnavailable")}}};export{O as default};
