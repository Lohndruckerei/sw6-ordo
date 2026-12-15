import api, { openExternal } from '../../insight-api';
import * as contactHelpers from '../../../../ld-admin-design/contact';
import './lo-contact-buttons.scss';
import { apiErrorText } from '../../../../ld-admin-design/api';

const { Mixin } = Shopware;

const { mailtoHref, telHref } = contactHelpers;

/**
 * Plan für `mailto:` (Vorlage 4.3 `mailtoPlan`): zu lang → ohne Text, voller Text für die Zwischenablage. Ältere Vorlage: wie bisher.
 * @returns {{ href: string|null, clipboard: string|null }}
 */
export function mailPlan(to, subject, body) {
    if (typeof contactHelpers.mailtoPlan === 'function') {
        return contactHelpers.mailtoPlan({ to, subject, body });
    }

    return { href: mailtoHref({ to, subject, body }), clipboard: null };
}

/**
 * Persönliche Kommunikation (E17, Vertrag 1.25, admin-api.md 5.16.3; Admin-Design 4.2, DESIGN.md 7.24): Hülle um `ldd-contact`.
 * Lädt Mail, Telefon und Betreff „Bestellung 10023 – Pos. 2“ von Ordo; „Mail“ öffnet Outlook (`mailto:`), „Anrufen“ Starface (`tel:`).
 * Shopware verschickt nichts; Ordo trägt nur „Mail geöffnet“ bzw. „Anruf gestartet“ ins Protokoll ein. Global registriert.
 *
 * Ab Stufe 6 (Vertrag 1.26, 5.17.3): gepflegte Textbausteine mit eigenem Betreff, `context`/`context-id` für Angebot, Anfrage, Reklamation,
 * Retoure; ist der Text für Outlook zu lang, öffnet die Mail ohne Text und der Text liegt in der Zwischenablage.
 *
 * Props: `order-id` (Shopware-Bestellung, Pflicht ohne `context-id`), `line-item-id` (Position, für den Betreff), `compact` (nur Icons, Daten erst beim
 * Klick – für Listen, Ausnahme in DESIGN.md 7.24 mit `mailtoHref`/`telHref` und Klasse `ldd-contact__button`).
 */
export default {
    template: `
<span class="lo-contact-buttons" :class="{ 'is--compact': compact }" @click.stop>
    <template v-if="!compact">
        <!-- ab Vorlage 4.3 (DESIGN.md 7.25): Menü der Bausteine und Zwischenablage in ldd-contact -->
        <ldd-contact
            :email="contact?.email || null"
            :phone="contact?.phone || null"
            :name="contact?.name || ''"
            :subject="contact?.subject || ''"
            :templates="templates"
            @contact="onContact"
        />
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
        orderId: { type: String, default: null },
        lineItemId: { type: String, default: null },
        compact: { type: Boolean, default: false },
        // Stufe 6 (Vertrag 1.26, 5.17.3): Bezug statt Bestellung, z. B. context="offer" context-id="<Angebot>"
        context: { type: String, default: 'order' },
        contextId: { type: String, default: null },
    },

    data() {
        return { contact: null, loaded: false, busy: false, pending: null };
    },

    computed: {
        isOrder() {
            return !this.context || this.context === 'order' || !this.contextId;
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
        contextId() {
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
                const request = this.isOrder ? api.contact(this.orderId, this.lineItemId) : api.contactFor(this.context, this.contextId);
                this.pending = request.then((contact) => {
                    this.contact = contact;
                    this.loaded = true;

                    return contact;
                }).catch((error) => {
                    this.pending = null;
                    this.createNotificationError({ message: apiErrorText(error, this.$tc('ld-ordo-insight.contact.loadError')) });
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
                const plan = mailPlan(contact.email, template?.subject || contact.subject, template?.body || '');
                const href = plan.href;
                // Zu lang für Outlook (5.17.3): ohne Text öffnen, Text in die Zwischenablage
                if (href && plan.clipboard) {
                    await Promise.resolve(navigator.clipboard?.writeText(plan.clipboard)).catch(() => null);
                    this.createNotificationInfo({ message: this.$tc('ld-ordo-insight.contact.clipboard') });
                }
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

        onContact({ kind, template }) {
            this.log(kind === 'mail' ? 'mail' : 'call', template || null);
        },

        log(channel, template) {
            if (!this.acl.can('ld_ordo_event:create')) {
                return;
            }
            const request = this.isOrder
                ? api.contactLog(this.orderId, { channel, lineItemId: this.lineItemId, template })
                : api.contactLogFor({ context: this.context, id: this.contextId, channel, template });
            request.then(() => {
                this.$emit('logged', { channel, template });
            }).catch(() => null);
        },
    },
};
