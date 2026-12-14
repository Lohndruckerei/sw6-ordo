import{a as d,e as m}from"./station-api-BdpNq-2P.js";import{a6 as s,aa as r,ab as l,ac as p}from"./ld-ordo-B2sz0O26.js";const{Mixin:a}=Shopware,c=["","brand","c1","c2","c3","c4"],h={template:`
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

    <mt-banner v-if="duplicate" variant="attention">{{ $tc('ld-ordo-station.modal.duplicate') }}</mt-banner>

    <template #modal-footer>
        <mt-button size="small" variant="secondary" @click="$emit('close')">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button size="small" variant="primary" :disabled="!valid" :is-loading="saving" @click="save">{{ $tc('ld-ordo-station.modal.save') }}</mt-button>
    </template>
</sw-modal>`,mixins:[a.getByName("notification"),a.getByName("ldd-design")],props:{station:{type:Object,required:!1,default:null},entries:{type:Array,required:!0},types:{type:Array,required:!0},stations:{type:Array,required:!0},entryLabel:{type:Function,required:!0},pluginLabel:{type:Function,required:!0},offers:{type:Array,required:!1,default:()=>[]}},emits:["saved","close"],data(){var o;const t=this.station||{};return{saving:!1,form:{source:t.typeKey||null,opusStationIds:[...((o=t.config)==null?void 0:o.opusStationIds)||[]],name:t.name||"",shortName:t.shortName||"",icon:t.icon||"",color:t.color||"",kind:t.kind||"flow",hideWhenEmpty:t.id?!!t.hideWhenEmpty:!1,supplierOffer:null}}},computed:{sourceOptions(){const t=this.types.some(e=>e.key===l),o=this.entries.filter(e=>!(t&&e.route===r)).map(e=>({value:p(e.route,e.entry),label:`${this.pluginLabel(e.plugin)} › ${this.entryLabel(e.label)}`}));return this.types.forEach(e=>o.push({value:e.key,label:`${this.pluginLabel(e.plugin)} › ${this.entryLabel(e.label)}`})),o},isOpus(){return this.form.source===l},isSupplier(){return!this.station&&["ordo.supplier","ordo.order_supplier"].includes(this.form.source)},supplierOptions(){return this.offers.filter(t=>{var o;return t.typeKey==="ordo.supplier"&&(this.form.source==="ordo.supplier"||!((o=t.config)!=null&&o.internal))}).map(t=>({value:t.key,label:t.name}))},isList(){return!!s(this.form.source)},opusOptions(){return this.entries.filter(t=>t.route===r).map(t=>({value:t.entry,label:this.entryLabel(t.label)}))},typeText(){var t;return((t=this.sourceOptions.find(o=>o.value===this.form.source))==null?void 0:t.label)||this.form.source},colorOptions(){return c.map(t=>({value:t,label:this.$tc(`ld-ordo-station.colors.${t||"none"}`)}))},kindOptions(){return["flow","overview"].map(t=>({value:t,label:this.$tc(`ld-ordo-station.kind.${t}`)}))},duplicate(){return!this.station&&this.isList&&this.stations.some(t=>t.typeKey===this.form.source)},valid(){return!!this.form.source&&this.form.name.trim()!==""&&(!this.isOpus||this.form.opusStationIds.length>0)&&(this.form.source!=="ordo.supplier"||!!this.form.supplierOffer||!!this.station)}},methods:{onSource(t){const o=s(t),e=o?this.entries.find(i=>i.route===o.route&&i.entry===o.entry):null;e&&!this.form.name&&(this.form.name=this.entryLabel(e.label).slice(0,80)),e&&!this.form.icon&&e.icon&&(this.form.icon=e.icon),e&&(this.form.kind=e.overview?"overview":"flow")},onSupplier(t){const o=this.offers.find(e=>e.key===t);o&&!this.form.name&&(this.form.name=this.form.source==="ordo.supplier"?o.name:`${this.$tc("ld-ordo-station.types.orderSupplier")} ${o.name}`.slice(0,80))},async save(){var t,o;this.saving=!0;try{const e={id:((t=this.station)==null?void 0:t.id)||null,name:this.form.name.trim(),shortName:this.form.shortName.trim(),icon:this.form.icon.trim(),color:this.form.color,kind:this.form.kind,hideWhenEmpty:this.form.hideWhenEmpty};if(this.station||(e.typeKey=this.form.source),this.isSupplier&&this.form.supplierOffer){const i=this.offers.find(n=>n.key===this.form.supplierOffer);e.config=i?{...i.config}:{}}this.form.source==="ordo.supplier"&&!this.station&&(e.hideWhenEmpty=!0),this.isOpus&&(e.config={...((o=this.station)==null?void 0:o.config)||{},opusStationIds:this.form.opusStationIds}),await d.saveStation(e),this.createNotificationSuccess({message:this.$tc("ld-ordo-station.modal.saved",0,{name:e.name})}),this.$emit("saved")}catch(e){this.createNotificationError({message:m(e,this.$tc("ld-ordo-station.setup.saveError"))})}finally{this.saving=!1}}}};export{h as default};
