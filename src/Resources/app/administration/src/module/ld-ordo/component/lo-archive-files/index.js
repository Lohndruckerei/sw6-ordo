const { Mixin } = Shopware;

/**
 * Ordo Archiv in der Akte (KONZEPT 8a, minimal): eingelieferte Dateien je Position mit Download, Aufbewahrung
 * („fällig ab“, „unbegrenzt“ bzw. „gelöscht am … nach Regel …“) und der Ausnahme „nicht löschen“ für den Auftrag.
 * Sichtbar mit Recht `ld_ordo.archive`; „nicht löschen“ ändern zusätzlich mit `ld_ordo.editor`.
 * Die Übersicht „fällig beim nächsten Lauf“ über alle Aufträge baut der Arbeitsplatz (GET /archive/due).
 */
export default {
    template: `
<mt-card :title="$tc('ld-ordo.archive.title')" position-identifier="lo-archive-files" class="lo-archive-files">
    <sw-skeleton v-if="!archive" />
    <template v-else>
        <dl class="lo-order-detail__facts">
            <dt>{{ $tc('ld-ordo.archive.completedAt') }}</dt>
            <dd>{{ archive.completedAt ? formatDate(archive.completedAt) : $tc('ld-ordo.archive.notCompleted') }}</dd>
            <dt>{{ $tc('ld-ordo.archive.deletion') }}</dt>
            <dd>{{ archive.deletionActive ? $tc('ld-ordo.archive.deletionOn') : $tc('ld-ordo.archive.deletionOff') }}</dd>
        </dl>
        <div class="lo-archive-files__keep">
            <mt-switch
                :model-value="archive.keep"
                :label="$tc('ld-ordo.archive.keep')"
                :help-text="$tc('ld-ordo.archive.keepHelp')"
                :disabled="!canKeep || isSaving"
                @update:model-value="saveKeep"
            />
            <mt-text-field
                v-model="keepReason"
                :label="$tc('ld-ordo.archive.keepReason')"
                :help-text="$tc('ld-ordo.archive.keepReasonHelp')"
                :placeholder="$tc('ld-ordo.archive.keepReasonPlaceholder')"
                :disabled="!canKeep || isSaving"
            />
        </div>

        <sw-empty-state
            v-if="!archive.files.length"
            :absolute="false"
            icon="regular-archive"
            :title="$tc('ld-ordo.archive.emptyTitle')"
            :subline="$tc('ld-ordo.archive.emptyText')"
        />
        <table v-else class="lo-order-detail__positions">
            <thead>
                <tr>
                    <th>{{ $tc('ld-ordo.detail.columnPosition') }}</th>
                    <th>{{ $tc('ld-ordo.archive.columnFile') }}</th>
                    <th class="lo-num">{{ $tc('ld-ordo.archive.columnSize') }}</th>
                    <th>{{ $tc('ld-ordo.archive.columnStored') }}</th>
                    <th>{{ $tc('ld-ordo.archive.columnRetention') }}</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="file in archive.files" :key="file.id">
                    <td>
                        <div v-if="positionNumbers[file.lineItemId]" class="lo-posnr">{{ positionNumbers[file.lineItemId] }}</div>
                        {{ file.positionLabel || '–' }}
                    </td>
                    <td>
                        <strong>{{ file.name }}</strong>
                        <div class="ldd-muted">{{ kindLabel(file.kind) }} · {{ $tc('ld-ordo.archive.version', { version: file.version }) }}</div>
                    </td>
                    <td class="lo-num">{{ formatSize(file.size) }}</td>
                    <td>
                        {{ formatDate(file.createdAt) }}
                        <div class="ldd-muted">{{ file.source }}</div>
                    </td>
                    <td>
                        <ldd-status
                            v-if="file.deletedAt"
                            state="off"
                            :label="$tc('ld-ordo.archive.deletedAt', { date: formatDate(file.deletedAt) })"
                            :title="file.deletion?.rule || ''"
                        />
                        <template v-else-if="file.dueAt">{{ $tc('ld-ordo.archive.dueAt', { date: formatDate(file.dueAt) }) }}</template>
                        <template v-else>{{ $tc('ld-ordo.archive.noDue') }}</template>
                        <div class="ldd-muted">{{ file.rule }}</div>
                    </td>
                    <td class="lo-order-detail__action">
                        <mt-button
                            v-if="!file.deletedAt"
                            size="x-small"
                            variant="secondary"
                            :disabled="isBusy"
                            :title="$tc('ld-ordo.archive.downloadHelp')"
                            @click="download(file)"
                        >
                            {{ $tc('ld-ordo.archive.download') }}
                        </mt-button>
                    </td>
                </tr>
            </tbody>
        </table>
    </template>
</mt-card>`,

    inject: ['acl'],

    mixins: [Mixin.getByName('notification'), Mixin.getByName('lo-edit')],

    props: {
        ordoOrderId: { type: String, required: true },
        /** „Best.-Nr. - Pos.“ je orderLineItemId (Vertrag 1.9, 5.6), aus der Akte. */
        positionNumbers: { type: Object, default: () => ({}) },
    },

    data() {
        return { archive: null, keepReason: '', isSaving: false, isBusy: false };
    },

    computed: {
        canKeep() {
            return this.loCanEdit && this.acl.can('ld_ordo.editor');
        },
        api() {
            return {
                httpClient: Shopware.Application.getContainer('init').httpClient,
                headers: { Authorization: `Bearer ${Shopware.Service('loginService').getToken()}` },
            };
        },
    },

    created() {
        this.load();
    },

    methods: {
        async load() {
            const { httpClient, headers } = this.api;
            try {
                const { data } = await httpClient.get(`/_action/ld-ordo/order/${this.ordoOrderId}/archive`, { headers });
                this.archive = data;
                this.keepReason = data.keepReason || '';
            } catch (error) {
                this.archive = { files: [], keep: false };
                this.createNotificationError({ message: this.errorText(error) || this.$tc('ld-ordo.archive.error') });
            }
        },

        async saveKeep(keep) {
            const { httpClient, headers } = this.api;
            this.isSaving = true;
            try {
                await httpClient.post(`/_action/ld-ordo/order/${this.ordoOrderId}/archive-keep`, { keep, reason: this.keepReason }, { headers });
                this.createNotificationSuccess({ message: this.$tc(keep ? 'ld-ordo.archive.keepOn' : 'ld-ordo.archive.keepOff') });
                await this.load();
            } catch (error) {
                this.createNotificationError({ message: this.errorText(error) || this.$tc('ld-ordo.archive.error') });
            } finally {
                this.isSaving = false;
            }
        },

        async download(file) {
            const { httpClient, headers } = this.api;
            this.isBusy = true;
            try {
                const response = await httpClient.get(`/_action/ld-ordo/archive/${file.id}/download`, { headers, responseType: 'blob' });
                const url = window.URL.createObjectURL(response.data);
                const link = document.createElement('a');
                link.href = url;
                link.download = file.name;
                document.body.appendChild(link);
                link.click();
                link.remove();
                window.URL.revokeObjectURL(url);
            } catch (error) {
                let message = this.errorText(error);
                if (!message && error?.response?.data instanceof Blob) {
                    try {
                        message = JSON.parse(await error.response.data.text())?.errors?.[0]?.detail;
                    } catch {
                        message = null;
                    }
                }
                this.createNotificationError({ message: message || this.$tc('ld-ordo.archive.downloadError') });
            } finally {
                this.isBusy = false;
            }
        },

        errorText(error) {
            return error?.response?.data?.errors?.[0]?.detail || null;
        },

        kindLabel(kind) {
            const key = `ld-ordo.archive.kinds.${kind}`;
            return this.$te(key) ? this.$tc(key) : kind;
        },

        formatDate(value) {
            return value ? Shopware.Utils.format.date(value, { hour: undefined, minute: undefined }) : '–';
        },

        formatSize(bytes) {
            if (!bytes && bytes !== 0) {
                return '–';
            }
            const units = ['B', 'KB', 'MB', 'GB'];
            let size = bytes;
            let unit = 0;
            while (size >= 1024 && unit < units.length - 1) {
                size /= 1024;
                unit += 1;
            }
            return `${size.toLocaleString(undefined, { maximumFractionDigits: unit ? 1 : 0 })} ${units[unit]}`;
        },
    },
};
