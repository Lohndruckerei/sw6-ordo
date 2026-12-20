import { apiClient, apiErrorText, notifyApiError, notifySuccess } from '../../../../ld-admin-design/api';
import { formatDate } from '../../../../ld-admin-design/format';
import {
    buildMonths, CARRIER_KINDS, dayState, emptyEntry, entriesOfYear, freeDays, KINDS, toggleKind, TYPES,
} from '../../calendar-model';
import './lo-calendar-setup.scss';

const api = () => apiClient('/_action/ld-ordo/calendar');
const WEEKDAYS = [1, 2, 3, 4, 5, 6, 7];

/**
 * Reiter „Kalender“ der Ordo-Einrichtung (Vertrag 1.29, admin-api.md 5.19, KONZEPT-STATIONEN §11.13): der eine Arbeitstage-Kalender,
 * den alle Plugins lesen. Offen: Jahresansicht und eigene Einträge (Betriebsurlaub, versandfreie Tage …); eingeklappt: Feiertage des
 * Jahres und Grundeinstellungen (Bundesland, Wochenende je Tagesart), §11.10. Recht `ld_ordo.setup` (die Seite prüft es).
 * Klick auf einen Tag legt einen Eintrag für diesen Tag an.
 */
export default {
    template: `
<div class="lo-calendar-setup" :class="lddDesignClass">
    <ldd-info-card name="calendar-setup" :title="$tc('ld-ordo-station.calendar.infoTitle')">
        <p>{{ $tc('ld-ordo-station.calendar.infoText') }}</p>
        <p>{{ $tc('ld-ordo-station.calendar.infoTypes') }}</p>
    </ldd-info-card>

    <sw-skeleton v-if="loading && !data" />

    <mt-banner v-else-if="loadError" variant="critical" :title="$tc('ld-ordo-station.calendar.loadError')">
        {{ loadError }}
        <mt-button size="small" variant="secondary" @click="load(year)">{{ $tc('ld-ordo-station.setup.reload') }}</mt-button>
    </mt-banner>

    <template v-else-if="data">
        <mt-card class="lo-calendar-setup__year-card" :title="$tc('ld-ordo-station.calendar.yearTitle', 0, { year: data.year })">
            <template #headerRight>
                <span class="lo-calendar-setup__year-switch">
                    <mt-button size="small" variant="secondary" :disabled="loading" :aria-label="$tc('ld-ordo-station.calendar.prevYear')" @click="load(data.year - 1)">
                        <mt-icon name="regular-chevron-left-xs" size="12px" />
                    </mt-button>
                    <b>{{ data.year }}</b>
                    <mt-button size="small" variant="secondary" :disabled="loading" :aria-label="$tc('ld-ordo-station.calendar.nextYear')" @click="load(data.year + 1)">
                        <mt-icon name="regular-chevron-right-xs" size="12px" />
                    </mt-button>
                    <mt-button v-if="data.year !== currentYear" size="small" variant="secondary" :disabled="loading" @click="load(currentYear)">{{ $tc('ld-ordo-station.calendar.thisYear') }}</mt-button>
                    <mt-button size="small" variant="primary" @click="openEntry(null)">{{ $tc('ld-ordo-station.calendar.add') }}</mt-button>
                </span>
            </template>

            <p class="lo-calendar-setup__lead">
                {{ $tc('ld-ordo-station.calendar.regionLine', 0, { region: regionName }) }}
                · {{ $tc('ld-ordo-station.calendar.clickHint') }}
            </p>
            <ul class="lo-calendar-setup__legend" :aria-label="$tc('ld-ordo-station.calendar.legend')">
                <li v-for="state in legend" :key="state"><span class="lo-calendar-setup__swatch" :class="'is--' + state"></span>{{ $tc('ld-ordo-station.calendar.state.' + state) }}</li>
            </ul>

            <div class="lo-calendar-setup__months">
                <table v-for="month in months" :key="month.month" class="lo-calendar-setup__month">
                    <caption>{{ monthName(month.month) }}</caption>
                    <thead>
                        <tr>
                            <th class="is--week" :title="$tc('ld-ordo-station.calendar.week')">{{ $tc('ld-ordo-station.calendar.weekShort') }}</th>
                            <th v-for="weekday in weekdays" :key="weekday">{{ weekdayShort(weekday) }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(week, index) in month.weeks" :key="index">
                            <td class="is--week">{{ week.number }}</td>
                            <td v-for="(day, slot) in week.days" :key="slot">
                                <button
                                    v-if="day"
                                    type="button"
                                    class="lo-calendar-setup__day"
                                    :class="['is--' + day.state, { 'is--today': day.date === data.today }]"
                                    :title="dayTitle(day)"
                                    :aria-label="dayTitle(day)"
                                    @click="openEntry(null, day.date)"
                                >{{ day.number }}</button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </mt-card>

        <mt-card :title="$tc('ld-ordo-station.calendar.entriesTitle')">
            <mt-empty-state
                v-if="!yearEntries.length"
                icon="regular-calendar"
                :headline="$tc('ld-ordo-station.calendar.emptyTitle')"
                :description="$tc('ld-ordo-station.calendar.emptyText')"
            />
            <div v-if="!yearEntries.length" class="lo-calendar-setup__empty-action">
                <mt-button variant="primary" @click="openEntry(null)">{{ $tc('ld-ordo-station.calendar.add') }}</mt-button>
            </div>
            <table v-else class="lo-station-setup__table">
                <thead>
                    <tr>
                        <th>{{ $tc('ld-ordo-station.calendar.colName') }}</th>
                        <th>{{ $tc('ld-ordo-station.calendar.colWhen') }}</th>
                        <th>{{ $tc('ld-ordo-station.calendar.colKinds') }}</th>
                        <th>{{ $tc('ld-ordo-station.calendar.colBy') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="entry in yearEntries" :key="entry.id">
                        <td><b>{{ entry.name }}</b><small v-if="entry.note" class="lo-calendar-setup__note">{{ entry.note }}</small></td>
                        <td>
                            {{ when(entry) }}
                            <ldd-chip v-if="entry.yearly" :label="$tc('ld-ordo-station.calendar.yearly')" color="neutral" icon="regular-undo" />
                        </td>
                        <td>
                            <ldd-chip v-for="kind in entry.kinds" :key="kind" :label="$tc('ld-ordo-station.calendar.kinds.' + kind)" color="neutral" :icon="kindIcon(kind)" />
                            <ldd-chip v-if="entry.carrier" :label="carrierLabel(entry.carrier)" :color="carrierColor(entry.carrier)" icon="regular-truck" />
                        </td>
                        <td class="lo-calendar-setup__muted">{{ entry.updatedBy || '–' }}</td>
                        <td class="is--actions">
                            <sw-context-button>
                                <sw-context-menu-item @click="openEntry(entry)">{{ $tc('ld-ordo-station.calendar.edit') }}</sw-context-menu-item>
                                <sw-context-menu-item variant="danger" @click="removeEntry = entry">{{ $tc('ld-ordo-station.calendar.delete') }}</sw-context-menu-item>
                            </sw-context-button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </mt-card>

        <ldd-sections plain>
            <ldd-section
                name="ordo-kalender"
                :title="$tc('ld-ordo-station.calendar.freeDaysTitle', 0, { year: data.year })"
                icon="regular-calendar"
                :count="yearFreeDays.length"
                :summary="$tc('ld-ordo-station.calendar.freeDaysSummary', 0, { holidays: holidayCount })"
            >
                <ul class="lo-calendar-setup__free">
                    <li v-for="day in yearFreeDays" :key="day.date">
                        <span class="lo-calendar-setup__swatch" :class="'is--' + stateOf(day)"></span>
                        <b>{{ formatDay(day.date) }}</b>
                        <span>{{ day.label }}</span>
                        <small class="lo-calendar-setup__muted">{{ offText(day) }}</small>
                    </li>
                </ul>
            </ldd-section>

            <ldd-section
                name="ordo-kalender"
                :title="$tc('ld-ordo-station.calendar.settingsTitle')"
                icon="regular-cog"
                :summary="settingsSummary"
            >
                <mt-select
                    v-model="settings.region"
                    :label="$tc('ld-ordo-station.calendar.region')"
                    :help-text="$tc('ld-ordo-station.calendar.regionHelp')"
                    :options="regionOptions"
                />
                <p class="lo-calendar-setup__lead">{{ $tc('ld-ordo-station.calendar.weekendHelp') }}</p>
                <table class="lo-calendar-setup__weekend">
                    <thead>
                        <tr>
                            <th>{{ $tc('ld-ordo-station.calendar.colType') }}</th>
                            <th v-for="weekday in weekdays" :key="weekday">{{ weekdayShort(weekday) }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="type in types" :key="type">
                            <th :title="$tc('ld-ordo-station.calendar.typeHelp.' + type)">{{ $tc('ld-ordo-station.calendar.types.' + type) }}</th>
                            <td v-for="weekday in weekdays" :key="weekday">
                                <mt-checkbox
                                    :checked="settings.weekend[type].includes(weekday)"
                                    :aria-label="$tc('ld-ordo-station.calendar.types.' + type) + ' · ' + weekdayShort(weekday)"
                                    @update:checked="(value) => toggleWeekend(type, weekday, value)"
                                />
                            </td>
                        </tr>
                    </tbody>
                </table>
                <p class="lo-calendar-setup__muted">{{ $tc('ld-ordo-station.calendar.weekendNote') }}</p>
                <div class="lo-calendar-setup__footer">
                    <mt-button variant="primary" :is-loading="saving" :disabled="!settingsChanged" @click="saveSettings">{{ $tc('ld-ordo-station.calendar.saveSettings') }}</mt-button>
                </div>
            </ldd-section>
        </ldd-sections>
    </template>

    <sw-modal v-if="form" :class="lddDesignClass" class="lo-calendar-setup__modal" :title="form.id ? $tc('ld-ordo-station.calendar.editTitle') : $tc('ld-ordo-station.calendar.addTitle')" @modal-close="form = null">
        <mt-text-field v-model="form.name" :label="$tc('ld-ordo-station.calendar.name')" :help-text="$tc('ld-ordo-station.calendar.nameHelp')" :maxlength="120" required />
        <div class="lo-calendar-setup__dates">
            <ldd-date-field v-model="form.from" date-type="date" :label="$tc('ld-ordo-station.calendar.from')" :help-text="$tc('ld-ordo-station.calendar.fromHelp')" required />
            <ldd-date-field v-model="form.to" date-type="date" :label="$tc('ld-ordo-station.calendar.to')" :help-text="$tc('ld-ordo-station.calendar.toHelp')" />
        </div>
        <mt-switch v-model="form.yearly" :label="$tc('ld-ordo-station.calendar.yearlyLabel')" :help-text="$tc('ld-ordo-station.calendar.yearlyHelp')" />
        <fieldset class="lo-calendar-setup__kinds">
            <legend>{{ $tc('ld-ordo-station.calendar.kindsLabel') }}</legend>
            <mt-checkbox
                v-for="kind in kinds"
                :key="kind"
                :checked="form.kinds.includes(kind)"
                :label="$tc('ld-ordo-station.calendar.kinds.' + kind)"
                :help-text="$tc('ld-ordo-station.calendar.kindHelp.' + kind)"
                @update:checked="(value) => form = toggle(form, kind, value)"
            />
        </fieldset>
        <mt-select
            v-if="carrierAllowed"
            v-model="form.carrier"
            :label="$tc('ld-ordo-station.calendar.carrier')"
            :help-text="$tc('ld-ordo-station.calendar.carrierHelp')"
            :options="carrierOptions"
        />
        <mt-textarea v-model="form.note" :label="$tc('ld-ordo-station.calendar.note')" :help-text="$tc('ld-ordo-station.calendar.noteHelp')" :maxlength="1000" />
        <mt-banner v-if="formError" variant="critical">{{ formError }}</mt-banner>
        <template #modal-footer>
            <mt-button size="small" variant="secondary" @click="form = null">{{ $tc('global.default.cancel') }}</mt-button>
            <mt-button size="small" variant="primary" :is-loading="saving" :disabled="!formValid" @click="saveEntry">{{ $tc('ld-ordo-station.calendar.save') }}</mt-button>
        </template>
    </sw-modal>

    <sw-modal v-if="removeEntry" :class="lddDesignClass" :title="$tc('ld-ordo-station.calendar.deleteTitle')" variant="small" @modal-close="removeEntry = null">
        <p>{{ $tc('ld-ordo-station.calendar.deleteText', 0, { name: removeEntry.name }) }}</p>
        <template #modal-footer>
            <mt-button size="small" variant="secondary" @click="removeEntry = null">{{ $tc('global.default.cancel') }}</mt-button>
            <mt-button size="small" variant="critical" :is-loading="saving" @click="deleteEntry">{{ $tc('ld-ordo-station.calendar.delete') }}</mt-button>
        </template>
    </sw-modal>
</div>`,

    mixins: [Shopware.Mixin.getByName('ldd-design')],

    data() {
        return {
            data: null,
            year: new Date().getFullYear(),
            loading: false,
            loadError: null,
            saving: false,
            form: null,
            formError: null,
            removeEntry: null,
            settings: { region: 'DE', weekend: Object.fromEntries(TYPES.map((type) => [type, [6, 7]])) },
            types: TYPES,
            kinds: KINDS,
            weekdays: WEEKDAYS,
            legend: ['holiday', 'closed', 'partial', 'weekend'],
        };
    },

    computed: {
        currentYear() {
            return new Date().getFullYear();
        },

        months() {
            return this.data ? buildMonths(this.data.year, this.data.days) : [];
        },

        yearEntries() {
            return this.data ? entriesOfYear(this.data.entries, this.data.year) : [];
        },

        yearFreeDays() {
            return this.data ? freeDays(this.data.days) : [];
        },

        holidayCount() {
            return this.yearFreeDays.filter((day) => day.holiday).length;
        },

        regionName() {
            return this.data?.regions.find((region) => region.id === this.data.region)?.name || this.data?.region || '';
        },

        regionOptions() {
            return (this.data?.regions || []).map((region) => ({ value: region.id, label: region.name }));
        },

        carrierOptions() {
            return [{ value: null, label: this.$tc('ld-ordo-station.calendar.allCarriers') }]
                .concat((this.data?.carriers || []).map((carrier) => ({ value: carrier, label: this.carrierLabel(carrier) })));
        },

        carrierAllowed() {
            return !!this.form && this.form.kinds.length > 0 && this.form.kinds.every((kind) => CARRIER_KINDS.includes(kind));
        },

        settingsChanged() {
            return !!this.data && JSON.stringify({ region: this.data.region, weekend: this.data.weekend }) !== JSON.stringify(this.settings);
        },

        settingsSummary() {
            const free = (type) => (this.data?.weekend?.[type] || []).map((weekday) => this.weekdayShort(weekday)).join('/') || '–';

            return `${this.regionName} · ${this.$tc('ld-ordo-station.calendar.types.work')}: ${free('work')} ${this.$tc('ld-ordo-station.calendar.free')}`;
        },

        formValid() {
            return !!this.form && this.form.name.trim() !== '' && !!this.form.from && this.form.kinds.length > 0;
        },
    },

    created() {
        this.load(this.year);
    },

    methods: {
        async load(year) {
            this.loading = true;
            this.loadError = null;
            try {
                const data = await api().get('/setup', { params: { year } });
                this.data = data;
                this.year = data.year;
                this.settings = { region: data.region, weekend: JSON.parse(JSON.stringify(data.weekend)) };
            } catch (error) {
                this.loadError = apiErrorText(error, this.$tc('ld-ordo-station.calendar.loadError'));
            } finally {
                this.loading = false;
            }
        },

        monthName(month) {
            return new Intl.DateTimeFormat(this.locale(), { month: 'long', timeZone: 'UTC' }).format(new Date(Date.UTC(2026, month - 1, 1)));
        },

        weekdayShort(weekday) {
            // 2026-01-05 ist ein Montag
            return new Intl.DateTimeFormat(this.locale(), { weekday: 'short', timeZone: 'UTC' }).format(new Date(Date.UTC(2026, 0, 4 + weekday)));
        },

        locale() {
            return Shopware.Store.get('session')?.currentLocale || 'de-DE';
        },

        formatDay(date) {
            return formatDate(date, { weekday: true });
        },

        stateOf(day) {
            return dayState(day);
        },

        offText(day) {
            const off = TYPES.filter((type) => day.off?.[type]);
            if (off.length === TYPES.length) {
                return this.$tc('ld-ordo-station.calendar.allOff');
            }

            return off.map((type) => this.$tc(`ld-ordo-station.calendar.typeOff.${type}`)).join(', ');
        },

        dayTitle(day) {
            const parts = [this.formatDay(day.date)];
            if (day.label) {
                parts.push(day.label);
            }
            const off = this.offText(day);
            if (off) {
                parts.push(off);
            } else {
                parts.push(this.$tc('ld-ordo-station.calendar.state.open'));
            }

            return parts.join(' · ');
        },

        when(entry) {
            const short = (date) => formatDate(date, { year: !entry.yearly });

            return entry.from === entry.to ? short(entry.from) : `${short(entry.from)} – ${short(entry.to)}`;
        },

        kindIcon(kind) {
            return {
                closed: 'regular-ban', no_production: 'regular-cog', no_shipping: 'regular-truck', no_delivery: 'regular-map-marker', no_orders: 'regular-shopping-cart',
            }[kind] || 'regular-calendar';
        },

        carrierLabel(carrier) {
            return this.$te(`ld-ordo-station.calendar.carriers.${carrier}`) ? this.$tc(`ld-ordo-station.calendar.carriers.${carrier}`) : carrier.toUpperCase();
        },

        carrierColor(carrier) {
            // feste Carrier-Farben, Admin-Design 3
            return { gls: 'c1', dpd: 'c2', dhl: 'c3', ups: 'c4', post: 'c3' }[carrier] || 'neutral';
        },

        toggle(entry, kind, checked) {
            return toggleKind(entry, kind, checked);
        },

        toggleWeekend(type, weekday, checked) {
            const days = this.settings.weekend[type].filter((item) => item !== weekday);
            this.settings.weekend[type] = (checked ? [...days, weekday] : days).sort((a, b) => a - b);
        },

        openEntry(entry, date = null) {
            this.formError = null;
            this.form = entry
                ? { ...entry, kinds: [...entry.kinds], note: entry.note || '' }
                : emptyEntry(date);
        },

        async saveEntry() {
            this.saving = true;
            this.formError = null;
            try {
                await api().post('/entry', {
                    id: this.form.id || undefined,
                    name: this.form.name.trim(),
                    from: this.dayOf(this.form.from),
                    to: this.dayOf(this.form.to) || this.dayOf(this.form.from),
                    yearly: !!this.form.yearly,
                    kinds: this.form.kinds,
                    carrier: this.carrierAllowed ? this.form.carrier : null,
                    note: this.form.note,
                });
                notifySuccess(this.$tc('ld-ordo-station.calendar.saved', 0, { name: this.form.name.trim() }));
                this.form = null;
                await this.load(this.year);
            } catch (error) {
                this.formError = apiErrorText(error, this.$tc('ld-ordo-station.calendar.saveError'));
            } finally {
                this.saving = false;
            }
        },

        async deleteEntry() {
            this.saving = true;
            try {
                await api().delete(`/entry/${this.removeEntry.id}`);
                notifySuccess(this.$tc('ld-ordo-station.calendar.deleted', 0, { name: this.removeEntry.name }));
                this.removeEntry = null;
                await this.load(this.year);
            } catch (error) {
                notifyApiError(error, this.$tc('ld-ordo-station.calendar.saveError'));
            } finally {
                this.saving = false;
            }
        },

        async saveSettings() {
            this.saving = true;
            try {
                await api().post('/settings', this.settings);
                notifySuccess(this.$tc('ld-ordo-station.calendar.settingsSaved'));
                await this.load(this.year);
            } catch (error) {
                notifyApiError(error, this.$tc('ld-ordo-station.calendar.saveError'));
            } finally {
                this.saving = false;
            }
        },

        /** Datumsfeld → „JJJJ-MM-TT“ in Ortszeit (das Feld liefert je nach Version Mitternacht UTC oder Ortszeit). */
        dayOf(value) {
            if (!value) {
                return null;
            }
            if (typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value)) {
                return value;
            }
            const date = value instanceof Date ? value : new Date(value);
            if (Number.isNaN(date.getTime())) {
                return null;
            }
            const noon = new Date(date.getTime() + 12 * 3600 * 1000);
            const pad = (number) => String(number).padStart(2, '0');

            return `${noon.getUTCFullYear()}-${pad(noon.getUTCMonth() + 1)}-${pad(noon.getUTCDate())}`;
        },
    },
};
