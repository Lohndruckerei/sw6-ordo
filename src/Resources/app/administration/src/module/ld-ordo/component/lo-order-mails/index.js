import * as fmt from '../../../../ld-admin-design/format';

const { Criteria } = Shopware.Data;

/**
 * Mail-Übersicht in der Akte (B2, Testtag 20.12., Vertrag 1.40): welche Mails zu dieser Bestellung hinausgingen – wann, Betreff,
 * Auslöser (Mail-Vorlage), an wen. Quelle ist Ordos Protokoll `mail_sent` (beim tatsächlichen Versand geschrieben). So sieht der
 * Kundenservice, was der Kunde weiß. Mails an andere Empfänger (Lieferant, intern) nur auf Wunsch.
 */
export default {
    template: `
<div class="lo-order-mails">
    <p v-if="isLoading" class="ldd-muted">{{ $tc('ld-ordo.mails.loading') }}</p>
    <template v-else>
        <ul v-if="visible.length" class="lo-order-mails__list">
            <li v-for="mail in visible" :key="mail.id" class="lo-order-mails__item">
                <div class="lo-order-mails__head">
                    <span class="ldd-muted">{{ at(mail.createdAt) }}</span>
                    <ldd-chip
                        :color="mail.payload?.toCustomer ? 'c1' : 'neutral'"
                        :label="mail.payload?.toCustomer ? $tc('ld-ordo.mails.toCustomer') : $tc('ld-ordo.mails.toOther')"
                        :title="(mail.payload?.recipients || []).join(', ')"
                    />
                </div>
                <b class="lo-order-mails__subject">{{ mail.payload?.subject || mail.message }}</b>
                <div class="ldd-muted">{{ $tc('ld-ordo.mails.trigger', 0, { trigger: trigger(mail) }) }}</div>
            </li>
        </ul>
        <p v-else class="ldd-muted">{{ $tc(onlyCustomer && others ? 'ld-ordo.mails.emptyCustomer' : 'ld-ordo.mails.empty') }}</p>
        <mt-switch
            v-if="others"
            v-model="showOthers"
            :label="$tc('ld-ordo.mails.showOthers', others, { count: others })"
            :help-text="$tc('ld-ordo.mails.showOthersHelp')"
        />
        <p class="ldd-muted lo-order-mails__note">{{ $tc('ld-ordo.mails.note') }}</p>
    </template>
</div>`,

    inject: ['repositoryFactory'],

    props: {
        ordoOrderId: { type: String, required: true },
    },

    data() {
        return { mails: [], isLoading: false, showOthers: false };
    },

    computed: {
        onlyCustomer() {
            return !this.showOthers;
        },
        others() {
            return this.mails.filter((mail) => !mail.payload?.toCustomer).length;
        },
        visible() {
            return this.showOthers ? this.mails : this.mails.filter((mail) => mail.payload?.toCustomer);
        },
    },

    watch: {
        ordoOrderId() {
            this.load();
        },
    },

    created() {
        this.load();
    },

    methods: {
        async load() {
            this.isLoading = true;
            const criteria = new Criteria(1, 100);
            criteria.addFilter(Criteria.equals('ordoOrderId', this.ordoOrderId));
            criteria.addFilter(Criteria.equals('type', 'mail_sent'));
            criteria.addSorting(Criteria.sort('createdAt', 'DESC'));
            try {
                const result = await this.repositoryFactory.create('ld_ordo_event').search(criteria, Shopware.Context.api);
                this.mails = Array.from(result);
            } catch {
                this.mails = [];
            } finally {
                this.isLoading = false;
            }
        },
        at(value) {
            return fmt.formatDateTime(value, { short: true, weekday: true });
        },
        /** Auslöser: Name der Mail-Vorlage (z. B. „Eintritt Zahlungsstatus: Bezahlt“), sonst das Ereignis, sonst „von Hand“. */
        trigger(mail) {
            const payload = mail.payload || {};
            return payload.templateName || payload.eventName || payload.templateType || this.$tc('ld-ordo.mails.manual');
        },
    },
};
