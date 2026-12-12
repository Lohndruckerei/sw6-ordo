const{Mixin:n}=Shopware,h={template:`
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
</mt-card>`,inject:["acl"],mixins:[n.getByName("notification"),n.getByName("lo-edit")],props:{ordoOrderId:{type:String,required:!0},positionNumbers:{type:Object,default:()=>({})}},data(){return{archive:null,keepReason:"",isSaving:!1,isBusy:!1}},computed:{canKeep(){return this.loCanEdit&&this.acl.can("ld_ordo.editor")},api(){return{httpClient:Shopware.Application.getContainer("init").httpClient,headers:{Authorization:`Bearer ${Shopware.Service("loginService").getToken()}`}}}},created(){this.load()},methods:{async load(){const{httpClient:e,headers:i}=this.api;try{const{data:t}=await e.get(`/_action/ld-ordo/order/${this.ordoOrderId}/archive`,{headers:i});this.archive=t,this.keepReason=t.keepReason||""}catch(t){this.archive={files:[],keep:!1},this.createNotificationError({message:this.errorText(t)||this.$tc("ld-ordo.archive.error")})}},async saveKeep(e){const{httpClient:i,headers:t}=this.api;this.isSaving=!0;try{await i.post(`/_action/ld-ordo/order/${this.ordoOrderId}/archive-keep`,{keep:e,reason:this.keepReason},{headers:t}),this.createNotificationSuccess({message:this.$tc(e?"ld-ordo.archive.keepOn":"ld-ordo.archive.keepOff")}),await this.load()}catch(o){this.createNotificationError({message:this.errorText(o)||this.$tc("ld-ordo.archive.error")})}finally{this.isSaving=!1}},async download(e){var o,r,s,c;const{httpClient:i,headers:t}=this.api;this.isBusy=!0;try{const d=await i.get(`/_action/ld-ordo/archive/${e.id}/download`,{headers:t,responseType:"blob"}),a=window.URL.createObjectURL(d.data),l=document.createElement("a");l.href=a,l.download=e.name,document.body.appendChild(l),l.click(),l.remove(),window.URL.revokeObjectURL(a)}catch(d){let a=this.errorText(d);if(!a&&((o=d==null?void 0:d.response)==null?void 0:o.data)instanceof Blob)try{a=(c=(s=(r=JSON.parse(await d.response.data.text()))==null?void 0:r.errors)==null?void 0:s[0])==null?void 0:c.detail}catch{a=null}this.createNotificationError({message:a||this.$tc("ld-ordo.archive.downloadError")})}finally{this.isBusy=!1}},errorText(e){var i,t,o,r;return((r=(o=(t=(i=e==null?void 0:e.response)==null?void 0:i.data)==null?void 0:t.errors)==null?void 0:o[0])==null?void 0:r.detail)||null},kindLabel(e){const i=`ld-ordo.archive.kinds.${e}`;return this.$te(i)?this.$tc(i):e},formatDate(e){return e?Shopware.Utils.format.date(e,{hour:void 0,minute:void 0}):"–"},formatSize(e){if(!e&&e!==0)return"–";const i=["B","KB","MB","GB"];let t=e,o=0;for(;t>=1024&&o<i.length-1;)t/=1024,o+=1;return`${t.toLocaleString(void 0,{maximumFractionDigits:o?1:0})} ${i[o]}`}}};export{h as default};
