import api from '../../service-api';
import '../lo-service-page.scss';
import { apiErrorText } from '../../../../ld-admin-design/api';

const { Mixin } = Shopware;

/** Platzhalter mit Beispiel (wie TextTemplateRules::PLACEHOLDERS). */
export const TOKENS = [
    ['salutation', 'Sehr geehrte Frau Muster'], ['name', 'Muster GmbH'], ['firstName', 'Erika'], ['lastName', 'Muster'],
    ['company', 'Muster GmbH'], ['customerNumber', '10001'], ['orderNumber', '10023'], ['position', ' – Pos. 2'],
    ['positionNumber', '10023 - 2'], ['positionLabel', 'Aufkleber rund 80 mm'], ['offerNumber', 'AN-10012'],
    ['offerValidUntil', '31.12.2026'], ['inquiryTopic', 'Sendung'], ['returnNumber', 'RT-10001'], ['userName', 'Max Kundenservice'],
    ['shopName', 'Lohndruckerei'],
];

export const CONTEXTS = ['order', 'position', 'offer', 'inquiry', 'complaint', 'return'];

const empty = () => ({
    id: null, technicalName: '', contexts: [], active: true, position: 100,
    texts: { 'de-DE': { label: '', subject: '', body: '' }, 'en-GB': { label: '', subject: '', body: '' } },
});

/**
 * Textbausteine pflegen (E17, Vertrag 1.26, admin-api.md 5.17.3; DESIGN.md 7.25 `ldd-token-editor`), Route `ld.ordo.text-templates`,
 * Recht `ld_ordo.setup` (Ansehen ab F3 auch mit `ld_ordo.setup_view`). Die Bausteine erscheinen am Knopf „Mail“ (Outlook); Shopware verschickt damit nichts.
 */
export default {
    template: `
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
</ldd-workspace-frame>`,

    inject: ['repositoryFactory'],

    mixins: [Mixin.getByName('notification')],

    data() {
        return {
            templates: [], current: null, locale: 'de-DE', loading: false, loaded: false, error: null, saving: false,
            confirmDelete: false, previewOrder: '', preview: null, previewing: false,
        };
    },

    computed: {
        /** F3: Ansehen mit `ld_ordo.setup_view` (Ordo Kern, `contract/einrichtung-ansehen`) oder `ld_ordo.setup`, ändern nur mit `ld_ordo.setup`. */
        canView() {
            const acl = Shopware.Service('acl');

            return !!(acl?.can('ld_ordo.setup_view') || acl?.can('ld_ordo.setup'));
        },
        canEdit() {
            return !!Shopware.Service('acl')?.can('ld_ordo.setup');
        },
        hasTokenEditor() {
            return Shopware.Component.getComponentRegistry().has('ldd-token-editor');
        },
        tokens() {
            return TOKENS.map(([key, example]) => ({ key, label: this.$tc(`ld-ordo-service.templates.tokens.${key}`), example }));
        },
        localeTabs() {
            return [{ name: 'de-DE', icon: 'regular-globe', label: 'Deutsch' }, { name: 'en-GB', icon: 'regular-globe', label: 'English' }];
        },
        contextOptions() {
            return CONTEXTS.map((value) => ({ value, label: this.$tc(`ld-ordo-service.templates.context.${value}`) }));
        },
    },

    created() {
        if (this.canView) {
            this.load();
        }
    },

    methods: {
        label(template) {
            return template?.texts?.['de-DE']?.label || template?.technicalName || '–';
        },
        contextsLabel(contexts) {
            return contexts?.length
                ? contexts.map((key) => this.$tc(`ld-ordo-service.templates.context.${key}`)).join(', ')
                : this.$tc('ld-ordo-service.templates.everywhere');
        },
        async load() {
            this.loading = true;
            this.error = null;
            try {
                this.templates = await api.textTemplates();
                if (this.current?.id) {
                    const fresh = this.templates.find((template) => template.id === this.current.id);
                    this.current = fresh ? this.copy(fresh) : null;
                }
            } catch (error) {
                this.error = apiErrorText(error, this.$tc('ld-ordo-service.templates.loadError'));
            } finally {
                this.loading = false;
                this.loaded = true;
            }
        },
        copy(template) {
            const base = empty();
            const texts = template.texts || {};

            return {
                ...base,
                ...JSON.parse(JSON.stringify(template)),
                texts: {
                    'de-DE': { ...base.texts['de-DE'], ...(texts['de-DE'] || {}) },
                    'en-GB': { ...base.texts['en-GB'], ...(texts['en-GB'] || {}) },
                },
            };
        },
        create() {
            this.current = empty();
            this.locale = 'de-DE';
            this.preview = null;
        },
        edit(template) {
            this.current = this.copy(template);
            this.preview = null;
        },
        async save() {
            this.saving = true;
            try {
                const saved = await api.saveTextTemplate(this.current);
                this.createNotificationSuccess({ message: this.$tc('ld-ordo-service.templates.saved') });
                this.current = this.copy(saved);
                await this.load();
            } catch (error) {
                this.createNotificationError({ message: apiErrorText(error, this.$tc('ld-ordo-service.templates.saveError')) });
            } finally {
                this.saving = false;
            }
        },
        async remove() {
            this.confirmDelete = false;
            try {
                await api.deleteTextTemplate(this.current.id);
                this.current = null;
                await this.load();
            } catch (error) {
                this.createNotificationError({ message: apiErrorText(error, this.$tc('ld-ordo-service.templates.saveError')) });
            }
        },
        async orderIdOf(number) {
            if (!number) {
                return null;
            }
            const criteria = new Shopware.Data.Criteria(1, 1);
            criteria.addFilter(Shopware.Data.Criteria.equals('orderNumber', number.trim()));
            const result = await this.repositoryFactory.create('order').search(criteria, Shopware.Context.api);

            return result.first()?.id || null;
        },
        async runPreview() {
            this.previewing = true;
            try {
                const id = await this.orderIdOf(this.previewOrder);
                if (this.previewOrder && !id) {
                    this.createNotificationWarning({ message: this.$tc('ld-ordo-service.templates.previewNoOrder') });
                }
                const texts = { [this.locale]: this.current.texts[this.locale], 'de-DE': this.current.texts['de-DE'] };
                this.preview = await api.previewTextTemplate({ texts, context: 'order', id });
            } catch (error) {
                this.createNotificationError({ message: apiErrorText(error, this.$tc('ld-ordo-service.templates.saveError')) });
            } finally {
                this.previewing = false;
            }
        },
    },
};
