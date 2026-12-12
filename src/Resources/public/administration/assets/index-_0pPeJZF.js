const{Mixin:a}=Shopware,o={template:`
<div class="lo-order-number-year" :class="lddDesignClass">
    <mt-banner v-if="!canRead" variant="info">{{ $tc('ld-ordo.orderNumberYear.noRight') }}</mt-banner>
    <sw-skeleton v-else-if="isLoading" />
    <mt-banner v-else-if="loadError" variant="critical">{{ $tc('ld-ordo.orderNumberYear.loadError') }}</mt-banner>
    <template v-else-if="view">
        <div class="lo-order-number-year__state">
            <ldd-status
                :state="view.active ? 'ok' : 'off'"
                :label="$tc(view.active ? 'ld-ordo.orderNumberYear.active' : 'ld-ordo.orderNumberYear.inactive')"
            />
            <span class="ldd-muted">{{ $tc('ld-ordo.orderNumberYear.target', 0, { year: view.year, target: view.target }) }}</span>
        </div>
        <p class="ldd-muted">{{ $tc('ld-ordo.orderNumberYear.savedHint') }}</p>

        <table v-if="view.ranges?.length" class="lo-order-detail__positions lo-order-number-year__ranges">
            <thead>
                <tr>
                    <th>{{ $tc('ld-ordo.orderNumberYear.columnPattern') }}</th>
                    <th>{{ $tc('ld-ordo.orderNumberYear.columnScope') }}</th>
                    <th class="lo-num">{{ $tc('ld-ordo.orderNumberYear.columnStart') }}</th>
                    <th class="lo-num">{{ $tc('ld-ordo.orderNumberYear.columnLast') }}</th>
                    <th class="lo-num">{{ $tc('ld-ordo.orderNumberYear.columnNext') }}</th>
                    <th>{{ $tc('ld-ordo.orderNumberYear.columnState') }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="range in view.ranges" :key="range.id">
                    <td><code>{{ range.pattern }}</code></td>
                    <td>{{ scope(range) }}</td>
                    <td class="lo-num">{{ range.start ?? '–' }}</td>
                    <td class="lo-num">{{ range.lastValue ?? '–' }}</td>
                    <td class="lo-num"><strong>{{ range.next ?? '–' }}</strong></td>
                    <td>
                        <ldd-status v-if="!applies(range)" state="off" :label="$tc('ld-ordo.orderNumberYear.otherPattern')" :title="$tc('ld-ordo.orderNumberYear.otherPatternHelp', 0, { pattern: '{n}' })" />
                        <ldd-status v-else-if="range.raised" state="ok" :label="$tc('ld-ordo.orderNumberYear.raised', 0, { year: view.year })" />
                        <ldd-status v-else state="warn" :label="$tc('ld-ordo.orderNumberYear.notRaised')" :title="$tc('ld-ordo.orderNumberYear.notRaisedHelp')" />
                    </td>
                </tr>
            </tbody>
        </table>
        <p v-else class="ldd-muted">{{ $tc('ld-ordo.orderNumberYear.noRanges') }}</p>

        <h4 class="lo-order-number-year__subtitle">{{ $tc('ld-ordo.orderNumberYear.history') }}</h4>
        <ol v-if="history.length" class="lo-order-number-year__history">
            <li v-for="(entry, index) in history" :key="index">
                <span class="ldd-muted">{{ formatDateTime(entry.at) }}</span>
                {{ $tc('ld-ordo.orderNumberYear.historyEntry', 0, { year: entry.year, from: entry.from ?? '–', to: entry.to ?? '–' }) }}
            </li>
        </ol>
        <p v-else class="ldd-muted">{{ $tc('ld-ordo.orderNumberYear.historyEmpty') }}</p>
    </template>
</div>`,inject:["acl"],mixins:[a.getByName("ldd-design")],props:{value:{required:!1,default:null}},data(){return{view:null,isLoading:!1,loadError:!1}},computed:{canRead(){return this.acl.can("ld_ordo.admin")},history(){var e;return[...((e=this.view)==null?void 0:e.history)||[]].sort((r,t)=>String(r.at)<String(t.at)?1:-1)}},created(){this.load()},methods:{async load(){if(this.canRead){this.isLoading=!0,this.loadError=!1;try{const e=Shopware.Application.getContainer("init").httpClient,r={Authorization:`Bearer ${Shopware.Service("loginService").getToken()}`},{data:t}=await e.get("/_action/ld-ordo/order-number-year",{headers:r});this.view=t}catch{this.loadError=!0}finally{this.isLoading=!1}}},applies(e){return String(e.pattern||"").trim()==="{n}"},scope(e){var t;const r=((t=e.salesChannelIds)==null?void 0:t.length)||0;return r?this.$tc("ld-ordo.orderNumberYear.salesChannels",r,{count:r}):this.$tc("ld-ordo.orderNumberYear.allSalesChannels")},formatDateTime(e){return e?Shopware.Utils.format.date(e):"–"}}};export{o as default};
