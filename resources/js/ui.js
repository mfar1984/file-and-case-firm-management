/**
 * Standard popups for the whole app.
 *
 *   notify(message, type)          - toast in the top-right corner
 *                                    (type: success | error | warning | info, guessed when left out)
 *   await appConfirm(message, opts) - styled yes/no dialog, resolves true/false
 *                                    (opts: title, confirmText, cancelText, danger)
 *   await appMessage(message, opts) - dialog with a single OK button, for text the
 *                                    user must read or copy (opts: title, okText)
 *   <form data-confirm="...">       - asks before submitting
 *   <a|button data-confirm="...">   - asks before following / clicking
 *
 * window.alert() is routed to notify(), so old alert() calls get the same look.
 * A toast raised just before the page navigates is shown again after the new
 * page loads, so "Saved!" followed by location.reload() is still seen.
 */

const STORE_KEY = 'ui:pending-toasts';
const ICONS = { success: 'check_circle', error: 'error', warning: 'warning', info: 'info' };

function esc(text) {
    const div = document.createElement('div');
    div.textContent = text == null ? '' : String(text);
    return div.innerHTML;
}

function guessType(message) {
    const m = String(message).toLowerCase();
    if (/(error|fail|invalid|unable|cannot|can't|not allowed|denied|wrong|unauthori[sz]ed|forbidden)/.test(m)) return 'error';
    if (/(please|required|must|select |choose|warning|missing)/.test(m)) return 'warning';
    if (/(success|saved|created|updated|deleted|removed|added|sent|copied|done|completed|verified|reset)/.test(m)) return 'success';
    return 'info';
}

function container() {
    let box = document.querySelector('.ui-toasts');
    if (!box) {
        box = document.createElement('div');
        box.className = 'ui-toasts';
        box.setAttribute('role', 'status');
        box.setAttribute('aria-live', 'polite');
        document.body.appendChild(box);
    }
    return box;
}

function readPending() {
    try { return JSON.parse(sessionStorage.getItem(STORE_KEY) || '[]'); } catch { return []; }
}

function writePending(list) {
    try {
        if (list.length) sessionStorage.setItem(STORE_KEY, JSON.stringify(list));
        else sessionStorage.removeItem(STORE_KEY);
    } catch { /* storage unavailable */ }
}

function render(message, type, timeout) {
    const toast = document.createElement('div');
    toast.className = `ui-toast ui-toast-${type}`;
    toast.innerHTML = `<span class="material-icons">${ICONS[type]}</span>
        <div class="ui-toast-body">${esc(message)}</div>
        <button type="button" aria-label="Close"><span class="material-icons text-base">close</span></button>`;

    const close = () => {
        toast.classList.add('is-leaving');
        setTimeout(() => toast.remove(), 200);
    };
    toast.querySelector('button').addEventListener('click', close);
    container().appendChild(toast);
    if (timeout > 0) setTimeout(close, timeout);
}

export function notify(message, type) {
    if (message == null || message === '') return;
    type = ICONS[type] ? type : guessType(message);
    const timeout = type === 'error' ? 8000 : 4500;

    const show = () => render(message, type, timeout);
    document.body ? show() : document.addEventListener('DOMContentLoaded', show);

    // Keep it for a moment in case the page is about to reload or navigate.
    const entry = { message: String(message), type, at: Date.now() };
    writePending([...readPending(), entry]);
    setTimeout(() => writePending(readPending().filter((e) => e.at !== entry.at)), 1500);
}

export function appMessage(message, opts = {}) {
    return appConfirm(message, { title: opts.title ?? 'Information', confirmText: opts.okText ?? 'OK', danger: false, single: true });
}

export function appConfirm(message, opts = {}) {
    const danger = opts.danger ?? /(delete|remove|cancel|clear|reset|reject|cannot be undone)/i.test(String(message));
    const title = opts.title ?? (danger ? 'Please confirm' : 'Confirm');
    const confirmText = opts.confirmText ?? (danger && /delete|remove/i.test(String(message)) ? 'Delete' : 'Yes, continue');
    const cancelText = opts.cancelText ?? 'Cancel';

    return new Promise((resolve) => {
        const overlay = document.createElement('div');
        overlay.className = 'modal-overlay ui-confirm';
        overlay.setAttribute('role', 'dialog');
        overlay.setAttribute('aria-modal', 'true');
        overlay.innerHTML = `
            <div class="modal-panel">
                <div class="flex items-start gap-3">
                    <span class="ui-confirm-icon ${danger ? 'is-danger' : ''}"><span class="material-icons">${danger ? 'warning' : (opts.single ? 'info' : 'help')}</span></span>
                    <div class="min-w-0">
                        <h3 class="modal-title">${esc(title)}</h3>
                        <p class="mt-1 text-xs text-gray-600 whitespace-pre-line select-text">${esc(message)}</p>
                    </div>
                </div>
                <div class="modal-footer">
                    ${opts.single ? '' : `<button type="button" class="btn btn-secondary" data-answer="no">${esc(cancelText)}</button>`}
                    <button type="button" class="btn ${danger ? 'btn-danger' : 'btn-primary'}" data-answer="yes">${esc(confirmText)}</button>
                </div>
            </div>`;

        const previous = document.activeElement;
        const done = (answer) => {
            document.removeEventListener('keydown', onKey, true);
            overlay.remove();
            if (previous && previous.focus) previous.focus();
            resolve(answer);
        };
        const onKey = (e) => {
            if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); done(false); } // Escape closes only this dialog, not the modal under it
        };

        overlay.addEventListener('click', (e) => {
            if (e.target === overlay) return done(false);
            const btn = e.target.closest('[data-answer]');
            if (btn) done(btn.dataset.answer === 'yes');
        });
        document.addEventListener('keydown', onKey, true);
        document.body.appendChild(overlay);
        overlay.querySelector('[data-answer="yes"]').focus();
    });
}

// Old code paths: alert() becomes a toast.
window.notify = notify;
window.appConfirm = appConfirm;
window.appMessage = appMessage;
window.alert = (message) => notify(message);

// data-confirm on forms, links and buttons.
document.addEventListener('submit', async (e) => {
    const form = e.target;
    if (!(form instanceof HTMLFormElement) || !form.dataset.confirm || form.dataset.confirmed === '1') return;
    e.preventDefault();
    e.stopImmediatePropagation();
    if (await appConfirm(form.dataset.confirm)) {
        form.dataset.confirmed = '1';
        e.submitter ? form.requestSubmit(e.submitter) : form.requestSubmit();
        delete form.dataset.confirmed;
    }
}, true);

document.addEventListener('click', async (e) => {
    const el = e.target.closest('a[data-confirm], button[data-confirm]:not([type="submit"])');
    if (!el || el.dataset.confirmed === '1') return;
    e.preventDefault();
    e.stopImmediatePropagation();
    if (await appConfirm(el.dataset.confirm)) {
        el.dataset.confirmed = '1';
        el.click();
        delete el.dataset.confirmed;
    }
}, true);

// Toasts carried over from the previous page, and Laravel flash messages.
document.addEventListener('DOMContentLoaded', () => {
    const recent = readPending().filter((e) => Date.now() - e.at < 10000);
    writePending([]);
    recent.forEach((e) => render(e.message, e.type, e.type === 'error' ? 8000 : 4500));
});
