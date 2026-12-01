const s="ld-workspace-",r="popup=yes,width=1440,height=900";function n(){var t,a,o,i;const e=(a=(t=Shopware.Application).getApplicationRoot)==null?void 0:a.call(t);return e&&((i=(o=e.config)==null?void 0:o.globalProperties)==null?void 0:i.$router)||null}function l(e){return s+String(e).replace(/[^a-z0-9]+/gi,"-")}function c(){return typeof window.name=="string"&&window.name.startsWith(s)}function u(e,t={}){const a=n();if(!a)return null;const{href:o}=a.resolve({name:e,params:t}),i=window.open(o,l(e),r);return i==null||i.focus(),i}function d(){return window.ldAdminWorkspaces??null}const p={template:`
<div class="lo-workspace-frame" :class="loDesignClass">
    <header class="lo-workspace-frame__bar">
        <slot name="brand">
            <a href="#" class="lo-workspace-frame__brand" @click.prevent="toHome">
                <mt-icon :name="icon" size="20px" />
                {{ title }}
            </a>
        </slot>

        <slot name="tabs">
            <lo-tabs
                v-if="areas.length > 1"
                class="lo-workspace-frame__tabs"
                :items="areas"
                :active="active || ''"
                :aria-label="$tc('lo-design.workspace.areasLabel')"
                @select="$emit('select', $event)"
            />
        </slot>

        <span class="lo-workspace-frame__spacer"></span>

        <slot name="actions" />

        <lo-design-switch v-if="designSwitch" />

        <nav
            v-if="others.length"
            class="lo-workspace-frame__switch"
            :aria-label="$tc('lo-design.workspace.switchLabel')"
        >
            <mt-button
                v-for="workspace in others"
                :key="workspace.route"
                variant="secondary"
                size="small"
                @click="switchTo(workspace)"
            >
                <mt-icon :name="workspace.icon" size="14px" />
                {{ $tc(workspace.title) }}
            </mt-button>
        </nav>

        <span v-if="userName" class="lo-workspace-frame__user">{{ userName }}</span>

        <mt-button
            v-if="!inWindow"
            v-tooltip="$tc('lo-design.workspace.openWindowHelp')"
            variant="secondary"
            size="small"
            @click="openWindow"
        >
            <mt-icon name="regular-external-link" size="14px" />
            {{ $tc('lo-design.workspace.openWindow') }}
        </mt-button>
        <mt-button v-if="showAdministration" variant="secondary" size="small" @click="toAdministration">
            {{ $tc('lo-design.workspace.toAdministration') }}
        </mt-button>
        <mt-button variant="secondary" size="small" @click="logout">
            {{ $tc('lo-design.workspace.logout') }}
        </mt-button>
    </header>

    <main class="lo-workspace-frame__main">
        <template v-if="fileTitle !== null">
            <mt-button class="lo-workspace-frame__back" variant="secondary" @click="$emit('close-file')">
                <mt-icon name="regular-chevron-left-xs" size="12px" />
                {{ backLabel || $tc('lo-design.workspace.back') }}
            </mt-button>
            <div class="lo-workspace-frame__head">
                <h1 class="lo-workspace-frame__heading">{{ fileTitle }}</h1>
                <slot name="heading-actions" />
            </div>
        </template>

        <template v-else-if="active">
            <div v-if="heading" class="lo-workspace-frame__head">
                <h1 class="lo-workspace-frame__heading">{{ heading }}</h1>
                <slot name="heading-actions" />
            </div>
            <lo-info-card
                v-if="info"
                :key="route + '.' + active"
                :name="'workspace-' + active"
                :title="heading || title"
            >
                {{ info }}
            </lo-info-card>
        </template>

        <mt-empty-state
            v-else-if="!areas.length"
            :headline="$tc('lo-design.workspace.noAreaTitle')"
            :description="$tc('lo-design.workspace.noAreaText')"
            icon="regular-lock"
        />

        <slot />
    </main>
</div>`,inject:["loginService"],mixins:[Shopware.Mixin.getByName("lo-design")],emits:["select","close-file"],props:{route:{type:String,required:!0},title:{type:String,required:!0},icon:{type:String,required:!1,default:"regular-clipboard"},areas:{type:Array,required:!1,default:()=>[]},active:{type:String,required:!1,default:null},heading:{type:String,required:!1,default:null},info:{type:String,required:!1,default:null},fileTitle:{type:String,required:!1,default:null},backLabel:{type:String,required:!1,default:null},adminRoute:{type:String,required:!1,default:null},designSwitch:{type:Boolean,required:!1,default:!0}},watch:{active(){this.scrollTop()},fileTitle(e,t){e===null!=(t===null)&&this.scrollTop()}},metaInfo(){return{title:this.title}},data(){return{inWindow:c()}},computed:{registry(){return d()},own(){var e;return((e=this.registry)==null?void 0:e.workspaces.find(t=>t.route===this.route))||null},others(){var e;return(((e=this.registry)==null?void 0:e.allowed())||[]).filter(t=>t.route!==this.route)},administrationRoute(){var e;return this.adminRoute||((e=this.own)==null?void 0:e.adminRoute)||null},showAdministration(){var e;return!!this.administrationRoute&&!((e=this.registry)!=null&&e.isWorkspaceOnly())},userName(){const e=Shopware.Store.get("session").currentUser;return e?`${e.firstName||""} ${e.lastName||""}`.trim()||e.username:""}},methods:{scrollTop(){var e,t;(t=(e=this.$el)==null?void 0:e.scrollTo)==null||t.call(e,{top:0})},toHome(){this.$router.push({name:this.route})},switchTo(e){this.$router.push({name:e.route})},openWindow(){u(this.$route.name||this.route,this.$route.params)},toAdministration(){this.$router.push({name:this.administrationRoute})},logout(){this.loginService.logout(),this.$router.push({name:"sw.login.index"})}}};export{p as default};
