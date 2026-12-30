const ACTION_FAILURE_MESSAGE = 'The request could not be completed. Please try again.';
const STATUS_RETRY_MS = 1800;

// Use event delegation so firmware dialogs continue working after
// Symfony UX Turbo replaces the page body.
document.addEventListener('click', (event) => {
    if (!(event.target instanceof Element)) {
        return;
    }

    const opener = event.target.closest('[data-delete-dialog-open]');

    if (opener) {
        const dialogId = opener.getAttribute('data-delete-dialog-open');
        const dialog = dialogId ? document.getElementById(dialogId) : null;

        if (dialog instanceof HTMLDialogElement && !dialog.open) {
            dialog.showModal();
        }

        return;
    }

    const closeButton = event.target.closest('[data-delete-dialog-close]');

    if (closeButton) {
        const dialog = closeButton.closest('dialog');

        if (dialog instanceof HTMLDialogElement && dialog.open) {
            dialog.close();
        }
    }
});

for (const form of document.querySelectorAll('form[data-progress-form]')) {
    if (form.matches('[data-build-submission]')) continue;

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (form.dataset.submitting === 'true') return;

        const button = form.querySelector('button[type="submit"]');
        const panel = form.querySelector('[data-action-progress]');
        const message = panel?.querySelector('[data-progress-message]');

        if (!button || !panel || !message) {
            form.submit();
            return;
        }

        form.dataset.submitting = 'true';
        form.setAttribute('aria-busy', 'true');
        button.disabled = true;
        panel.hidden = false;
        message.textContent = button.textContent.trim();

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                redirect: 'follow',
            });

            if (!response.ok) throw new Error(ACTION_FAILURE_MESSAGE);
            window.location.assign(response.url);
        } catch (error) {
            message.textContent = error instanceof Error ? error.message : ACTION_FAILURE_MESSAGE;
            message.setAttribute('role', 'alert');
            panel.querySelector('progress')?.remove();
            button.disabled = false;
            form.removeAttribute('aria-busy');
            delete form.dataset.submitting;
        }
    });
}

for (const panel of document.querySelectorAll('[data-generation-progress]')) {
    const progress = panel.querySelector('progress');
    const message = panel.querySelector('[data-generation-message]');
    const error = panel.querySelector('[data-generation-error]');

    if (!progress || !message || !panel.dataset.statusUrl) continue;

    let stopped = false;

    const poll = async () => {
        if (stopped) return;

        try {
            const response = await fetch(panel.dataset.statusUrl, {
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { Accept: 'application/json' },
            });

            if (!response.ok) throw new Error(ACTION_FAILURE_MESSAGE);

            const state = await response.json();
            message.textContent = state.message || '';

            if (Number.isInteger(state.progress)) {
                progress.value = state.progress;
            } else {
                progress.removeAttribute('value');
            }

            if (state.status === 'generated' || state.status === 'invalid') {
                if (state.status === 'invalid' && error && state.error) {
                    error.textContent = state.error;
                    error.hidden = false;
                }

                stopped = true;
                window.setTimeout(() => window.location.reload(), 900);
                return;
            }
        } catch (pollError) {
            message.textContent = pollError instanceof Error
                ? pollError.message
                : ACTION_FAILURE_MESSAGE;

            message.setAttribute('role', 'alert');
            progress.remove();
            stopped = true;
            return;
        }

        window.setTimeout(poll, STATUS_RETRY_MS);
    };

    window.setTimeout(poll, 350);
}
