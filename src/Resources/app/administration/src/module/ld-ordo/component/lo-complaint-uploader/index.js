import { uploadFile } from '../lo-complaint-file/complaint';
import { apiErrorText } from '../../../../ld-admin-design/api';

/**
 * Fotos und Dateien zu einer Reklamation hochladen (Vertrag 5.7.4): JPG, PNG, HEIC/HEIF, PDF, je Datei 20 MB,
 * höchstens 10 je Einreichung. Lädt sofort nach der Auswahl in Stücken hoch; der Server prüft Format und Größe am Inhalt.
 * v-model = Liste der fertigen uploadIds; `busy` meldet, ob noch hochgeladen wird.
 */
export default {
    template: `
<div class="lo-complaint-uploader">
    <div class="lo-complaint-uploader__head">
        <label class="lo-complaint-uploader__button" :class="{ 'is--disabled': disabled || full }">
            <input
                ref="input"
                type="file"
                multiple
                :accept="accept"
                :disabled="disabled || full"
                @change="onSelect"
            />
            <mt-icon name="regular-upload" size="14px" />
            <span>{{ $tc('ld-ordo.complaint.upload.button') }}</span>
        </label>
        <sw-help-text :text="$tc('ld-ordo.complaint.upload.help', 0, { max: maxFiles })" />
        <span class="ldd-muted">{{ $tc('ld-ordo.complaint.upload.count', 0, { count: files.length, max: maxFiles }) }}</span>
    </div>
    <ul v-if="files.length" class="lo-complaint-uploader__list">
        <li v-for="(file, index) in files" :key="file.key" :class="{ 'is--error': file.error }">
            <mt-icon :name="file.error ? 'regular-times-circle' : (file.uploadId ? 'regular-checkmark-s' : 'regular-clock')" size="12px" />
            <span class="lo-complaint-uploader__name">{{ file.name }}</span>
            <span v-if="!file.uploadId && !file.error" class="ldd-muted">{{ Math.round(file.progress * 100) }} %</span>
            <span v-if="file.error" class="lo-complaint-uploader__error">{{ file.error }}</span>
            <button type="button" class="lo-complaint-uploader__remove" :title="$tc('ld-ordo.complaint.upload.remove')" @click="remove(index)">
                <mt-icon name="regular-times-s" size="12px" />
            </button>
        </li>
    </ul>
</div>`,

    emits: ['update:modelValue', 'busy'],

    props: {
        modelValue: { type: Array, default: () => [] },
        maxFiles: { type: Number, default: 10 },
        disabled: { type: Boolean, default: false },
    },

    data() {
        return { files: [], counter: 0 };
    },

    computed: {
        accept() {
            return 'image/jpeg,image/png,image/heic,image/heif,application/pdf,.jpg,.jpeg,.png,.heic,.heif,.pdf';
        },
        full() {
            return this.files.length >= this.maxFiles;
        },
        busy() {
            return this.files.some((file) => !file.uploadId && !file.error);
        },
    },

    watch: {
        busy(value) {
            this.$emit('busy', value);
        },
    },

    methods: {
        onSelect(event) {
            const chosen = Array.from(event.target.files || []).slice(0, Math.max(0, this.maxFiles - this.files.length));
            event.target.value = '';
            chosen.forEach((file) => this.upload(file));
        },

        async upload(file) {
            this.counter += 1;
            const entry = { key: this.counter, name: file.name, progress: 0, uploadId: null, error: null };
            this.files.push(entry);
            const item = this.files[this.files.length - 1];
            try {
                const result = await uploadFile(file, (progress) => { item.progress = progress; });
                item.uploadId = result.uploadId;
            } catch (error) {
                item.error = apiErrorText(error, this.$tc('ld-ordo.complaint.upload.error'));
            }
            this.emitIds();
        },

        remove(index) {
            this.files.splice(index, 1);
            this.emitIds();
        },

        /** Nach dem Speichern leeren (Kommentar, Nachreichen). */
        reset() {
            this.files = [];
            this.emitIds();
        },

        emitIds() {
            this.$emit('update:modelValue', this.files.filter((file) => file.uploadId).map((file) => file.uploadId));
        },
    },
};
