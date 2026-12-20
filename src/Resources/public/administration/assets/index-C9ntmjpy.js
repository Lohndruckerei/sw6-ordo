import{s,D as a}from"./deadline-C0giVW3L.js";const d={template:`
<ldd-status
    v-if="show"
    class="lo-deadline-status"
    :state="status"
    :label="label"
    :title="help"
    :aria-label="label + ' – ' + help"
/>`,props:{deadline:{type:Object,required:!1,default:null},prefix:{type:String,required:!1,default:""},quiet:{type:Boolean,required:!1,default:!1}},computed:{status(){var e;return a[(e=this.deadline)==null?void 0:e.state]||null},show(){return!!this.status&&!(this.quiet&&this.deadline.state==="green")},label(){const e=this.$tc(`ld-ordo.deadline.state.${this.deadline.state}`);return this.prefix?`${this.prefix}: ${e}`:e},help(){const e=this.deadline||{},t=[this.$tc(`ld-ordo.deadline.basis.${e.basis}`,0,{finish:s(e.finishDate)}),this.$tc("ld-ordo.deadline.due",0,{due:s(e.dueDate)}),this.$tc("ld-ordo.deadline.buffer",Math.abs(Number(e.bufferDays)||0),{count:e.bufferDays})];return e.transitDays&&t.push(this.$tc("ld-ordo.deadline.transit",e.transitDays,{count:e.transitDays})),t.join(" · ")}}};export{d as default};
