import{a as i}from"./service-api-UTIhPFjm.js";/* empty css                        */import{y as l}from"./ld-ordo-D0lmn29b.js";const{Mixin:o}=Shopware,c=[["salutation","Sehr geehrte Frau Muster"],["name","Muster GmbH"],["firstName","Erika"],["lastName","Muster"],["company","Muster GmbH"],["customerNumber","10001"],["orderNumber","10023"],["position"," – Pos. 2"],["positionNumber","10023 - 2"],["positionLabel","Aufkleber rund 80 mm"],["offerNumber","AN-10012"],["offerValidUntil","31.12.2026"],["inquiryTopic","Sendung"],["returnNumber","RT-10001"],["userName","Max Kundenservice"],["shopName","Lohndruckerei"]],d=["order","position","offer","inquiry","complaint","return"],a=()=>({id:null,technicalName:"",contexts:[],active:!0,position:100,texts:{"de-DE":{label:"",subject:"",body:""},"en-GB":{label:"",subject:"",body:""}}}),v={template:`
<ldd-workspace-frame
    class="lo-service-page lo-text-templates"
    route="ld.ordo.workspace"
    active="text-templates"
    :title="$tc('ld-ordo.workspace.title')"
    icon="regular-envelope"
    :heading="$tc('ld-ordo-service.templates.title')"
    :info="$tc('ld-ordo-service.templates.info')"
>
    <!-- 1.41 W1: eine Suche für alles in der Leiste -->
    <template #search><lo-search /></template>
    <div class="lo-service-page__body">
        <!-- F3 (DESIGN.md 7.46): Route ohne meta.privilege; ohne Recht nur die Hinweiszeile, beim bloßen Ansehen dazu die Zeile oben -->
        <ldd-view-note v-if="!canView" :who="$tc('ld-ordo-station.setup.noRightWho')" :action="$tc('ld-ordo-service.templates.noRightAction')" />
        <ldd-view-note v-else-if="!canEdit" :station="$tc('ld-ordo-service.templates.title')" :who="$tc('ld-ordo-station.setup.noRightWho')" />
        <ldd-help-hint v-if="canView" :title="$tc('ld-ordo-service.templates.hintTitle')">{{ $tc('ld-ordo-service.templates.hint') }}</ldd-help-hint>
        <template v-if="!canView" />
        <sw-skeleton v-else-if="loading && !loaded" />
        <mt-banner v-else-if="error" variant="critical">{{ error }}</mt-banner>
        <div v-else class="lo-service-page__grid">
            <div class="lo-service-page__list">
                <mt-button variant="secondary" size="small" @click="create">{{ $tc('ld-ordo-service.templates.add') }}</mt-button>
                <button
                    v-for="template in templates"
                    :key="template.id"
                    type="button"
                    :class="{ 'is--active': current && current.id === template.id }"
                    @click="edit(template)"
                >
                    <b>{{ label(template) }}</b>
                    <ldd-chip v-if="!template.active" color="neutral" :label="$tc('ld-ordo-service.templates.inactive')" />
                    <div class="ldd-muted">{{ contextsLabel(template.contexts) }}</div>
                </button>
                <mt-empty-state
                    v-if="!templates.length"
                    :headline="$tc('ld-ordo-service.templates.emptyTitle')"
                    :description="$tc('ld-ordo-service.templates.emptyText')"
                    icon="regular-envelope"
                />
            </div>

            <div v-if="current" class="lo-service-page__form">
                <mt-text-field
                    v-model="current.texts[locale].label"
                    required
                    :label="$tc('ld-ordo-service.templates.label')"
                    :help-text="$tc('ld-ordo-service.templates.labelHelp')"
                />
                <ldd-tabs :items="localeTabs" :active="locale" :aria-label="$tc('ld-ordo-service.templates.language')" @select="locale = $event" />
                <mt-text-field
                    v-model="current.texts[locale].subject"
                    :label="$tc('ld-ordo-service.templates.subject')"
                    :help-text="$tc('ld-ordo-service.templates.subjectHelp')"
                />
                <div>
                    <b>{{ $tc('ld-ordo-service.templates.body') }}</b>
                    <sw-help-text :text="$tc('ld-ordo-service.templates.bodyHelp')" />
                    <ldd-token-editor v-if="hasTokenEditor" v-model="current.texts[locale].body" :tokens="tokens" :rows="12" />
                    <!-- hilfetext: nein (Hilfe steht am Titel) -->
                    <mt-textarea v-else v-model="current.texts[locale].body" />
                </div>
                <mt-text-field
                    v-model="current.technicalName"
                    required
                    :disabled="!!current.id"
                    :label="$tc('ld-ordo-service.templates.technicalName')"
                    :help-text="$tc('ld-ordo-service.templates.technicalNameHelp')"
                />
                <sw-multi-select
                    v-model:value="current.contexts"
                    :label="$tc('ld-ordo-service.templates.contexts')"
                    :help-text="$tc('ld-ordo-service.templates.contextsHelp')"
                    :options="contextOptions"
                />
                <mt-number-field
                    v-model="current.position"
                    number-type="int"
                    :min="0"
                    :label="$tc('ld-ordo-service.templates.position')"
                    :help-text="$tc('ld-ordo-service.templates.positionHelp')"
                />
                <mt-switch v-model="current.active" :label="$tc('ld-ordo-service.templates.active')" :help-text="$tc('ld-ordo-service.templates.activeHelp')" />

                <div class="lo-text-templates__preview">
                    <mt-text-field
                        v-model="previewOrder"
                        :label="$tc('ld-ordo-service.templates.previewOrder')"
                        :help-text="$tc('ld-ordo-service.templates.previewOrderHelp')"
                    />
                    <mt-button variant="secondary" size="small" :disabled="previewing" @click="runPreview">{{ $tc('ld-ordo-service.templates.previewRun') }}</mt-button>
                    <template v-if="preview">
                        <p v-if="preview.subject"><b>{{ preview.subject }}</b></p>
                        <pre class="lo-text-templates__preview-text">{{ preview.body }}</pre>
                        <mt-banner v-if="preview.mailtoLength > 1800" variant="attention">{{ $tc('ld-ordo-service.templates.tooLong') }}</mt-banner>
                    </template>
                </div>

                <div class="lo-service-page__actions">
                    <mt-button v-if="current.id" variant="critical" size="small" :disabled="saving" @click="confirmDelete = true">{{ $tc('ld-ordo-service.templates.delete') }}</mt-button>
                    <mt-button variant="primary" size="small" :disabled="saving" :is-loading="saving" @click="save">{{ $tc('ld-ordo-service.templates.save') }}</mt-button>
                </div>
            </div>
        </div>
    </div>

    <sw-modal v-if="confirmDelete" :title="$tc('ld-ordo-service.templates.deleteTitle')" variant="small" @modal-close="confirmDelete = false">
        <p>{{ $tc('ld-ordo-service.templates.deleteText', 0, { label: label(current) }) }}</p>
        <template #modal-footer>
            <mt-button variant="secondary" size="small" @click="confirmDelete = false">{{ $tc('global.default.cancel') }}</mt-button>
            <mt-button variant="critical" size="small" @click="remove">{{ $tc('ld-ordo-service.templates.delete') }}</mt-button>
        </template>
    </sw-modal>
</ldd-workspace-frame>`,inject:["repositoryFactory"],mixins:[o.getByName("notification")],data(){return{templates:[],current:null,locale:"de-DE",loading:!1,loaded:!1,error:null,saving:!1,confirmDelete:!1,previewOrder:"",preview:null,previewing:!1}},computed:{canView(){const e=Shopware.Service("acl");return!!(e!=null&&e.can("ld_ordo.setup_view")||e!=null&&e.can("ld_ordo.setup"))},canEdit(){var e;return!!((e=Shopware.Service("acl"))!=null&&e.can("ld_ordo.setup"))},hasTokenEditor(){return Shopware.Component.getComponentRegistry().has("ldd-token-editor")},tokens(){return c.map(([e,t])=>({key:e,label:this.$tc(`ld-ordo-service.templates.tokens.${e}`),example:t}))},localeTabs(){return[{name:"de-DE",icon:"regular-globe",label:"Deutsch"},{name:"en-GB",icon:"regular-globe",label:"English"}]},contextOptions(){return d.map(e=>({value:e,label:this.$tc(`ld-ordo-service.templates.context.${e}`)}))}},created(){this.canView&&this.load()},methods:{label(e){var t,r;return((r=(t=e==null?void 0:e.texts)==null?void 0:t["de-DE"])==null?void 0:r.label)||(e==null?void 0:e.technicalName)||"–"},contextsLabel(e){return e!=null&&e.length?e.map(t=>this.$tc(`ld-ordo-service.templates.context.${t}`)).join(", "):this.$tc("ld-ordo-service.templates.everywhere")},async load(){var e;this.loading=!0,this.error=null;try{if(this.templates=await i.textTemplates(),(e=this.current)!=null&&e.id){const t=this.templates.find(r=>r.id===this.current.id);this.current=t?this.copy(t):null}}catch(t){this.error=l(t,this.$tc("ld-ordo-service.templates.loadError"))}finally{this.loading=!1,this.loaded=!0}},copy(e){const t=a(),r=e.texts||{};return{...t,...JSON.parse(JSON.stringify(e)),texts:{"de-DE":{...t.texts["de-DE"],...r["de-DE"]||{}},"en-GB":{...t.texts["en-GB"],...r["en-GB"]||{}}}}},create(){this.current=a(),this.locale="de-DE",this.preview=null},edit(e){this.current=this.copy(e),this.preview=null},async save(){this.saving=!0;try{const e=await i.saveTextTemplate(this.current);this.createNotificationSuccess({message:this.$tc("ld-ordo-service.templates.saved")}),this.current=this.copy(e),await this.load()}catch(e){this.createNotificationError({message:l(e,this.$tc("ld-ordo-service.templates.saveError"))})}finally{this.saving=!1}},async remove(){this.confirmDelete=!1;try{await i.deleteTextTemplate(this.current.id),this.current=null,await this.load()}catch(e){this.createNotificationError({message:l(e,this.$tc("ld-ordo-service.templates.saveError"))})}},async orderIdOf(e){var s;if(!e)return null;const t=new Shopware.Data.Criteria(1,1);return t.addFilter(Shopware.Data.Criteria.equals("orderNumber",e.trim())),((s=(await this.repositoryFactory.create("order").search(t,Shopware.Context.api)).first())==null?void 0:s.id)||null},async runPreview(){this.previewing=!0;try{const e=await this.orderIdOf(this.previewOrder);this.previewOrder&&!e&&this.createNotificationWarning({message:this.$tc("ld-ordo-service.templates.previewNoOrder")});const t={[this.locale]:this.current.texts[this.locale],"de-DE":this.current.texts["de-DE"]};this.preview=await i.previewTextTemplate({texts:t,context:"order",id:e})}catch(e){this.createNotificationError({message:l(e,this.$tc("ld-ordo-service.templates.saveError"))})}finally{this.previewing=!1}}}};export{d as CONTEXTS,c as TOKENS,v as default};
