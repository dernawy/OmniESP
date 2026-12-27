const root = document.querySelector('[data-build-monitor]');
if (root) {
    const toggle = root.querySelector('[data-build-monitor-toggle]');
    const close = root.querySelector('[data-build-monitor-close]');
    const panel = root.querySelector('[data-build-monitor-panel]');
    const count = root.querySelector('[data-build-monitor-count]');
    const jobs = root.querySelector('[data-build-monitor-jobs]');
    const refresh = async () => {
        try {
            const response = await fetch(root.dataset.listUrl, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } });
            if (!response.ok) return;
            const data = await response.json();
            const active = data.jobs.filter((job) => ['QUEUED', 'RUNNING'].includes(job.status));
            count.textContent = String(active.length);
            toggle.classList.toggle('build-monitor__toggle--active', active.length > 0);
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
                    if (job.status === 'RUNNING' || job.status === 'QUEUED') {
                        const progress = document.createElement('progress');
                        progress.max = 100;
                        if (job.status === 'RUNNING') progress.value = Math.min(99, job.progress);
                        else progress.removeAttribute('value');
                        item.append(progress);
                    }
                    jobs.append(item);
                }
            }
        } catch { /* Leave the last truthful state visible when polling is temporarily unavailable. */ }
    };
    toggle.addEventListener('click', () => {
        panel.hidden = !panel.hidden;
        toggle.setAttribute('aria-expanded', String(!panel.hidden));
    });
    close.addEventListener('click', () => {
        panel.hidden = true;
        toggle.setAttribute('aria-expanded', 'false');
    });
    refresh();
    window.setInterval(refresh, 2500);
}

function startDetailedBuildMonitor(monitor) {
    const output = monitor.querySelector('[data-build-job-output]');
    const bar = monitor.querySelector('progress');
    const stage = monitor.querySelector('[data-build-job-stage]');
    const poll = async () => {
        try {
            const response = await fetch(monitor.dataset.statusUrl, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } });
            if (!response.ok) throw new Error('Build status could not be refreshed.');
            const job = await response.json();
            stage.textContent = job.status === 'RUNNING' ? `Approx. ${Math.min(99, job.progress)}% · ${job.stage}` : `${job.stage} (${job.status})`;
            if (job.status === 'QUEUED') bar.removeAttribute('value');
            else if (job.status === 'RUNNING') bar.value = Math.min(99, job.progress);
            else if (job.status === 'SUCCEEDED') {
                bar.value = 100;
                monitor.open = false;
                const article = monitor.closest('article');
                const status = article?.querySelector('[data-firmware-overall-status]');
                if (status) status.textContent = 'Generated';
                if (article && monitor.dataset.downloadBinUrl && !article.querySelector('[data-build-downloads]')) {
                    const downloads = document.createElement('p');
                    downloads.dataset.buildDownloads = '';
                    for (const [url, label] of [[monitor.dataset.downloadBinUrl, 'Download firmware.bin'], [monitor.dataset.downloadZipUrl, 'Download build files (.zip)']]) {
                        const link = document.createElement('a');
                        link.className = 'firmware-action-button';
                        link.href = url;
                        link.textContent = label;
                        downloads.append(link);
                    }
                    article.append(downloads);
                }
            }
            else if (job.status === 'FAILED') { bar.remove(); stage.setAttribute('role', 'alert'); if (job.failure) stage.textContent = job.failure; }
            if (output && output.textContent !== job.output) { output.textContent = job.output; output.scrollTop = output.scrollHeight; }
            if (['QUEUED', 'RUNNING'].includes(job.status)) window.setTimeout(poll, 1200);
        } catch (error) { stage.textContent = error.message; }
    };
    poll();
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
            const response = await fetch(form.action, { method: 'POST', body: new FormData(form), credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' } });
            if (!response.ok) throw new Error('The firmware build could not be queued.');
            const result = await response.json();
            const monitor = document.createElement('details');
            monitor.className = 'firmware-build-monitor';
            monitor.open = true;
            monitor.dataset.statusUrl = `${form.dataset.statusUrlPrefix}/${encodeURIComponent(result.jobId)}`;
            monitor.dataset.downloadBinUrl = form.dataset.downloadBinUrl;
            monitor.dataset.downloadZipUrl = form.dataset.downloadZipUrl;
            const summary = document.createElement('summary');
            summary.textContent = 'Compilation monitor';
            const stage = document.createElement('p');
            stage.dataset.buildJobStage = '';
            stage.textContent = 'Waiting for a build worker.';
            const progress = document.createElement('progress');
            progress.max = 100;
            progress.setAttribute('aria-label', 'Approximate compilation progress');
            const output = document.createElement('pre');
            output.dataset.buildJobOutput = '';
            monitor.append(summary, stage, progress, output);
            form.closest('article')?.append(monitor);
            form.closest('article')?.querySelector('[data-firmware-overall-status]')?.replaceChildren('Generating');
            if (panel) panel.hidden = true;
            startDetailedBuildMonitor(monitor);
            if (button) button.disabled = true;
        } catch (error) {
            if (message) message.textContent = error instanceof Error ? error.message : 'The firmware build could not be queued.';
            if (button) button.disabled = false;
        }
    });
}
