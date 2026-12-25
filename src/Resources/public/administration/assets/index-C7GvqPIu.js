import{G as e}from"./ld-ordo-DrACa258.js";const o={template:`
<div class="lo-order-file-actions">
    <p class="lo-order-file-actions__position ldd-muted">
        {{ $tc('ld-ordo.detail.pathTitle', 0, { number: number }) }}<template v-if="position.orderLineItem?.label"> · {{ position.orderLineItem.label }}</template>
    </p>
    <lo-order-path
        :key="'path-' + position.id"
        :ordo-order-id="ordoOrderId"
        :position-id="position.id"
        :position="position"
        :station-id="stationId"
        :order-id="orderId"
        :position-label="number"
        compact
        @changed="$emit('changed', $event)"
    />
</div>`,emits:["changed"],props:{ordoOrderId:{type:String,required:!0},position:{type:Object,required:!0},orderId:{type:String,default:null},orderNumber:{type:String,default:null},stationId:{type:String,default:null}},computed:{number(){return e(this.position,this.orderNumber)}}};export{o as default};
