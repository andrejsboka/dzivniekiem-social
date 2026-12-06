(() => {
    'use strict';

    const passwordToggle = document.querySelector('[data-md-password-toggle]');
    if (passwordToggle) {
        const password = document.getElementById(passwordToggle.getAttribute('aria-controls'));
        const setPasswordVisible = (visible) => {
            password.type = visible ? 'text' : 'password';
            passwordToggle.textContent = visible ? 'Paslēpt paroli' : 'Rādīt paroli';
        };
        passwordToggle.addEventListener('click', () => setPasswordVisible(password.type === 'password'));
        password.form.addEventListener('submit', () => setPasswordVisible(false));
        passwordToggle.hidden = false;
    }

    const note = document.querySelector('#md-note');
    const composerToggle = document.querySelector('[data-md-composer-toggle]');
    if (note && composerToggle) {
        const button = composerToggle.querySelector('button');
        const composer = note.form;
        composerToggle.addEventListener('submit', (event) => {
            event.preventDefault();
            const opening = composer.hidden;
            composer.hidden = !opening;
            button.setAttribute('aria-expanded', String(opening));
            button.textContent = opening ? 'Aizvērt formu' : 'Jauns ieraksts';
            button.value = opening ? '0' : '1';
            if (opening) note.focus();
        });
    }
    const limitLabel = document.querySelector('[data-md-note-length]');
    if (note && limitLabel) {
        const showLength = () => {
            limitLabel.textContent = `${note.value.length} / ${note.maxLength} rakstzīmes`;
        };
        note.addEventListener('input', showLength);
        note.form.addEventListener('md-draft-restore', showLength);
        showLength();
    }

    const comment = document.querySelector('[data-md-comment-limit]');
    if (comment) {
        const limit = Number(comment.dataset.mdCommentLimit);
        const counter = document.getElementById('md-comment-length');
        const checkLength = () => {
            const length = Array.from(comment.value).length;
            comment.setCustomValidity(length > limit ? 'Saīsini komentāru līdz ' + limit + ' rakstzīmēm.' : '');
            counter.textContent = length + ' / ' + limit + ' rakstzīmes';
        };
        comment.addEventListener('input', checkLength);
        comment.form.addEventListener('md-draft-restore', checkLength);
        checkLength();
    }

    function setPreview(button, open, loading = 'eager') {
        const slot = button.closest('.md-remote-media').querySelector('[data-md-frame-slot]');
        if (open && !slot.firstChild) {
            const frame = document.createElement('iframe');
            frame.title = button.dataset.mdFrameTitle;
            frame.loading = loading;
            frame.referrerPolicy = 'no-referrer';
            frame.setAttribute('sandbox', 'allow-scripts allow-same-origin allow-popups allow-popups-to-escape-sandbox');
            frame.src = button.dataset.mdFrame;
            slot.replaceChildren(frame);
        } else if (!open) {
            slot.replaceChildren();
        }
        button.textContent = open ? 'Paslēpt ierakstu' : 'Rādīt ierakstu';
        button.setAttribute('aria-expanded', String(open));
    }

    for (const button of document.querySelectorAll('[data-md-frame]')) {
        button.hidden = button.hasAttribute('data-md-auto-preview');
        button.setAttribute('aria-expanded', 'false');
        button.addEventListener('click', () => {
            setPreview(button, button.getAttribute('aria-expanded') !== 'true');
        });
    }

    const preference = document.querySelector('[data-md-preview-preference]');
    const automatic = document.querySelectorAll('[data-md-auto-preview]');
    if (preference && automatic.length) {
        const enable = preference.querySelector('[data-md-preview-choice="1"]');
        const disable = preference.querySelector('[data-md-preview-choice="0"]');
        const storageKey = 'md-auto-previews';
        preference.hidden = false;
        const applyPreference = (choice) => {
            const enabled = choice === '1';
            enable.hidden = enabled;
            disable.hidden = choice === '0';
            disable.textContent = enabled ? 'Izslēgt' : 'Turpināt bez tiem';
            for (const button of automatic) {
                button.hidden = !enabled;
                setPreview(button, enabled, 'lazy');
            }
        };
        try {
            applyPreference(window.localStorage.getItem(storageKey));
        } catch {
            applyPreference(null);
        }
        for (const control of [enable, disable]) {
            control.addEventListener('click', () => {
                const choice = control.dataset.mdPreviewChoice;
                try {
                    window.localStorage.setItem(storageKey, choice);
                } catch {
                    // The choice can still be applied to this page.
                }
                applyPreference(choice);
                (choice === '1' ? disable : enable).focus();
            });
        }
        window.addEventListener('storage', (event) => {
            if (event.key === storageKey || event.key === null) {
                applyPreference(event.newValue);
            }
        });
    }

    if (!window.fetch || !window.FormData) {
        return;
    }
    for (const form of document.querySelectorAll('[data-md-paw-form]')) {
        const button = form.querySelector('button');
        const countLabel = form.querySelector('[data-md-paw-count]');
        const errorLabel = form.querySelector('[data-md-paw-error]');
        const pressedInput = form.querySelector('input[name="pressed"]');

        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (button.getAttribute('aria-disabled') === 'true') {
                return;
            }
            button.setAttribute('aria-disabled', 'true');
            errorLabel.textContent = '';
            const data = new FormData(form);
            data.set('response', 'json');
            try {
                const response = await fetch(form.getAttribute('action'), {method: 'POST', credentials: 'same-origin', body: data});
                const result = await response.json();
                if (!response.ok || !result.success) {
                    errorLabel.textContent = result.data?.message || 'Darbību neizdevās pabeigt.';
                    return;
                }
                const {count, pressed} = result.data;
                const verb = pressed ? 'Noņemt ķepiņu' : 'Pievienot ķepiņu';
                pressedInput.value = pressed ? '0' : '1';
                countLabel.textContent = String(count);
                button.setAttribute('aria-pressed', String(pressed));
                button.setAttribute('aria-label', `${verb} — ${count}`);
                button.title = verb;
            } catch {
                errorLabel.textContent = 'Darbību neizdevās pabeigt.';
            } finally {
                button.removeAttribute('aria-disabled');
            }
        });
    }
})();
