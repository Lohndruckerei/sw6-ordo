import{K as h,g as v,y as p}from"./ld-ordo-DrACa258.js";const{Mixin:n}=Shopware,m={template:`
<mt-card :title="$tc('ld-ordo.archive.title')" position-identifier="lo-archive-files" class="lo-archive-files">
    <sw-skeleton v-if="!archive" />
    <template v-else>
        <dl class="lo-order-detail__facts">
            <dt>{{ $tc('ld-ordo.archive.completedAt') }}</dt>
            <dd>{{ archive.completedAt ? formatDate(archive.completedAt) : $tc('ld-ordo.archive.notCompleted') }}</dd>
            <dt>{{ $tc('ld-ordo.archive.deletion') }}</dt>
            <dd>{{ archive.deletionActive ? $tc('ld-ordo.archive.deletionOn') : $tc('ld-ordo.archive.deletionOff') }}</dd>
        </dl>
        <div class="lo-archive-files__keep">
            <mt-switch
                :model-value="archive.keep"
                :label="$tc('ld-ordo.archive.keep')"
                :help-text="$tc('ld-ordo.archive.keepHelp')"
                :disabled="!canKeep || isSaving"
                @update:model-value="saveKeep"
            />
            <mt-text-field
                v-model="keepReason"
                :label="$tc('ld-ordo.archive.keepReason')"
                :help-text="$tc('ld-ordo.archive.keepReasonHelp')"
                :placeholder="$tc('ld-ordo.archive.keepReasonPlaceholder')"
                :disabled="!canKeep || isSaving"
            />
        </div>

        <sw-empty-state
            v-if="!archive.files.length"
            :absolute="false"
            icon="regular-archive"
            :title="$tc('ld-ordo.archive.emptyTitle')"
            :subline="$tc('ld-ordo.archive.emptyText')"
        />
        <table v-else class="lo-order-detail__positions">
            <thead>
                <tr>
                    <th>{{ $tc('ld-ordo.detail.columnPosition') }}</th>
                    <th>{{ $tc('ld-ordo.archive.columnFile') }}</th>
                    <th class="lo-num">{{ $tc('ld-ordo.archive.columnSize') }}</th>
                    <th>{{ $tc('ld-ordo.archive.columnStored') }}</th>
                    <th>{{ $tc('ld-ordo.archive.columnRetention') }}</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="file in archive.files" :key="file.id">
                    <td>
                        <div v-if="positionNumbers[file.lineItemId]" class="lo-posnr">{{ positionNumbers[file.lineItemId] }}</div>
                        {{ file.positionLabel || '–' }}
                    </td>
                    <td>
                        <strong>{{ file.name }}</strong>
                        <div class="ldd-muted">{{ kindLabel(file.kind) }} · {{ $tc('ld-ordo.archive.version', { version: file.version }) }}</div>
                    </td>
                    <td class="lo-num">{{ formatSize(file.size) }}</td>
                    <td>
                        {{ formatDate(file.createdAt) }}
                        <div class="ldd-muted">{{ file.source }}</div>
                    </td>
                    <td>
                        <ldd-status
                            v-if="file.deletedAt"
                            state="off"
                            :label="$tc('ld-ordo.archive.deletedAt', { date: formatDate(file.deletedAt) })"
                            :title="file.deletion?.rule || ''"
                        />
                        <template v-else-if="file.dueAt">{{ $tc('ld-ordo.archive.dueAt', { date: formatDate(file.dueAt) }) }}</template>
                        <template v-else>{{ $tc('ld-ordo.archive.noDue') }}</template>
                        <div class="ldd-muted">{{ file.rule }}</div>
                    </td>
                    <td class="lo-order-detail__action">
                        <mt-button
                            v-if="!file.deletedAt"
                            size="x-small"
                            variant="secondary"
                            :disabled="isBusy"
                            :title="$tc('ld-ordo.archive.downloadHelp')"
                            @click="download(file)"
                        >
                            {{ $tc('ld-ordo.archive.download') }}
                        </mt-button>
                    </td>
                </tr>
            </tbody>
        </table>
    </template>
</mt-card>`,inject:["acl"],mixins:[n.getByName("notification"),n.getByName("lo-edit")],props:{ordoOrderId:{type:String,required:!0},positionNumbers:{type:Object,default:()=>({})}},data(){return{archive:null,keepReason:"",isSaving:!1,isBusy:!1}},computed:{canKeep(){return this.loCanEdit&&this.acl.can("ld_ordo.editor")},api(){return{httpClient:Shopware.Application.getContainer("init").httpClient,headers:p()}}},created(){this.load()},methods:{async load(){const{httpClient:e,headers:t}=this.api;try{const{data:i}=await e.get(`/_action/ld-ordo/order/${this.ordoOrderId}/archive`,{headers:t});this.archive=i,this.keepReason=i.keepReason||""}catch(i){this.archive={files:[],keep:!1},this.createNotificationError({message:this.errorText(i)||this.$tc("ld-ordo.archive.error")})}},async saveKeep(e){const{httpClient:t,headers:i}=this.api;this.isSaving=!0;try{await t.post(`/_action/ld-ordo/order/${this.ordoOrderId}/archive-keep`,{keep:e,reason:this.keepReason},{headers:i}),this.createNotificationSuccess({message:this.$tc(e?"ld-ordo.archive.keepOn":"ld-ordo.archive.keepOff")}),await this.load()}catch(o){this.createNotificationError({message:this.errorText(o)||this.$tc("ld-ordo.archive.error")})}finally{this.isSaving=!1}},async download(e){var o,r,s,c;const{httpClient:t,headers:i}=this.api;this.isBusy=!0;try{const a=await t.get(`/_action/ld-ordo/archive/${e.id}/download`,{headers:i,responseType:"blob"}),d=window.URL.createObjectURL(a.data),l=document.createElement("a");l.href=d,l.download=e.name,document.body.appendChild(l),l.click(),l.remove(),window.URL.revokeObjectURL(d)}catch(a){let d=this.errorText(a);if(!d&&((o=a==null?void 0:a.response)==null?void 0:o.data)instanceof Blob)try{d=(c=(s=(r=JSON.parse(await a.response.data.text()))==null?void 0:r.errors)==null?void 0:s[0])==null?void 0:c.detail}catch{d=null}this.createNotificationError({message:d||this.$tc("ld-ordo.archive.downloadError")})}finally{this.isBusy=!1}},errorText(e){var t,i,o,r;return((r=(o=(i=(t=e==null?void 0:e.response)==null?void 0:t.data)==null?void 0:i.errors)==null?void 0:o[0])==null?void 0:r.detail)||null},kindLabel(e){const t=`ld-ordo.archive.kinds.${e}`;return this.$te(t)?this.$tc(t):e},formatDate(e){return e?v(e):"–"},formatSize(e){return h(e)}}};export{m as default};
