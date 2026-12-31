/**
 * Live progress for file uploads and downloads across the whole ERP.
 *
 * Uploads: any multipart form with at least one file chosen is sent in
 * the background so its progress can be shown (percent, uploaded / total
 * size, Uploading -> Processing -> Completed / Failed, Retry). The server
 * answers redirects as {"redirect": url} for these requests
 * (UploadProgressRedirect middleware) and the page then moves on exactly
 * as a normal submit would, flash message and validation errors included.
 *
 * Downloads: links to PDF / ZIP / CSV / Excel exports and file downloads
 * are fetched in the background with progress (downloaded / total size),
 * then saved under the server's file name. Failed downloads can be retried.
 *
 * Opt out per form or link with data-no-transfer-progress.
 */

const STATUS_STYLES = {
    Uploading: 'bg-indigo-50 text-indigo-700',
    Processing: 'bg-amber-50 text-amber-700',
    Downloading: 'bg-indigo-50 text-indigo-700',
    Preparing: 'bg-amber-50 text-amber-700',
    Completed: 'bg-emerald-50 text-emerald-700',
    Failed: 'bg-rose-50 text-rose-700',
};
const BAR_STYLES = { Completed: 'bg-emerald-500', Failed: 'bg-rose-500', Processing: 'bg-amber-500', Preparing: 'bg-amber-500' };

export function formatBytes(bytes) {
    if (!bytes || bytes < 0) return '0 KB';
    if (bytes < 1024 * 1024) return `${Math.max(1, Math.round(bytes / 1024))} KB`;
    if (bytes < 1024 * 1024 * 1024) return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
    return `${(bytes / (1024 * 1024 * 1024)).toFixed(2)} GB`;
}

function createItem(title, detail) {
    const panel = document.getElementById('transfer-panel');
    const template = document.getElementById('transfer-item-template');
    if (!panel || !template) return null;

    const node = template.content.firstElementChild.cloneNode(true);
    const el = (role) => node.querySelector(`[data-role="${role}"]`);
    el('title').textContent = title;
    el('detail').textContent = detail || '';
    panel.appendChild(node);

    const item = {
        node,
        setStatus(status) {
            const badge = el('status');
            badge.textContent = status;
            badge.className = `shrink-0 rounded-full px-2 py-0.5 text-[11px] font-semibold ${STATUS_STYLES[status] || ''}`;
            const bar = el('bar');
            bar.classList.remove('bg-emerald-500', 'bg-rose-500', 'bg-amber-500', 'bg-indigo-500', 'animate-pulse');
            bar.classList.add(BAR_STYLES[status] || 'bg-indigo-500');
            if (status === 'Processing' || status === 'Preparing') bar.classList.add('animate-pulse');
            node.dataset.status = status;
        },
        setProgress(loaded, total) {
            const known = total && total > 0;
            const pct = known ? Math.min(100, Math.round((loaded / total) * 100)) : null;
            el('bar').style.width = known ? `${pct}%` : '100%';
            el('percent').textContent = known ? `${pct}%` : '';
            el('size').textContent = known ? `${formatBytes(loaded)} / ${formatBytes(total)}` : `${formatBytes(loaded)}`;
        },
        fail(message, onRetry) {
            item.setStatus('Failed');
            const err = el('error');
            err.textContent = message;
            err.classList.remove('hidden');
            const actions = el('actions');
            actions.classList.remove('hidden');
            actions.classList.add('flex');
            el('retry').classList.toggle('hidden', !onRetry);
            el('retry').onclick = () => { node.remove(); onRetry && onRetry(); };
            el('dismiss').onclick = () => node.remove();
        },
        done(autoHideMs) {
            item.setStatus('Completed');
            el('bar').style.width = '100%';
            el('percent').textContent = '100%';
            if (autoHideMs) setTimeout(() => node.remove(), autoHideMs);
        },
    };
    item.setStatus('Uploading');
    return item;
}

function failureMessage(status, text) {
    if (status === 0) return 'Network error - check your connection and try again.';
    if (status === 413) return 'The file is too large for the server to accept.';
    if (status === 419) return 'Your session expired. Refresh the page and try again.';
    if (status === 403) return 'You do not have permission for this action.';
    if (status === 404) return 'This item no longer exists.';
    if (status === 422) {
        try { return Object.values(JSON.parse(text).errors || {}).flat()[0] || 'Please check the form.'; } catch (e) { return 'Please check the form.'; }
    }
    return `The server could not finish this (error ${status}). Please try again.`;
}

// ---- Uploads ----------------------------------------------------------

function chosenFiles(form) {
    return Array.from(form.querySelectorAll('input[type="file"]')).flatMap((input) => Array.from(input.files || []));
}

function sendUpload(form, submitter) {
    const files = chosenFiles(form);
    const total = files.reduce((sum, f) => sum + f.size, 0);
    const title = files.length === 1 ? files[0].name : `${files.length} files`;
    const item = createItem(title, `Total ${formatBytes(total)}`);
    if (!item) return false;

    const data = new FormData(form);
    if (submitter && submitter.name) data.append(submitter.name, submitter.value);

    const buttons = Array.from(form.querySelectorAll('button[type="submit"], button:not([type]), input[type="submit"]'));
    buttons.forEach((b) => { b.disabled = true; });
    const restoreButtons = () => buttons.forEach((b) => { b.disabled = false; });

    const xhr = new XMLHttpRequest();
    xhr.open((form.getAttribute('method') || 'POST').toUpperCase(), form.action || window.location.href);
    xhr.setRequestHeader('X-Upload-Progress', '1');
    // Ask for the normal HTML flow, so validation errors and success
    // messages behave exactly as with an ordinary form submit.
    xhr.setRequestHeader('Accept', 'text/html,application/xhtml+xml');

    xhr.upload.onprogress = (e) => {
        item.setProgress(e.loaded, e.lengthComputable ? e.total : total);
        if (e.lengthComputable && e.loaded >= e.total) item.setStatus('Processing');
    };
    xhr.upload.onload = () => item.setStatus('Processing');

    const retry = () => sendUpload(form, submitter);

    xhr.onload = () => {
        let redirect = null;
        if (xhr.status >= 200 && xhr.status < 300) {
            const type = xhr.getResponseHeader('Content-Type') || '';
            let error = null;
            if (type.includes('application/json')) {
                try { ({ redirect, error } = JSON.parse(xhr.responseText)); } catch (e) { /* not JSON */ }
            }
            if (error) {
                // Not saved (validation). Reload the form so the errors show in place.
                item.fail(error, null);
                setTimeout(() => { window.location.assign(redirect || window.location.href); }, 2500);
                return;
            }
            item.done();
            if (redirect) {
                setTimeout(() => { window.location.assign(redirect); }, 350);
            } else if (type.includes('text/html')) {
                // The server answered with a page rather than a redirect:
                // show that page (Alpine picks up the new markup itself).
                const doc = new DOMParser().parseFromString(xhr.responseText, 'text/html');
                setTimeout(() => {
                    document.title = doc.title;
                    document.body.replaceWith(doc.body);
                }, 350);
            } else {
                setTimeout(() => { window.location.reload(); }, 350);
            }
            return;
        }
        restoreButtons();
        item.fail(failureMessage(xhr.status, xhr.responseText), xhr.status === 403 || xhr.status === 404 ? null : retry);
    };
    xhr.onerror = () => { restoreButtons(); item.fail(failureMessage(0), retry); };
    xhr.ontimeout = xhr.onerror;

    xhr.send(data);
    return true;
}

document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || event.defaultPrevented) return;
    if (form.hasAttribute('data-no-transfer-progress')) return;
    if ((form.getAttribute('enctype') || '').toLowerCase() !== 'multipart/form-data') return;
    if ((form.getAttribute('method') || 'GET').toUpperCase() === 'GET') return;
    if (form.target && form.target !== '_self') return;
    if (chosenFiles(form).length === 0) return; // nothing to upload - submit normally
    if (typeof form.reportValidity === 'function' && !form.reportValidity()) return;

    if (sendUpload(form, event.submitter)) event.preventDefault();
});

// ---- Downloads --------------------------------------------------------

const DOWNLOAD_PATH = /\/(pdf|zip|export|csv|xlsx|download)(\/|$)|\/(zip|pdf)\/[^/]+$|\.(pdf|zip|csv|xlsx|xls)$/i;

function isDownloadLink(a) {
    if (a.hasAttribute('data-no-transfer-progress')) return false;
    if (a.hasAttribute('data-download') || a.hasAttribute('download')) return true;
    if (a.target && a.target !== '_self') return false; // "View" links open in a tab
    let url;
    try { url = new URL(a.href, window.location.href); } catch (e) { return false; }
    if (url.origin !== window.location.origin) return false;
    return DOWNLOAD_PATH.test(url.pathname);
}

function filenameFrom(response, url) {
    const cd = response.headers.get('Content-Disposition') || '';
    const star = cd.match(/filename\*=UTF-8''([^;]+)/i);
    if (star) return decodeURIComponent(star[1].replace(/"/g, ''));
    const plain = cd.match(/filename="?([^";]+)"?/i);
    if (plain) return plain[1];
    return decodeURIComponent(new URL(url).pathname.split('/').pop() || 'download');
}

async function startDownload(href, label) {
    const item = createItem(label || 'Download', 'Preparing file...');
    if (!item) { window.location.assign(href); return; }
    item.setStatus('Preparing');
    item.setProgress(0, 0);
    const retry = () => startDownload(href, label);

    try {
        const response = await fetch(href, { credentials: 'same-origin', headers: { 'X-Download-Progress': '1' } });
        const type = response.headers.get('Content-Type') || '';
        const disposition = response.headers.get('Content-Disposition') || '';

        if (!response.ok) {
            item.fail(failureMessage(response.status, ''), response.status === 403 || response.status === 404 ? null : retry);
            return;
        }
        // Not a file after all (e.g. an HTML page) - just go there.
        if (!/attachment/i.test(disposition) && type.includes('text/html')) {
            item.node.remove();
            window.location.assign(href);
            return;
        }

        const name = filenameFrom(response, response.url || href);
        item.node.querySelector('[data-role="title"]').textContent = name;
        item.node.querySelector('[data-role="detail"]').textContent = '';
        item.setStatus('Downloading');

        const total = Number(response.headers.get('Content-Length')) || 0;
        const reader = response.body ? response.body.getReader() : null;
        const chunks = [];
        let loaded = 0;
        if (reader) {
            for (;;) {
                const { done, value } = await reader.read();
                if (done) break;
                chunks.push(value);
                loaded += value.length;
                item.setProgress(loaded, total);
            }
        } else {
            const buf = await response.arrayBuffer();
            chunks.push(new Uint8Array(buf));
            loaded = buf.byteLength;
        }

        const blob = new Blob(chunks, { type: type || 'application/octet-stream' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = name;
        a.setAttribute('data-no-transfer-progress', '');
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(() => URL.revokeObjectURL(url), 60000);

        item.setProgress(loaded, loaded);
        item.node.querySelector('[data-role="detail"]').textContent = `Saved - ${formatBytes(loaded)}`;
        item.done(6000);
    } catch (e) {
        item.fail(failureMessage(0), retry);
    }
}

document.addEventListener('click', (event) => {
    if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    const a = event.target.closest('a[href]');
    if (!a || !isDownloadLink(a)) return;
    if (!document.getElementById('transfer-panel') || !window.fetch || !window.ReadableStream) return;

    event.preventDefault();
    startDownload(a.href, (a.textContent || '').trim().replace(/\s+/g, ' ').slice(0, 80));
});
