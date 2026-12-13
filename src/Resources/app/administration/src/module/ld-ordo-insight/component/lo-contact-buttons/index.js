import api, { mailtoUrl, openExternal } from '../../insight-api';
import { errorText } from '../../../ld-ordo-station/station-api';
import './lo-contact-buttons.scss';

const { Mixin } = Shopware;

/**
 * Persönliche Kommunikation (E17, Vertrag 1.25, admin-api.md 5.16.3): „Mail“ öffnet Outlook (`mailto:` mit Empfänger, Betreff
 * „Bestellung 10023 – Pos. 2“ und optional einem Textbaustein), „Anrufen“ öffnet Starface (`tel:`). Shopware verschickt dabei nichts;
 * Ordo trägt nur „Mail geöffnet“ bzw. „Anruf gestartet“ ins Protokoll ein. Global registriert, auch für andere Plugins.
 *
 * Props: `order-id` (Shopware-Bestellung, Pflicht), `line-item-id` (Position, für den Betreff), `compact` (nur Icons, Daten erst beim
 * Klick laden – für Listen), `size`.
 */
export default {
    template: `
<span class="lo-contact-buttons" :class="{ 'is--compact': compact }" @click.stop>
    <template v-if="useDesign">
        <component
            :is="'ldd-contact'"
            :email="contact?.email || null"
            :phone="contact?.phone || null"
            :name="contact?.name || ''"
            :subject="contact?.subject || ''"
            @contact="onDesignContact"
        />
        <sw-context-button
            v-if="templates.length"
            class="lo-contact-buttons__templates"
            :disabled="!contact?.email"
            :title="$tc('ld-ordo-insight.contact.templates')"
            icon="regular-chevron-down-xs"
        >
            <sw-context-menu-item v-for="template in templates" :key="template.key" @click="mail(template)">
                {{ template.label }}
            </sw-context-menu-item>
        </sw-context-button>
    </template>
    <template v-else>
    <span class="lo-contact-buttons__mail">
        <mt-button
            :size="size"
            variant="secondary"
            :disabled="busy || (loaded && !contact.email)"
            :title="mailTitle"
            :aria-label="$tc('ld-ordo-insight.contact.mail')"
            @click="mail(null)"
        >
            <mt-icon name="regular-envelope" size="14px" />
            <span v-if="!compact">{{ $tc('ld-ordo-insight.contact.mail') }}</span>
        </mt-button>
        <sw-context-button
            v-if="!compact"
            class="lo-contact-buttons__templates"
            :disabled="busy || (loaded && !contact.email)"
            :title="$tc('ld-ordo-insight.contact.templates')"
            icon="regular-chevron-down-xs"
        >
            <sw-context-menu-item @click="mail(null)">{{ $tc('ld-ordo-insight.contact.withoutText') }}</sw-context-menu-item>
            <sw-context-menu-item v-for="template in templates" :key="template.key" @click="mail(template)">
                {{ template.label }}
            </sw-context-menu-item>
        </sw-context-button>
    </span>
    <mt-button
        :size="size"
        variant="secondary"
        :disabled="busy || (loaded && !contact.phoneDial)"
        :title="callTitle"
        :aria-label="$tc('ld-ordo-insight.contact.call')"
        @click="call"
    >
        <mt-icon name="regular-phone" size="14px" />
        <span v-if="!compact">{{ $tc('ld-ordo-insight.contact.call') }}</span>
    </mt-button>
    </template>
</span>`,

    inject: ['acl'],

    mixins: [Mixin.getByName('notification')],

    props: {
        orderId: { type: String, required: true },
        lineItemId: { type: String, default: null },
        compact: { type: Boolean, default: false },
        size: { type: String, default: 'small' },
    },

    data() {
        return { contact: null, loaded: false, busy: false, pending: null };
    },

    computed: {
        /**
         * Admin-Design ab 4.2 (DESIGN.md 7.24): in der Akte zeigt `ldd-contact` die Knöpfe, Ordo liefert Daten, Betreff und Textbausteine.
         * In Listen (`compact`) bleiben Ordos Knöpfe, weil sie die Daten erst beim Klick laden (keine Anfrage je Zeile).
         */
        useDesign() {
            return !this.compact && Shopware.Component.getComponentRegistry().has('ldd-contact');
        },
        templates() {
            return this.contact?.templates || [];
        },
        mailTitle() {
            if (this.loaded && !this.contact?.email) {
                return this.$tc('ld-ordo-insight.contact.noEmail');
            }

            return this.contact?.email ? this.$tc('ld-ordo-insight.contact.mailTo', 0, { email: this.contact.email }) : this.$tc('ld-ordo-insight.contact.mailHelp');
        },
        callTitle() {
            if (this.loaded && !this.contact?.phoneDial) {
                return this.$tc('ld-ordo-insight.contact.noPhone');
            }

            return this.contact?.phone ? this.$tc('ld-ordo-insight.contact.callTo', 0, { phone: this.contact.phone }) : this.$tc('ld-ordo-insight.contact.callHelp');
        },
    },

    watch: {
        orderId() {
            this.reset();
        },
        lineItemId() {
            this.reset();
        },
    },

    created() {
        if (!this.compact) {
            this.load().catch(() => null);
        }
    },

    methods: {
        reset() {
            this.contact = null;
            this.loaded = false;
            this.pending = null;
            if (!this.compact) {
                this.load().catch(() => null);
            }
        },

        load() {
            if (!this.pending) {
                this.pending = api.contact(this.orderId, this.lineItemId).then((contact) => {
                    this.contact = contact;
                    this.loaded = true;

                    return contact;
                }).catch((error) => {
                    this.pending = null;
                    this.createNotificationError({ message: errorText(error, this.$tc('ld-ordo-insight.contact.loadError')) });
                    throw error;
                });
            }

            return this.pending;
        },

        async mail(template) {
            this.busy = true;
            try {
                const contact = await this.load();
                if (!contact.email) {
                    this.createNotificationWarning({ message: this.$tc('ld-ordo-insight.contact.noEmail') });

                    return;
                }
                openExternal(mailtoUrl(contact.email, contact.subject, template?.body || null, contact.mailtoMax || 1800));
                this.log('mail', template?.key || null);
            } catch {
                // Meldung kommt aus load()
            } finally {
                this.busy = false;
            }
        },

        async call() {
            this.busy = true;
            try {
                const contact = await this.load();
                if (!contact.phoneDial) {
                    this.createNotificationWarning({ message: this.$tc('ld-ordo-insight.contact.noPhone') });

                    return;
                }
                openExternal(`tel:${contact.phoneDial}`);
                this.log('call', null);
            } catch {
                // Meldung kommt aus load()
            } finally {
                this.busy = false;
            }
        },

        onDesignContact({ kind }) {
            this.log(kind === 'mail' ? 'mail' : 'call', null);
        },

        log(channel, template) {
            if (!this.acl.can('ld_ordo_event:create')) {
                return;
            }
            api.contactLog(this.orderId, { channel, lineItemId: this.lineItemId, template }).then(() => {
                this.$emit('logged', { channel, template });
            }).catch(() => null);
        },
    },

    emits: ['logged'],
};
