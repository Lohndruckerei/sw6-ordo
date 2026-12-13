import api, { openExternal } from '../../insight-api';
import { errorText } from '../../../ld-ordo-station/station-api';
import { mailtoHref, telHref } from '../../../../ld-admin-design/contact';
import './lo-contact-buttons.scss';

const { Mixin } = Shopware;

/**
 * Persönliche Kommunikation (E17, Vertrag 1.25, admin-api.md 5.16.3; Admin-Design 4.2, DESIGN.md 7.24): Hülle um `ldd-contact`.
 * Lädt Mail, Telefon und Betreff „Bestellung 10023 – Pos. 2“ von Ordo; „Mail“ öffnet Outlook (`mailto:`), „Anrufen“ Starface (`tel:`).
 * Shopware verschickt nichts; Ordo trägt nur „Mail geöffnet“ bzw. „Anruf gestartet“ ins Protokoll ein. Global registriert.
 *
 * Props: `order-id` (Shopware-Bestellung, Pflicht), `line-item-id` (Position, für den Betreff), `compact` (nur Icons, Daten erst beim
 * Klick – für Listen, Ausnahme in DESIGN.md 7.24 mit `mailtoHref`/`telHref` und Klasse `ldd-contact__button`).
 */
export default {
    template: `
<span class="lo-contact-buttons" :class="{ 'is--compact': compact }" @click.stop>
    <template v-if="!compact">
        <ldd-contact
            :email="contact?.email || null"
            :phone="contact?.phone || null"
            :name="contact?.name || ''"
            :subject="contact?.subject || ''"
            @contact="onContact"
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
    <span v-else class="ldd-contact is--compact">
        <button
            type="button"
            class="ldd-contact__button"
            :class="{ 'is--disabled': busy || (loaded && !contact?.email) }"
            :aria-label="mailTitle"
            v-tooltip="{ message: mailTitle }"
            @click="mail(null)"
        >
            <mt-icon name="regular-envelope" size="14px" />
        </button>
        <button
            type="button"
            class="ldd-contact__button"
            :class="{ 'is--disabled': busy || (loaded && !contact?.phone) }"
            :aria-label="callTitle"
            v-tooltip="{ message: callTitle }"
            @click="call"
        >
            <mt-icon name="regular-phone" size="14px" />
        </button>
    </span>
</span>`,

    inject: ['acl'],

    mixins: [Mixin.getByName('notification')],

    emits: ['logged'],

    props: {
        orderId: { type: String, required: true },
        lineItemId: { type: String, default: null },
        compact: { type: Boolean, default: false },
    },

    data() {
        return { contact: null, loaded: false, busy: false, pending: null };
    },

    computed: {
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
            if (this.loaded && !this.contact?.phone) {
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

        /** Mail mit Textbaustein (Menü) oder – in Listen – ohne; in der Akte öffnet `ldd-contact` die Mail ohne Text selbst. */
        async mail(template) {
            if (this.busy) {
                return;
            }
            this.busy = true;
            try {
                const contact = await this.load();
                const href = mailtoHref({ to: contact.email, subject: contact.subject, body: template?.body || '' });
                if (!href) {
                    this.createNotificationWarning({ message: this.$tc('ld-ordo-insight.contact.noEmail') });

                    return;
                }
                openExternal(href);
                this.log('mail', template?.key || null);
            } catch {
                // Meldung kommt aus load()
            } finally {
                this.busy = false;
            }
        },

        async call() {
            if (this.busy) {
                return;
            }
            this.busy = true;
            try {
                const contact = await this.load();
                const href = telHref(contact.phone);
                if (!href) {
                    this.createNotificationWarning({ message: this.$tc('ld-ordo-insight.contact.noPhone') });

                    return;
                }
                openExternal(href);
                this.log('call', null);
            } catch {
                // Meldung kommt aus load()
            } finally {
                this.busy = false;
            }
        },

        onContact({ kind }) {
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
};
