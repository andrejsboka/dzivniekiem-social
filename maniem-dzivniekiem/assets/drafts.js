(() => {
    'use strict';

    const account = document.body.dataset.mdDraftAccount;
    if (!account || !window.crypto?.getRandomValues) {
        return;
    }

    const prefix = 'md-draft:' + account + ':';
    const receipt = document.body.dataset.mdDraftReceipt;
    const lifetime = 7 * 24 * 60 * 60 * 1000;
    const newRevision = () => Array.from(
        window.crypto.getRandomValues(new Uint8Array(16)),
        (byte) => byte.toString(16).padStart(2, '0')
    ).join('');

    const read = (key) => {
        const draft = JSON.parse(window.localStorage.getItem(key));
        if (draft && (draft.revision === receipt || !Number.isFinite(draft.updated) || Date.now() - draft.updated >= lifetime)) {
            window.localStorage.removeItem(key);
            return null;
        }
        return draft;
    };

    for (const form of document.querySelectorAll('[data-md-draft]')) {
        const key = prefix + form.dataset.mdDraft;
        const fields = Array.from(form.querySelectorAll('[data-md-draft-field]'));
        const baseline = fields.map((field) => field.value);
        const status = form.querySelector('[data-md-draft-status]');
        const message = status.querySelector('[data-md-draft-message]');
        const discard = status.querySelector('[data-md-draft-discard]');
        const token = form.elements.namedItem('md_draft');
        const commentRequest = form.elements.namedItem('comment_request');
        let revision = '';
        let last = '';
        let storageFailed = false;

        const changes = () => Object.fromEntries(fields.flatMap((field, index) =>
            field.value === baseline[index] ? [] : [[field.name, field.value]]
        ));

        const showStatus = (state) => {
            status.hidden = state === '';
            discard.hidden = state === 'error';
            const text = state === 'error'
                ? 'Melnrakstu šajā pārlūkā neizdevās saglabāt.'
                : 'Melnraksts saglabāts šajā pārlūkā.';
            if (state !== '' && message.textContent !== text) {
                message.textContent = text;
            }
        };

        const restore = () => {
            let draft;
            try {
                draft = read(key);
            } catch {
                return;
            }
            revision = draft?.revision || '';
            for (const [index, field] of fields.entries()) {
                field.value = baseline[index];
                const value = draft?.values?.[field.name];
                if (typeof value !== 'string') {
                    continue;
                }
                if (field.tagName !== 'SELECT' || Array.from(field.options).some((option) => option.value === value)) {
                    field.value = value;
                }
            }
            last = JSON.stringify(changes());
            showStatus(last === '{}' ? '' : 'saved');
            form.dispatchEvent(new Event('md-draft-restore'));
        };

        const save = () => {
            const values = changes();
            const serialized = JSON.stringify(values);
            if (serialized === last && !storageFailed) {
                return;
            }
            last = serialized;
            try {
                if (serialized === '{}') {
                    if (revision && read(key)?.revision === revision) {
                        window.localStorage.removeItem(key);
                    }
                    revision = '';
                    showStatus('');
                } else {
                    revision = newRevision();
                    window.localStorage.setItem(key, JSON.stringify({values, revision, updated: Date.now()}));
                    showStatus('saved');
                }
                storageFailed = false;
            } catch {
                storageFailed = true;
                showStatus('error');
            }
        };

        restore();
        if (last === '') {
            last = JSON.stringify(changes());
        }
        for (const event of ['input', 'change']) {
            form.addEventListener(event, (change) => {
                if (fields.includes(change.target)) {
                    save();
                }
            });
        }
        window.addEventListener('pagehide', save);
        window.addEventListener('pageshow', (event) => {
            if (event.persisted && !storageFailed) {
                restore();
            }
        });
        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'hidden') {
                save();
            }
        });
        form.addEventListener('submit', () => {
            save();
            token.value = storageFailed ? '' : revision;
            if (commentRequest && token.value) {
                commentRequest.value = token.value;
            }
        });
        discard.addEventListener('click', () => {
            for (const [index, field] of fields.entries()) {
                field.value = baseline[index];
            }
            save();
            form.dispatchEvent(new Event('md-draft-restore'));
            fields[0]?.focus();
        });
    }
})();
