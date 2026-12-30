const ACTIVE_STATUSES = ['QUEUED', 'RUNNING'];

let refreshBuildMonitor = () => {};

const root = document.querySelector('[data-build-monitor]');

if (root) {
    const toggle = root.querySelector('[data-build-monitor-toggle]');
    const close = root.querySelector('[data-build-monitor-close]');
    const panel = root.querySelector('[data-build-monitor-panel]');
    const count = root.querySelector('[data-build-monitor-count]');
    const jobs = root.querySelector('[data-build-monitor-jobs]');

    let refreshTimer = null;
    let refreshInFlight = false;

    const clearRefreshTimer = () => {
        if (refreshTimer !== null) {
            window.clearTimeout(refreshTimer);
            refreshTimer = null;
        }
    };

    const scheduleRefresh = () => {
        clearRefreshTimer();
        refreshTimer = window.setTimeout(refresh, 2500);
    };

    const refresh = async () => {
        if (refreshInFlight) return;

        refreshInFlight = true;
        clearRefreshTimer();

        try {
            const response = await fetch(root.dataset.listUrl, {
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { Accept: 'application/json' },
            });

            if (!response.ok) {
                throw new Error('Build monitor could not be refreshed.');
            }

            const contentType = response.headers.get('content-type') || '';

            if (!contentType.includes('application/json')) {
                throw new Error('The build monitor received an unexpected server response.');
            }

            const data = await response.json();

            if (!Array.isArray(data.jobs)) {
                throw new Error('The build monitor response is invalid.');
            }

            const active = data.jobs.filter((job) =>
                ACTIVE_STATUSES.includes(job.status),
            );

            count.textContent = String(active.length);
            toggle.classList.toggle(
                'build-monitor__toggle--active',
                active.length > 0,
            );

            jobs.replaceChildren();

            if (data.jobs.length === 0) {
                jobs.textContent = 'No firmware builds yet.';
            } else {
                for (const job of data.jobs) {
                    const item = document.createElement('article');
                    item.className = 'build-monitor__job';

                    const heading = document.createElement('strong');
                    heading.textContent = `${job.environment} · ${job.status}`;

                    const stage = document.createElement('p');
                    stage.textContent = job.stage;

                    item.append(heading, stage);

                    if (ACTIVE_STATUSES.includes(job.status)) {
                        const progress = document.createElement('progress');
                        progress.max = 100;

                        if (job.status === 'RUNNING') {
                            progress.value = Math.min(99, job.progress);
                        } else {
                            progress.removeAttribute('value');
                        }

                        item.append(progress);
                    }

                    jobs.append(item);
                }
            }

            if (active.length > 0) {
                scheduleRefresh();
            }
        } catch (error) {
            // Do not create an endless polling loop when the endpoint fails.
            const message = error instanceof Error
                ? error.message
                : 'Build monitor could not be refreshed.';

            jobs.dataset.error = message;
        } finally {
            refreshInFlight = false;
        }
    };

    refreshBuildMonitor = () => {
        clearRefreshTimer();
        void refresh();
    };

    toggle.addEventListener('click', () => {
        panel.hidden = !panel.hidden;
        toggle.setAttribute('aria-expanded', String(!panel.hidden));
    });

    close.addEventListener('click', () => {
        panel.hidden = true;
        toggle.setAttribute('aria-expanded', 'false');
    });

    // One initial request. Further requests are scheduled only for active jobs.
    void refresh();
}

async function readJsonResponse(response) {
    const contentType = response.headers.get('content-type') || '';

    if (!contentType.includes('application/json')) {
        if (response.redirected) {
            throw new Error(
                'The server redirected this request. Your session may have expired; refresh the page and sign in again if necessary.',
            );
        }

        throw new Error(
            'The server returned an unexpected response instead of JSON. Refresh the page and try again.',
        );
    }

    return response.json();
}

function startDetailedBuildMonitor(monitor) {
    const output = monitor.querySelector('[data-build-job-output]');
    const bar = monitor.querySelector('progress');
    const stage = monitor.querySelector('[data-build-job-stage]');

    const poll = async () => {
        try {
            const response = await fetch(monitor.dataset.statusUrl, {
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { Accept: 'application/json' },
            });

            if (!response.ok) {
                throw new Error('Build status could not be refreshed.');
            }

            const job = await readJsonResponse(response);

            stage.textContent = job.status === 'RUNNING'
                ? `Approx. ${Math.min(99, job.progress)}% · ${job.stage}`
                : `${job.stage} (${job.status})`;

            if (job.status === 'QUEUED') {
                bar.removeAttribute('value');
            } else if (job.status === 'RUNNING') {
                bar.value = Math.min(99, job.progress);
            } else if (job.status === 'SUCCEEDED') {
                bar.value = 100;
                monitor.open = false;

                const article = monitor.closest('article');
                const status = article?.querySelector('[data-firmware-overall-status]');

                if (status) {
                    status.textContent = 'Generated';
                }

                if (
                    article
                    && monitor.dataset.downloadBinUrl
                    && !article.querySelector('[data-build-downloads]')
                ) {
                    const downloads = document.createElement('p');
                    downloads.dataset.buildDownloads = '';

                    for (const [url, label] of [
                        [monitor.dataset.downloadBinUrl, 'Download firmware.bin'],
                        [monitor.dataset.downloadZipUrl, 'Download build files (.zip)'],
                    ]) {
                        const link = document.createElement('a');
                        link.className = 'firmware-action-button';
                        link.href = url;
                        link.textContent = label;
                        downloads.append(link);
                    }

                    article.append(downloads);
                }
            } else if (job.status === 'FAILED') {
                bar.remove();
                stage.setAttribute('role', 'alert');

                if (job.failure) {
                    stage.textContent = job.failure;
                }
            } else if (!ACTIVE_STATUSES.includes(job.status)) {
                bar.remove();
            }

            if (output && output.textContent !== job.output) {
                output.textContent = job.output;
                output.scrollTop = output.scrollHeight;
            }

            if (ACTIVE_STATUSES.includes(job.status)) {
                window.setTimeout(poll, 1200);
            } else {
                refreshBuildMonitor();
            }
        } catch (error) {
            stage.textContent = error instanceof Error
                ? error.message
                : 'Build status could not be refreshed.';

            stage.setAttribute('role', 'alert');
        }
    };

    void poll();
}

for (const form of document.querySelectorAll('form[data-build-submission]')) {
    form.addEventListener('submit', async (event) => {
        event.preventDefault();

        const button = form.querySelector('button[type="submit"]');
        const panel = form.querySelector('[data-action-progress]');
        const message = panel?.querySelector('[data-progress-message]');

        if (button) button.disabled = true;
        if (panel) panel.hidden = false;
        if (message) message.textContent = 'Queueing compilation…';

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                credentials: 'same-origin',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    Accept: 'application/json',
                },
            });

            const result = await readJsonResponse(response);

            if (!response.ok) {
                throw new Error(
                    result.error || 'The firmware build could not be queued.',
                );
            }

            if (!result.jobId) {
                throw new Error('The server did not return a build job identifier.');
            }

            const monitor = document.createElement('details');
            monitor.className = 'firmware-build-monitor';
            monitor.open = true;
            monitor.dataset.statusUrl =
                `${form.dataset.statusUrlPrefix}/${encodeURIComponent(result.jobId)}`;
            monitor.dataset.downloadBinUrl = form.dataset.downloadBinUrl;
            monitor.dataset.downloadZipUrl = form.dataset.downloadZipUrl;

            const summary = document.createElement('summary');
            summary.textContent = 'Compilation monitor';

            const stage = document.createElement('p');
            stage.dataset.buildJobStage = '';
            stage.textContent = 'Waiting for a build worker.';

            const progress = document.createElement('progress');
            progress.max = 100;
            progress.setAttribute(
                'aria-label',
                'Approximate compilation progress',
            );

            const output = document.createElement('pre');
            output.dataset.buildJobOutput = '';

            monitor.append(summary, stage, progress, output);

            form.closest('article')?.append(monitor);

            form.closest('article')
                ?.querySelector('[data-firmware-overall-status]')
                ?.replaceChildren('Generating');

            if (panel) panel.hidden = true;

            startDetailedBuildMonitor(monitor);
            refreshBuildMonitor();

            if (button) button.disabled = true;
        } catch (error) {
            if (message) {
                message.textContent = error instanceof Error
                    ? error.message
                    : 'The firmware build could not be queued.';
            }

            if (button) button.disabled = false;
        }
    });
}
