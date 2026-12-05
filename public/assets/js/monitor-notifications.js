(() => {
    const view = document.getElementById('monitorNotifications');
    if (!view) return;
    const {text, errors} = JSON.parse(view.querySelector('[data-monitor-mail-config]').textContent);
    const form = view.querySelector('[data-monitor-mail-test]');
    const button = form.querySelector('button');
    const label = button.querySelector('span');
    const caption = label.textContent;

    document.addEventListener('click', event => {
        const detail = event.target.closest('[data-mail-detail]');
        if (detail) window.Swal.fire({title:text.history,text:detail.dataset.mailDetail,allowOutsideClick:false});
    });

    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (button.disabled || !form.reportValidity()) return;
        const data = new FormData(form);
        button.disabled = true;
        button.setAttribute('aria-busy','true');
        label.textContent = text.sending;
        let accepted = false;
        try {
            const response = await fetch(form.getAttribute('action'), {
                method:'POST', body:data, credentials:'same-origin',
                headers:{Accept:'application/json'}, signal:AbortSignal.timeout(30000),
            });
            const result = await response.json().catch(() => null);
            if (!response.ok || !result?.ok) throw new Error(errors[result?.code] || text.failed);
            accepted = true;
        } catch (error) {
            window.showNotify('error',text.title,error instanceof Error ? error.message : text.failed);
        } finally {
            label.textContent = caption;
            button.disabled = false;
            button.removeAttribute('aria-busy');
        }
        if (!accepted) return;
        window.showNotify('success',text.title,text.sent);
        try {
            const response = await fetch(location.href, {cache:'no-store',signal:AbortSignal.timeout(7000)});
            if (!response.ok) return;
            const page = new DOMParser().parseFromString(await response.text(),'text/html');
            const history = page.querySelector('[data-monitor-mail-history]');
            if (history) view.querySelector('[data-monitor-mail-history]').replaceWith(history);
        } catch {
            // The accepted result is already shown. The next page load reads the stored history.
        }
    });
})();
