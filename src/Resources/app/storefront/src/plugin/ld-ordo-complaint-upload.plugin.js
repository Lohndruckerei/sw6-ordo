import Plugin from 'src/plugin-system/plugin.class';

/**
 * Foto-Upload in Stücken (Ordo 5.7.4) über die Storefront-Routen des Kundenkontos:
 * POST {uploadUrl} {fileName, size, mimeType} → {uploadId, chunkSize, chunks}
 * PUT  {uploadUrl}/{uploadId}/chunk/{index}   (Rohdaten, je Stück bis zu 2 Wiederholungen)
 * POST {uploadId}/complete                    → {uploadId, fileName, size, mimeType}
 * Jede fertige Datei bekommt die Formularfelder uploads[i][id|name]. Dateien laufen nacheinander (schont den Server).
 */
export default class LdOrdoComplaintUploadPlugin extends Plugin {
    static options = {
        uploadUrl: '',
        maxFiles: 10,
        maxSize: 20 * 1024 * 1024,
        types: ['jpg', 'jpeg', 'png', 'heic', 'heif', 'pdf'],
        required: false,
        texts: {},
    };

    init() {
        this._input = this.el.querySelector('[data-ld-ordo-complaint-upload-input]');
        this._list = this.el.querySelector('[data-ld-ordo-complaint-upload-list]');
        this._error = this.el.querySelector('[data-ld-ordo-complaint-upload-error]');
        this._queue = [];
        this._running = false;
        this._counter = this._list.querySelectorAll('li').length;

        this._input.addEventListener('change', this._onChange.bind(this));
        this._list.addEventListener('click', this._onRemove.bind(this));
    }

    /** Läuft gerade ein Upload? (für das Formular-Skript) */
    isBusy() {
        return this._running || this._queue.length > 0;
    }

    /** Anzahl fertig hochgeladener Dateien */
    doneCount() {
        return this._list.querySelectorAll('li.is-done').length;
    }

    /** Prüfung vor dem Absenden; zeigt den Fehler an und gibt false zurück, wenn etwas fehlt. */
    validate() {
        if (this.isBusy()) {
            this._showError(this.options.texts.busy);
            return false;
        }
        if (this.options.required && this.doneCount() < 1) {
            this._showError(this.options.texts.noPhoto);
            return false;
        }
        this._showError('');
        return true;
    }

    _onChange() {
        const files = Array.from(this._input.files || []);
        this._input.value = '';
        this._showError('');
        const messages = [];

        files.forEach((file) => {
            const used = this._list.querySelectorAll('li:not(.is-failed)').length;
            if (used >= this.options.maxFiles) {
                messages.push(this.options.texts.tooMany);
                return;
            }
            const extension = (file.name.split('.').pop() || '').toLowerCase();
            if (!this.options.types.includes(extension)) {
                messages.push(file.name + ': ' + this.options.texts.format);
                return;
            }
            if (file.size > this.options.maxSize) {
                messages.push(file.name + ': ' + this.options.texts.tooLarge);
                return;
            }
            this._queue.push({ file, row: this._addRow(file.name) });
        });

        this._showError(Array.from(new Set(messages)).join(' '));
        this._next();
    }

    _onRemove(event) {
        const button = event.target.closest('[data-ld-ordo-complaint-upload-remove]');
        if (!button) {
            return;
        }
        const row = button.closest('li');
        if (row && !row.classList.contains('is-uploading')) {
            row.remove();
        }
    }

    _addRow(name) {
        const row = document.createElement('li');
        row.className = 'ld-ordo-complaint-file is-waiting';

        const label = document.createElement('span');
        label.className = 'ld-ordo-complaint-file-name';
        label.textContent = name;

        const state = document.createElement('span');
        state.className = 'ld-ordo-complaint-file-state';
        state.textContent = this.options.texts.uploading;

        const progress = document.createElement('progress');
        progress.className = 'ld-ordo-complaint-file-progress';
        progress.max = 100;
        progress.value = 0;

        row.append(label, state, progress);
        this._list.appendChild(row);

        return row;
    }

    async _next() {
        if (this._running) {
            return;
        }
        this._running = true;
        while (this._queue.length > 0) {
            const job = this._queue.shift();
            await this._upload(job.file, job.row);
        }
        this._running = false;
    }

    async _upload(file, row) {
        const state = row.querySelector('.ld-ordo-complaint-file-state');
        const progress = row.querySelector('progress');
        row.classList.remove('is-waiting');
        row.classList.add('is-uploading');

        try {
            const plan = await this._request('POST', this.options.uploadUrl, JSON.stringify({
                fileName: file.name,
                size: file.size,
                mimeType: file.type || null,
            }), 'application/json');

            for (let index = 0; index < plan.chunks; index++) {
                const blob = file.slice(index * plan.chunkSize, Math.min(file.size, (index + 1) * plan.chunkSize));
                await this._retry(() => this._request('PUT', `${this.options.uploadUrl}/${plan.uploadId}/chunk/${index}`, blob, 'application/octet-stream'));
                progress.value = Math.round(((index + 1) / plan.chunks) * 100);
            }

            const done = await this._request('POST', `${this.options.uploadUrl}/${plan.uploadId}/complete`, null, null);
            this._finish(row, done.uploadId || plan.uploadId, done.fileName || file.name);
        } catch (error) {
            row.classList.remove('is-uploading');
            row.classList.add('is-failed');
            state.textContent = this.options.texts.failed + (error && error.message ? ' ' + error.message : '');
            state.classList.add('text-danger');
            progress.remove();
            this._addRemove(row);
        }
    }

    _finish(row, uploadId, name) {
        const index = this._counter++;
        row.classList.remove('is-uploading');
        row.classList.add('is-done');
        row.dataset.uploadId = uploadId;

        const state = row.querySelector('.ld-ordo-complaint-file-state');
        state.textContent = this.options.texts.done;
        state.classList.add('text-success');
        const progress = row.querySelector('progress');
        if (progress) {
            progress.remove();
        }
        this._addRemove(row);

        [['id', uploadId], ['name', name]].forEach(([key, value]) => {
            const hidden = document.createElement('input');
            hidden.type = 'hidden';
            hidden.name = `uploads[${index}][${key}]`;
            hidden.value = value;
            row.appendChild(hidden);
        });
    }

    _addRemove(row) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'btn btn-link btn-sm';
        button.dataset.ldOrdoComplaintUploadRemove = 'true';
        button.textContent = this.options.texts.remove;
        row.appendChild(button);
    }

    async _retry(action, attempts = 3) {
        let lastError = null;
        for (let i = 0; i < attempts; i++) {
            try {
                return await action();
            } catch (error) {
                lastError = error;
                if (error && error.status && error.status < 500) {
                    break;
                }
            }
        }
        throw lastError;
    }

    async _request(method, url, body, contentType) {
        const headers = { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' };
        if (contentType) {
            headers['Content-Type'] = contentType;
        }
        const response = await fetch(url, { method, headers, body, credentials: 'same-origin' });
        let data = null;
        try {
            data = await response.json();
        } catch (e) {
            data = null;
        }
        if (!response.ok) {
            const error = new Error((data && data.errors && data.errors[0] && data.errors[0].detail) || '');
            error.status = response.status;
            throw error;
        }

        return data || {};
    }

    _showError(message) {
        if (!this._error) {
            return;
        }
        this._error.textContent = message || '';
        this._error.hidden = !message;
    }
}
