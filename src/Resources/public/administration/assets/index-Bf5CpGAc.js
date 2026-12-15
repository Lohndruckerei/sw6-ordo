import{al as y,am as p,an as g,ao as $}from"./ld-ordo-DL1E0cP8.js";import{a as k}from"./format-rQc-L53g.js";const s=["work","production","shipping","delivery","orders"],w=["closed","no_production","no_shipping","no_delivery","no_orders"],u=["no_shipping","no_delivery"];function v(t){if(!t)return"open";if(t.holiday)return"holiday";const e=t.off||{},a=s.some(r=>e[r]);return(t.entries||[]).some(r=>(r.kinds||[]).includes("closed"))?"closed":(t.entries||[]).length&&a?"partial":t.weekend?"weekend":a?"partial":"open"}function _(t,e){const a=new Map((e||[]).map(n=>[n.date,n])),r=n=>String(n).padStart(2,"0"),o=[];for(let n=1;n<=12;n+=1){const b=new Date(Date.UTC(t,n,0)).getUTCDate(),h=(new Date(Date.UTC(t,n-1,1)).getUTCDay()+6)%7+1,c=[];let l={number:null,days:Array(h-1).fill(null)};for(let d=1;d<=b;d+=1){const f=`${t}-${r(n)}-${r(d)}`,m=a.get(f)||{date:f,weekday:(h-1+d-1)%7+1,off:{},entries:[]};l.number=l.number??m.week??null,l.days.push({...m,number:d,state:v(m)}),l.days.length===7&&(c.push(l),l={number:null,days:[]})}l.days.length&&c.push({...l,days:l.days.concat(Array(7-l.days.length).fill(null))}),o.push({month:n,weeks:c})}return o}function E(t){return(t||[]).filter(e=>e.holiday||(e.entries||[]).length)}function x(t=null){return{id:null,name:"",from:t,to:t,yearly:!1,kinds:["closed"],carrier:null,note:""}}function D(t,e,a){let r=a?[...new Set([...t.kinds||[],e])]:(t.kinds||[]).filter(n=>n!==e);a&&e==="closed"?r=["closed"]:a&&(r=r.filter(n=>n!=="closed"));const o=r.some(n=>u.includes(n))&&r.every(n=>u.includes(n))?t.carrier:null;return{...t,kinds:r,carrier:o}}function T(t,e){return(t||[]).filter(a=>a.yearly||a.from<=`${e}-12-31`&&a.to>=`${e}-01-01`).sort((a,r)=>a.yearly===r.yearly?a.from.localeCompare(r.from):a.yearly?1:-1)}const i=()=>$("/_action/ld-ordo/calendar"),S=[1,2,3,4,5,6,7],N={template:`
<div class="lo-calendar-setup" :class="lddDesignClass">
    <ldd-info-card name="calendar-setup" :title="$tc('ld-ordo-station.calendar.infoTitle')">
        <p>{{ $tc('ld-ordo-station.calendar.infoText') }}</p>
        <p>{{ $tc('ld-ordo-station.calendar.infoTypes') }}</p>
    </ldd-info-card>

    <sw-skeleton v-if="loading && !data" />

    <mt-banner v-else-if="loadError" variant="critical" :title="$tc('ld-ordo-station.calendar.loadError')">
        {{ loadError }}
        <mt-button size="small" variant="secondary" @click="load(year)">{{ $tc('ld-ordo-station.setup.reload') }}</mt-button>
    </mt-banner>

    <template v-else-if="data">
        <mt-card class="lo-calendar-setup__year-card" :title="$tc('ld-ordo-station.calendar.yearTitle', 0, { year: data.year })">
            <template #headerRight>
                <span class="lo-calendar-setup__year-switch">
                    <mt-button size="small" variant="secondary" :disabled="loading" :aria-label="$tc('ld-ordo-station.calendar.prevYear')" @click="load(data.year - 1)">
                        <mt-icon name="regular-chevron-left-xs" size="12px" />
                    </mt-button>
                    <b>{{ data.year }}</b>
                    <mt-button size="small" variant="secondary" :disabled="loading" :aria-label="$tc('ld-ordo-station.calendar.nextYear')" @click="load(data.year + 1)">
                        <mt-icon name="regular-chevron-right-xs" size="12px" />
                    </mt-button>
                    <mt-button v-if="data.year !== currentYear" size="small" variant="secondary" :disabled="loading" @click="load(currentYear)">{{ $tc('ld-ordo-station.calendar.thisYear') }}</mt-button>
                    <mt-button size="small" variant="primary" @click="openEntry(null)">{{ $tc('ld-ordo-station.calendar.add') }}</mt-button>
                </span>
            </template>

            <p class="lo-calendar-setup__lead">
                {{ $tc('ld-ordo-station.calendar.regionLine', 0, { region: regionName }) }}
                · {{ $tc('ld-ordo-station.calendar.clickHint') }}
            </p>
            <ul class="lo-calendar-setup__legend" :aria-label="$tc('ld-ordo-station.calendar.legend')">
                <li v-for="state in legend" :key="state"><span class="lo-calendar-setup__swatch" :class="'is--' + state"></span>{{ $tc('ld-ordo-station.calendar.state.' + state) }}</li>
            </ul>

            <div class="lo-calendar-setup__months">
                <table v-for="month in months" :key="month.month" class="lo-calendar-setup__month">
                    <caption>{{ monthName(month.month) }}</caption>
                    <thead>
                        <tr>
                            <th class="is--week" :title="$tc('ld-ordo-station.calendar.week')">{{ $tc('ld-ordo-station.calendar.weekShort') }}</th>
                            <th v-for="weekday in weekdays" :key="weekday">{{ weekdayShort(weekday) }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(week, index) in month.weeks" :key="index">
                            <td class="is--week">{{ week.number }}</td>
                            <td v-for="(day, slot) in week.days" :key="slot">
                                <button
                                    v-if="day"
                                    type="button"
                                    class="lo-calendar-setup__day"
                                    :class="['is--' + day.state, { 'is--today': day.date === data.today }]"
                                    :title="dayTitle(day)"
                                    :aria-label="dayTitle(day)"
                                    @click="openEntry(null, day.date)"
                                >{{ day.number }}</button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </mt-card>

        <mt-card :title="$tc('ld-ordo-station.calendar.entriesTitle')">
            <mt-empty-state
                v-if="!yearEntries.length"
                icon="regular-calendar"
                :headline="$tc('ld-ordo-station.calendar.emptyTitle')"
                :description="$tc('ld-ordo-station.calendar.emptyText')"
            />
            <div v-if="!yearEntries.length" class="lo-calendar-setup__empty-action">
                <mt-button variant="primary" @click="openEntry(null)">{{ $tc('ld-ordo-station.calendar.add') }}</mt-button>
            </div>
            <table v-else class="lo-station-setup__table">
                <thead>
                    <tr>
                        <th>{{ $tc('ld-ordo-station.calendar.colName') }}</th>
                        <th>{{ $tc('ld-ordo-station.calendar.colWhen') }}</th>
                        <th>{{ $tc('ld-ordo-station.calendar.colKinds') }}</th>
                        <th>{{ $tc('ld-ordo-station.calendar.colBy') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="entry in yearEntries" :key="entry.id">
                        <td><b>{{ entry.name }}</b><small v-if="entry.note" class="lo-calendar-setup__note">{{ entry.note }}</small></td>
                        <td>
                            {{ when(entry) }}
                            <ldd-chip v-if="entry.yearly" :label="$tc('ld-ordo-station.calendar.yearly')" color="neutral" icon="regular-undo" />
                        </td>
                        <td>
                            <ldd-chip v-for="kind in entry.kinds" :key="kind" :label="$tc('ld-ordo-station.calendar.kinds.' + kind)" color="neutral" :icon="kindIcon(kind)" />
                            <ldd-chip v-if="entry.carrier" :label="carrierLabel(entry.carrier)" :color="carrierColor(entry.carrier)" icon="regular-truck" />
                        </td>
                        <td class="lo-calendar-setup__muted">{{ entry.updatedBy || '–' }}</td>
                        <td class="is--actions">
                            <sw-context-button>
                                <sw-context-menu-item @click="openEntry(entry)">{{ $tc('ld-ordo-station.calendar.edit') }}</sw-context-menu-item>
                                <sw-context-menu-item variant="danger" @click="removeEntry = entry">{{ $tc('ld-ordo-station.calendar.delete') }}</sw-context-menu-item>
                            </sw-context-button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </mt-card>

        <ldd-sections plain>
            <ldd-section
                name="ordo-kalender"
                :title="$tc('ld-ordo-station.calendar.freeDaysTitle', 0, { year: data.year })"
                icon="regular-calendar"
                :count="yearFreeDays.length"
                :summary="$tc('ld-ordo-station.calendar.freeDaysSummary', 0, { holidays: holidayCount })"
            >
                <ul class="lo-calendar-setup__free">
                    <li v-for="day in yearFreeDays" :key="day.date">
                        <span class="lo-calendar-setup__swatch" :class="'is--' + stateOf(day)"></span>
                        <b>{{ formatDay(day.date) }}</b>
                        <span>{{ day.label }}</span>
                        <small class="lo-calendar-setup__muted">{{ offText(day) }}</small>
                    </li>
                </ul>
            </ldd-section>

            <ldd-section
                name="ordo-kalender"
                :title="$tc('ld-ordo-station.calendar.settingsTitle')"
                icon="regular-cog"
                :summary="settingsSummary"
            >
                <mt-select
                    v-model="settings.region"
                    :label="$tc('ld-ordo-station.calendar.region')"
                    :help-text="$tc('ld-ordo-station.calendar.regionHelp')"
                    :options="regionOptions"
                />
                <p class="lo-calendar-setup__lead">{{ $tc('ld-ordo-station.calendar.weekendHelp') }}</p>
                <table class="lo-calendar-setup__weekend">
                    <thead>
                        <tr>
                            <th>{{ $tc('ld-ordo-station.calendar.colType') }}</th>
                            <th v-for="weekday in weekdays" :key="weekday">{{ weekdayShort(weekday) }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="type in types" :key="type">
                            <th :title="$tc('ld-ordo-station.calendar.typeHelp.' + type)">{{ $tc('ld-ordo-station.calendar.types.' + type) }}</th>
                            <td v-for="weekday in weekdays" :key="weekday">
                                <mt-checkbox
                                    :checked="settings.weekend[type].includes(weekday)"
                                    :aria-label="$tc('ld-ordo-station.calendar.types.' + type) + ' · ' + weekdayShort(weekday)"
                                    @update:checked="(value) => toggleWeekend(type, weekday, value)"
                                />
                            </td>
                        </tr>
                    </tbody>
                </table>
                <p class="lo-calendar-setup__muted">{{ $tc('ld-ordo-station.calendar.weekendNote') }}</p>
                <div class="lo-calendar-setup__footer">
                    <mt-button variant="primary" :is-loading="saving" :disabled="!settingsChanged" @click="saveSettings">{{ $tc('ld-ordo-station.calendar.saveSettings') }}</mt-button>
                </div>
            </ldd-section>
        </ldd-sections>
    </template>

    <sw-modal v-if="form" :class="lddDesignClass" class="lo-calendar-setup__modal" :title="form.id ? $tc('ld-ordo-station.calendar.editTitle') : $tc('ld-ordo-station.calendar.addTitle')" @modal-close="form = null">
        <mt-text-field v-model="form.name" :label="$tc('ld-ordo-station.calendar.name')" :help-text="$tc('ld-ordo-station.calendar.nameHelp')" :maxlength="120" required />
        <div class="lo-calendar-setup__dates">
            <mt-datepicker v-model="form.from" date-type="date" :label="$tc('ld-ordo-station.calendar.from')" :help-text="$tc('ld-ordo-station.calendar.fromHelp')" required />
            <mt-datepicker v-model="form.to" date-type="date" :label="$tc('ld-ordo-station.calendar.to')" :help-text="$tc('ld-ordo-station.calendar.toHelp')" />
        </div>
        <mt-switch v-model="form.yearly" :label="$tc('ld-ordo-station.calendar.yearlyLabel')" :help-text="$tc('ld-ordo-station.calendar.yearlyHelp')" />
        <fieldset class="lo-calendar-setup__kinds">
            <legend>{{ $tc('ld-ordo-station.calendar.kindsLabel') }}</legend>
            <mt-checkbox
                v-for="kind in kinds"
                :key="kind"
                :checked="form.kinds.includes(kind)"
                :label="$tc('ld-ordo-station.calendar.kinds.' + kind)"
                :help-text="$tc('ld-ordo-station.calendar.kindHelp.' + kind)"
                @update:checked="(value) => form = toggle(form, kind, value)"
            />
        </fieldset>
        <mt-select
            v-if="carrierAllowed"
            v-model="form.carrier"
            :label="$tc('ld-ordo-station.calendar.carrier')"
            :help-text="$tc('ld-ordo-station.calendar.carrierHelp')"
            :options="carrierOptions"
        />
        <mt-textarea v-model="form.note" :label="$tc('ld-ordo-station.calendar.note')" :help-text="$tc('ld-ordo-station.calendar.noteHelp')" :maxlength="1000" />
        <mt-banner v-if="formError" variant="critical">{{ formError }}</mt-banner>
        <template #modal-footer>
            <mt-button size="small" variant="secondary" @click="form = null">{{ $tc('global.default.cancel') }}</mt-button>
            <mt-button size="small" variant="primary" :is-loading="saving" :disabled="!formValid" @click="saveEntry">{{ $tc('ld-ordo-station.calendar.save') }}</mt-button>
        </template>
    </sw-modal>

    <sw-modal v-if="removeEntry" :class="lddDesignClass" :title="$tc('ld-ordo-station.calendar.deleteTitle')" variant="small" @modal-close="removeEntry = null">
        <p>{{ $tc('ld-ordo-station.calendar.deleteText', 0, { name: removeEntry.name }) }}</p>
        <template #modal-footer>
            <mt-button size="small" variant="secondary" @click="removeEntry = null">{{ $tc('global.default.cancel') }}</mt-button>
            <mt-button size="small" variant="critical" :is-loading="saving" @click="deleteEntry">{{ $tc('ld-ordo-station.calendar.delete') }}</mt-button>
        </template>
    </sw-modal>
</div>`,mixins:[Shopware.Mixin.getByName("ldd-design")],data(){return{data:null,year:new Date().getFullYear(),loading:!1,loadError:null,saving:!1,form:null,formError:null,removeEntry:null,settings:{region:"DE",weekend:Object.fromEntries(s.map(t=>[t,[6,7]]))},types:s,kinds:w,weekdays:S,legend:["holiday","closed","partial","weekend"]}},computed:{currentYear(){return new Date().getFullYear()},months(){return this.data?_(this.data.year,this.data.days):[]},yearEntries(){return this.data?T(this.data.entries,this.data.year):[]},yearFreeDays(){return this.data?E(this.data.days):[]},holidayCount(){return this.yearFreeDays.filter(t=>t.holiday).length},regionName(){var t,e,a;return((e=(t=this.data)==null?void 0:t.regions.find(r=>r.id===this.data.region))==null?void 0:e.name)||((a=this.data)==null?void 0:a.region)||""},regionOptions(){var t;return(((t=this.data)==null?void 0:t.regions)||[]).map(e=>({value:e.id,label:e.name}))},carrierOptions(){var t;return[{value:null,label:this.$tc("ld-ordo-station.calendar.allCarriers")}].concat((((t=this.data)==null?void 0:t.carriers)||[]).map(e=>({value:e,label:this.carrierLabel(e)})))},carrierAllowed(){return!!this.form&&this.form.kinds.length>0&&this.form.kinds.every(t=>u.includes(t))},settingsChanged(){return!!this.data&&JSON.stringify({region:this.data.region,weekend:this.data.weekend})!==JSON.stringify(this.settings)},settingsSummary(){const t=e=>{var a,r;return(((r=(a=this.data)==null?void 0:a.weekend)==null?void 0:r[e])||[]).map(o=>this.weekdayShort(o)).join("/")||"–"};return`${this.regionName} · ${this.$tc("ld-ordo-station.calendar.types.work")}: ${t("work")} ${this.$tc("ld-ordo-station.calendar.free")}`},formValid(){return!!this.form&&this.form.name.trim()!==""&&!!this.form.from&&this.form.kinds.length>0}},created(){this.load(this.year)},methods:{async load(t){this.loading=!0,this.loadError=null;try{const e=await i().get("/setup",{params:{year:t}});this.data=e,this.year=e.year,this.settings={region:e.region,weekend:JSON.parse(JSON.stringify(e.weekend))}}catch(e){this.loadError=g(e,this.$tc("ld-ordo-station.calendar.loadError"))}finally{this.loading=!1}},monthName(t){return new Intl.DateTimeFormat(this.locale(),{month:"long",timeZone:"UTC"}).format(new Date(Date.UTC(2026,t-1,1)))},weekdayShort(t){return new Intl.DateTimeFormat(this.locale(),{weekday:"short",timeZone:"UTC"}).format(new Date(Date.UTC(2026,0,4+t)))},locale(){var t;return((t=Shopware.Store.get("session"))==null?void 0:t.currentLocale)||"de-DE"},formatDay(t){return k(t,{weekday:!0})},stateOf(t){return v(t)},offText(t){const e=s.filter(a=>{var r;return(r=t.off)==null?void 0:r[a]});return e.length===s.length?this.$tc("ld-ordo-station.calendar.allOff"):e.map(a=>this.$tc(`ld-ordo-station.calendar.typeOff.${a}`)).join(", ")},dayTitle(t){const e=[this.formatDay(t.date)];t.label&&e.push(t.label);const a=this.offText(t);return a?e.push(a):e.push(this.$tc("ld-ordo-station.calendar.state.open")),e.join(" · ")},when(t){const e=a=>k(a,{year:!t.yearly});return t.from===t.to?e(t.from):`${e(t.from)} – ${e(t.to)}`},kindIcon(t){return{closed:"regular-ban",no_production:"regular-cog",no_shipping:"regular-truck",no_delivery:"regular-map-marker",no_orders:"regular-shopping-cart"}[t]||"regular-calendar"},carrierLabel(t){return this.$te(`ld-ordo-station.calendar.carriers.${t}`)?this.$tc(`ld-ordo-station.calendar.carriers.${t}`):t.toUpperCase()},carrierColor(t){return{gls:"c1",dpd:"c2",dhl:"c3",ups:"c4",post:"c3"}[t]||"neutral"},toggle(t,e,a){return D(t,e,a)},toggleWeekend(t,e,a){const r=this.settings.weekend[t].filter(o=>o!==e);this.settings.weekend[t]=(a?[...r,e]:r).sort((o,n)=>o-n)},openEntry(t,e=null){this.formError=null,this.form=t?{...t,kinds:[...t.kinds],note:t.note||""}:x(e)},async saveEntry(){this.saving=!0,this.formError=null;try{await i().post("/entry",{id:this.form.id||void 0,name:this.form.name.trim(),from:this.dayOf(this.form.from),to:this.dayOf(this.form.to)||this.dayOf(this.form.from),yearly:!!this.form.yearly,kinds:this.form.kinds,carrier:this.carrierAllowed?this.form.carrier:null,note:this.form.note}),y(this.$tc("ld-ordo-station.calendar.saved",0,{name:this.form.name.trim()})),this.form=null,await this.load(this.year)}catch(t){this.formError=g(t,this.$tc("ld-ordo-station.calendar.saveError"))}finally{this.saving=!1}},async deleteEntry(){this.saving=!0;try{await i().delete(`/entry/${this.removeEntry.id}`),y(this.$tc("ld-ordo-station.calendar.deleted",0,{name:this.removeEntry.name})),this.removeEntry=null,await this.load(this.year)}catch(t){p(t,this.$tc("ld-ordo-station.calendar.saveError"))}finally{this.saving=!1}},async saveSettings(){this.saving=!0;try{await i().post("/settings",this.settings),y(this.$tc("ld-ordo-station.calendar.settingsSaved")),await this.load(this.year)}catch(t){p(t,this.$tc("ld-ordo-station.calendar.saveError"))}finally{this.saving=!1}},dayOf(t){if(!t)return null;if(typeof t=="string"&&/^\d{4}-\d{2}-\d{2}$/.test(t))return t;const e=t instanceof Date?t:new Date(t);if(Number.isNaN(e.getTime()))return null;const a=new Date(e.getTime()+12*3600*1e3),r=o=>String(o).padStart(2,"0");return`${a.getUTCFullYear()}-${r(a.getUTCMonth()+1)}-${r(a.getUTCDate())}`}}};export{N as default};
