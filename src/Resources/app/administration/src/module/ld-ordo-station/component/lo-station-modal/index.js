import api from '../../station-api';
import { listKey, OPUS_ROUTE, OPUS_TYPE, parseListKey } from '../../station-model';
import { canSeePurchase, isoDay } from '../../../ld-ordo-insight/insight-model';
import { apiErrorText } from '../../../../ld-admin-design/api';

const { Mixin } = Shopware;
const COLORS = ['', 'brand', 'c1', 'c2', 'c3', 'c4'];

/**
 * Station anlegen oder ändern (Vertrag 1.21 Entwurf, 5.12.3). Typ nur beim Anlegen wählbar: ein Eintrag eines Arbeitsplatzes (Typ
 * „Liste“) oder ein Typ vom Server (z. B. `opus.station` mit einer oder mehreren Opus-Maschinen). Jedes Feld mit Hilfetext.
 */
export default {
    template: `
<sw-modal :class="lddDesignClass" class="lo-station-modal" :title="station ? $tc('ld-ordo-station.modal.editTitle') : $tc('ld-ordo-station.modal.addTitle')" @modal-close="$emit('close')">
    <mt-select
        v-if="!station"
        v-model="form.source"
        :label="$tc('ld-ordo-station.modal.type')"
        :help-text="$tc('ld-ordo-station.modal.typeHelp')"
        :options="sourceOptions"
        required
        @update:model-value="onSource"
    />
    <p v-else class="lo-station-modal__type">{{ $tc('ld-ordo-station.modal.type') }}: <b>{{ typeText }}</b></p>

    <mt-select
        v-if="isOpus"
        v-model="form.opusStationIds"
        :label="$tc('ld-ordo-station.modal.opusStations')"
        :help-text="$tc('ld-ordo-station.modal.opusStationsHelp')"
        :options="opusOptions"
        enable-multi-selection
        required
    />

    <mt-select
        v-if="isSupplier"
        v-model="form.supplierOffer"
        :label="$tc('ld-ordo-station.modal.supplier')"
        :help-text="$tc(form.source === 'ordo.supplier' ? 'ld-ordo-station.modal.supplierHelp' : 'ld-ordo-station.modal.orderSupplierHelp')"
        :options="supplierOptions"
        :required="form.source === 'ordo.supplier'"
        @update:model-value="onSupplier"
    />

    <mt-text-field v-model="form.name" :label="$tc('ld-ordo-station.modal.name')" :help-text="$tc('ld-ordo-station.modal.nameHelp')" :maxlength="80" required />
    <mt-text-field v-model="form.shortName" :label="$tc('ld-ordo-station.modal.shortName')" :help-text="$tc('ld-ordo-station.modal.shortNameHelp')" :maxlength="16" />
    <mt-text-field v-model="form.icon" :label="$tc('ld-ordo-station.modal.icon')" :help-text="$tc('ld-ordo-station.modal.iconHelp')" :maxlength="64">
        <template #suffix><mt-icon v-if="form.icon" :name="form.icon" size="16px" /></template>
    </mt-text-field>
    <mt-select v-model="form.color" :label="$tc('ld-ordo-station.modal.color')" :help-text="$tc('ld-ordo-station.modal.colorHelp')" :options="colorOptions" />
    <mt-select
        v-if="isList"
        v-model="form.kind"
        :label="$tc('ld-ordo-station.modal.kind')"
        :help-text="$tc('ld-ordo-station.modal.kindHelp')"
        :options="kindOptions"
    />
    <mt-switch v-model="form.hideWhenEmpty" :label="$tc('ld-ordo-station.modal.hideWhenEmpty')" :help-text="$tc('ld-ordo-station.modal.hideWhenEmptyHelp')" />

    <!-- ab 1.25 (5.16.6, §11.5): Kostensatz je Station, nur mit EK-Recht; noch nicht in der Nachkalkulation verrechnet -->
    <fieldset v-if="purchase" class="lo-station-modal__rate">
        <legend>{{ $tc('ld-ordo-station.modal.costRate') }}</legend>
        <mt-number-field
            v-model="form.costRate.amount"
            number-type="float"
            :min="0"
            :digits="2"
            :label="$tc('ld-ordo-station.modal.costRateAmount')"
            :help-text="$tc('ld-ordo-station.modal.costRateAmountHelp')"
        />
        <mt-select
            v-model="form.costRate.unit"
            :label="$tc('ld-ordo-station.modal.costRateUnit')"
            :help-text="$tc('ld-ordo-station.modal.costRateUnitHelp')"
            :options="rateUnitOptions"
        />
        <ldd-date-field
            v-model="form.costRate.validFrom"
            date-type="date"
            :label="$tc('ld-ordo-station.modal.costRateValidFrom')"
            :help-text="$tc('ld-ordo-station.modal.costRateValidFromHelp')"
        />
        <p class="ldd-muted">{{ $tc('ld-ordo-station.modal.costRateNote') }}</p>
    </fieldset>

    <mt-banner v-if="duplicate" variant="attention">{{ $tc('ld-ordo-station.modal.duplicate') }}</mt-banner>

    <template #modal-footer>
        <mt-button size="small" variant="secondary" @click="$emit('close')">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button size="small" variant="primary" :disabled="!valid" :is-loading="saving" @click="save">{{ $tc('ld-ordo-station.modal.save') }}</mt-button>
    </template>
</sw-modal>`,

    mixins: [Mixin.getByName('notification'), Mixin.getByName('ldd-design')],

    props: {
        station: { type: Object, required: false, default: null },
        entries: { type: Array, required: true },
        types: { type: Array, required: true },
        stations: { type: Array, required: true },
        entryLabel: { type: Function, required: true },
        pluginLabel: { type: Function, required: true },
        // Vorschläge vom Server (Stufe 2: Lieferanten und INTERN für `ordo.supplier`)
        offers: { type: Array, required: false, default: () => [] },
    },

    emits: ['saved', 'close'],

    data() {
        const station = this.station || {};

        return {
            saving: false,
            form: {
                source: station.typeKey || null,
                opusStationIds: [...(station.config?.opusStationIds || [])],
                name: station.name || '',
                shortName: station.shortName || '',
                icon: station.icon || '',
                color: station.color || '',
                kind: station.kind || 'flow',
                hideWhenEmpty: station.id ? !!station.hideWhenEmpty : false,
                supplierOffer: null,
                costRate: {
                    amount: station.config?.costRate?.amount ?? null,
                    unit: station.config?.costRate?.unit || 'hour',
                    validFrom: station.config?.costRate?.validFrom || null,
                },
            },
        };
    },

    computed: {
        purchase() {
            return canSeePurchase(Shopware.Service('acl'));
        },
        rateUnitOptions() {
            return ['hour', 'sqm', 'piece'].map((value) => ({ value, label: this.$tc(`ld-ordo-station.modal.costRateUnits.${value}`) }));
        },
        /** Typen „Liste“ aus den Einträgen (Opus-Maschinen als opus.station, wenn der Server den Typ kennt) und Server-Typen. */
        sourceOptions() {
            const hasOpusType = this.types.some((type) => type.key === OPUS_TYPE);
            const options = this.entries
                .filter((entry) => !(hasOpusType && entry.route === OPUS_ROUTE))
                .map((entry) => ({
                    value: listKey(entry.route, entry.entry),
                    label: `${this.pluginLabel(entry.plugin)} › ${this.entryLabel(entry.label)}`,
                }));
            this.types.forEach((type) => options.push({ value: type.key, label: `${this.pluginLabel(type.plugin)} › ${this.entryLabel(type.label)}` }));

            return options;
        },

        isOpus() {
            return this.form.source === OPUS_TYPE;
        },

        /** Ordo-Lieferantenstation (Stufe 2): Lieferant bzw. INTERN wählen, bei „Bestellen“ optional. */
        isSupplier() {
            return !this.station && ['ordo.supplier', 'ordo.order_supplier'].includes(this.form.source);
        },

        supplierOptions() {
            return this.offers
                .filter((offer) => offer.typeKey === 'ordo.supplier' && (this.form.source === 'ordo.supplier' || !offer.config?.internal))
                .map((offer) => ({ value: offer.key, label: offer.name }));
        },

        isList() {
            return !!parseListKey(this.form.source);
        },

        opusOptions() {
            return this.entries.filter((entry) => entry.route === OPUS_ROUTE).map((entry) => ({ value: entry.entry, label: this.entryLabel(entry.label) }));
        },

        typeText() {
            return this.sourceOptions.find((option) => option.value === this.form.source)?.label || this.form.source;
        },

        colorOptions() {
            return COLORS.map((color) => ({ value: color, label: this.$tc(`ld-ordo-station.colors.${color || 'none'}`) }));
        },

        kindOptions() {
            return ['flow', 'overview'].map((kind) => ({ value: kind, label: this.$tc(`ld-ordo-station.kind.${kind}`) }));
        },

        /** Gleicher Eintrag schon als Station da (Hinweis, kein Fehler: dieselbe Liste darf zweimal mit anderem Namen stehen). */
        duplicate() {
            return !this.station && this.isList && this.stations.some((station) => station.typeKey === this.form.source);
        },

        valid() {
            return !!this.form.source && this.form.name.trim() !== '' && (!this.isOpus || this.form.opusStationIds.length > 0)
                && (this.form.source !== 'ordo.supplier' || !!this.form.supplierOffer || !!this.station);
        },
    },

    methods: {
        /** Neuer Typ: Name und Symbol aus dem Eintrag vorschlagen, solange der Benutzer nichts eingetragen hat. */
        onSource(value) {
            const list = parseListKey(value);
            const entry = list ? this.entries.find((item) => item.route === list.route && item.entry === list.entry) : null;
            if (entry && !this.form.name) {
                this.form.name = this.entryLabel(entry.label).slice(0, 80);
            }
            if (entry && !this.form.icon && entry.icon) {
                this.form.icon = entry.icon;
            }
            if (entry) {
                this.form.kind = entry.overview ? 'overview' : 'flow';
            }
        },

        onSupplier(key) {
            const offer = this.offers.find((item) => item.key === key);
            if (offer && !this.form.name) {
                this.form.name = this.form.source === 'ordo.supplier' ? offer.name : `${this.$tc('ld-ordo-station.types.orderSupplier')} ${offer.name}`.slice(0, 80);
            }
        },

        async save() {
            this.saving = true;
            try {
                const payload = {
                    id: this.station?.id || null,
                    name: this.form.name.trim(),
                    shortName: this.form.shortName.trim(),
                    icon: this.form.icon.trim(),
                    color: this.form.color,
                    kind: this.form.kind,
                    hideWhenEmpty: this.form.hideWhenEmpty,
                };
                if (!this.station) {
                    payload.typeKey = this.form.source;
                }
                if (this.isSupplier && this.form.supplierOffer) {
                    const offer = this.offers.find((item) => item.key === this.form.supplierOffer);
                    payload.config = offer ? { ...offer.config } : {};
                }
                if (this.form.source === 'ordo.supplier' && !this.station) {
                    // Lieferanten nur mit offenen Positionen zeigen (LL-S3 b), änderbar
                    payload.hideWhenEmpty = true;
                }
                if (this.isOpus) {
                    payload.config = { ...(this.station?.config || {}), opusStationIds: this.form.opusStationIds };
                }
                if (payload.config) {
                    delete payload.config.costRate;
                }
                if (this.purchase) {
                    const amount = this.form.costRate.amount;
                    payload.costRate = amount === null || amount === '' || amount === undefined
                        ? null
                        : { amount, unit: this.form.costRate.unit, validFrom: isoDay(this.form.costRate.validFrom) };
                }
                await api.saveStation(payload);
                this.createNotificationSuccess({ message: this.$tc('ld-ordo-station.modal.saved', 0, { name: payload.name }) });
                this.$emit('saved');
            } catch (error) {
                this.createNotificationError({ message: apiErrorText(error, this.$tc('ld-ordo-station.setup.saveError')) });
            } finally {
                this.saving = false;
            }
        },
    },
};
