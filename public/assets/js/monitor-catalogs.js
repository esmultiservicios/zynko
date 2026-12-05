(() => {
    const dialog = document.getElementById('monitorCatalogEditor');
    if (!dialog) return;

    const monitor = document.getElementById('monitorEditor');
    const editor = document.getElementById('infraCatalogForm');
    const test = document.getElementById('infraCatalogTestForm');
    const detail = dialog.querySelector('[data-catalog-detail]');
    const error = dialog.querySelector('[data-catalog-error]');
    const save = dialog.querySelector('[data-catalog-submit]');
    const send = dialog.querySelector('[data-catalog-send]');
    const groupUsers = document.getElementById('monitor-group-users');
    const { labels, text, errors } = JSON.parse(dialog.querySelector('[data-catalog-config]').textContent);
    let trigger = null;
    let parent = null;
    let busy = false;

    const updateSelect = (select) => window.jQuery?.(select).trigger('change.select2');
    const report = (message) => {
        error.textContent = message;
        error.hidden = !message;
        if (message) error.scrollIntoView({ block: 'nearest' });
    };

    function open(control) {
        if (busy || dialog.classList.contains('open')) return;
        const kind = control.dataset.catalogKind || control.dataset.monitorCatalog;
        const mode = control.dataset.catalogOpen || 'new';
        const info = labels[kind];
        if (!info) return;
        if (mode === 'related') {
            location.assign(control.dataset.catalogLink);
            return;
        }

        const record = JSON.parse(control.dataset.catalogRecord || '{}');
        const testing = mode === 'test';
        const reading = mode === 'detail';
        const editing = !testing && !reading;
        trigger = control.closest('.user-action-menu')?.previousElementSibling
            || control.closest('.zynko-action-portal')?.previousElementSibling
            || control;
        parent = monitor.classList.contains('open') ? monitor : null;
        if (!parent && control.closest('.zynko-action-portal')) {
            const row = document.querySelector(`#infraCatalogState${record.id}`)?.closest('.infra-catalog-entry');
            trigger = row?.querySelector('.user-action-toggle') || trigger;
        }

        const glyph = dialog.querySelector('[data-catalog-icon]');
        glyph.className = 'modal-title-icon security-tone-' + info.tone;
        glyph.firstElementChild.className = 'fa-solid ' + info.icon;
        dialog.querySelector('#monitorCatalogTitle').textContent = testing ? text.mail : mode === 'new' ? info.create : info[mode];
        dialog.querySelector('#monitorCatalogSubtitle').textContent = info.description;
        dialog.dataset.catalogMode = editing && kind === 'group' ? 'group-edit' : mode;
        editor.hidden = !editing;
        test.hidden = !testing;
        detail.hidden = !reading;
        save.hidden = !editing;
        send.hidden = !testing;
        dialog.querySelector('[data-detail-close]').hidden = !reading;
        dialog.querySelector('[data-editor-cancel]').hidden = reading;

        editor.elements.catalog_id.value = record.id ?? '';
        editor.elements.kind.value = kind;
        editor.elements.namedItem('name').value = record.name ?? '';
        editor.elements.description.value = record.description ?? '';
        editor.elements.recipients.value = record.recipients ?? '';
        const ids = new Set((record.userIds || []).map(String));
        for (const option of groupUsers.options) option.selected = ids.has(option.value);
        for (const field of editor.querySelectorAll('[data-catalog-group]')) {
            field.hidden = kind !== 'group';
            field.querySelector('input,select').disabled = field.hidden;
        }
        updateSelect(groupUsers);

        test.elements.catalog_id.value = record.id ?? '';
        const testRecipient = test.elements.recipient;
        testRecipient.replaceChildren(...(record.addresses || []).map(address => new Option(address, address)));
        updateSelect(testRecipient);
        dialog.querySelector('[data-detail-name]').textContent = record.name ?? '';
        dialog.querySelector('[data-detail-description]').textContent = record.description || '—';
        dialog.querySelector('[data-detail-status]').textContent = record.enabled ? text.active : text.inactive;
        dialog.querySelector('[data-detail-monitors]').textContent = record.monitors ?? 0;
        dialog.querySelector('[data-detail-recipients]').textContent = (record.addresses || []).join(', ') || '—';
        for (const field of detail.querySelectorAll('[data-detail-group]')) field.hidden = kind !== 'group';

        report('');
        if (parent) {
            parent.inert = true;
            parent.setAttribute('aria-hidden','true');
        }
        window.ZynkoModal.open(dialog);
    }

    document.addEventListener('click', event => {
        const control = event.target.closest('[data-catalog-open],[data-monitor-catalog]');
        if (control) open(control);
    });

    new MutationObserver(() => {
        if (dialog.classList.contains('open') || !trigger) return;
        if (parent) {
            parent.inert = false;
            parent.setAttribute('aria-hidden','false');
        }
        const returnTo = trigger;
        trigger = parent = null;
        if (returnTo.getClientRects().length) returnTo.focus({ preventScroll: true });
    }).observe(dialog, { attributeFilter: ['class'] });

    for (const name of ['click','keydown']) dialog.addEventListener(name, event => {
        if (busy && (event.key === 'Escape' || event.target.closest('.modal-close'))) {
            event.preventDefault();
            event.stopImmediatePropagation();
        }
    }, true);

    async function request(form, data) {
        const response = await fetch(form.getAttribute('action'), {
            method: 'POST', body: data, credentials: 'same-origin',
            headers: { Accept: 'application/json' }, signal: AbortSignal.timeout(15000),
        });
        const payload = await response.json().catch(() => null);
        if (!response.ok || !payload?.ok) {
            throw new Error(errors[payload?.code] || text.failed);
        }
        return payload.result;
    }

    document.addEventListener('submit', async event => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.dataset.catalogUpdate) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        if (busy) return;
        busy = true;
        const row = form.closest('.infra-catalog-entry');
        const toggle = row.querySelector('.user-action-toggle');
        try {
            if (form.dataset.confirm) {
                const answer = await window.Swal.fire({
                    title: form.dataset.confirmTitle, text: form.dataset.confirm,
                    icon: 'warning', showCancelButton: true,
                    confirmButtonText: form.dataset.confirmOk, confirmButtonIcon: form.dataset.confirmOkIcon,
                    allowOutsideClick: false,
                });
                if (!answer.isConfirmed) return;
            }
            const data = new FormData(form);
            data.set('action', form.dataset.catalogUpdate);
            await request(form, data);
            location.reload();
        } catch (failure) {
            window.showNotify('error', text.monitoring, failure.message || text.failed);
        } finally {
            busy = false;
            toggle.focus({ preventScroll: true });
        }
    }, true);

    async function submit(event) {
        event.preventDefault();
        if (busy) return;
        const form = event.currentTarget;
        const isTest = form === test;
        const button = isTest ? send : save;
        const data = new FormData(form);
        data.set('action', isTest ? 'monitor_catalog_email_test' : 'monitor_catalog_save');
        if (parent) data.set('catalog_inline', '1');

        report('');
        busy = button.disabled = true;
        button.setAttribute('aria-busy', 'true');
        try {
            const result = await request(form, data);
            if (isTest) {
                window.ZynkoModal.close(dialog);
                window.showNotify('success', text.monitoring, text.sent);
            } else if (parent) {
                const select = document.getElementById('monitor-catalog-' + data.get('kind'));
                const id = String(result.catalog_id);
                const name = editor.elements.namedItem('name').value.trim();
                select.add(new Option(name, id, false, true));
                select.dispatchEvent(new Event('change', { bubbles: true }));
                updateSelect(select);
                if (data.get('kind') === 'group') {
                    const escalation = parent.querySelector('[name=escalation_group_id]');
                    escalation.add(new Option(name, id));
                    updateSelect(escalation);
                }
                window.ZynkoModal.close(dialog);
                window.showNotify('success', text.monitoring, text.saved);
            } else {
                location.reload();
            }
        } catch (failure) {
            report(failure.message || text.failed);
        } finally {
            busy = button.disabled = false;
            button.removeAttribute('aria-busy');
        }
    }
    editor.addEventListener('submit', submit);
    test.addEventListener('submit', submit);
})();
