(() => {
  if (window.zynkoClientDirectoryInitialized) return;
  window.zynkoClientDirectoryInitialized = true;
  const tr = (es, en) => document.documentElement.lang === 'en' ? en : es;

  function updateReminders(form) {
    const options = JSON.parse(form.dataset.reminderOptions || '{}');
    const recipient = options[form.elements.responsible.value] || {};
    const messages = [];
    for (const [key, label] of [['email', tr('Correo', 'Email')], ['whatsapp', 'WhatsApp']]) {
      const input = form.elements.namedItem('notify_' + key);
      const unavailable = recipient[key] !== '';
      input.disabled = unavailable;
      if (unavailable) {
        input.checked = false;
        const recipientMissing = recipient[key]?.endsWith('_recipient');
        messages.push(label + ' · ' + (recipientMissing
          ? tr('responsable sin verificación', 'owner not verified')
          : tr('transporte sin configurar', 'transport not configured')));
      }
    }
    form.querySelector('[data-reminder-status]').textContent = messages.join(' / ');
  }

  document.addEventListener('toggle',event=>{
    const panel=event.target;
    if(panel.matches?.('details.client-opportunity[open]')){
      window.ZynkoFocusFirst?.(panel,{onlyIfIdle:false,preventScroll:true});
    }
  },true);

  function initialize() {
    document.querySelectorAll('[data-client-followup]').forEach(updateReminders);
    if (window.jQuery) window.jQuery(document).on('change.zynkoClients', '[data-client-followup] [name=responsible]', function () {
      updateReminders(this.form);
    });
    else document.addEventListener('change', event => {
      if (event.target.matches('[data-client-followup] [name=responsible]')) updateReminders(event.target.form);
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize, { once: true });
  else initialize();

  document.addEventListener('click', event => {
    const trigger = event.target.closest('[data-client-product]');
    if (!trigger) return;
    const modal = document.getElementById('clientProductModal');
    const product = JSON.parse(trigger.dataset.clientProduct);
    const form = modal.querySelector('form');
    const title = modal.querySelector('#client-product-title');
    title.textContent = product.id ? title.dataset.edit : title.dataset.new;
    form.elements.solution_id.value = product.id || '';
    form.elements.name.value = product.name || '';
    form.elements.active.checked = product.id ? product.active : true;
    form.querySelector('[data-product-state]').hidden = !product.id;
  }, true);

  document.addEventListener('submit', async event => {
    const form = event.target.closest('[data-client-form]');
    if (!form) return;
    event.preventDefault();
    if (form.dataset.saving) return;
    const button = event.submitter || form.querySelector('[type=submit]');
    form.dataset.saving = '1';
    if (button) button.disabled = true;
    try {
      if (form.dataset.confirmArchive === '1') {
        const confirmation = await window.Swal.fire({ title: tr('Archivar cliente', 'Archive client'), icon: 'warning',
          text: tr('El historial se conserva y se suspenden los avisos pendientes.', 'History is retained and pending reminders are paused.'),
          confirmTone: 'danger', showCancelButton: true, allowOutsideClick: false });
        if (!confirmation.isConfirmed) return;
      }
      const payload = new FormData(form);
      const response = await (window.zynkoAuthenticatedFetch || fetch)('?page=clients', {
        method: 'POST', headers: { 'X-ZYNKO-AJAX': '1', 'Accept': 'application/json' }, body: payload
      });
      const result = await response.json();
      if (!result.ok) throw new Error(result.message || tr('Revise el formulario.', 'Check the form.'));
      const target = form.dataset.returnUrl || location.href;
      if (payload.get('action') === 'client_save' && !payload.get('contact_id')) {
        location.assign('?page=clients&contact=' + encodeURIComponent(result.data.contact_id));
      } else location.assign(target);
    } catch (error) {
      window.showNotify?.('error', tr('No se guardaron los cambios', 'Changes were not saved'), error.message);
    } finally {
      delete form.dataset.saving;
      if (button) button.disabled = false;
    }
  });
})();
