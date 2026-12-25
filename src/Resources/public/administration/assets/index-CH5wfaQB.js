import{a as p}from"./station-api-C94SDrvD.js";import{p as n,O as d,e as m,f as u}from"./station-model-CHnl2zjp.js";import{i as f,c as h}from"./insight-model-C3DOs9Gw.js";import{n as y}from"./ld-ordo-CFlk1Tnz.js";const{Mixin:c}=Shopware,v=["","brand","c1","c2","c3","c4"],x={template:`
<sw-modal :class="lddDesignClass" class="lo-station-modal" :title="station ? $tc('ld-ordo-station.modal.editTitle') : $tc('ld-ordo-station.modal.addTitle')" @modal-close="$emit('close')">
    <mt-select
        v-if="!station"
        v-model="form.source"
        :label="$tc('ld-ordo-station.modal.type')"
        :help-text="$tc('ld-ordo-station.modal.typeHelp')"
        :options="sourceOptions"
        required
        @update:model-value="onSource"
    />
    <p v-else class="lo-station-modal__type">{{ $tc('ld-ordo-station.modal.type') }}: <b>{{ typeText }}</b></p>

    <mt-select
        v-if="isOpus"
        v-model="form.opusStationIds"
        :label="$tc('ld-ordo-station.modal.opusStations')"
        :help-text="$tc('ld-ordo-station.modal.opusStationsHelp')"
        :options="opusOptions"
        enable-multi-selection
        required
    />

    <mt-select
        v-if="isSupplier"
        v-model="form.supplierOffer"
        :label="$tc('ld-ordo-station.modal.supplier')"
        :help-text="$tc(form.source === 'ordo.supplier' ? 'ld-ordo-station.modal.supplierHelp' : 'ld-ordo-station.modal.orderSupplierHelp')"
        :options="supplierOptions"
        :required="form.source === 'ordo.supplier'"
        @update:model-value="onSupplier"
    />

    <mt-text-field v-model="form.name" :label="$tc('ld-ordo-station.modal.name')" :help-text="$tc('ld-ordo-station.modal.nameHelp')" :maxlength="80" required />
    <mt-text-field v-model="form.shortName" :label="$tc('ld-ordo-station.modal.shortName')" :help-text="$tc('ld-ordo-station.modal.shortNameHelp')" :maxlength="16" />
    <mt-text-field v-model="form.icon" :label="$tc('ld-ordo-station.modal.icon')" :help-text="$tc('ld-ordo-station.modal.iconHelp')" :maxlength="64">
        <template #suffix><mt-icon v-if="form.icon" :name="form.icon" size="16px" /></template>
    </mt-text-field>
    <mt-select v-model="form.color" :label="$tc('ld-ordo-station.modal.color')" :help-text="$tc('ld-ordo-station.modal.colorHelp')" :options="colorOptions" />
    <mt-select
        v-if="isList"
        v-model="form.kind"
        :label="$tc('ld-ordo-station.modal.kind')"
        :help-text="$tc('ld-ordo-station.modal.kindHelp')"
        :options="kindOptions"
    />
    <mt-switch v-model="form.hideWhenEmpty" :label="$tc('ld-ordo-station.modal.hideWhenEmpty')" :help-text="$tc('ld-ordo-station.modal.hideWhenEmptyHelp')" />

    <!-- ab 1.25 (5.16.6, §11.5): Kostensatz je Station, nur mit EK-Recht; noch nicht in der Nachkalkulation verrechnet -->
    <fieldset v-if="purchase" class="lo-station-modal__rate">
        <legend>{{ $tc('ld-ordo-station.modal.costRate') }}</legend>
        <mt-number-field
            v-model="form.costRate.amount"
            number-type="float"
            :min="0"
            :digits="2"
            :label="$tc('ld-ordo-station.modal.costRateAmount')"
            :help-text="$tc('ld-ordo-station.modal.costRateAmountHelp')"
        />
        <mt-select
            v-model="form.costRate.unit"
            :label="$tc('ld-ordo-station.modal.costRateUnit')"
            :help-text="$tc('ld-ordo-station.modal.costRateUnitHelp')"
            :options="rateUnitOptions"
        />
        <ldd-date-field
            v-model="form.costRate.validFrom"
            date-type="date"
            :label="$tc('ld-ordo-station.modal.costRateValidFrom')"
            :help-text="$tc('ld-ordo-station.modal.costRateValidFromHelp')"
        />
        <p class="ldd-muted">{{ $tc('ld-ordo-station.modal.costRateNote') }}</p>
    </fieldset>

    <mt-banner v-if="duplicate" variant="attention">{{ $tc('ld-ordo-station.modal.duplicate') }}</mt-banner>

    <template #modal-footer>
        <mt-button size="small" variant="secondary" @click="$emit('close')">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button size="small" variant="primary" :disabled="!valid" :is-loading="saving" @click="save">{{ $tc('ld-ordo-station.modal.save') }}</mt-button>
    </template>
</sw-modal>`,mixins:[c.getByName("notification"),c.getByName("ldd-design")],props:{station:{type:Object,required:!1,default:null},entries:{type:Array,required:!0},types:{type:Array,required:!0},stations:{type:Array,required:!0},entryLabel:{type:Function,required:!0},pluginLabel:{type:Function,required:!0},offers:{type:Array,required:!1,default:()=>[]}},emits:["saved","close"],data(){var e,o,i,s,l,a,r;const t=this.station||{};return{saving:!1,form:{source:t.typeKey||null,opusStationIds:[...((e=t.config)==null?void 0:e.opusStationIds)||[]],name:t.name||"",shortName:t.shortName||"",icon:t.icon||"",color:t.color||"",kind:t.kind||"flow",hideWhenEmpty:t.id?!!t.hideWhenEmpty:!1,supplierOffer:null,costRate:{amount:((i=(o=t.config)==null?void 0:o.costRate)==null?void 0:i.amount)??null,unit:((l=(s=t.config)==null?void 0:s.costRate)==null?void 0:l.unit)||"hour",validFrom:((r=(a=t.config)==null?void 0:a.costRate)==null?void 0:r.validFrom)||null}}}},computed:{purchase(){return h(Shopware.Service("acl"))},rateUnitOptions(){return["hour","sqm","piece"].map(t=>({value:t,label:this.$tc(`ld-ordo-station.modal.costRateUnits.${t}`)}))},sourceOptions(){const t=this.types.some(o=>o.key===m),e=this.entries.filter(o=>!(t&&o.route===d)).map(o=>({value:u(o.route,o.entry),label:`${this.pluginLabel(o.plugin)} › ${this.entryLabel(o.label)}`}));return this.types.forEach(o=>e.push({value:o.key,label:`${this.pluginLabel(o.plugin)} › ${this.entryLabel(o.label)}`})),e},isOpus(){return this.form.source===m},isSupplier(){return!this.station&&["ordo.supplier","ordo.order_supplier"].includes(this.form.source)},supplierOptions(){return this.offers.filter(t=>{var e;return t.typeKey==="ordo.supplier"&&(this.form.source==="ordo.supplier"||!((e=t.config)!=null&&e.internal))}).map(t=>({value:t.key,label:t.name}))},isList(){return!!n(this.form.source)},opusOptions(){return this.entries.filter(t=>t.route===d).map(t=>({value:t.entry,label:this.entryLabel(t.label)}))},typeText(){var t;return((t=this.sourceOptions.find(e=>e.value===this.form.source))==null?void 0:t.label)||this.form.source},colorOptions(){return v.map(t=>({value:t,label:this.$tc(`ld-ordo-station.colors.${t||"none"}`)}))},kindOptions(){return["flow","overview"].map(t=>({value:t,label:this.$tc(`ld-ordo-station.kind.${t}`)}))},duplicate(){return!this.station&&this.isList&&this.stations.some(t=>t.typeKey===this.form.source)},valid(){return!!this.form.source&&this.form.name.trim()!==""&&(!this.isOpus||this.form.opusStationIds.length>0)&&(this.form.source!=="ordo.supplier"||!!this.form.supplierOffer||!!this.station)}},methods:{onSource(t){const e=n(t),o=e?this.entries.find(i=>i.route===e.route&&i.entry===e.entry):null;o&&!this.form.name&&(this.form.name=this.entryLabel(o.label).slice(0,80)),o&&!this.form.icon&&o.icon&&(this.form.icon=o.icon),o&&(this.form.kind=o.overview?"overview":"flow")},onSupplier(t){const e=this.offers.find(o=>o.key===t);e&&!this.form.name&&(this.form.name=this.form.source==="ordo.supplier"?e.name:`${this.$tc("ld-ordo-station.types.orderSupplier")} ${e.name}`.slice(0,80))},async save(){var t,e;this.saving=!0;try{const o={id:((t=this.station)==null?void 0:t.id)||null,name:this.form.name.trim(),shortName:this.form.shortName.trim(),icon:this.form.icon.trim(),color:this.form.color,kind:this.form.kind,hideWhenEmpty:this.form.hideWhenEmpty};if(this.station||(o.typeKey=this.form.source),this.isSupplier&&this.form.supplierOffer){const i=this.offers.find(s=>s.key===this.form.supplierOffer);o.config=i?{...i.config}:{}}if(this.form.source==="ordo.supplier"&&!this.station&&(o.hideWhenEmpty=!0),this.isOpus&&(o.config={...((e=this.station)==null?void 0:e.config)||{},opusStationIds:this.form.opusStationIds}),o.config&&delete o.config.costRate,this.purchase){const i=this.form.costRate.amount;o.costRate=i===null||i===""||i===void 0?null:{amount:i,unit:this.form.costRate.unit,validFrom:f(this.form.costRate.validFrom)}}await p.saveStation(o),this.createNotificationSuccess({message:this.$tc("ld-ordo-station.modal.saved",0,{name:o.name})}),this.$emit("saved")}catch(o){this.createNotificationError({message:y(o,this.$tc("ld-ordo-station.setup.saveError"))})}finally{this.saving=!1}}}};export{x as default};
