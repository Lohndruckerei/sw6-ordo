import{i as c}from"./insight-api-BWjb2l_X.js";import{y as g}from"./ld-ordo-BKkQf8Iv.js";const v="ordo.now";function u(t){return(t||[]).map(e=>({key:e.key,size:String(e.size||"S").toUpperCase(),settings:{...e.settings||{}}}))}function k(t,e={}){return t==="ordo.station"&&e.stationId?`${t}#${e.stationId}`:t}function y(t,e,s=null,i={}){if(!e||e.required)return t;const n=k(e.key,i);if(t.some(o=>o.id===n))return t;const l=String(s||e.size||"S").toUpperCase(),r=(e.sizes||["S"]).map(o=>String(o).toUpperCase());return[...t,{id:n,key:e.key,plugin:e.plugin,area:e.area,label:e.label,description:e.description,kind:e.kind,size:r.includes(l)?l:r[0],sizes:r,required:!1,settings:{...i},settingsSchema:e.settings||[],to:e.to||null,data:null,fresh:!0}]}function b(t,e){return t.filter(s=>s.id!==e||s.required)}function $(t,e,s){const i=String(s||"").toUpperCase();return t.map(n=>n.id===e&&(n.sizes||[]).map(l=>String(l).toUpperCase()).includes(i)?{...n,size:i}:n)}function p(t,e,s){return t.map(i=>i.id===e?{...i,settings:{...i.settings,...s},fresh:!0}:i)}function T(t,e){const s=new Map(t.map(n=>[n.id,n])),i=(e||[]).map(n=>s.get(n.id)).filter(Boolean);return t.forEach(n=>{i.includes(n)||i.push(n)}),[...i.filter(n=>n.required),...i.filter(n=>!n.required)]}function _(t){const e=new Map;return((t==null?void 0:t.workspaces)||[]).forEach(s=>(s.stations||[]).forEach(i=>{e.has(i.id)||e.set(i.id,{count:i.count??null,warn:!!i.warn,to:i.to||null,label:i.label||i.name||"",icon:i.icon||null})})),e}function w(t,e){const s=_(e);return s.size?t.map(i=>{if(i.kind==="station"&&i.stationId){const a=s.get(i.stationId);if(!a)return i;const d=i.data||(a.count===null?null:{value:a.count,format:"number",state:a.warn?"warn":a.count>0?"ok":"muted",rows:[],series:[]});return{...i,to:a.to||i.to,icon:i.icon||a.icon,data:d}}if(i.key!==v||!i.data)return i;const n=(i.data.foreignStations||[]).map(a=>({entry:a,station:s.get(a.id)})).filter(({station:a})=>a&&Number(a.count)>0).map(({entry:a,station:d})=>({label:a.name||d.label,value:Number(d.count),warn:d.warn?1:0,stationId:a.id,to:d.to})),r=[...(i.data.rows||[]).map(a=>{var d;return a.stationId&&((d=s.get(a.stationId))!=null&&d.to)?{...a,to:s.get(a.stationId).to}:a}),...n].sort((a,d)=>+(d.warn>0)-+(a.warn>0)||d.value-a.value),o=r.reduce((a,d)=>a+Number(d.value||0),0),h=r.some(a=>a.warn>0);return{...i,data:{...i.data,rows:r.slice(0,8),value:o,state:h?"warn":o>0?"ok":"muted",hint:o===0&&i.data.hint||null}}}):t}function S(t){const e=new Date(Date.UTC(t.getFullYear(),t.getMonth(),t.getDate())),s=e.getUTCDay()||7;e.setUTCDate(e.getUTCDate()+4-s);const i=new Date(Date.UTC(e.getUTCFullYear(),0,1));return Math.ceil(((e-i)/864e5+1)/7)}function I(t,e,s=!0){if(!t)return null;const i=Math.max(0,Math.floor((new Date(t).getTime()-e.getTime())/6e4));if(i===0)return s?"jetzt":"now";const n=Math.floor(i/1440),l=Math.floor(i%1440/60),r=i%60,o=[];return n&&o.push(s?`${n} ${n===1?"Tag":"Tage"}`:`${n} ${n===1?"day":"days"}`),l&&o.push(s?`${l} Std.`:`${l} h`),!n&&r&&o.push(s?`${r} Min.`:`${r} min`),o.join(" ")}function x(t){const e=String(t||"").trim();return e?/^RT-?\d+$/i.test(e)?{name:"ld.ordo.returns",query:{term:e.toUpperCase()}}:/^AF-?\d+$/i.test(e)?{name:"ld.ordo.inquiries",query:{term:e.toUpperCase()}}:{name:"ld.ordo.list",query:{term:e}}:null}const{Mixin:f}=Shopware,z=6e4,D=15e3,m="Europe/Berlin";function C(){var e,s,i,n;const t=(s=(e=Shopware.Component).getComponentRegistry)==null?void 0:s.call(e);return!!((i=t==null?void 0:t.has)!=null&&i.call(t,"ldd-widget-grid"))&&!!((n=t==null?void 0:t.has)!=null&&n.call(t,"ldd-widget"))}const U={template:`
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
</ldd-workspace-frame>`,mixins:[f.getByName("ldd-design"),f.getByName("notification")],props:{workspaceId:{type:String,required:!1,default:null}},data(){return{widgetsAvailable:C(),page:null,items:[],nav:null,failed:!1,editing:!1,saving:!1,catalog:null,catalogOpen:!1,settingsItem:null,terms:{},now:new Date,loadedAt:0,timer:null}},computed:{homeRoute(){var t;return((t=this.$route)==null?void 0:t.name)||"ld.ordo.home"},workspace(){var t;return this.workspaceId&&(((t=this.nav)==null?void 0:t.workspaces)||[]).find(e=>e.id===this.workspaceId)||null},pageTitle(){return this.workspace?this.workspace.name:this.$tc("ld-ordo-insight.widgets.title")},templateHelp(){return this.workspace?this.$t("ld-ordo-insight.widgets.templateHelp",{name:this.workspace.name}):this.$tc("ld-ordo-insight.widgets.templateHelpOverall")},activeKeys(){return this.items.filter(t=>t.kind!=="station").map(t=>t.key)},german(){var t;return!String(((t=Shopware.Store.get("session"))==null?void 0:t.currentLocale)||"de-DE").startsWith("en")},clock(){const t=this.german?"de-DE":"en-GB";return{time:this.now.toLocaleTimeString(t,{hour:"2-digit",minute:"2-digit",timeZone:m}),date:this.now.toLocaleDateString(t,{weekday:"long",day:"numeric",month:"long",year:"numeric",timeZone:m}),week:S(new Date(this.now.toLocaleString("en-US",{timeZone:m})))}}},watch:{workspaceId(){this.page=null,this.items=[],this.catalog=null,this.editing=!1,this.load()}},created(){this.widgetsAvailable&&(this.load(),this.timer=window.setInterval(()=>{this.now=new Date,!this.editing&&!this.saving&&Date.now()-this.loadedAt>z&&document.visibilityState!=="hidden"&&this.load()},D))},beforeUnmount(){window.clearInterval(this.timer)},methods:{load(){this.loadedAt=Date.now();const t=this.workspaceId;return c.widgets(t).then(e=>{t===this.workspaceId&&(this.failed=!1,this.page=e,this.items=w(e.items||[],this.nav))}).catch(e=>{t===this.workspaceId&&(this.failed=!this.page,this.page&&this.createNotificationError({message:g(e,this.$tc("ld-ordo-insight.widgets.failedText"))}))})},onNav(t){this.nav=t,this.page&&!this.editing&&(this.items=w(this.page.items||[],t))},custom(t){return["clock","countdown","weather","note","search","mytasks"].includes(t.kind)},emptyText(t){var e;return t.key===v?this.$tc("ld-ordo-insight.widgets.nowEmpty"):((e=t.data)==null?void 0:e.hint)||this.$tc("ld-ordo-insight.widgets.empty")},open(t){t&&!this.editing&&this.$router.push(t).catch(()=>{})},toggleEdit(){if(this.editing){this.editing=!1,this.load();return}this.editing=!0,this.loadCatalog()},loadCatalog(){return this.catalog?Promise.resolve(this.catalog):c.widgetCatalog(this.workspaceId).then(t=>(this.catalog=t,t)).catch(t=>{this.createNotificationError({message:g(t,this.$tc("ld-ordo-insight.widgets.failedText"))})})},openCatalog(){this.loadCatalog().then(()=>{this.catalogOpen=!!this.catalog})},add(t,e){var r;const s=(((r=this.catalog)==null?void 0:r.widgets)||[]).find(o=>o.key===t);if(!s)return;let i={};if(s.kind==="station"){const o=this.items.filter(a=>a.kind==="station").map(a=>{var d;return(d=a.settings)==null?void 0:d.stationId}),h=(this.catalog.stations||[]).find(a=>!o.includes(a.id));if(!h){this.createNotificationInfo({message:this.$tc("ld-ordo-insight.widgets.noStationLeft")});return}i={stationId:h.id}}const n=this.items.length;if(this.items=y(this.items,s,e,i),this.items.length===n)return;const l=this.items[this.items.length-1];this.persist(),s.kind==="station"&&(this.catalogOpen=!1,this.settingsItem=l)},remove(t){this.items=b(this.items,t.id),this.persist()},resize(t,e){this.items=$(this.items,t.id,e),this.persist(!1)},onReorder(t){this.items=T(this.items,t),this.persist(!1)},openSettings(t){this.settingsItem=this.items.find(e=>e.id===t.id)||null},saveSettings({id:t,settings:e}){this.settingsItem=null;const s=this.items.find(i=>i.id===t);this.items=p(this.items,t,e).map(i=>i.id===t&&i.kind==="station"?{...i,id:k(i.key,i.settings),stationId:i.settings.stationId}:i),this.persist((s==null?void 0:s.kind)!=="note")},saveNote(t,e){this.items=p(this.items,t.id,{text:e}).map(s=>s.id===t.id?{...s,fresh:!1}:s),this.persist(!1)},persist(t=!0){return this.saving=!0,c.saveWidgetLayout(this.workspaceId,u(this.items)).then(()=>(this.page&&(this.page={...this.page,custom:!0,items:this.items}),t?this.load():null)).catch(e=>{this.createNotificationError({message:g(e,this.$tc("ld-ordo-insight.widgets.saveFailed"))})}).finally(()=>{this.saving=!1})},resetLayout(){this.saving=!0,c.resetWidgetLayout(this.workspaceId).then(()=>this.load()).then(()=>{this.createNotificationSuccess({message:this.$tc("ld-ordo-insight.widgets.resetDone")})}).catch(t=>{this.createNotificationError({message:g(t,this.$tc("ld-ordo-insight.widgets.saveFailed"))})}).finally(()=>{this.saving=!1})},saveTemplate(){this.saving=!0,c.saveWidgetTemplate(this.workspaceId,u(this.items)).then(()=>this.load()).then(()=>{this.createNotificationSuccess({message:this.templateHelp})}).catch(t=>{this.createNotificationError({message:g(t,this.$tc("ld-ordo-insight.widgets.saveFailed"))})}).finally(()=>{this.saving=!1})},resetTemplate(){this.saving=!0,c.resetWidgetTemplate(this.workspaceId).then(()=>this.load()).then(()=>{this.createNotificationSuccess({message:this.$tc("ld-ordo-insight.widgets.resetTemplateDone")})}).catch(t=>{this.createNotificationError({message:g(t,this.$tc("ld-ordo-insight.widgets.saveFailed"))})}).finally(()=>{this.saving=!1})},search(t){const e=x(this.terms[t.id]);e&&this.open(e)},countdownText(t){return I(t,this.now,this.german)},timeOf(t){return new Date(t).toLocaleTimeString(this.german?"de-DE":"en-GB",{hour:"2-digit",minute:"2-digit",timeZone:m})},weekday(t){return new Date(`${t}T12:00:00Z`).toLocaleDateString(this.german?"de-DE":"en-GB",{weekday:"short",day:"numeric",month:"numeric",timeZone:"UTC"})},degrees(t){return`${Number(t).toLocaleString(this.german?"de-DE":"en-GB",{maximumFractionDigits:1})} °C`},weatherEmpty(t){var s;const e=(s=t.data)==null?void 0:s.status;return this.$tc(e==="setup"?"ld-ordo-insight.widgets.weatherSetup":"ld-ordo-insight.widgets.weatherUnavailable")}}};export{U as default};
