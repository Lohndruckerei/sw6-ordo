import{w as d,A as p,d as m}from"./ld-ordo-CFlk1Tnz.js";const u={forward:{icon:"regular-long-arrow-right",variant:"primary",reason:!1},back:{icon:"regular-undo",variant:"secondary",reason:!0},move:{icon:"regular-arrows",variant:"secondary",reason:!0},skip:{icon:"regular-forward",variant:"secondary",reason:!0},reroute:{icon:"regular-exchange-s",variant:"secondary",reason:!0},hold:{icon:"regular-pause",variant:"secondary",reason:!1},resume:{icon:"regular-play",variant:"secondary",reason:!1},problem:{icon:"regular-exclamation-triangle",variant:"secondary",reason:!0},followup:{icon:"regular-calendar",variant:"secondary",reason:!1},contact:{icon:"regular-envelope",variant:"secondary",reason:!1},specific:{icon:"regular-checkmark",variant:"primary",reason:!1}},f=["back","move","reroute"],h=()=>{const t=new Date,n=o=>String(o).padStart(2,"0");return`${t.getFullYear()}-${n(t.getMonth()+1)}-${n(t.getDate())}`},y={template:`
<div v-if="ordered.length || showMove || hasSlot()" class="ldd-station-actions" :class="[lddDesignClass, { 'is--compact': compact }]" role="toolbar" :aria-label="$tc('ldd-design.stationActions.label')">
    <div class="ldd-station-actions__buttons">
        <ldd-move v-if="showMove && !mainShown" v-bind="move" :disabled="isBusy || !!move.disabled" @moved="onMoved" />
        <template v-for="action in shown" :key="action.key">
            <ldd-contact
                v-if="action.key === 'contact'"
                class="ldd-station-actions__contact"
                v-bind="action.contact || {}"
                :compact="compact"
                @contact="onContact(action, $event)"
            />
            <ldd-next-step
                v-else-if="action.isMain && action.next"
                ref="nextStep"
                :next="action.next"
                :targets="action.targets || []"
                :checks="action.checks || []"
                :substeps="action.substeps || []"
                :requires-substeps="!!action.requiresSubsteps"
                :reason-required="!!action.reasonRequired"
                :text="action.text || ''"
                :compact="compact"
                :busy="isBusy"
                :disabled="!!action.disabled"
                :error="nextError"
                @substep="onSubstep(action, $event)"
                @next="onNext(action, $event)"
            />
            <mt-button
                v-else
                size="small"
                :variant="action.isMain ? 'primary' : action.variant"
                :class="{ 'is--main': action.isMain, 'is--icon': compact && !action.isMain }"
                :disabled="isBusy || !!action.disabled"
                :aria-label="compact && !action.isMain ? action.text : null"
                v-tooltip="{ message: tooltipOf(action), disabled: !tooltipOf(action), showOnDisabledElements: true }"
                @click="start(action)"
            >
                <mt-icon v-if="action.icon" :name="action.icon" size="12px" />
                <template v-if="!compact || action.isMain">{{ action.text }}</template>
            </mt-button>
            <ldd-move v-if="showMove && action.isMain" v-bind="move" :disabled="isBusy || !!move.disabled" @moved="onMoved" />
        </template>
        <slot name="contact" />
        <div v-if="rare.length" class="ldd-station-actions__more">
            <mt-button
                size="small"
                variant="secondary"
                class="is--icon"
                aria-haspopup="menu"
                :aria-expanded="moreOpen ? 'true' : 'false'"
                :aria-label="$tc('ldd-design.stationActions.more')"
                :disabled="isBusy"
                v-tooltip="$tc('ldd-design.stationActions.more')"
                @click="moreOpen = !moreOpen"
            >
                <mt-icon name="regular-ellipsis-h" size="12px" />
            </mt-button>
            <div v-if="moreOpen" class="ldd-station-actions__menu" role="menu">
                <template v-for="action in rare" :key="action.key">
                    <ldd-contact
                        v-if="action.key === 'contact'"
                        class="ldd-station-actions__contact"
                        v-bind="action.contact || {}"
                        @contact="onContact(action, $event)"
                    />
                    <button
                        v-else
                        type="button"
                        role="menuitem"
                        class="ldd-station-actions__menu-item"
                        :disabled="!!action.disabled"
                        :title="action.tooltip || null"
                        @click="moreOpen = false; start(action)"
                    >
                        <mt-icon v-if="action.icon" :name="action.icon" size="12px" />
                        {{ action.text }}
                    </button>
                </template>
            </div>
        </div>
        <slot />
    </div>
    <form v-if="pending && !useDialog" class="ldd-station-actions__reason" @submit.prevent="confirm">
        <label>
            <span>{{ $tc('ldd-design.stationActions.reasonLabel', 0, { action: pending.text }) }}</span>
            <textarea v-model="reason" rows="2" required></textarea>
        </label>
        <div class="ldd-station-actions__reason-buttons">
            <mt-button size="small" variant="primary" :disabled="isBusy || !reason.trim()" @click="confirm">{{ pending.text }}</mt-button>
            <mt-button size="small" variant="secondary" @click="cancel">{{ $tc('ldd-design.stationActions.cancel') }}</mt-button>
        </div>
    </form>
    <ldd-reason-modal
        v-if="pending && useDialog"
        :title="pending.text"
        :confirm-label="pending.text"
        :variant="pending.key === 'problem' ? 'critical' : 'primary'"
        :busy="isBusy"
        @confirm="({ reason: text }) => { reason = text; confirm(); }"
        @close="cancel"
    />
    <sw-modal
        v-if="followup"
        class="ldd-station-actions__followup"
        :class="lddDesignClass"
        :title="followup.text"
        variant="small"
        @modal-close="followup = null"
    >
        <label class="ldd-station-actions__field">
            <span>{{ $tc('ldd-design.stationActions.followupDate') }}</span>
            <input v-model="followupDate" type="date" :min="minDate" required />
        </label>
        <mt-textarea
            v-model="followupNote"
            :label="$tc('ldd-design.stationActions.followupNote')"
            :help-text="$tc('ldd-design.stationActions.followupHelp')"
            :maxlength="1000"
            required
        />
        <template #modal-footer>
            <mt-button size="small" variant="secondary" @click="followup = null">{{ $tc('ldd-design.stationActions.cancel') }}</mt-button>
            <mt-button size="small" variant="primary" :disabled="isBusy || !followupDate || !followupNote.trim()" @click="confirmFollowup">
                {{ followup.text }}
            </mt-button>
        </template>
    </sw-modal>
</div>`,inject:{lddWorkspace:{default:null}},mixins:[Shopware.Mixin.getByName("ldd-design")],emits:["action","moved"],props:{move:{type:Object,required:!1,default:null},actions:{type:Array,required:!1,default:null},station:{type:Object,required:!1,default:null},context:{type:Object,required:!1,default:()=>({})},busy:{type:Boolean,required:!1,default:!1},compact:{type:Boolean,required:!1,default:!1},reasonDialog:{type:Boolean,required:!1,default:!1}},data(){return{pending:null,reason:"",loadedActions:[],running:!1,moreOpen:!1,followup:null,followupDate:"",followupNote:"",nextError:null}},computed:{isBusy(){return this.busy||this.running},useDialog(){return this.compact||this.reasonDialog},minDate(){return h()},readOnly(){return!!this.lddWorkspace&&this.lddWorkspace.canEdit===!1},showMove(){const t=Shopware.Service("acl");return!!this.move&&!this.readOnly&&(!t||t.can("ld_ordo.move"))},ordered(){const t=(this.actions||this.loadedActions).filter(e=>e&&e.key).filter(e=>!this.readOnly||e.key==="contact").filter(e=>!this.showMove||!f.includes(e.key)),n=t.find(e=>e.main)||t.find(e=>e.key==="forward")||t.find(e=>e.key==="specific"),o=e=>{if(e===n)return-1;const a=m.indexOf(e.key);return a===-1?m.indexOf("contact")+.5:a};return t.map((e,a)=>({action:e,position:a})).sort((e,a)=>o(e.action)-o(a.action)||e.position-a.position).map(({action:e})=>{const a=u[e.key]&&e.key!=="specific",i=u[e.key]||u.specific;return{...i,...e,isMain:e===n,variant:e===n?"primary":e.variant||(a?i.variant:"secondary"),text:e.label||(a?this.$tc(`ldd-design.stationActions.${e.key}`):e.key)}})},shown(){return this.ordered.filter(t=>!this.inMenu(t))},rare(){return this.ordered.filter(t=>this.inMenu(t))},mainShown(){return this.shown.some(t=>t.isMain)},visible(){return this.ordered}},watch:{station(){this.load()},context(){this.load()}},created(){this.load(),document.addEventListener("click",this.onDocumentClick)},beforeUnmount(){document.removeEventListener("click",this.onDocumentClick)},methods:{hasSlot(){return!!this.$slots.contact||!!this.$slots.default&&!this.readOnly},inMenu(t){return this.showMove?!t.isMain&&!t.keep:this.compact&&p.includes(t.key)},onMoved(t){this.$emit("moved",t),this.load()},tooltipOf(t){return t.tooltip?t.tooltip:this.compact&&!t.isMain?t.text:""},load(){var t,n;if(this.actions||!this.station){this.loadedActions=[];return}(n=(t=d())==null?void 0:t.stationActions)==null||n.call(t,this.station,this.context).then(o=>{this.loadedActions=o||[]})},start(t){if(t.key==="followup"){this.followup=t,this.followupDate=t.date||"",this.followupNote="";return}if(t.reason){this.pending=t,this.reason="";return}this.run(t,null)},confirm(){if(!this.pending||!this.reason.trim())return;const t=this.pending,n=this.reason.trim();this.cancel(),this.run(t,n)},confirmFollowup(){if(!this.followup||!this.followupDate||!this.followupNote.trim())return;const t=this.followup,n=this.followupDate,o=this.followupNote.trim();this.followup=null,this.run(t,o,{date:n})},cancel(){this.pending=null,this.reason=""},onContact(t,n){this.$emit("action",{key:"contact",reason:null,contact:n}),typeof t.handler=="function"&&Promise.resolve().then(()=>t.handler({...this.context,contact:n})).catch(()=>null)},onNext(t,{target:n,reason:o,checks:e}){this.nextError=null;const a=()=>{var i,s,r,l,c;return((r=(s=(i=this.$refs.nextStep)==null?void 0:i[0])==null?void 0:s.closeDialog)==null?void 0:r.call(s))??((c=(l=this.$refs.nextStep)==null?void 0:l.closeDialog)==null?void 0:c.call(l))};if(this.$emit("action",{key:t.key,reason:o||null,target:n,checks:e}),typeof t.handler!="function"){a();return}this.running=!0,Promise.resolve().then(()=>t.handler({...this.context,reason:o||null,target:n,checks:e})).then(a).catch(i=>{var s,r,l,c;this.nextError=((c=(l=(r=(s=i==null?void 0:i.response)==null?void 0:s.data)==null?void 0:r.errors)==null?void 0:l[0])==null?void 0:c.detail)||(i==null?void 0:i.message)||this.$tc("ldd-design.nextStep.failed")}).finally(()=>{var i,s;this.running=!1,(s=(i=d())==null?void 0:i.refresh)==null||s.call(i),this.load()})},onSubstep(t,n){const o=(t.substeps||[]).find(e=>e.key===n);this.$emit("action",{key:`substep:${n}`,reason:null}),typeof(o==null?void 0:o.handler)=="function"&&Promise.resolve().then(()=>o.handler({...this.context})).catch(()=>null).finally(()=>this.load())},run(t,n,o={}){this.$emit("action",{key:t.key,reason:n,...o}),typeof t.handler=="function"&&(this.running=!0,Promise.resolve().then(()=>t.handler({...this.context,reason:n,...o})).catch(()=>null).finally(()=>{var e,a;this.running=!1,(a=(e=d())==null?void 0:e.refresh)==null||a.call(e),this.load()}))},onDocumentClick(t){var n,o;this.moreOpen&&((n=this.$el)!=null&&n.querySelector)&&!((o=this.$el.querySelector(".ldd-station-actions__more"))!=null&&o.contains(t.target))&&(this.moreOpen=!1)}}};export{y as default};
