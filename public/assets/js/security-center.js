(() => {
    const script = document.currentScript;
    let opener = null;
    const english = script.dataset.securityLang === 'en';
    const t = (es, en) => english ? en : es;
    let sessionTrigger = null;
    let formRequest = null;
    let feedbackNotice = null;
    let sessionRequest = false;
    const sessionShell = () => document.getElementById('sesiones');
    const confirmation = () => document.getElementById('securitySessionDialog');
    const topDialog = () => confirmation()?.classList.contains('open') ? confirmation() : document.querySelector('.security-modal.open');

    function open(id, trigger = null) {
        const dialog = document.getElementById(id);
        if (!dialog?.classList.contains('security-modal')) return;
        for (const visible of document.querySelectorAll('.security-modal.open')) {
            if (visible !== dialog) close(visible, false);
        }
        opener = trigger?.closest('.security-modal') ? null : trigger;
        const openerId = id === 'reconocidos' ? 'autenticador' : id;
        opener ??= [...document.querySelectorAll('.security-center-row')].find(row => row.dataset.securityOpen === openerId);
        window.ZynkoModal.open(dialog);

    }

    function close(dialog, restoreFocus = true) {
        window.ZynkoModal.close(dialog);
        window.ZynkoActionMenu?.close(dialog);
        for (const toggle of dialog.querySelectorAll('[data-security-password]')) {
            const input = toggle.closest('.security-input-group').querySelector('input');
            input.type = 'password';
            input.value = '';
            toggle.setAttribute('aria-pressed', 'false');
            toggle.setAttribute('aria-label', t('Mostrar contraseña','Show password'));
            toggle.querySelector('i').className = 'fa-solid fa-eye';
        }
        if (restoreFocus) opener?.focus({ preventScroll: true });
    }

    function openSessionDialog(mode,card,trigger) {
        const layer=confirmation(),base=sessionShell();
        if(!layer||!base)return;
        const form=layer.querySelector('form');
        form.reset();
        form.elements.namedItem('action').value=mode==='all'?'security_revoke_others':'security_revoke_session';
        form.elements.namedItem('session_id').value=card?.dataset.securitySessionId??'';
        const details=mode==='details', all=mode==='all';
        const title=details?t('Detalles de sesión','Session details'):all?t('Cerrar las demás sesiones','Sign out other sessions'):t('Revocar sesión','Revoke session');
        layer.querySelector('#securitySessionTitle').textContent=title;
        layer.querySelector('[data-security-session-target]').textContent=all?t('Conservarás tu sesión actual.','Your current session will remain active.'):card?.dataset.securitySessionLabel??'';
        layer.querySelector('[data-security-session-meta]').textContent=card? 'IP: '+card.dataset.securitySessionIp+' · '+card.dataset.securitySessionDate:'';
        const warning=layer.querySelector('[data-security-target-warning]');
        warning.hidden=details;
        warning.querySelector('p').textContent=all?t('Los otros dispositivos deberán iniciar sesión nuevamente.','All other devices will need to sign in again.'):t('Este dispositivo perderá acceso y deberá iniciar sesión nuevamente.','This device will lose access and must sign in again.');
        form.hidden=details;
        const submit=layer.querySelector('[data-security-session-submit]');
        submit.hidden=details;submit.querySelector('span').textContent=title;
        layer.querySelector('.modal-actions [data-security-close] span').textContent=details?t('Cerrar','Close'):t('Cancelar','Cancel');
        sessionTrigger=trigger;
        base.inert=true;
        base.setAttribute('aria-hidden','true');
        window.ZynkoModal.open(layer);
    }

    function closeSessionDialog() {
        if(sessionRequest)return;
        const layer=confirmation(),base=sessionShell();
        close(layer,false);
        base.inert=false;
        base.setAttribute('aria-hidden','false');
        (sessionTrigger?.isConnected&&!sessionTrigger.closest('[hidden]')?sessionTrigger:base.querySelector('[data-security-device-search]'))?.focus({preventScroll:true});
        sessionTrigger=null;
    }

    function showFormError({title,message,field,clear=true},scope) {
        feedbackNotice?.remove();
        const invalid=[...scope.querySelectorAll('input')].find(input=>input.name===field&&!input.disabled&&input.getClientRects().length);
        if(invalid){
            if(clear&&['current_password','verification_code'].includes(field))invalid.value='';
            invalid.setAttribute('aria-invalid','true');
            invalid.focus({preventScroll:true});
        }
        feedbackNotice=window.showNotify('error',title||t('Centro de seguridad','Security center'),message);
    }

    async function loadSetupStage(location,dialog,stage) {
        // Keep the dialog shell while replacing its body and actions with the server-rendered paired stage.
        const response=await fetch(location,{credentials:'same-origin',cache:'no-store'});
        if(!response.ok)throw new Error();
        const doc=new DOMParser().parseFromString(await response.text(),'text/html');
        const next=doc.querySelector('#autenticador');
        if(!next||(stage==='pair'&&!next.querySelector('[data-security-step="pair"]')))throw new Error();
        for(const part of ['.security-modal-body','.modal-actions']){
            dialog.querySelector(part).replaceWith(next.querySelector(part));
        }
        setupStep(stage,true);
    }

    async function submitSecurityForm(form,submitter) {
        if(formRequest)return;
        formRequest=form;
        const dialog=form.closest('.security-modal');
        const action=form.elements.namedItem('action').value;
        const icon=submitter?.querySelector('i');
        const iconClass=icon?.className;
        form.setAttribute('aria-busy','true');
        if(submitter)submitter.disabled=true;
        if(icon)icon.className='fa-solid fa-spinner fa-spin';
        const unavailable=t('No se pudo completar la operación. Inténtalo nuevamente.','Could not complete the action. Try again.');
        try {
            const response=await fetch(form.getAttribute('action'),{method:'POST',body:new FormData(form),credentials:'same-origin',
                headers:{Accept:'application/json','X-ZYNKO-AJAX':'1'}});
            const result=await response.json();
            if(!response.ok||result.ok!==true){
                showFormError({...result,message:result.message||unavailable},dialog);
                return;
            }
            feedbackNotice?.remove();
            if(action==='security_begin_setup'){
                await loadSetupStage(result.location,dialog,'pair');
            }else if(action==='security_cancel_setup'){
                await loadSetupStage(result.location,dialog,'identity');
                close(dialog);
                window.showNotify('success',t('Centro de seguridad','Security center'),result.message);
            }else{
                window.location.assign(result.location);
            }
        } catch(error) {
            showFormError({message:unavailable},dialog);
        } finally {
            formRequest=null;
            form.removeAttribute('aria-busy');
            if(submitter)submitter.disabled=false;
            if(icon)icon.className=iconClass;
        }
    }

    let sessionSearchTimer;
    let sessionRead;
    async function refreshSessions(url,keepScroll=false) {
        const base=sessionShell();
        const current=base.querySelector('[data-security-session-results]');
        const previous=base.querySelector('[data-security-session-pager]');
        const error=base.querySelector('[data-security-session-list-error]');
        const scroll=keepScroll?current.scrollTop:0;
        const focusedPager=previous.contains(document.activeElement);
        sessionRead?.abort();
        const request=new AbortController();
        sessionRead=request;
        url.searchParams.set('sessions_fragment','1');
        error.hidden=true;
        base.querySelector('[data-security-session-list]').setAttribute('aria-busy','true');
        try {
            const response=await fetch(url,{credentials:'same-origin',cache:'no-store',signal:request.signal,
                headers:{'X-ZYNKO-AJAX':'1'}});
            if(!response.ok)throw new Error();
            const doc=new DOMParser().parseFromString(await response.text(),'text/html');
            if(request.signal.aborted)return false;
            const results=doc.querySelector('[data-security-session-results]');
            const pager=doc.querySelector('[data-security-session-pager]');
            if(!results||!pager)throw new Error();
            window.ZynkoActionMenu?.close(base);
            if(window.jQuery?.fn.select2)jQuery(previous).find('.select2-hidden-accessible').select2('destroy');
            current.replaceWith(results);
            previous.replaceWith(pager);
            window.ZynkoSearchSelects?.(pager);
            results.scrollTop=scroll;
            base.querySelector('[data-security-active-count]').textContent=pager.dataset.active;
            base.querySelector('[data-security-other-count]').textContent=pager.dataset.others;
            const bulk=base.querySelector('[data-security-bulk]');
            if(bulk)bulk.hidden=pager.dataset.others==='0';
            const count=document.querySelector('[data-security-summary-sessions]');
            if(count)count.textContent=pager.dataset.active;
            if(focusedPager&&!base.inert){
                (pager.querySelector('.select2-selection')??pager.querySelector('select'))?.focus({preventScroll:true});
            }
            return true;
        }catch(errorResult){
            if(request.signal.aborted)return false;
            error.textContent=t('No fue posible actualizar el listado de sesiones. Inténtalo nuevamente.','Could not refresh the session list. Please try again.');
            error.hidden=false;
            return false;
        }finally{
            if(sessionRead===request) base.querySelector('[data-security-session-list]').removeAttribute('aria-busy');
        }
    }

    function sessionFilterUrl(page=1){
        const fields=new FormData(document.getElementById('securityDeviceFilters'));
        const url=new URL(location.pathname,location.origin);
        for(const [key,value] of fields)url.searchParams.set(key,value);
        url.searchParams.set('device_page',page);
        return url;
    }

    async function revokeSession(form,submit) {
        if(sessionRequest)return;
        sessionRequest=true;
        const layer=confirmation(),base=sessionShell();
        submit.disabled=true;
        submit.querySelector('i').className='fa-solid fa-spinner fa-spin';
        const unavailable=t('No se pudo confirmar el cambio. Vuelve a cargar la página para comprobar las sesiones.','The change could not be confirmed. Reload the page to check your sessions.');
        try {
            const action=form.getAttribute('action');
            const response=await fetch(action,{method:'POST',body:new FormData(form),headers:{Accept:'application/json'},credentials:'same-origin'});
            const result=await response.json();
            if(result.ok===false) {
                showFormError(result,layer);
                return;
            }
            if(!response.ok||result.ok!==true)throw new Error(unavailable);
            const page=base.querySelector('[data-security-session-pager]').dataset.page;
            await refreshSessions(sessionFilterUrl(page),true);
            sessionRequest=false;
            closeSessionDialog();
            window.showNotify?.('success',t('Centro de seguridad','Security center'),result.message);
        } catch (failure) {
            showFormError({message:unavailable},layer);
        } finally {
            sessionRequest=false;
            submit.disabled=false;
            submit.querySelector('i').className='fa-solid fa-right-from-bracket';
        }
    }

    document.addEventListener('keydown', event => {
        if (!['Escape','Tab'].includes(event.key)) return;
        const dialog = topDialog();
        if (!dialog) return;
        const opened = window.jQuery && [...dialog.querySelectorAll('select.select2-hidden-accessible')]
            .find(select => window.jQuery(select).data('select2')?.isOpen());
        if(event.key==='Escape'&&window.ZynkoActionMenu?.close(dialog,true)){
            event.preventDefault();event.stopImmediatePropagation();return;
        }
        if (event.key === 'Tab') {
            if (opened) return;
            const focusable = [...dialog.querySelectorAll('button:not(:disabled),input:not([type=hidden]):not(:disabled),textarea:not(:disabled),a[href],summary,[tabindex="0"]')]
                .filter(node => node.getClientRects().length && !node.closest('[hidden]'));
            if (!focusable.length) return;
            const first=focusable[0], last=focusable.at(-1), active=document.activeElement;
            if (event.shiftKey && (active===first || active.matches('[role="dialog"]'))) {
                event.preventDefault();last.focus();
            } else if (!event.shiftKey && active===last) {
                event.preventDefault();first.focus();
            }
            return;
        }
        if (opened) {
            window.jQuery(opened).select2('close');
        } else if (dialog === confirmation()) {
            closeSessionDialog();
        } else {
            close(dialog);
        }
        event.preventDefault();
        event.stopImmediatePropagation();
    }, true);

    function setupStep(step, focus = false) {
        const modal = document.getElementById('autenticador');
        if (!modal) return;
        for (const stage of modal.querySelectorAll('[data-security-step]')) {
            stage.hidden = stage.dataset.securityStep !== step;
        }
        for (const action of modal.querySelectorAll('[data-security-step-action]')) {
            action.hidden = action.dataset.securityStepAction !== step;
        }
        const order=['identity','pair','verify','recovery'];
        for (const label of modal.querySelectorAll('[data-security-step-label]')) {
            const labelStep=label.dataset.securityStepLabel;
            label.classList.toggle('security-step-done',order.indexOf(labelStep)<order.indexOf(step));
            if (labelStep === step) label.setAttribute('aria-current', 'step');
            else label.removeAttribute('aria-current');
        }
        if (focus) window.ZynkoModal.focus(modal);
    }

    document.addEventListener('DOMContentLoaded', () => {
        const target = location.hash.slice(1) || script.dataset.securityDefault;
        if (window.jQuery) {
            window.jQuery('.security-modal select').on('select2:open.zynkoSecurity', function () {
                const input = window.jQuery(this).data('select2')?.dropdown?.$search?.[0];
                if (!input || input.parentElement.classList.contains('security-input-group')) return;
                const group = document.createElement('span');
                group.className = 'security-input-group security-select-search';
                const icon = document.createElement('span');
                icon.className = 'security-input-icon';
                icon.setAttribute('aria-hidden', 'true');
                const glyph = document.createElement('i');
                glyph.className = 'fa-solid fa-magnifying-glass';
                icon.append(glyph);
                input.before(group);
                group.append(icon, input);
                const english = document.documentElement.lang === 'en';
                input.placeholder = english ? 'Search options…' : 'Buscar opción…';
                input.setAttribute('aria-label', input.placeholder);
                input.focus();
            });
        }
        const notice = document.querySelector('[data-security-notice]');
        if (notice && window.showNotify) {
            window.showNotify('success', t('Centro de seguridad','Security center'), notice.textContent.trim());
            notice.hidden = true;
        }
        if(document.querySelector('[data-security-step="pair"]'))setupStep(script.dataset.securitySetupStep);
        if (target) open(target);
        const fallback=document.querySelector('[data-security-form-feedback]');
        if(fallback)requestAnimationFrame(()=>requestAnimationFrame(()=>showFormError({
            title:fallback.dataset.title,field:fallback.dataset.field,message:fallback.content.textContent.trim()
        },fallback.closest('.security-modal'))));
        if (target === 'sesiones' && script.dataset.securitySessionRetry) {
            const retry=script.dataset.securitySessionRetry;
            const card=[...document.querySelectorAll('[data-security-session-id]')].find(row=>row.dataset.securitySessionId===retry);
            if(card||retry==='all')requestAnimationFrame(()=>openSessionDialog(retry==='all'?'all':'revoke',card,card?.querySelector('.user-action-toggle')));

        }
    });
    window.addEventListener('hashchange', () => open(location.hash.slice(1)));
    document.addEventListener('click', event => {
        const pageLink=event.target.closest('#sesiones [data-security-session-pager] a,#sesiones [data-security-device-clear]');
        if(pageLink&&!event.ctrlKey&&!event.metaKey&&!event.shiftKey&&!event.altKey){
            event.preventDefault();
            clearTimeout(sessionSearchTimer);
            if(pageLink.hasAttribute('data-security-device-clear')){
                const search=sessionShell().querySelector('[data-security-device-search]');
                search.value='';
                search.focus({preventScroll:true});
                refreshSessions(sessionFilterUrl());
            }else{
                const url=new URL(pageLink.href);
                const current=sessionFilterUrl();
                const requested=url.searchParams.get('device_q')===current.searchParams.get('device_q')?url:current;
                refreshSessions(requested);
            }
            return;
        }
        const trigger = event.target.closest('[data-security-open]');
        if (trigger) {
            open(trigger.dataset.securityOpen, trigger);
            return;
        }
        const mode=event.target.closest('[data-security-session-mode]');
        if(mode){
            const source=window.ZynkoActionMenu?.triggerFor(mode)??mode;
            const card=source.closest('[data-security-session-id]');
            window.ZynkoActionMenu?.close(sessionShell());
            openSessionDialog(mode.dataset.securitySessionMode,card,source);
            return;
        }
        const dialog = event.target.closest('.security-modal');
        if (!dialog) return;
        const filter=event.target.closest('[data-security-filter-toggle]');
        if(filter){
            const area=document.getElementById(filter.getAttribute('aria-controls'));
            if(!area.hidden&&window.jQuery)window.jQuery(area).find('select.select2-hidden-accessible').select2('close');
            area.hidden=!area.hidden;
            filter.setAttribute('aria-expanded',String(!area.hidden));
            filter.form.elements.advanced.value=area.hidden?'0':'1';
            return;
        }
        const step = event.target.closest('[data-security-step-to]');
        if (step) {setupStep(step.dataset.securityStepTo, true);return;}
        const closeTrigger = event.target.closest('[data-security-close],.modal-close');
        if (closeTrigger) {if(dialog===confirmation())closeSessionDialog();else close(dialog);return;}
        const toggle = event.target.closest('[data-security-password]');
        if (!toggle) return;
        const input = toggle.closest('.security-input-group').querySelector('input');
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        toggle.setAttribute('aria-pressed', String(show));
        toggle.setAttribute('aria-label', show ? t('Ocultar contraseña','Hide password') : t('Mostrar contraseña','Show password'));
        toggle.querySelector('i').classList.toggle('fa-eye', !show);
        toggle.querySelector('i').classList.toggle('fa-eye-slash', show);
    });
    document.addEventListener('input', event => {
        if(event.target.closest('.security-modal'))event.target.removeAttribute('aria-invalid');
        if (event.target.matches('input.security-totp')) {
            event.target.value=event.target.value.replace(/[^0-9]/g,'').slice(0,6);
            return;
        }
        if(event.target.closest('#securityPasswordForm')&&event.target.type!=='hidden') {
            const form=event.target.form;
            const confirmation=form.elements.confirm_password;
            const proposed=form.elements.new_password.value;
            const current=form.elements.current_password.value;
            const bytes=new TextEncoder().encode(proposed).length;
            const rules={length:bytes>=12&&bytes<=200,match:proposed!==''&&proposed===confirmation.value,different:proposed!==''&&current!==''&&proposed!==current};
            confirmation.setCustomValidity(confirmation.value&&!rules.match?t('Las contraseñas deben coincidir.','Passwords must match.'):'');
            form.elements.new_password.setCustomValidity(proposed&&!rules.length?t('La contraseña debe ocupar entre 12 y 200 bytes.','The password must be 12 to 200 bytes.'):'');
            for(const [rule,passed] of Object.entries(rules)){
                const row=form.querySelector('[data-security-rule="'+rule+'"]');
                row.classList.toggle('security-rule-met',Boolean(passed));
                row.querySelector('i').className=passed?'fa-solid fa-circle-check':'fa-solid fa-circle';
            }
            return;
        }
        if(!event.target.matches('[data-security-device-search]'))return;
        clearTimeout(sessionSearchTimer);
        sessionRead?.abort();
        sessionSearchTimer=setTimeout(()=>refreshSessions(sessionFilterUrl()),230);
    });
    let invalidSecurityField=null;
    document.addEventListener('invalid', event => {
        const field=event.target;
        const dialog=field.closest('.security-modal');
        if(!dialog||!field.form?.elements.namedItem('action')?.value.startsWith('security_'))return;
        event.preventDefault();
        if(invalidSecurityField)return;
        invalidSecurityField=field;
        queueMicrotask(()=>{
            invalidSecurityField=null;
            const message=field.validity.valueMissing
                ?t('Completa el campo obligatorio.','Complete the required field.')
                :field.validity.customError?field.validationMessage
                :field.name==='verification_code'
                    ?t('Introduce un código válido.','Enter a valid code.')
                    :t('Revisa el valor ingresado.','Check the value you entered.');
            showFormError({title:t('Revisa el formulario','Check the form'),message,field:field.name,clear:false},dialog);
        });
    },true);
    document.addEventListener('submit', event => {
        const form = event.target;
        if(form.id==='securityDeviceFilters'){
            event.preventDefault();
            clearTimeout(sessionSearchTimer);
            refreshSessions(sessionFilterUrl());
            return;
        }
        if (!form.closest('.security-modal')) return;
        if(form.id==='securitySessionForm'){
            event.preventDefault();
            revokeSession(form,confirmation().querySelector('[data-security-session-submit]'));
            return;
        }
        if(!form.elements.namedItem('action')?.value.startsWith('security_'))return;
        event.preventDefault();
        submitSecurityForm(form,event.submitter);
    });
})();

