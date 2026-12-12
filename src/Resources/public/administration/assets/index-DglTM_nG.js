import{a2 as i,z as o}from"./ld-ordo-B09tLV_t.js";const d={template:`
<div class="lo-complaint-uploader">
    <div class="lo-complaint-uploader__head">
        <label class="lo-complaint-uploader__button" :class="{ 'is--disabled': disabled || full }">
            <input
                ref="input"
                type="file"
                multiple
                :accept="accept"
                :disabled="disabled || full"
                @change="onSelect"
            />
            <mt-icon name="regular-upload" size="14px" />
            <span>{{ $tc('ld-ordo.complaint.upload.button') }}</span>
        </label>
        <sw-help-text :text="$tc('ld-ordo.complaint.upload.help', 0, { max: maxFiles })" />
        <span class="ldd-muted">{{ $tc('ld-ordo.complaint.upload.count', 0, { count: files.length, max: maxFiles }) }}</span>
    </div>
    <ul v-if="files.length" class="lo-complaint-uploader__list">
        <li v-for="(file, index) in files" :key="file.key" :class="{ 'is--error': file.error }">
            <mt-icon :name="file.error ? 'regular-times-circle' : (file.uploadId ? 'regular-checkmark-s' : 'regular-clock')" size="12px" />
            <span class="lo-complaint-uploader__name">{{ file.name }}</span>
            <span v-if="!file.uploadId && !file.error" class="ldd-muted">{{ Math.round(file.progress * 100) }} %</span>
            <span v-if="file.error" class="lo-complaint-uploader__error">{{ file.error }}</span>
            <button type="button" class="lo-complaint-uploader__remove" :title="$tc('ld-ordo.complaint.upload.remove')" @click="remove(index)">
                <mt-icon name="regular-times-s" size="12px" />
            </button>
        </li>
    </ul>
</div>`,emits:["update:modelValue","busy"],props:{modelValue:{type:Array,default:()=>[]},maxFiles:{type:Number,default:10},disabled:{type:Boolean,default:!1}},data(){return{files:[],counter:0}},computed:{accept(){return"image/jpeg,image/png,image/heic,image/heif,application/pdf,.jpg,.jpeg,.png,.heic,.heif,.pdf"},full(){return this.files.length>=this.maxFiles},busy(){return this.files.some(e=>!e.uploadId&&!e.error)}},watch:{busy(e){this.$emit("busy",e)}},methods:{onSelect(e){const t=Array.from(e.target.files||[]).slice(0,Math.max(0,this.maxFiles-this.files.length));e.target.value="",t.forEach(l=>this.upload(l))},async upload(e){this.counter+=1;const t={key:this.counter,name:e.name,progress:0,uploadId:null,error:null};this.files.push(t);const l=this.files[this.files.length-1];try{const a=await i(e,s=>{l.progress=s});l.uploadId=a.uploadId}catch(a){l.error=o(a,this.$tc("ld-ordo.complaint.upload.error"))}this.emitIds()},remove(e){this.files.splice(e,1),this.emitIds()},reset(){this.files=[],this.emitIds()},emitIds(){this.$emit("update:modelValue",this.files.filter(e=>e.uploadId).map(e=>e.uploadId))}}};export{d as default};
