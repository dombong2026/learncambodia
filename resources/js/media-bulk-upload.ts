type UploadState = 'pending' | 'uploading' | 'uploaded' | 'failed' | 'uncertain';
type Entry = { file: File; state: UploadState; progress: number; message: string };
type UploadResult = { state: 'uploaded' | 'failed' | 'paused' | 'uncertain'; message: string };

const MAX_FILES = 50;
const MAX_BYTES = 50 * 1024 * 1024;
const MIME_TYPES = new Set(['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'video/mp4', 'video/webm', 'application/pdf']);
const EXTENSIONS = /\.(jpe?g|png|gif|webp|mp4|webm|pdf)$/i;

function fileSize(bytes: number): string {
    return bytes < 1024 * 1024 ? Math.max(1, Math.ceil(bytes / 1024)) + ' KB' : (bytes / (1024 * 1024)).toFixed(1) + ' MB';
}

// Upload one file with the existing authenticated, CSRF-protected JSON contract.
// A timeout or lost response is ambiguous: never silently retry such a file.
function sendFile(form: HTMLFormElement, file: File, progress: (value: number) => void): Promise<UploadResult> {
    return new Promise(resolve => {
        const xhr = new XMLHttpRequest();
        const data = new FormData();
        data.append('_token', (form.elements.namedItem('_token') as HTMLInputElement).value);
        data.append('file', file);
        xhr.open('POST', form.action);
        xhr.setRequestHeader('Accept', 'application/json');
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        xhr.timeout = 300_000;
        xhr.upload.addEventListener('progress', event => {
            if (event.lengthComputable && event.total > 0) progress(Math.min(99, Math.round(event.loaded / event.total * 100)));
        });
        xhr.addEventListener('load', () => {
            let body: { id?: unknown; errors?: { file?: string[] } } = {};
            try { body = JSON.parse(xhr.responseText) ?? {}; } catch { /* never display arbitrary server HTML */ }
            if (xhr.status === 201 && typeof body.id === 'number' && body.id > 0) {
                resolve({ state: 'uploaded', message: 'Uploaded' });
            } else if (xhr.status === 429) {
                const seconds = Number(xhr.getResponseHeader('Retry-After'));
                resolve({ state: 'paused', message: 'Server upload limit reached. Resume after ' + (Number.isFinite(seconds) && seconds > 0 ? Math.ceil(seconds) : 60) + ' seconds.' });
            } else if (xhr.status === 422) {
                resolve({ state: 'failed', message: typeof body.errors?.file?.[0] === 'string' ? body.errors.file[0] : 'File validation failed.' });
            } else if (xhr.status === 413) {
                resolve({ state: 'failed', message: 'File exceeds the server upload limit.' });
            } else if ([401, 403, 419].includes(xhr.status)) {
                resolve({ state: 'paused', message: 'Session or permission check failed. Sign in again before continuing.' });
            } else {
                resolve({ state: 'uncertain', message: 'Upload could not be confirmed. Check the library before uploading this file again.' });
            }
        });
        for (const event of ['error', 'timeout', 'abort']) xhr.addEventListener(event, () => {
            resolve({ state: 'uncertain', message: 'Connection interrupted. Check the library before uploading this file again.' });
        });
        xhr.send(data);
    });
}

export function setupBulkUpload(dialog: HTMLDialogElement): void {
    const form = dialog.querySelector<HTMLFormElement>('[data-library-bulk-upload]');
    if (!form) return;
    const input = form.querySelector<HTMLInputElement>('#library-upload-file')!;
    const enhanced = form.querySelector<HTMLElement>('[data-upload-enhanced]')!;
    const zone = form.querySelector<HTMLElement>('[data-upload-dropzone]')!;
    const browse = form.querySelector<HTMLButtonElement>('[data-upload-browse]')!;
    const clear = form.querySelector<HTMLButtonElement>('[data-upload-clear]')!;
    const queue = form.querySelector<HTMLUListElement>('[data-upload-queue]')!;
    const count = form.querySelector<HTMLElement>('[data-upload-count]')!;
    const summary = form.querySelector<HTMLElement>('[data-upload-summary]')!;
    const notice = form.querySelector<HTMLElement>('[data-upload-notice]')!;
    const submit = form.querySelector<HTMLButtonElement>('button[type="submit"]')!;
    const submitLabel = submit.querySelector<HTMLElement>('[data-upload-submit-label]')!;
    const close = form.querySelector<HTMLButtonElement>('[data-upload-close]')!;
    const closeButtons = Array.from(dialog.querySelectorAll<HTMLButtonElement>('[data-library-close]'));
    let entries: Entry[] = [];
    let busy = false;
    let paused = false;
    let refresh = false;

    input.multiple = true;
    input.required = false;
    form.dataset.uploadReady = 'true';
    enhanced.hidden = false;

    function render(): void {
        const pending = entries.filter(entry => entry.state === 'pending').length;
        const uploaded = entries.filter(entry => entry.state === 'uploaded').length;
        const failed = entries.filter(entry => entry.state === 'failed' || entry.state === 'uncertain').length;
        count.textContent = entries.length + (entries.length === 1 ? ' file selected' : ' files selected');
        submit.disabled = busy || pending === 0;
        submitLabel.textContent = busy ? 'Uploading…' : paused && pending > 0 ? 'Resume upload' : pending > 1 ? 'Upload ' + pending + ' files' : 'Upload';
        clear.disabled = busy || !entries.some(entry => entry.state === 'pending' || entry.state === 'failed');
        browse.disabled = busy || entries.length >= MAX_FILES;
        input.disabled = busy;
        closeButtons.forEach(button => { button.disabled = busy; });
        close.textContent = refresh ? pending > 0 ? 'Close & refresh' : 'Done' : 'Cancel';
        const active = entries.filter(entry => entry.state === 'uploading').length;
        const parts = [uploaded + ' uploaded', pending + ' pending', failed + ' unsuccessful'];
        if (active) parts.splice(1, 0, active + ' uploading');
        summary.textContent = entries.length ? parts.join(' · ') + (uploaded === 1 && entries.length === 1 ? ' · Media uploaded.' : '') : '';
        // Keep the exact legacy single-file success message available to assistive technology.
        if (uploaded === 1 && entries.length === 1) summary.textContent = 'Media uploaded.';
        queue.replaceChildren();
        entries.forEach(entry => {
            const row = document.createElement('li');
            row.className = 'library-upload-row';
            row.dataset.uploadState = entry.state;
            const details = document.createElement('div');
            details.className = 'library-upload-file';
            const name = document.createElement('strong');
            name.textContent = entry.file.name;
            name.title = entry.file.name;
            const status = document.createElement('span');
            status.className = 'library-meta';
            status.textContent = fileSize(entry.file.size) + ' · ' + entry.message;
            details.append(name, status);
            if (entry.state === 'uploading' || entry.state === 'uploaded') {
                const bar = document.createElement('progress');
                bar.max = 100;
                bar.value = entry.progress;
                bar.setAttribute('aria-label', 'Upload progress for ' + entry.file.name);
                details.append(bar);
            }
            row.append(details);
            if (entry.state !== 'uploaded' && entry.state !== 'uploading') {
                const remove = document.createElement('button');
                remove.type = 'button';
                remove.className = 'library-button library-upload-remove';
                remove.textContent = 'Remove';
                remove.setAttribute('aria-label', 'Remove ' + entry.file.name);
                remove.disabled = busy;
                remove.addEventListener('click', () => {
                    entries = entries.filter(item => item !== entry);
                    render();
                    browse.focus();
                });
                row.append(remove);
            }
            queue.append(row);
        });
    }

    function addFiles(files: File[]): void {
        if (busy) return;
        let skipped = 0;
        let full = false;
        for (const file of files) {
            if (entries.some(entry => entry.file.name === file.name && entry.file.size === file.size && entry.file.lastModified === file.lastModified)) {
                skipped++;
                continue;
            }
            if (entries.length >= MAX_FILES) { full = true; break; }
            const validType = file.type ? MIME_TYPES.has(file.type) : EXTENSIONS.test(file.name);
            const error = !validType ? 'Unsupported file type.' : file.size === 0 ? 'Empty file.' : file.size > MAX_BYTES ? 'File exceeds 50 MB.' : '';
            entries.push({ file, state: error ? 'failed' : 'pending', progress: 0, message: error || 'Ready to upload' });
        }
        notice.textContent = [skipped ? skipped + ' duplicate selection(s) skipped.' : '', full ? 'Queue limit reached: 50 files per batch.' : ''].filter(Boolean).join(' ');
        render();
    }

    browse.addEventListener('click', () => input.click());
    input.addEventListener('change', () => {
        addFiles(Array.from(input.files ?? []));
        input.value = '';
    });
    zone.addEventListener('dragover', event => {
        event.preventDefault();
        if (!busy) zone.dataset.dragging = 'true';
        if (event.dataTransfer) event.dataTransfer.dropEffect = busy ? 'none' : 'copy';
    });
    zone.addEventListener('dragleave', event => {
        if (!(event.relatedTarget instanceof Node) || !zone.contains(event.relatedTarget)) delete zone.dataset.dragging;
    });
    zone.addEventListener('drop', event => {
        event.preventDefault();
        delete zone.dataset.dragging;
        if (!busy) addFiles(Array.from(event.dataTransfer?.files ?? []));
    });
    // Dropping outside the target must never navigate away from the library.
    dialog.addEventListener('dragover', event => { if (event.dataTransfer?.types.includes('Files')) event.preventDefault(); });
    dialog.addEventListener('drop', event => { if (event.dataTransfer?.types.includes('Files')) event.preventDefault(); });
    clear.addEventListener('click', () => {
        entries = entries.filter(entry => entry.state !== 'pending' && entry.state !== 'failed');
        paused = false;
        notice.textContent = '';
        render();
    });
    dialog.addEventListener('cancel', event => { if (busy) event.preventDefault(); });
    const beforeUnload = (event: BeforeUnloadEvent) => { event.preventDefault(); event.returnValue = ''; };
    dialog.addEventListener('close', () => {
        if (refresh) {
            const url = new URL(location.href);
            url.searchParams.set('page', '1');
            location.assign(url);
        } else {
            entries = [];
            paused = false;
            notice.textContent = '';
            render();
        }
    });

    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (busy || !entries.some(entry => entry.state === 'pending')) return;
        busy = true;
        paused = false;
        dialog.dataset.uploadRunning = 'true';
        window.addEventListener('beforeunload', beforeUnload);
        notice.textContent = '';
        render();
        try {
            for (const entry of entries) {
                if (entry.state !== 'pending') continue;
                entry.state = 'uploading';
                entry.message = 'Uploading…';
                render();
                const result = await sendFile(form, entry.file, progress => {
                    entry.progress = progress;
                    const bar = queue.querySelector<HTMLProgressElement>('[data-upload-state="uploading"] progress');
                    if (bar) bar.value = progress;
                    if (progress === 99) {
                        const status = queue.querySelector<HTMLElement>('[data-upload-state="uploading"] .library-meta');
                        if (status) status.textContent = fileSize(entry.file.size) + ' · Waiting for server confirmation…';
                    }
                }).catch((): UploadResult => ({
                    state: 'uncertain',
                    message: 'Upload could not be confirmed. Check the library before uploading this file again.',
                }));
                entry.message = result.message;
                if (result.state === 'uploaded') {
                    entry.state = 'uploaded';
                    entry.progress = 100;
                    refresh = true;
                } else if (result.state === 'paused') {
                    entry.state = 'pending';
                    entry.progress = 0;
                    paused = true;
                    notice.textContent = result.message;
                    break;
                } else {
                    entry.state = result.state;
                    if (result.state === 'uncertain') {
                        refresh = true;
                        paused = true;
                        notice.textContent = result.message + ' Remaining files are still queued.';
                        break;
                    }
                }
                render();
            }
        } finally {
            busy = false;
            delete dialog.dataset.uploadRunning;
            window.removeEventListener('beforeunload', beforeUnload);
            render();
            if (entries.some(entry => entry.state === 'pending') && refresh) {
                notice.textContent += ' Closing refreshes the library and discards the remaining selection.';
            }
            if (submit.disabled) close.focus(); else submit.focus();
        }
    });
    render();
}
