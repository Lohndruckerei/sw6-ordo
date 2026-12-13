import api, { errorText } from '../../station-api';
import { listKey, OPUS_ROUTE, OPUS_TYPE, parseListKey } from '../../station-model';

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
                hideWhenEmpty: !!station.hideWhenEmpty,
            },
        };
    },

    computed: {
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
            return !!this.form.source && this.form.name.trim() !== '' && (!this.isOpus || this.form.opusStationIds.length > 0);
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
                if (this.isOpus) {
                    payload.config = { ...(this.station?.config || {}), opusStationIds: this.form.opusStationIds };
                }
                await api.saveStation(payload);
                this.createNotificationSuccess({ message: this.$tc('ld-ordo-station.modal.saved', 0, { name: payload.name }) });
                this.$emit('saved');
            } catch (error) {
                this.createNotificationError({ message: errorText(error, this.$tc('ld-ordo-station.setup.saveError')) });
            } finally {
                this.saving = false;
            }
        },
    },
};
