(() => {
  'use strict';

  const script = document.currentScript;
  const key = script?.dataset.zynkoKey;
  const privateEndpoint = script?.dataset.zynkoSessionEndpoint;
  const sessionMount = privateEndpoint ? script.parentElement : null;
  const sessionLife = sessionMount ? new AbortController() : null;
  sessionMount?.addEventListener('nivo:dispose', () => sessionLife.abort(), {once:true});

  if (!key) {
    return;
  }

  const apiUrl = privateEndpoint ? new URL(privateEndpoint, location.href) : new URL('webchat-api.php', script.src);
  if (privateEndpoint && apiUrl.origin !== location.origin) return;
  if (!privateEndpoint) apiUrl.searchParams.set('key', key);

  const api = apiUrl.href;
  const mascotUrl = new URL('assets/img/nivo-email.png', script.src).href;
  const storagePrefix = `zynko.nivo.${key}`;

  const state = {
    visitor_token: localStorage.getItem(storagePrefix) || '',
    conversation_id: 0,
    ws: null,
    opened: false,
    profile: {
      name: '',
      email: ''
    },
    shadow: null,
    lastCount: 0,
    awaitingReplyAfter: null,
    widget: null,
    poll: null,
    messageCache: [],
    wsConnected: false,
    sending: false,
    restarted: false,
    originalTitle: document.title,
    idleNudgeTimer: null,
    idleCloseTimer: null,
    initialGreetingShown: false,
    statusTimer: null,
    initialMessages: [],
    conversationClosed: false,
    surveyConversationId: 0,
    selectedRating: 0,
    surveyResolved: null,
    surveyNivoHelpful: null,
    bootAt: Date.now(),
    historyMode: 'end',
    handoffActive: false,
    humanAssigned: false,
    handoffAgent: '',
    wsReconnectTimer: null,
    wsGeneration: 0,
    realtimeFallbackTimer: null,
    integrityTimer: null,
    realtimeFallbackBusy: false,
    inactivityNudged: false,
    inactivityClosing: false,
    expanded: false,
    attachments: []
  };

  const esc = value => String(value ?? '').replace(/[&<>"']/g, character => ({
    '&': '&amp;',
    '<': '&lt;',
    '>': '&gt;',
    '"': '&quot;',
    "'": '&#39;'
  }[character]));

  const call = async data => {
    const payload = {
      key,
      visitor_token: state.visitor_token,
      conversation_id: state.conversation_id || 0,
      client_hour: new Date().getHours(),
      client_timezone: Intl.DateTimeFormat().resolvedOptions().timeZone || '',
      ...data
    };
    const form = new URLSearchParams();

    Object.entries(payload).forEach(([field, value]) => {
      if (value !== undefined && value !== null) {
        form.set(field, String(value));
      }
    });

    const response = await fetch(api, {
      method: 'POST',
      body: form,
      mode: 'cors',
      credentials: privateEndpoint ? 'same-origin' : 'omit',
      headers: privateEndpoint ? {'X-Nivo-Context': key} : undefined,
      signal: sessionLife?.signal
    });
    const raw = await response.text();
    let json;

    try {
      json = JSON.parse(raw);
    } catch {
      throw new Error('ZYNKO no devolvió una respuesta válida del Web Chat.');
    }

    if (!response.ok || !json.ok) {
      throw new Error(json.message || `Error HTTP ${response.status}`);
    }

    const nextToken = json.data?.visitor_token;
    if (nextToken && nextToken !== state.visitor_token) {
      state.visitor_token = nextToken;
      localStorage.setItem(storagePrefix, nextToken);
    }
    return json.data;
  };

  const callMultipart = async (data, files = []) => {
    const form = new FormData();
    const payload = {
      key,
      visitor_token: state.visitor_token,
      conversation_id: state.conversation_id || 0,
      client_hour: new Date().getHours(),
      client_timezone: Intl.DateTimeFormat().resolvedOptions().timeZone || '',
      ...data
    };
    Object.entries(payload).forEach(([field,value]) => {
      if(value !== undefined && value !== null) form.append(field,String(value));
    });
    files.forEach(file => form.append('attachments[]',file,file.name));
    const response = await fetch(api,{
      method:'POST',body:form,credentials:privateEndpoint?'same-origin':'omit',
      headers:privateEndpoint?{'X-Nivo-Context':key}:undefined
    });
    const raw = await response.text();
    let json;
    try{json=JSON.parse(raw)}catch(_){throw new Error('ZYNKO no devolvió una respuesta válida del Web Chat.');}
    if(!response.ok||!json.ok)throw new Error(json.message||`Error HTTP ${response.status}`);
    const nextToken = json.data?.visitor_token;
    if (nextToken && nextToken !== state.visitor_token) {
      state.visitor_token = nextToken;
      localStorage.setItem(storagePrefix, nextToken);
    }
    return json.data;
  };

  window.addEventListener('storage', event => {
    if (event.key === storagePrefix && typeof event.newValue === 'string') state.visitor_token = event.newValue;
  }, sessionLife ? {signal:sessionLife.signal} : undefined);

  const brandedLauncher = widget => {
    const raw = String(widget.launcher_label || '').trim();
    const plain = raw.replace(/\*\*/g, '').trim();

    if (!raw || plain.toLowerCase() === '¿necesitas ayuda?') {
      return '**NIVO Web Chat** · ¿Necesitas ayuda?';
    }

    return raw;
  };

  const launcherMarkup = value => {
    let html = esc(String(value ?? ''));
    html = html
      .replace(/\*\*(.+?)\*\*/gs, '<strong>$1</strong>')
      .replace(/__(.+?)__/gs, '<em>$1</em>')
      .replace(/\n/g, '<br>');
    return html;
  };

  const launcherPlain = value => String(value ?? '').replace(/\*\*|__/g, '').trim();

  const pathList = raw => String(raw || '')
    .split(/[\n,;]+/)
    .map(value => value.trim())
    .filter(Boolean);

  const pathMatch = (path, rule) => {
    if (rule === '/' || rule === '*') {
      return true;
    }

    return path === rule || path.startsWith(rule.endsWith('/') ? rule : `${rule}/`);
  };

  const pathAllowed = experience => {
    const path = location.pathname || '/';
    const blocked = pathList(experience.blocked_paths);

    if (blocked.some(rule => pathMatch(path, rule))) {
      return false;
    }

    const allowed = pathList(experience.allowed_paths);
    return !allowed.length || allowed.some(rule => pathMatch(path, rule));
  };

  const touchSession = () => {
    localStorage.setItem(`${storagePrefix}.last`, String(Date.now()));
    state.inactivityNudged = false;
    scheduleInactivity();
  };

  const sleep = milliseconds => new Promise(resolve => setTimeout(resolve, milliseconds));

  const clearInactivityTimers = () => {
    if (state.idleNudgeTimer) {
      clearTimeout(state.idleNudgeTimer);
      state.idleNudgeTimer = null;
    }

    if (state.idleCloseTimer) {
      clearTimeout(state.idleCloseTimer);
      state.idleCloseTimer = null;
    }
  };

  const presenceLabels={'Esperando tu respuesta':'Waiting for your reply','Listo para ayudarte':'Ready to help',
    'Enviado · esperando respuesta':'Sent · waiting for a reply','Mensaje enviado':'Message sent',
    'Completa las 3 preguntas de la encuesta':'Answer the 3 survey questions','Opinión registrada':'Feedback saved'};
  const presenceText=label=>state.widget?.language==='en'?(presenceLabels[label]||label):label;
  const setPresence = (label, temporary = false) => {
    if (!state.shadow) {
      return;
    }

    const status = state.shadow.querySelector('.presence-text');
    if (!status) {
      return;
    }

    status.textContent = presenceText(label);

    if (state.statusTimer) {
      clearTimeout(state.statusTimer);
      state.statusTimer = null;
    }

    if (temporary) {
      state.statusTimer = setTimeout(() => {
        status.textContent = presenceText(state.conversation_id ? 'Esperando tu respuesta' : 'Listo para ayudarte');
      }, 2400);
    }
  };

  const replyAfter = (messages, after) => Array.isArray(messages) && messages.some(message =>
    message.direction === 'out' && Number(message.id || 0) > after && !isInactivityMessage(message));

  const settleReplyPresence = () => {
    if (state.conversationClosed) setPresence('Chat finalizado');
    else if (state.humanAssigned && state.handoffAgent) setPresence(`Conectado con ${state.handoffAgent}`);
    else if (state.handoffActive && !state.humanAssigned) setPresence('En cola para atención humana');
    else setPresence('Esperando tu respuesta');
  };

  const scheduleInactivity = () => {
    clearInactivityTimers();

    if (!state.widget || !state.conversation_id) {
      return;
    }

    const experience = state.widget.experience || {};
    const nudgeMinutes = Math.max(1, Math.min(120, parseInt(experience.inactivity_nudge_minutes || 5, 10)));
    const closeMinutes = Math.max(nudgeMinutes + 1, Math.min(1440, parseInt(experience.inactivity_close_minutes || 15, 10)));

    state.idleNudgeTimer = setTimeout(async () => {
      if (!state.shadow || !state.conversation_id || state.conversationClosed || state.inactivityNudged) {
        return;
      }

      state.inactivityNudged = true;
      const typing = experience.typing_indicator === false ? null : addTyping(state.shadow);
      setPresence('NIVO está escribiendo…');
      await sleep(Math.max(500, Math.min(3000, parseInt(experience.typing_delay_ms || 900, 10))));
      typing?.remove();

      try {
        const result = await call({ action: 'inactivity_nudge' });
        if (result.persisted) {
          await refresh();
        } else if (result.message) {
          add(state.shadow, result.message, 'in', 'NIVO');
        }
      } catch (error) {
        add(
          state.shadow,
          experience.inactivity_message || '¿Sigues por aquí? Si necesitas algo más, estoy pendiente para ayudarte.',
          'in',
          'NIVO'
        );
      }

      setPresence('Esperando tu respuesta');
    }, nudgeMinutes * 60000);

    state.idleCloseTimer = setTimeout(async () => {
      if (!state.shadow || !state.conversation_id || state.conversationClosed || state.inactivityClosing) {
        return;
      }

      state.inactivityClosing = true;
      try {
        const result = await call({ action: 'expire' });
        state.conversationClosed = true;
        state.surveyConversationId = result.survey?.conversation_id || result.conversation_id || state.conversation_id;
        state.handoffActive = false;
        clearInactivityTimers();
        if (experience.persist_profile === false) {
          state.profile = { name: '', email: '' };
          localStorage.removeItem(`${storagePrefix}.name`);
          localStorage.removeItem(`${storagePrefix}.email`);
        }
        await refresh();
        syncConversationStateUi(result.survey || { requested: true, answered: false });
        setPresence('Sesión finalizada por inactividad');
      } catch (error) {
        if(window.ZYNKO_DEBUG===true)console.warn('NIVO Web Chat:', error.message);
        scheduleInactivity();
      } finally {
        state.inactivityClosing = false;
      }
    }, closeMinutes * 60000);
  };

  const boot = async () => {
    try {
      const data = await call({ action: 'bootstrap' });
      if (sessionMount && !sessionMount.isConnected) return;
      const experience = data.widget?.experience || {};
      const timeout = Math.max(15, Math.min(10080, parseInt(experience.session_timeout_minutes || 1440, 10))) * 60000;
      const last = parseInt(localStorage.getItem(`${storagePrefix}.last`) || '0', 10);

      if (!state.restarted && state.visitor_token && last && Date.now() - last > timeout) {
        state.restarted = true;
        state.visitor_token = '';
        state.conversation_id = 0;
        localStorage.removeItem(storagePrefix);
        localStorage.removeItem(`${storagePrefix}.open`);
        return boot();
      }

      if (experience.hide_on_mobile && matchMedia('(max-width: 600px)').matches) {
        return;
      }

      if (!pathAllowed(experience)) {
        return;
      }

      state.visitor_token = data.visitor_token || state.visitor_token;
      state.conversation_id = data.conversation_id;
      state.conversationClosed = Boolean(data.conversation_closed);
      state.handoffActive = Boolean(data.conversation_pending || data.human_assigned);
      state.humanAssigned = Boolean(data.human_assigned);
      state.handoffAgent = data.handoff_agent?.name || state.handoffAgent || '';
      state.surveyConversationId = data.survey?.conversation_id || 0;
      state.widget = data.widget;
      state.initialMessages = data.messages || [];
      if (privateEndpoint && state.conversationClosed && data.survey?.answered) {
        try {
          await call({ action: 'new_chat' });
          state.profile = { name: '', email: '' };
          localStorage.removeItem(`${storagePrefix}.name`);
          localStorage.removeItem(`${storagePrefix}.email`);
          state.conversation_id=0;
          state.conversationClosed=false;
          state.surveyConversationId=0;
          state.initialMessages=[];
        } catch (_) {}
      }
      state.profile = {
        name: data.visitor_profile?.name || localStorage.getItem(`${storagePrefix}.name`) || '',
        email: data.visitor_profile?.email || localStorage.getItem(`${storagePrefix}.email`) || ''
      };

      localStorage.setItem(storagePrefix, state.visitor_token);
      touchSession();
      mount(data);
      if (!privateEndpoint) connect(data);
      renderMessages(state.initialMessages, false);
      if (!privateEndpoint) scheduleInactivity();
    } catch (error) {
      if(window.ZYNKO_DEBUG===true)console.warn('NIVO Web Chat:', error.message);
    }
  };

  function beep() {
    if (!state.widget?.sound_enabled) {
      return;
    }

    try {
      const AudioContextClass = window.AudioContext || window.webkitAudioContext;
      if (!AudioContextClass) {
        return;
      }

      const context = new AudioContextClass();
      const oscillator = context.createOscillator();
      const gain = context.createGain();
      oscillator.frequency.value = 620;
      gain.gain.value = 0.035;
      oscillator.connect(gain);
      gain.connect(context.destination);
      oscillator.start();
      oscillator.stop(context.currentTime + 0.09);
    } catch {
      // El sonido es un detalle opcional y nunca debe bloquear el chat.
    }
  }

  function clearVisitorProfileForNewChat() {
    state.profile = { name: '', email: '' };
    try {
      localStorage.removeItem(`${storagePrefix}.name`);
      localStorage.removeItem(`${storagePrefix}.email`);
    } catch (_) {}
    syncProfileUi();
  }

  async function resetAfterSurvey() {
    await call({ action: 'new_chat' });
    clearVisitorProfileForNewChat();
    state.conversation_id = 0;
    state.conversationClosed = false;
    state.surveyConversationId = 0;
    state.selectedRating = 0;
        state.surveyResolved = null;
        state.surveyNivoHelpful = null;
    state.handoffActive = false;
    state.humanAssigned = false;
    state.inactivityNudged = false;
    state.inactivityClosing = false;
    state.lastCount = 0;
    state.awaitingReplyAfter = null;
    state.initialGreetingShown = false;
    state.initialMessages = [];
    state.syncFlowMenu?.(null);
    state.messageCache = [];
    state.historyMode = 'end';
    const messages = state.shadow?.querySelector('.msgs');
    if (messages) messages.innerHTML = '';
    const surveyCard = state.shadow?.querySelector('.survey-card');
    if (surveyCard) surveyCard.hidden = true;
    state.shadow?.querySelectorAll('.survey-stars button,[data-survey-choice] button').forEach(star=>star.classList.remove('active'));
    state.surveyResolved=null;state.surveyNivoHelpful=null;
    const surveyComment=state.shadow?.querySelector('.survey-comment');if(surveyComment)surveyComment.value='';
    const composer=state.shadow?.querySelector('.composer');if(composer)composer.classList.remove('is-closed');
    const actions=state.shadow?.querySelector('.session-actions:not(.new-chat-wrap)');if(actions)actions.hidden=false;
    const newWrap=state.shadow?.querySelector('.new-chat-wrap');if(newWrap)newWrap.hidden=true;
    const handoffBanner=state.shadow?.querySelector('.handoff-banner');if(handoffBanner)handoffBanner.hidden=true;
    syncProfileUi();
    setPresence('Listo para ayudarte');
    await showInitialGreeting([]);
    state.shadow?.querySelector('.text')?.focus();
  }

  function mount(data) {
    const widget = data.widget;
    const tr=(es,en)=>widget.language==='en'?en:es;
    const accent=/^#[0-9a-f]{6}$/i.test(widget.accent_color||'')?widget.accent_color:'#0F766E';
    const rgb=accent.slice(1).match(/../g).map(hex=>parseInt(hex,16)/255).map(value=>value<=.04045?value/12.92:((value+.055)/1.055)**2.4);
    const accentText=rgb[0]*.2126+rgb[1]*.7152+rgb[2]*.0722>.179?'#111827':'#fff';
    const avatarUrl=typeof widget.logo_url==='string'&&widget.logo_url.startsWith('https://')?widget.logo_url:mascotUrl;
    const position = widget.position || 'bottom-right';
    const vertical = position.startsWith('top') ? 'top' : 'bottom';
    const horizontal = position.endsWith('left') ? 'left' : 'right';
    const launcherText = brandedLauncher(widget);
    const launcherHtml = launcherMarkup(launcherText);
    const experience = widget.experience || {};
    const host = document.createElement('div');

    host.id = 'zynko-nivo-host';
    document.body.appendChild(host);
    sessionLife?.signal.addEventListener('abort', () => host.remove(), {once:true});
    if (sessionMount) {
      const syncVisibility = () => host.style.setProperty('display', sessionMount.hidden ? 'none' : 'block', 'important');
      const observer = new MutationObserver(syncVisibility);
      observer.observe(sessionMount, {attributes:true,attributeFilter:['hidden']});
      sessionLife.signal.addEventListener('abort', () => observer.disconnect(), {once:true});
      syncVisibility();
    }

    const shadow = host.attachShadow({ mode: 'open' });
    const privacy = widget.privacy_enabled
      ? `<label class="privacy"><input type="checkbox" class="privacy-ok"><span>${esc(widget.privacy_text || 'Al continuar aceptas nuestra política de privacidad.')}${widget.privacy_url ? ` <a href="${esc(widget.privacy_url)}" target="_blank" rel="noopener">Ver política</a>` : ''}</span></label>`
      : '';
    const ia = widget.nivo_ai_enabled
      ? '<span class="ia-state"><span></span>NIVO IA activo</span>'
      : '';

    const windowIcon=path=>`<svg viewBox="0 0 16 16" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="${path}"/></svg>`;
    const closeIcon=windowIcon('M3 3l10 10M13 3L3 13');
    const windowButtons=(label,closeLabel)=>`<div class="head-window-actions">
      <button class="expand" type="button" data-zynko-window="size" aria-label="${label}"></button>
      <button class="close" type="button" data-zynko-window="close" aria-label="${closeLabel}" data-zynko-tooltip="${closeLabel}">${closeIcon}</button>
    </div>`;
    const windowAsset=path=>{
      const url=new URL('assets/'+path,script.src);
      const version=new URL(script.src).searchParams.get('v');
      if(version)url.searchParams.set('v',version);
      return url.href;
    };
    shadow.innerHTML = `
      <link rel="stylesheet" href="${esc(windowAsset('css/zynko-modal-size.css'))}">
      <style>
        ${privateEndpoint ? `
          .launch-label,.profile,.profile-summary,.head .expand{display:none!important}
          .wrap{bottom:max(4px,env(safe-area-inset-bottom))!important;right:max(12px,env(safe-area-inset-right))!important}
          .launch{width:44px;height:44px}.launch-logo{width:36px;height:36px}.launch-logo img{width:34px;height:34px}
          .box{max-height:calc(100dvh - 70px - env(safe-area-inset-bottom))}
          .composer.composer-native{grid-template-columns:auto minmax(0,1fr) auto!important;align-items:stretch!important;flex-shrink:0}
          .composer-native .attach{grid-column:1;grid-row:2}
          .composer-native .text{grid-column:2;grid-row:2}
          .composer-native .send{grid-column:3;grid-row:2}
          .composer-native .attachment-tray{grid-column:1/-1;grid-row:1}
          .box .finish-chat{width:auto;min-height:34px;padding:5px 10px;gap:6px;background:#344552;color:#fff;border:1px solid #344552;box-shadow:none}
          .box .finish-chat .finish-icon{width:auto;height:auto;min-width:0;background:none;color:#c4ece6}
          .box .finish-chat:hover{background:#263744;border-color:#263744;transform:none}
          .box .finish-chat:focus-visible,.invoice-preview-action:focus-visible{outline:2px solid #0a8072;outline-offset:2px}
          .invoice-preview-action{display:inline-flex;align-items:center;gap:7px;margin-top:7px;padding:6px 10px;border:0;border-radius:8px;background:#245587;color:#fff;font:inherit;font-weight:700;cursor:pointer}
          .invoice-preview-action:hover{background:#173d64}
          .invoice-preview-action:disabled{opacity:.65;cursor:wait}
          .composer .text{width:100%;min-width:0;min-height:58px;resize:none;line-height:20px;font-size:16px;border:1px solid #d5dee5;border-radius:11px;padding:8px 10px;background:#fff;color:#172033}
          .composer .text:focus{outline:2px solid ${accent};outline-offset:1px}
          .composer .send{height:auto;min-height:58px}
          .send-error{grid-column:1/-1;color:#a02632;font-size:12px;margin:0;overflow-wrap:anywhere}
          .send-error:empty{display:none}
          .composer-hint{grid-column:1/-1;margin:0;color:#52647a;font-size:11px;line-height:1.3}
        ` : ''}
        :host{all:initial;position:fixed!important;inset:0!important;display:block;width:100vw!important;height:100dvh!important;contain:style layout!important;pointer-events:none!important;z-index:2147483000!important;color-scheme:light!important}
        *,*:before,*:after{box-sizing:border-box!important;font-family:Inter,system-ui,-apple-system,Segoe UI,sans-serif!important;text-transform:none!important;letter-spacing:normal!important}
        button,input{font:inherit!important;appearance:none!important;-webkit-appearance:none!important}
        button{margin:0!important;text-decoration:none!important}
        input{margin:0!important;background-image:none!important}
        .wrap{font-size:16px!important;line-height:1.35!important;color:#172033!important;text-align:left!important;direction:ltr!important;position:fixed;pointer-events:none;z-index:2147483000;${vertical}:${widget.offset_y || 24}px;${horizontal}:${widget.offset_x || 24}px}
        .wrap .box,.wrap .launch,.wrap .launch-label{pointer-events:auto}
        .launcher-wrap{display:flex;align-items:center;gap:10px;justify-content:${horizontal === 'right' ? 'flex-end' : 'flex-start'}}
        .launch-label{border:1px solid #c9e8e1;background:#eef9f6;color:#17384e;padding:10px 13px;border-radius:13px;box-shadow:0 8px 24px #0f172a20;font-size:13px;font-weight:650;cursor:pointer;width:220px;max-width:min(220px,calc(100vw - 100px));white-space:normal;overflow:visible;text-overflow:clip;line-height:1.25;text-align:center;overflow-wrap:anywhere;transition:transform .2s ease,box-shadow .2s ease,border-color .2s ease,background .2s ease}
        .launch-label strong{font-weight:900;color:#0b2d44}
        .launch-label em{font-style:italic}
        .launcher-wrap:hover .launch-label,.launch-label:hover{transform:translateY(-5px) scale(1.02);box-shadow:0 14px 32px #0f172a2b;border-color:#a7d9ce;background:#f5fcfa}
        .launch{position:relative;width:62px;height:62px;border:0;border-radius:50%;background:${accent};color:${accentText};box-shadow:0 14px 32px #0f172a35;cursor:pointer;display:grid;place-items:center;padding:0;line-height:1;transition:transform .18s ease,box-shadow .18s ease}
        .launch:hover{transform:translateY(-3px) scale(1.03);box-shadow:0 18px 38px #0f172a3d}
        .launch-logo{width:46px;height:46px;border-radius:50%;background:#fff;display:grid;place-items:center;overflow:hidden;box-shadow:inset 0 0 0 1px #ffffff99}
        .launch-logo img{width:43px;height:43px;object-fit:contain;object-position:center center;display:block;margin:auto}
        .badge{display:none;position:absolute;right:-3px;top:-4px;min-width:20px;height:20px;padding:0 5px;border-radius:999px;background:#dc2626;color:#fff;border:2px solid #fff;font-size:11px;font-weight:800;place-items:center}
        .badge.on{display:grid}
        .box{width:min(405px,calc(100vw - 28px));height:min(675px,calc(100dvh - 78px));background:#fff;border:1px solid #dce5eb;border-radius:21px;box-shadow:0 22px 60px #0f172a35;overflow:hidden;display:none;flex-direction:column;margin-${vertical === 'bottom' ? 'bottom' : 'top'}:12px}
        .box.open{display:flex}
        .box.expanded{position:fixed!important;inset:0!important;width:100dvw!important;height:100dvh!important;max-width:none!important;max-height:none!important;margin:0!important;border-radius:0!important;z-index:2147483646!important}
        .head-window-actions{display:flex;align-items:center;gap:8px;flex:none}
        .head{padding:14px 15px;background:#0f172a;color:#fff;display:grid;grid-template-columns:48px minmax(0,1fr) auto;align-items:center;gap:11px}
        .bot{width:48px;height:48px;border-radius:14px;display:grid;place-items:center;background:#fff;overflow:hidden;box-shadow:0 8px 18px #00000020}
        .bot img{width:47px;height:47px;display:block;object-fit:contain;object-position:center center;margin:auto}
        .head-copy{min-width:0}
        .head-copy b{display:block;font-size:15px;line-height:1.25;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .head-copy small{display:block;color:#cbd5e1;margin-top:3px;font-size:11px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .head-meta{display:flex;align-items:center;gap:6px;margin-top:7px;flex-wrap:wrap}
        .online{display:inline-flex;align-items:center;gap:6px;color:#bfeee3;font-size:10px;font-weight:800}
        .online:before{content:'';width:7px;height:7px;border-radius:50%;background:#1bc99d;box-shadow:0 0 0 4px #1bc99d22}
        .presence-text{color:#d8e4ec;font-size:9px;font-weight:700}
        .ia-state{display:inline-flex;align-items:center;gap:5px;padding:3px 7px;border-radius:999px;background:#ffffff17;border:1px solid #ffffff20;color:#dffaf4;font-size:9px;font-weight:800}
        .ia-state span{width:5px;height:5px;border-radius:50%;background:#64e2c9}
        .msgs{flex:1;min-height:0;overflow-y:auto;overflow-x:hidden;scrollbar-gutter:stable;padding:15px;background:#f8fafc;display:flex;flex-direction:column;gap:9px;overscroll-behavior:contain}
        .m{max-width:84%;padding:10px 12px;border-radius:14px;white-space:pre-wrap;font-size:14px;line-height:1.4}
        .in{align-self:flex-start;background:#fff;border:1px solid #dce5eb;border-bottom-left-radius:4px}
        .out{align-self:flex-end;background:${accent};color:${accentText};border-bottom-right-radius:4px}
        .who{font-size:10px;font-weight:700;opacity:.7;margin-bottom:3px}
        .profile{padding:12px 14px 9px;border-top:1px solid #e5e7eb;display:grid;gap:8px;background:#fff}
        .profile[hidden]{display:none!important}
        .profile input,.composer input{width:100%;border:1px solid #d5dee5;border-radius:11px;padding:10px 11px;outline:none;background:#fff;color:#172033}
        .composer{display:grid!important;grid-template-columns:auto minmax(0,1fr) auto!important;gap:8px!important;align-items:end!important;padding:10px 12px!important;position:relative!important}
        .attach{width:42px;height:42px;border:1px solid #cfe0e6;border-radius:11px;background:#f5faf9;color:#0f766e;display:grid;place-items:center;cursor:pointer;font-size:18px}
        .attach:hover{background:#e8f7f3}
        .attachment-tray{grid-column:1/-1;display:flex;flex-wrap:wrap;gap:7px;padding:2px 0 1px}
        .attachment-tray[hidden]{display:none!important}
        .attachment-chip{display:grid;grid-template-columns:34px minmax(0,1fr) 24px;align-items:center;gap:7px;max-width:210px;padding:6px 7px;border:1px solid #dce8eb;border-radius:11px;background:#fff}
        .attachment-chip img{width:34px;height:34px;border-radius:8px;object-fit:cover;background:#eef4f6}
        .attachment-chip .file-icon{width:34px;height:34px;border-radius:8px;display:grid;place-items:center;background:#eef8f5;color:#0f766e;font-weight:900}
        .attachment-chip span{min-width:0;font-size:9px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;color:#42576a}
        .attachment-chip button{border:0;background:transparent;color:#7a8a99;cursor:pointer;font-size:15px;padding:0}
        .message-media{display:flex;flex-wrap:wrap;gap:6px;margin-top:7px}.message-media a,.message-media button{border:0;background:transparent;padding:0;cursor:pointer;text-decoration:none}.message-media img{width:92px;height:72px;object-fit:cover;border-radius:10px;border:1px solid #d8e3e7}.message-file{display:inline-flex!important;align-items:center;gap:6px;padding:7px 9px!important;border:1px solid #d8e3e7!important;border-radius:10px!important;background:#f8fbfc!important;color:#244156!important;font-size:9px!important;font-weight:800}
        .media-lightbox{position:fixed;inset:0;z-index:2147483647;background:#0f172acc;display:grid;place-items:center;padding:20px}.media-lightbox[hidden]{display:none!important}.media-lightbox img{max-width:min(92vw,980px);max-height:86vh;border-radius:14px;box-shadow:0 30px 80px #0008}.media-lightbox .head-window-actions{position:absolute;top:12px;right:12px}
        .media-lightbox.expanded{padding:0}.media-lightbox.expanded img{width:100dvw;height:100dvh;max-width:none;max-height:none;object-fit:contain;border-radius:0}
        .profile input:focus,.composer input:focus{border-color:${accent};box-shadow:0 0 0 3px #0f766e16}
        .profile-actions{display:flex;justify-content:flex-end;gap:8px}
        .profile-save,.profile-cancel{border:0;border-radius:10px;padding:8px 10px;font-size:11px;font-weight:800;cursor:pointer}
        .profile-save{background:${accent};color:${accentText}}
        .profile-cancel{background:#edf2f7;color:#334155}
        .profile-chip{display:flex;align-items:center;gap:9px;padding:9px 13px;border-top:1px solid #eef2f7;background:#fff}
        .profile-chip[hidden]{display:none!important}
        .profile-chip strong{font-size:11px;color:#334155;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
        .profile-chip button{margin-left:auto!important;border:0;background:#eef9f6;color:#0f766e;border-radius:9px;padding:6px 9px;font-size:10px;font-weight:800;cursor:pointer}
        .privacy{display:flex;align-items:flex-start;gap:7px;padding:4px 14px 8px;font-size:10px;line-height:1.35;color:#64748b}
        .privacy input{margin-top:2px}
        .privacy a{color:${accent};font-weight:700}
        .quick-replies{display:flex;gap:7px;flex-wrap:wrap;padding:8px 12px 2px;border-top:1px solid #eef2f7}
        .quick{border:1px solid #cfe7e1;background:#f2fbf8;color:#176b60;border-radius:999px;padding:7px 10px;font-size:11px;font-weight:800;cursor:pointer}
        .quick:hover{transform:translateY(-1px)}
        .stamp{display:block;margin-top:4px;font-size:9px;opacity:.62}
        .typing span:last-child{display:inline-flex;gap:4px;align-items:center}
        .typing span:last-child:after{content:'•••';letter-spacing:2px;animation:nivoPulse 1s infinite}
        .composer{padding:11px;border-top:1px solid #e5e7eb;display:flex;gap:8px;background:#fff}
        .send{width:52px;min-width:52px;height:42px;min-height:42px;border:0;border-radius:12px;background:${accent};color:${accentText};cursor:pointer;display:grid;place-items:center;font-size:18px;line-height:1;box-shadow:0 7px 18px #0f766e24;transition:transform .16s ease,box-shadow .16s ease,filter .16s ease}
        .send:hover{transform:translateY(-1px);box-shadow:0 10px 22px #0f766e30;filter:brightness(.97)}
        .send:active{transform:translateY(0)}
        .send:disabled{opacity:.55;cursor:not-allowed;transform:none;box-shadow:none}
        .flow-choices[hidden]{display:none}
        .flow-choices{display:grid;gap:6px;margin:0 12px 8px;max-height:30vh;overflow:auto}
        .flow-choices button{display:flex;align-items:center;gap:8px;text-align:left;border:0;border-radius:8px;padding:8px 12px;background:#0b6f68;color:#fff;font:inherit;cursor:pointer}
        .flow-choices button::before{content:'›';font-size:16px;line-height:1}
        .flow-choices button:hover,.flow-choices button:focus-visible{background:#0d4851;color:#fff}
        .flow-choices button:focus-visible{outline:2px solid #008f86;outline-offset:-2px}
        .msgs-wrap{position:relative;flex:1;min-height:0;display:flex;flex-direction:column;overflow:hidden;background:#f8fafc}
        .msgs-wrap .msgs{flex:1;min-height:0;overflow-y:auto}
        .history-nav{position:relative;z-index:2;flex:0 0 auto;display:flex;align-items:center;justify-content:flex-end;gap:7px;padding:8px 10px;background:linear-gradient(180deg,#ffffff,#f8fcfb);border-bottom:1px solid #dfeae7;box-shadow:0 5px 16px #0f172a0a}
        .history-nav-label{display:inline-flex;align-items:center;gap:4px;margin-right:auto;color:#64748b;font-size:9px;font-weight:850;white-space:nowrap}
        .history-nav button{height:31px;border:1px solid #cfe3de;background:#fff;color:#0f766e;border-radius:10px;padding:0 10px;font-size:9.5px;font-weight:850;cursor:pointer;display:inline-flex;align-items:center;gap:5px;box-shadow:0 3px 10px #0f172a0a;transition:.18s ease}
        .history-nav button:hover{background:#eaf8f4;border-color:#a8d9ce;transform:translateY(-1px)}
        .history-nav button:active{transform:translateY(0)}
        .session-actions{display:flex;align-items:center;justify-content:center;gap:7px;padding:10px 12px;border-top:1px solid #e6efed;background:linear-gradient(180deg,#fff,#fbfdfd)}
        .session-actions[hidden]{display:none!important}
        .session-actions{flex:0 0 auto}
        .handoff-banner{margin:8px 12px 0;padding:10px 11px;border:1px solid #bfe4da;border-radius:13px;background:#effaf7;display:flex;align-items:flex-start;gap:9px;color:#184c43;box-shadow:0 4px 14px #0f766e0d;flex:0 0 auto}
        .handoff-banner[hidden]{display:none!important}
        .handoff-banner-icon{width:28px;height:28px;min-width:28px;border-radius:9px;background:#dff5ef;display:grid;place-items:center;color:#0f8a78;font-size:13px}
        .handoff-banner-copy{display:grid;gap:2px;min-width:0}
        .handoff-banner-copy b{font-size:10px;line-height:1.2;color:#0d594d}
        .handoff-banner-copy small{font-size:8.7px;line-height:1.35;color:#52756f}
        .finish-chat,.new-chat{width:100%;border-radius:13px;padding:9px 11px;font-size:10px;font-weight:850;cursor:pointer;display:flex;align-items:center;gap:9px;text-align:left;transition:.18s ease}
        .finish-chat{background:linear-gradient(180deg,#fffaf8,#fff4f1);color:#8f352b;border:1px solid #efc8c1;box-shadow:0 5px 14px #7f1d1d0d}
        .finish-chat:hover{border-color:#e7aaa0;background:#fff0ec;transform:translateY(-1px)}
        .finish-icon,.new-chat-icon{width:28px;height:28px;min-width:28px;border-radius:9px;display:inline-flex;align-items:center;justify-content:center;font-size:13px}
        .finish-icon{background:#fde7e2;color:#a33b2f}.new-chat-icon{background:#ffffff22;color:#fff}
        .finish-copy,.new-chat-copy{display:grid;gap:1px;flex:1;min-width:0}
        .finish-copy b,.new-chat-copy b{font-size:10px;line-height:1.15}.finish-copy small,.new-chat-copy small{font-size:8.5px;line-height:1.25;font-weight:650;opacity:.72}
        .finish-arrow,.new-chat-arrow{font-size:18px;line-height:1;opacity:.7}
        .new-chat{background:${accent};color:${accentText};border:1px solid ${accent};box-shadow:0 6px 16px #0f766e22}
        .new-chat:hover{filter:brightness(.97);transform:translateY(-1px)}
        .finish-confirm{margin:8px 12px;padding:10px;border:1px solid #f0d1ca;border-radius:12px;background:#fff8f6;display:grid;gap:8px;font-size:11px;color:#5f2d28}
        .finish-confirm[hidden]{display:none!important}.finish-confirm-actions{display:flex;justify-content:flex-end;gap:7px}.finish-confirm button{border:0;border-radius:9px;padding:7px 9px;font-size:10px;font-weight:800;cursor:pointer}.finish-confirm .cancel-finish{background:#edf2f7;color:#334155}.finish-confirm .confirm-finish{background:#b94a3c;color:#fff}
        .survey-card{margin:9px 12px;padding:12px;border:1px solid #cfe7e1;border-radius:14px;background:#f7fcfa;display:grid;gap:10px}.survey-card[hidden]{display:none!important}.survey-card>b{font-size:12px;color:#173a35}.survey-card>small{font-size:10px;color:#64748b;line-height:1.35}.survey-question{display:grid;gap:6px;padding-top:3px}.survey-question b{font-size:10px;color:#334155}.survey-choice{display:flex;gap:7px;flex-wrap:wrap}.survey-choice button{border:1px solid #d7e6e2;background:#fff;color:#334155;border-radius:999px;padding:7px 10px;font-size:10px;font-weight:800;cursor:pointer}.survey-choice button.active{background:#e5f8f2;border-color:#92d8c8;color:#08705c}
        .survey-stars{display:flex;gap:6px}.survey-stars button{width:34px;height:34px;border:1px solid #d7e6e2;border-radius:10px;background:#fff;cursor:pointer;font-size:18px}.survey-stars button.active{background:#fff4c7;border-color:#e5b72f;transform:translateY(-1px)}
        .survey-choice button,.survey-stars button{background:#183a52;color:#fff}
        .survey-choice button:hover,.survey-stars button:hover{background:#102a3b;color:#fff}
        .survey-choice button.active,.survey-stars button.active{background:#08756a;color:#fff}
        .box .history-nav button,.box .profile-edit,.box .attach,.box .finish-chat{background:#183a52;border-color:#183a52;color:#fff}
        .box .history-nav button:hover,.box .profile-edit:hover,.box .attach:hover,.box .finish-chat:hover{background:#102a3b;border-color:#102a3b;color:#fff}
        .box .finish-chat .finish-copy small,.box .finish-chat .finish-arrow{color:#d8e8f3}
        .box .finish-chat .finish-icon{background:transparent;color:#a5dedc}
        .box .attach:disabled{opacity:.55;cursor:not-allowed}
        .survey-comment{width:100%;min-height:58px;resize:vertical;border:1px solid #d5dee5;border-radius:10px;padding:9px 10px;font-size:11px;color:#172033;outline:none}.survey-actions{display:flex;gap:7px;justify-content:flex-end;flex-wrap:wrap}.survey-actions button{border:0;border-radius:9px;padding:7px 9px;font-size:10px;font-weight:800;cursor:pointer}.survey-submit{background:${accent};color:${accentText}}.survey-skip{background:#183a52;color:#fff}
        .survey-choice button,.survey-stars button{background:#183a52;color:#fff}
        .survey-choice button:hover,.survey-stars button:hover,.survey-skip:hover{background:#102a3b;color:#fff}
        .survey-choice button.active,.survey-stars button.active{background:#08756a;color:#fff}
        .composer.is-closed{display:none!important}
        .brand{display:flex;align-items:center;justify-content:center;gap:6px;text-align:center;font-size:10px;color:#94a3b8;padding:0 9px 9px}
        .brand b{color:#64748b}
        .brand img{width:18px;height:18px;object-fit:contain;object-position:center center;display:block;margin:0}
        @keyframes nivoPulse{50%{opacity:.35}}
        @keyframes nivoLauncherPulse{0%,100%{box-shadow:0 14px 32px #0f172a35}50%{box-shadow:0 14px 34px #0f766e55;transform:translateY(-2px)}}
        .nivo-pulse{animation:nivoLauncherPulse 3.8s ease-in-out infinite}
        @media(max-width:480px){
          .wrap{left:12px!important;right:12px!important;${vertical}:12px!important}
        .box{width:100%;height:min(640px,calc(100dvh - 72px));border-radius:18px}
          .launch-label{width:190px;max-width:calc(100vw - 92px);font-size:12px;padding:9px 11px;white-space:normal;line-height:1.25}
          .launch{width:56px;height:56px}
          .launch-logo{width:42px;height:42px}
          .launch-logo img{width:39px;height:39px}
        .head{grid-template-columns:44px minmax(0,1fr) auto}
          .history-nav{padding:6px 8px}
          .history-nav-label{display:none}
          .history-nav button{height:29px;padding:0 8px}
          .finish-chat,.new-chat{padding:8px 9px}
          .bot{width:44px;height:44px}
          .bot img{width:43px;height:43px}
        }
        .wrap[data-theme="dark"] :is(.box,.msgs,.composer,.profile,.history-nav,.session-actions,.profile-chip,.survey-card,.finish-confirm,.privacy,.brand),
        .wrap[data-theme="dark"] :is(.text,.in,.profile input,.survey-comment){
          background:#172638;color:#f1f5f9;border-color:#42566d;color-scheme:dark
        }
        .wrap[data-theme="dark"] :is(.history-nav-label,.brand,.profile-chip,.in .meta){color:#d1dce9}
        @media(prefers-color-scheme:dark){
          .wrap[data-theme="auto"] :is(.box,.msgs,.composer,.profile,.history-nav,.session-actions,.profile-chip,.survey-card,.finish-confirm,.privacy,.brand),
          .wrap[data-theme="auto"] :is(.text,.in,.profile input,.survey-comment){
            background:#172638;color:#f1f5f9;border-color:#42566d;color-scheme:dark
          }
          .wrap[data-theme="auto"] :is(.history-nav-label,.brand,.profile-chip,.in .meta){color:#d1dce9}
        }
        @media(prefers-reduced-motion:reduce){
          .launch,.launch-label{transition:none!important;transform:none!important;animation:none!important}
        }
      </style>
      <div class="wrap" lang="${tr('es','en')}" data-theme="${['dark','light','auto'].includes(widget.theme)?widget.theme:'light'}">
        <div class="box" id="nivo-webchat-panel" role="region" aria-label="NIVO Web Chat">
          <div class="head">
            <span class="bot"><img src="${esc(avatarUrl)}" alt="" referrerpolicy="no-referrer"></span>
            <div class="head-copy">
              <b>${esc(widget.header_title || widget.welcome_title || 'NIVO')}</b>
              <small>${esc(widget.header_subtitle || widget.assistant_subtitle || `Asistente virtual de ${widget.company}`)}</small>
              <div class="head-meta">
                ${experience.show_online_status === false ? '' : `<span class="online">${widget.business_open===false?tr('Fuera de horario','Outside business hours'):tr('En línea','Online')}</span>`}
                ${ia}
                <span class="presence-text">${presenceText(state.conversation_id ? 'Esperando tu respuesta' : 'Listo para ayudarte')}</span>
              </div>
            </div>
            ${windowButtons(tr('Expandir chat','Expand chat'),tr('Minimizar','Minimize'))}
          </div>
          <div class="msgs-wrap">
            <div class="history-nav" aria-label="${tr('Navegar historial','Browse history')}"><span class="history-nav-label">↕ ${tr('Historial','History')}</span><button type="button" class="history-start"><span aria-hidden="true">↑</span><span>${tr('Inicio','First')}</span></button><button type="button" class="history-end"><span aria-hidden="true">↓</span><span>${tr('Último','Latest')}</span></button></div>
            <div class="msgs" aria-live="polite" aria-relevant="additions text"></div>
          </div>
          <div class="handoff-banner" ${experience.human_handoff_notice !== false && state.handoffActive && !state.conversationClosed ? '' : 'hidden'}><span class="handoff-banner-icon">☏</span><span class="handoff-banner-copy"><b>${tr('Atención humana solicitada','Human assistance requested')}</b><small>${tr('Puedes seguir escribiendo. El equipo verá tus mensajes en esta conversación.','You can keep writing. The team will see your messages in this conversation.')}</small></span></div>
          <div class="session-actions" ${!state.conversationClosed ? '' : 'hidden'}><button type="button" class="finish-chat"><span class="finish-icon" aria-hidden="true">✓</span><span class="finish-copy"><b>${tr('Finalizar chat','End chat')}</b>${privateEndpoint ? '' : `<small>${tr('Cierra la conversación y permite calificar la atención','Close the conversation and rate your experience')}</small>`}</span>${privateEndpoint ? '' : '<span class="finish-arrow">›</span>'}</button></div>
          <div class="profile" ${(widget.ask_name || widget.ask_email) && !state.conversation_id ? '' : 'hidden'}>
            ${widget.ask_name ? `<input class="name" aria-label="${tr('Tu nombre','Your name')}" placeholder="${tr('Tu nombre','Your name')}" value="${esc(state.profile.name)}">` : ''}
            ${widget.ask_email ? `<input class="email" type="email" aria-label="${tr('Tu correo','Your email')}" placeholder="${tr('Tu correo','Your email')}" value="${esc(state.profile.email)}">` : ''}
            <div class="profile-actions">
              <button type="button" class="profile-cancel">${tr('Cancelar','Cancel')}</button>
              <button type="button" class="profile-save">${tr('Guardar','Save')}</button>
            </div>
          </div>
          <div class="profile-chip" ${experience.show_profile_chip === false || (!state.profile.name && !state.profile.email) ? 'hidden' : ''}>
            <strong class="profile-chip-text">${esc(state.profile.name || state.profile.email || 'Visitante')}</strong>
            <button type="button" class="profile-edit" title="Editar nombre o correo">Editar</button>
          </div>
          ${privacy}
          ${experience.quick_replies_enabled && Array.isArray(experience.quick_replies) && experience.quick_replies.length
            ? `<div class="quick-replies">${experience.quick_replies.map(value => `<button type="button" class="quick" data-q="${esc(value)}">${esc(value)}</button>`).join('')}</div>`
            : ''}
          <div class="finish-confirm" hidden><b>${tr('¿Finalizar esta conversación?','End this conversation?')}</b><span>${tr('El historial se conserva y podrás calificar la atención.','Your history stays available, and you can rate your experience.')}</span><div class="finish-confirm-actions"><button type="button" class="cancel-finish">${tr('Cancelar','Cancel')}</button><button type="button" class="confirm-finish">${tr('Finalizar','End chat')}</button></div></div>
          <div class="survey-card" hidden><b>${tr('Cuéntanos cómo fue tu atención','Tell us about your experience')}</b><small>${tr('Son 3 preguntas rápidas.','There are 3 quick questions.')}</small><div class="survey-question"><b data-survey-question="rating">${privateEndpoint ? '' : '1. Calificación general'}</b><div class="survey-stars">${[1,2,3,4,5].map(v=>`<button type="button" data-rating="${v}" aria-label="${v} ${tr('estrellas','stars')}">★</button>`).join('')}</div></div><div class="survey-question"><b data-survey-question="resolved">${privateEndpoint ? '' : '2. ¿Resolvimos tu consulta?'}</b><div class="survey-choice" data-survey-choice="resolved"><button type="button" data-value="1">${tr('Sí','Yes')}</button><button type="button" data-value="0">No</button></div></div><div class="survey-question"><b data-survey-question="nivo_helpful">${privateEndpoint ? '' : '3. ¿La respuesta de NIVO fue útil?'}</b><div class="survey-choice" data-survey-choice="nivo_helpful"><button type="button" data-value="1">${tr('Sí','Yes')}</button><button type="button" data-value="0">No</button></div></div><textarea class="survey-comment" maxlength="1000" aria-label="${tr('Comentario opcional','Optional comment')}" placeholder="${tr('Comentario opcional','Optional comment')}"></textarea><div class="survey-actions"><button type="button" class="survey-skip">${tr('Ahora no','Not now')}</button><button type="button" class="survey-submit">${tr('Enviar opinión','Submit feedback')}</button></div></div>
          <div class="session-actions new-chat-wrap" ${state.conversationClosed ? '' : 'hidden'}><button type="button" class="new-chat"><span class="new-chat-icon">＋</span><span class="new-chat-copy"><b>${tr('Iniciar nuevo chat','Start a new chat')}</b><small>${tr('Comienza una conversación nueva','Start a separate conversation')}</small></span><span class="new-chat-arrow">›</span></button></div>
          <form class="composer${privateEndpoint ? ' composer-native' : ''}${state.conversationClosed ? ' is-closed' : ''}">
            <input class="website-hp" name="website" type="text" tabindex="-1" autocomplete="off" aria-hidden="true" style="position:absolute!important;left:-9999px!important;width:1px!important;height:1px!important;opacity:0!important;pointer-events:none!important">
            <input class="file-input" type="file" multiple hidden accept="${privateEndpoint ? 'image/jpeg,image/png,image/gif,image/webp,application/pdf' : 'image/*,.pdf,.doc,.docx,.xls,.xlsx,.txt,audio/*,video/mp4'}">
            <div class="attachment-tray" hidden></div>
            <button class="attach" type="button" aria-label="${tr('Adjuntar archivos','Attach files')}" title="${tr('Adjuntar archivos','Attach files')}">＋</button>
            ${privateEndpoint ? '<textarea class="text" rows="2" maxlength="500" aria-label="Escribe un mensaje" aria-describedby="nivo-composer-hint" placeholder="Escribe un mensaje…"></textarea>' : `<input class="text" autocomplete="off" aria-label="${tr('Escribe un mensaje','Enter a message')}" placeholder="${tr('Escribe un mensaje…','Enter a message…')}">`}
            <button class="send" aria-label="${tr('Enviar','Send')}">➤</button>
            ${privateEndpoint ? '<p class="composer-hint" id="nivo-composer-hint">Enter envía · Shift + Enter agrega una línea</p>' : ''}
            ${privateEndpoint ? '<p class="send-error" role="status"></p>' : ''}
          </form>
          <div class="media-lightbox" hidden>${windowButtons(tr('Expandir imagen','Expand image'),tr('Cerrar','Close'))}<img src="" alt="${tr('Vista ampliada','Enlarged view')}"></div>
          ${experience.show_branding === false
            ? ''
            : `<div class="brand"><img src="${esc(mascotUrl)}" alt=""><span>${esc(widget.brand_footer || 'NIVO Web Chat · Tecnología ZYNKO by ES MULTISERVICIOS')}</span></div>`}
        </div>
        <div class="launcher-wrap">
          <button class="launch-label" title="${esc(launcherPlain(launcherText))}">${launcherHtml}</button>
          <button class="launch${experience.launcher_animation === false ? '' : ' nivo-pulse'}" aria-label="${tr('Abrir NIVO Web Chat','Open NIVO Web Chat')}" aria-controls="nivo-webchat-panel" aria-expanded="false">
            <span class="launch-logo"><img src="${esc(avatarUrl)}" alt="" referrerpolicy="no-referrer"></span>
            ${experience.unread_counter === false ? '' : '<span class="badge">0</span>'}
          </button>
        </div>
      </div>`;

    const tips=document.createElement('script');
    tips.src=windowAsset('js/zynko-tooltip.js');
    // document.currentScript is null for scripts inserted inside a shadow tree.
    tips.zynkoTooltipRoot=shadow;
    tips.onload=tips.onerror=()=>tips.remove();
    document.head.append(tips);
    const box = shadow.querySelector('.box');
    const launch = shadow.querySelector('.launch');
    const badge = shadow.querySelector('.badge');
    state.shadow = shadow;
    const fileInput=shadow.querySelector('.file-input');
    const attachButton=shadow.querySelector('.attach');
    const attachmentTray=shadow.querySelector('.attachment-tray');
    const mediaLightbox=shadow.querySelector('.media-lightbox');
    const trayUrls = [];
    const renderAttachmentTray=()=>{
      if(!attachmentTray)return;
      trayUrls.splice(0).forEach(url=>URL.revokeObjectURL(url));
      attachmentTray.innerHTML='';
      state.attachments.forEach((file,index)=>{
        const chip=document.createElement('div');chip.className='attachment-chip';
        const isImage=String(file.type||'').startsWith('image/');
        const url=URL.createObjectURL(file);
        trayUrls.push(url);
        const preview=isImage?`<button type="button" data-media-preview="${url}" aria-label="Ver imagen"><img src="${url}" alt=""></button>`:
          (file.type==='application/pdf'||/\.pdf$/i.test(file.name))?`<a class="file-icon" href="${url}" target="_blank" rel="noopener" aria-label="Previsualizar PDF">PDF</a>`:`<span class="file-icon">↗</span>`;
        chip.innerHTML=`${preview}<span title="${esc(file.name)}">${esc(file.name)}</span><button type="button" data-remove-file="${index}" aria-label="Quitar">×</button>`;
        attachmentTray.appendChild(chip);
      });
      attachmentTray.hidden=!state.attachments.length;
    };
    const addFiles=files=>{
      const incoming=[...files].filter(Boolean);
      for(const file of incoming){
        if(state.attachments.length>=5)break;
        if(file.size>10*1024*1024){showLocal(`${file.name}: máximo 10 MB.`);continue;}
        if(privateEndpoint && !/^(image\/(jpeg|png|gif|webp)|application\/pdf)$/.test(file.type)
          && (file.type || !/\.(jpe?g|png|gif|webp|pdf)$/i.test(file.name))){
          showLocal(`${file.name}: adjunta una imagen o un PDF.`);continue;
        }
        state.attachments.push(file);
      }
      renderAttachmentTray();
    };
    attachButton?.addEventListener('click',()=>fileInput?.click());
    fileInput?.addEventListener('change',()=>{addFiles(fileInput.files||[]);fileInput.value='';});
    attachmentTray?.addEventListener('click',e=>{const btn=e.target.closest('[data-remove-file]');if(!btn)return;state.attachments.splice(Number(btn.dataset.removeFile),1);renderAttachmentTray();});
    shadow.addEventListener('paste',e=>{const files=[...(e.clipboardData?.files||[])];if(files.length){e.preventDefault();addFiles(files);}});
    const composer=shadow.querySelector('.composer');
    composer?.addEventListener('dragover',e=>{e.preventDefault();composer.classList.add('dragging')});
    composer?.addEventListener('dragleave',()=>composer.classList.remove('dragging'));
    composer?.addEventListener('drop',e=>{e.preventDefault();composer.classList.remove('dragging');addFiles(e.dataTransfer?.files||[]);});
    function windowSize(panel,control,expanded,label){
      panel.classList.toggle('expanded',expanded);
      control.setAttribute('aria-pressed',String(expanded));
      control.dataset.zynkoTooltip=expanded?tr('Restaurar','Restore'):label;
      control.setAttribute('aria-label',control.dataset.zynkoTooltip);
      control.innerHTML=windowIcon(expanded
        ?'M2 5h3V2M11 2v3h3M2 11h3v3M11 14v-3h3'
        :'M2 5V2h3M11 2h3v3M2 11v3h3M11 14h3v-3');
    }
    const imageSize=expanded=>windowSize(mediaLightbox,mediaLightbox.querySelector('.expand'),expanded,tr('Expandir imagen','Expand image'));
    const imageClose=()=>{mediaLightbox.hidden=true;imageSize(false);};
    imageSize(false);
    mediaLightbox.querySelector('.close').addEventListener('click',imageClose);
    mediaLightbox.querySelector('.expand').addEventListener('click',()=>imageSize(!mediaLightbox.classList.contains('expanded')));
    shadow.addEventListener('click',e=>{const preview=e.target.closest('[data-media-preview]');if(preview&&mediaLightbox){mediaLightbox.querySelector('img').src=preview.dataset.mediaPreview;mediaLightbox.hidden=false;}});
    const expandButton=shadow.querySelector('.head .expand');
    const messages=shadow.querySelector('.msgs');
    let historyOffset;
    function sizeChat(expanded){
      const top=messages.scrollTop;
      state.expanded=expanded;
      windowSize(box,expandButton,expanded,tr('Expandir chat','Expand chat'));
      messages.scrollTop=!expanded&&historyOffset?.after===top?historyOffset.before:top;
      historyOffset=expanded?{before:top,after:messages.scrollTop}:null;
      try{localStorage.setItem(`${storagePrefix}.expanded`,expanded?'1':'0')}catch(_){}
    }
    try{state.expanded=!privateEndpoint&&localStorage.getItem(`${storagePrefix}.expanded`)==='1'}catch(_){}
    expandButton.hidden=!!privateEndpoint;
    windowSize(box,expandButton,state.expanded,tr('Expandir chat','Expand chat'));

    const persistOpen = () => {
      shadow.querySelector('.launch')?.setAttribute('aria-expanded',String(state.opened));
      if (experience.remember_open_state) {
        localStorage.setItem(`${storagePrefix}.open`, state.opened ? '1' : '0');
      }
    };

    const toggle = () => {
      box.classList.toggle('open');
      state.opened = box.classList.contains('open');
      persistOpen();

      if (state.opened) {
        if(badge){badge.classList.remove('on');badge.textContent='0';}
        showInitialGreeting(state.initialMessages || []);
        state.historyMode = 'end';
        requestAnimationFrame(() => {
          const messages = shadow.querySelector('.msgs');
          if (messages) {
            messages.scrollTop = messages.scrollHeight;
          }
        });
        shadow.querySelector('.text')?.focus();
      }
    };

    const composerInput=shadow.querySelector('.text');
    if (privateEndpoint) composerInput?.addEventListener('keydown', event => {
      if (event.key !== 'Enter' || event.isComposing || event.keyCode === 229) return;
      event.stopPropagation();
      if (event.shiftKey) return;
      event.preventDefault();
      if (!event.repeat && !state.sending) composerInput.form.requestSubmit();
    });
    if(composerInput && experience.draft_persistence!==false){
      try{composerInput.value=localStorage.getItem(`${storagePrefix}.draft`)||'';}catch(_){}
      composerInput.addEventListener('input',()=>{try{localStorage.setItem(`${storagePrefix}.draft`,composerInput.value)}catch(_){}});
    }
    launch.onclick = toggle;
    shadow.querySelector('.launch-label')?.addEventListener('click', toggle);
    shadow.querySelector('.close').onclick = () => {
      box.classList.remove('open');
      state.opened = false;
      persistOpen();
    };
    expandButton.addEventListener('mousedown',event=>event.preventDefault());
    expandButton.addEventListener('click',()=>sizeChat(!state.expanded));

    const jumpHistory = position => {
      const messages = shadow.querySelector('.msgs');
      if (!messages) return;
      state.historyMode = position;
      const target = position === 'start' ? 0 : messages.scrollHeight;
      messages.scrollTop = target;
      requestAnimationFrame(() => { messages.scrollTop = position === 'start' ? 0 : messages.scrollHeight; });
      setTimeout(() => { messages.scrollTop = position === 'start' ? 0 : messages.scrollHeight; }, 80);
    };
    shadow.querySelector('.history-start')?.addEventListener('click', () => jumpHistory('start'));
    shadow.querySelector('.history-end')?.addEventListener('click', () => jumpHistory('end'));
    shadow.querySelector('.msgs')?.addEventListener('scroll', event => {
      const messages = event.currentTarget;
      const fromBottom = messages.scrollHeight - messages.clientHeight - messages.scrollTop;
      if (messages.scrollTop <= 18) state.historyMode = 'start';
      else if (fromBottom <= 24) state.historyMode = 'end';
      else state.historyMode = 'manual';
    }, { passive: true });

    if (experience.close_on_escape) {
      document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && state.opened) {
          if(!mediaLightbox.hidden){imageClose();return;}
          if(state.expanded){sizeChat(false);return;}
          box.classList.remove('open');
          state.opened = false;
          persistOpen();
        }
      });
    }

    shadow.querySelectorAll('.quick').forEach(button => {
      button.addEventListener('click', () => {
        const input = shadow.querySelector('.text');
        if (input) {
          input.value = button.dataset.q || '';
          input.focus();
        }
      });
    });

    shadow.querySelector('.profile-edit')?.addEventListener('click', () => {
      const profile = shadow.querySelector('.profile');
      if (profile) {
        profile.hidden = false;
        profile.querySelector('.name')?.focus();
      }
    });

    shadow.querySelector('.profile-cancel')?.addEventListener('click', () => {
      syncProfileUi();
    });

    shadow.querySelector('.profile-save')?.addEventListener('click', saveProfile);

    const syncConversationStateUi = (survey = null) => {
      const composer = shadow.querySelector('.composer');
      const actions = shadow.querySelector('.session-actions:not(.new-chat-wrap)');
      const newWrap = shadow.querySelector('.new-chat-wrap');
      const surveyCard = shadow.querySelector('.survey-card');
      if(state.conversationClosed)state.syncFlowMenu?.(null);
      const handoffBanner = shadow.querySelector('.handoff-banner');
      if (composer) composer.classList.toggle('is-closed', state.conversationClosed);
      if (actions) actions.hidden = state.conversationClosed;
      if (newWrap) newWrap.hidden = !state.conversationClosed;
      const questions = survey?.questions || experience.survey_questions;
      const questionFields = ['rating', 'resolved', 'nivo_helpful'];
      const hasQuestions = questionFields.every(key => typeof questions?.[key] === 'string' && questions[key].trim());
      if (hasQuestions) {
        questionFields.forEach((key, index) => {
          const label = surveyCard?.querySelector('[data-survey-question="' + key + '"]');
          if (label) label.textContent = (index + 1) + '. ' + questions[key];
        });
      }
      const shouldSurvey = state.conversationClosed && survey?.requested && !survey?.answered && (!privateEndpoint || hasQuestions);
      if (surveyCard) surveyCard.hidden = !shouldSurvey;
      if (handoffBanner) {
        handoffBanner.hidden = !state.handoffActive || state.conversationClosed;
        const title = handoffBanner.querySelector('b');
        const copy = handoffBanner.querySelector('small');
        if (title) title.textContent = state.humanAssigned ? 'Atención humana conectada' : 'Atención humana solicitada';
        if (copy) copy.textContent = state.humanAssigned && state.handoffAgent ? `${state.handoffAgent} ya tiene esta conversación. Puedes seguir escribiendo aquí en tiempo real.` : 'NIVO ya avisó al equipo. Puedes seguir escribiendo; tus mensajes quedarán en esta conversación para que un agente continúe contigo.';
      }
      if (state.conversationClosed) setPresence('Chat finalizado');
    };

    shadow.querySelector('.finish-chat')?.addEventListener('click', () => {
      const confirmBox = shadow.querySelector('.finish-confirm');
      if (confirmBox) confirmBox.hidden = false;
    });
    shadow.querySelector('.cancel-finish')?.addEventListener('click', () => {
      const confirmBox = shadow.querySelector('.finish-confirm');
      if (confirmBox) confirmBox.hidden = true;
    });
    shadow.querySelector('.confirm-finish')?.addEventListener('click', async () => {
      const button = shadow.querySelector('.confirm-finish');
      if (state.sending) return;
      if (button) button.disabled = true;
      try {
        const confirmBox = shadow.querySelector('.finish-confirm');

        // Si el visitante todavía no ha enviado ningún mensaje, existe únicamente
        // el saludo visual de NIVO y aún no hay una conversación persistida en BD.
        // Permitimos cerrar esa sesión visual sin fabricar conversaciones vacías ni
        // generar encuestas que no corresponderían a una atención real.
        if (!state.conversation_id) {
          if (confirmBox) confirmBox.hidden = true;
          box.classList.remove('open');
          state.opened = false;
          persistOpen();
          setPresence('Listo para ayudarte');
          return;
        }

        const result = await call({ action: 'close' });
        if (privateEndpoint) {
          state.attachments = [];
          renderAttachmentTray();
        }
        state.conversationClosed = true;
        state.surveyConversationId = result.survey?.conversation_id || state.conversation_id;
        if (confirmBox) confirmBox.hidden = true;
        await refresh();
        syncConversationStateUi(result.survey || { requested: true, answered: false });
      } catch (error) {
        add(shadow, error.message, 'in', 'Sistema');
      } finally {
        if (button) button.disabled = false;
      }
    });
    shadow.querySelectorAll('.survey-stars button').forEach(button => button.addEventListener('click', () => {
      state.selectedRating = parseInt(button.dataset.rating || '0', 10);
      shadow.querySelectorAll('.survey-stars button').forEach(star => star.classList.toggle('active', parseInt(star.dataset.rating || '0', 10) <= state.selectedRating));
    }));
    shadow.querySelectorAll('[data-survey-choice] button').forEach(button=>button.addEventListener('click',()=>{
      const group=button.closest('[data-survey-choice]');if(!group)return;
      group.querySelectorAll('button').forEach(x=>x.classList.toggle('active',x===button));
      const value=button.dataset.value==='1'?1:0;
      if(group.dataset.surveyChoice==='resolved')state.surveyResolved=value;
      if(group.dataset.surveyChoice==='nivo_helpful')state.surveyNivoHelpful=value;
    }));
    shadow.querySelector('.survey-submit')?.addEventListener('click', async () => {
      if (!state.selectedRating || state.surveyResolved===null || state.surveyNivoHelpful===null) {
        setPresence('Completa las 3 preguntas de la encuesta', true);
        return;
      }
      const button = shadow.querySelector('.survey-submit');
      if (button) button.disabled = true;
      try {
        const surveyResult = await call({ action: 'survey', conversation_id: state.surveyConversationId || state.conversation_id, rating: state.selectedRating, resolved: state.surveyResolved, nivo_helpful: state.surveyNivoHelpful, comment: shadow.querySelector('.survey-comment')?.value || '' });
        if(privateEndpoint){
          if (surveyResult?.profile_reset) clearVisitorProfileForNewChat();
          setPresence('Opinión registrada · preparando chat nuevo…', true);
          setTimeout(()=>resetAfterSurvey().catch(error=>window.ZYNKO_DEBUG===true&&console.warn('NIVO Web Chat:',error.message)),500);
        }else{
          syncConversationStateUi({answered:true});
          setPresence('Opinión registrada');
        }
      } catch (error) {
        add(shadow, error.message, 'in', 'Sistema');
      } finally {
        if (button) button.disabled = false;
      }
    });
    shadow.querySelector('.survey-skip')?.addEventListener('click', async () => {
      const button=shadow.querySelector('.survey-skip');if(button)button.disabled=true;
      try{
        const skipResult=await call({action:'survey_skip',conversation_id:state.surveyConversationId||state.conversation_id});
        if(privateEndpoint){if(skipResult?.profile_reset)clearVisitorProfileForNewChat();await resetAfterSurvey();}
        else syncConversationStateUi({answered:true});
      }
      catch(error){add(shadow,error.message,'in','Sistema');}
      finally{if(button)button.disabled=false;}
    });
    shadow.querySelector('.new-chat')?.addEventListener('click', async () => {
      const button = shadow.querySelector('.new-chat');
      if (button) button.disabled = true;
      try {
        await call({ action: 'new_chat' });
        clearVisitorProfileForNewChat();
        state.conversation_id = 0;
        state.conversationClosed = false;
        state.surveyConversationId = 0;
        state.selectedRating = 0;
        state.surveyResolved = null;
        state.surveyNivoHelpful = null;
        state.handoffActive = false;
        state.inactivityNudged = false;
        state.inactivityClosing = false;
        state.lastCount = 0;
        state.awaitingReplyAfter = null;
        state.initialGreetingShown = false;
        state.initialMessages = [];
        state.historyMode = 'end';
        const messages = shadow.querySelector('.msgs');
        if (messages) messages.innerHTML = '';
        const surveyCard = shadow.querySelector('.survey-card');
        if (surveyCard) surveyCard.hidden = true;
        syncConversationStateUi(null);
        syncProfileUi();
        await showInitialGreeting([]);
        shadow.querySelector('.text')?.focus();
      } catch (error) {
        add(shadow, error.message, 'in', 'Sistema');
      } finally {
        if (button) button.disabled = false;
      }
    });

    syncConversationStateUi(data.survey || null);

    const flowChoices=document.createElement('div');
    flowChoices.className='flow-choices';
    flowChoices.hidden=true;
    composer.before(flowChoices);
    let flowMenu=null;
    const setFlowMenu=(menu,focus=false)=>{
      const wasRequired=Boolean(flowMenu?.selection_required);
      const next=state.conversationClosed?null:menu;
      if(JSON.stringify(flowMenu)===JSON.stringify(next)&&!focus)return;
      flowMenu=next;
      flowChoices.replaceChildren();
      for(const option of flowMenu?.options||[]){
        const button=document.createElement('button');
        button.type='button';
        button.textContent=option.label;
        button.addEventListener('click',()=>submitMessage(null,option));
        flowChoices.append(button);
      }
      flowChoices.hidden=!flowChoices.childElementCount;
      const required=Boolean(flowMenu?.selection_required);
      const input=shadow.querySelector('.text');
      input.disabled=required;
      const attach=shadow.querySelector('.attach');
      if(attach)attach.disabled=required;
      if(required)input.placeholder='Selecciona una opción';
      else if(wasRequired)input.placeholder='Escribe un mensaje…';
      shadow.querySelector('.send').disabled=required||state.sending;
      if(focus&&!required&&!state.conversationClosed)input.focus({preventScroll:true});
    };
    state.syncFlowMenu=setFlowMenu;
    const submitMessage=async (event,option=null) => {
      event?.preventDefault();

      if (state.conversationClosed) {
        setPresence('Inicia un nuevo chat para continuar', true);
        return;
      }

      if (state.sending || (flowMenu?.selection_required&&!option)) {
        return;
      }

      const input = shadow.querySelector('.text');
      const body = option?.value || input.value.trim();
      if (!body && !state.attachments.length) {
        return;
      }

      const maxLength = Math.max(120, Math.min(3000, parseInt(experience.max_message_length || 1000, 10)));
      if (body.length > maxLength) {
        showLocal(`Tu mensaje supera el máximo de ${maxLength} caracteres.`);
        return;
      }

      captureProfileInputs();

      if (widget.profile_required && widget.ask_name && !state.profile.name) {
        shadow.querySelector('.profile').hidden = false;
        shadow.querySelector('.name')?.focus();
        showLocal('Ingresa tu nombre para continuar.');
        return;
      }

      if (widget.profile_required && widget.ask_email && !/^\S+@\S+\.\S+$/.test(state.profile.email)) {
        shadow.querySelector('.profile').hidden = false;
        showLocal('Ingresa un correo válido para continuar.');
        return;
      }

      const privacyOk = shadow.querySelector('.privacy-ok');
      if (widget.privacy_enabled && !privacyOk?.checked) {
        showLocal('Acepta el aviso de privacidad para continuar.');
        return;
      }

      if(experience.offline_send_guard!==false && state.wsConnected===false){setPresence('Tiempo real reconectando · enviaremos por canal seguro HTTP',true);}
      const previousConversationId = state.conversation_id;
      const previousMessageId = (state.messageCache || []).reduce((latest, message) => Math.max(latest, Number(message.id || 0)), 0);
      state.awaitingReplyAfter = null;
      const sendError = shadow.querySelector('.send-error');
      if (sendError) sendError.textContent = '';
      state.sending = true;
      const sendButton = shadow.querySelector('.send');
      if (sendButton) {
        sendButton.disabled = true;
      }

      state.historyMode = 'end';
      const optimisticMessage = add(shadow, option?.label || body || (state.attachments.length ? 'Adjunto enviado' : ''), 'out', state.profile.name || 'Tú');
      optimisticMessage?.classList.add('pending-send');
      input.value = '';
      if(experience.draft_persistence!==false){try{localStorage.removeItem(`${storagePrefix}.draft`)}catch(_){}}
      touchSession();
      setPresence('NIVO está escribiendo…');
      const typing = experience.typing_indicator === false ? null : addTyping(shadow);

      try {
        const filesToSend=option?[]:[...state.attachments];
        const previous=state.pendingSend;
        const retry=previous?.body===body&&previous.files.length===filesToSend.length&&previous.files.every((file,index)=>file===filesToSend[index]);
        const messageId=retry?previous.id:Array.from(crypto.getRandomValues(new Uint8Array(16)),byte=>byte.toString(16).padStart(2,'0')).join('');
        state.pendingSend={id:messageId,body,files:filesToSend};
        const sendPayload={
          action: 'send',
          client_message_id: messageId,
          body,
          name: state.profile.name,
          email: state.profile.email,
          privacy_accepted: !widget.privacy_enabled || Boolean(privacyOk?.checked),
          website: shadow.querySelector('.website-hp')?.value || '',
          client_elapsed_ms: Math.max(0, Date.now() - state.bootAt)
        };
        const result = filesToSend.length ? await callMultipart(sendPayload,filesToSend) : await call(sendPayload);
        state.pendingSend=null;

        optimisticMessage?.classList.remove('pending-send');
        state.attachments=[];renderAttachmentTray();
        state.conversation_id = result.conversation_id;
        state.handoffActive = Boolean(result.handoff || result.conversation_pending || result.human_assigned) || state.handoffActive;
        state.humanAssigned = Boolean(result.human_assigned) || state.humanAssigned;
        state.handoffAgent = result.handoff_agent?.name || state.handoffAgent || '';
        persistProfileLocal();
        syncConversationStateUi(null);
        const delay = Math.max(0, Math.min(2500, parseInt(experience.typing_delay_ms || 650, 10)));

        if (delay) {
          await sleep(delay);
        }

        typing?.remove();
        const realtimeReplied = replyAfter(state.messageCache, previousMessageId);

        if (Array.isArray(result.messages) && result.messages.length) {
          const latestAck = result.messages.reduce((latest, message) => Math.max(latest, Number(message.id || 0)), 0);
          const newer = String(previousConversationId) === String(result.conversation_id)
            ? state.messageCache.filter(message => Number(message.id || 0) > latestAck)
            : [];
          renderMessages([...result.messages, ...newer], false);
        } else if (result.bot_reply && !realtimeReplied) {
          add(shadow, result.bot_reply, 'in', 'NIVO');
        }

        const hasServerReply = realtimeReplied || Boolean(result.bot_reply) || replyAfter(result.messages, previousMessageId)
          || replyAfter(state.messageCache, previousMessageId);

        syncProfileUi();
        setFlowMenu(result.flow_menu||null,Boolean(option));
        if(result.end_requested){
          state.sending=false;
          shadow.querySelector('.confirm-finish')?.click();
          return;
        }
        if (hasServerReply || state.handoffActive || state.humanAssigned) {
          settleReplyPresence();
        } else {
          state.awaitingReplyAfter = {id: previousMessageId};
          setPresence(experience.delivery_status === false ? 'Esperando tu respuesta' : 'Enviado · esperando respuesta');
          reconcileAfterSend().catch(() => {});
        }
        touchSession();

        // La conexión WebSocket permanece abierta durante toda la conversación.
        // El ACK HTTP ya contiene el historial canónico y el socket entrega en tiempo real
        // los mensajes posteriores del bot o de un agente humano.
      } catch (error) {
        typing?.remove();
        // Si el servidor no confirmó persistencia, no dejamos un mensaje fantasma en pantalla.
        // Restauramos el texto para que el visitante pueda reintentar conscientemente.
        optimisticMessage?.remove();
        if (!input.value.trim()) input.value = body;
        if(experience.draft_persistence!==false){try{localStorage.setItem(`${storagePrefix}.draft`,input.value)}catch(_){}}
        if (sendError) {
          sendError.textContent = error.message;
          setPresence('Listo para ayudarte');
        } else {
          showLocal(experience.retry_failed_message===false?error.message:(error.message+' · Tu mensaje quedó listo para reintentar.'));
          setPresence('No se pudo enviar', true);
        }
      } finally {
        state.sending = false;
        if (sendButton) {
          sendButton.disabled = Boolean(flowMenu?.selection_required);
        }
      }
    };
    composer.onsubmit=submitMessage;
    setFlowMenu(data.flow_menu||null);

    const remembered = experience.remember_open_state && localStorage.getItem(`${storagePrefix}.open`) === '1';
    const autoDelay = Math.max(0, Math.min(30, parseInt(experience.auto_open_delay || 0, 10)));
    const proactiveSeen = localStorage.getItem(`${storagePrefix}.proactive`) === '1';
    const wantsAuto = (widget.display_mode || 'launcher') === 'open' || remembered || autoDelay > 0;

    if (wantsAuto && (!experience.proactive_once || !proactiveSeen || remembered)) {
      const openNow = () => {
        box.classList.add('open');
        state.opened = true;
        persistOpen();
        showInitialGreeting(state.initialMessages || []);
        state.historyMode = 'end';
        requestAnimationFrame(() => {
          const messages = shadow.querySelector('.msgs');
          if (messages) {
            messages.scrollTop = messages.scrollHeight;
          }
        });
        if (experience.proactive_once) {
          localStorage.setItem(`${storagePrefix}.proactive`, '1');
        }
      };

      if (autoDelay > 0 && !remembered) {
        setTimeout(openNow, autoDelay * 1000);
      } else {
        openNow();
      }
    }

    syncProfileUi();

    function showLocal(message) {
      add(shadow, message, 'in', 'Sistema');
    }
  }

  function captureProfileInputs() {
    if (!state.shadow) {
      return;
    }

    const nameInput = state.shadow.querySelector('.name');
    const emailInput = state.shadow.querySelector('.email');

    if (nameInput) {
      state.profile.name = nameInput.value.trim();
    }

    if (emailInput) {
      state.profile.email = emailInput.value.trim();
    }
  }

  function persistProfileLocal() {
    const experience = state.widget?.experience || {};
    const draftKey='zynko:nivo:draft:'+(state.widget?.id||'default');
    if (experience.persist_profile === false) {
      return;
    }

    if (state.profile.name) {
      localStorage.setItem(`${storagePrefix}.name`, state.profile.name);
    } else {
      localStorage.removeItem(`${storagePrefix}.name`);
    }

    if (state.profile.email) {
      localStorage.setItem(`${storagePrefix}.email`, state.profile.email);
    } else {
      localStorage.removeItem(`${storagePrefix}.email`);
    }
  }

  async function saveProfile() {
    if (!state.shadow) {
      return;
    }

    captureProfileInputs();

    if (state.widget?.ask_email && state.profile.email && !/^\S+@\S+\.\S+$/.test(state.profile.email)) {
      add(state.shadow, 'Ingresa un correo válido para guardar tu perfil.', 'in', 'Sistema');
      return;
    }

    try {
      const result = await call({
        action: 'profile',
        name: state.profile.name,
        email: state.profile.email
      });
      state.profile.name = result.name || '';
      state.profile.email = result.email || '';
      persistProfileLocal();
      syncProfileUi();
      setPresence('Perfil actualizado', true);
    } catch (error) {
      add(state.shadow, error.message, 'in', 'Sistema');
    }
  }

  function syncProfileUi() {
    if (!state.shadow) {
      return;
    }

    const experience = state.widget?.experience || {};
    const profile = state.shadow.querySelector('.profile');
    const chip = state.shadow.querySelector('.profile-chip');
    const chipText = state.shadow.querySelector('.profile-chip-text');
    const nameInput = state.shadow.querySelector('.name');
    const emailInput = state.shadow.querySelector('.email');

    if (nameInput) {
      nameInput.value = state.profile.name || '';
    }

    if (emailInput) {
      emailInput.value = state.profile.email || '';
    }

    const hasProfile = Boolean(state.profile.name || state.profile.email);
    const missingRequiredName = Boolean(state.widget?.profile_required && state.widget?.ask_name && !state.profile.name);
    const missingRequiredEmail = Boolean(state.widget?.profile_required && state.widget?.ask_email && !state.profile.email);

    if (profile) {
      profile.hidden = Boolean(state.conversation_id || state.lastCount > 0) || (hasProfile && !missingRequiredName && !missingRequiredEmail);
    }

    if (chip) {
      const canShowChip = Boolean(state.conversation_id || hasProfile);
      chip.hidden = experience.show_profile_chip === false || !canShowChip;
      if (chipText) {
        chipText.textContent = state.profile.name || state.profile.email || 'Agregar nombre';
      }
    }
  }

  async function showInitialGreeting(existingMessages) {
    if (!state.shadow || state.initialGreetingShown || existingMessages.length) {
      return;
    }

    state.initialGreetingShown = true;
    const experience = state.widget?.experience || {};
    const message = state.widget?.initial_greeting || state.widget?.welcome_message || '¿En qué puedo ayudarte hoy?';
    const delay = Math.max(350, Math.min(5000, parseInt(experience.initial_greeting_typing_ms || 1200, 10)));
    const typing = experience.typing_indicator === false ? null : addTyping(state.shadow);

    setPresence('NIVO está escribiendo…');
    await sleep(delay);
    typing?.remove();
    if(state.sending||state.lastCount>0)return;
    add(state.shadow, message, 'in', 'NIVO');
    setPresence('Listo para ayudarte');
  }

  const attachmentCache = new Map();
  let attachmentSession = '';
  function loadAttachment(messageId, index) {
    const session = state.visitor_token + ':' + state.conversation_id;
    if (session !== attachmentSession) {
      for (const pending of attachmentCache.values()) pending.then(URL.revokeObjectURL, () => {});
      attachmentCache.clear();
      attachmentSession = session;
    }
    const id = messageId + ':' + index;
    if (!attachmentCache.has(id)) {
      const pending = fetch(api, {
        method: 'POST', credentials: 'omit',
        body: new URLSearchParams({action:'attachment',key,visitor_token:state.visitor_token,message_id:messageId,index})
      }).then(async response => {
        if (!response.ok || response.headers.get('Content-Type')?.includes('json')) throw new Error('Adjunto no disponible');
        return URL.createObjectURL(await response.blob());
      });
      attachmentCache.set(id,pending);
      pending.catch(() => { if (attachmentCache.get(id) === pending) attachmentCache.delete(id); });
    }
    return attachmentCache.get(id);
  }

  function add(shadow, body, direction, who, autoScroll = true, media = [], messageId = 0, runs = null) {
    const message = document.createElement('div');
    const stamp = state.widget?.experience?.show_timestamps
      ? `<span class="stamp">${new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })}</span>`
      : '';
    const rows=Array.isArray(media)?media:[];
    const mediaHtml=rows.length?`<div class="message-media">${rows.map((item,index)=>{
      if (!privateEndpoint && /^uploads\/(?:chat|quick[-_]replies)\//.test(item.url || '')) {
        const label = esc(item.name || 'Archivo');
        return String(item.mime).startsWith('image/')
          ? `<button type="button" data-attachment="${index}" title="Ver imagen"><img alt="${label}"></button>`
          : `<a class="message-file" href="#" data-attachment="${index}" download="${label}"><span>📎</span>${label}</a>`;
      }
      let parsed;
      try { parsed = new URL(String(item.url||''),api); } catch { return ''; }
      if (!['https:','http:'].includes(parsed.protocol)) return '';
      const url=parsed.href;const mime=String(item.mime||'');const name=esc(item.name||'Archivo');
      return mime.startsWith('image/')?`<button type="button" data-media-preview="${esc(url)}" title="Ver imagen"><img src="${esc(url)}" alt="${name}"></button>`:`<a class="message-file" href="${esc(url)}" target="_blank" rel="noopener" download><span>📎</span>${name}</a>`;
    }).join('')}</div>`:'';

    message.className = `m ${direction}`;
    let display=body?esc(body):'';
    if(direction==='in'&&Array.isArray(runs)){
      display=runs.map(([kind,text])=>{
        const value=esc(String(text));
        if(kind==='link'&&/^https?:\/\//i.test(text))return '<a target="_blank" rel="noopener noreferrer" href="'+value+'">'+value+'</a>';
        if(kind==='pre')kind='code';
        return ['strong','em','del','code'].includes(kind)?'<'+kind+'>'+value+'</'+kind+'>':value;
      }).join('');
    }
    if(direction==='in'){
      const welcome=String(body||'').match(/^(¡Bienvenido a |Welcome to )([^\n]+?)(!.*?\n)(Soy |I’m )(NIVO)(?=,)/u);
      if(welcome)display=esc(welcome[1])+'<strong>'+esc(welcome[2])+'</strong>'+esc(welcome[3]+welcome[4])+
        '<strong>'+esc(welcome[5])+'</strong>'+esc(String(body).slice(welcome[0].length));
    }
    message.innerHTML = `<div class="who">${esc(who)}</div>${display}${mediaHtml}${stamp}`;
    const box = shadow.querySelector('.msgs');
    box.appendChild(message);
    message.querySelectorAll('[data-attachment]').forEach(control => {
      const index = Number(control.dataset.attachment);
      const image = control.querySelector('img');
      if (image) {
        loadAttachment(messageId,index).then(url => {
          if (control.isConnected) { image.src=url; control.dataset.mediaPreview=url; }
        }).catch(() => { control.title='Adjunto no disponible'; });
      } else {
        control.addEventListener('click',async event => {
          if (control.href.startsWith('blob:')) return;
          event.preventDefault();
          try { control.href=await loadAttachment(messageId,index); control.click(); }
          catch { control.title='Adjunto no disponible'; }
        });
      }
    });
    if (autoScroll) {
      const isIncoming = direction === 'in';
      const isLong = isIncoming && (String(body||'').length>180 || message.offsetHeight > Math.max(110, box.clientHeight * 0.34));
      box.scrollTop = isLong ? Math.max(0, message.offsetTop - 10) : box.scrollHeight;
    }
    return message;
  }

  function addTyping(shadow) {
    const message = document.createElement('div');
    message.className = 'm in typing';
    message.innerHTML = '<div class="who">NIVO</div><span>Escribiendo…</span>';
    shadow.querySelector('.msgs').appendChild(message);
    shadow.querySelector('.msgs').scrollTop = 999999;
    return message;
  }

  function cleanHumanMessageBody(message) {
    let body = String(message?.body || '');
    if (String(message?.direction || '') === 'out' && String(message?.sender_type || '') !== 'bot') {
      body = body.replace(/\\n/g, '\n').replace(/^\*\*(?:Agente|Agent)\s*[-·:]\s*[^\n]+\*\*\s*\n?/iu, '').trim();
    }
    return body;
  }

  function messageAuthorLabel(message) {
    if (String(message?.sender_type || '') === 'bot') return 'NIVO';
    if (String(message?.direction || '') === 'in') return state.profile.name || 'Tú';
    const agent = String(message?.sender_name || state.handoffAgent || '').trim();
    const company = String(state.widget?.company || '').trim();
    if (agent) return `Agente - ${agent}${company ? ` - ${company}` : ''}`;
    return company ? `Agente - ${company}` : 'Agente';
  }

  function normalizeConversationMessages(messages) {
    const rows = Array.isArray(messages) ? [...messages] : [];
    const seenGreeting = new Set();

    const isGreeting = message => String(message?.type || '').toLowerCase() === 'greeting';

    const normalized = rows.filter(message => {
      if (!isGreeting(message)) {
        return true;
      }

      const key = `${message?.conversation_id || state.conversation_id || 0}:greeting`;
      if (seenGreeting.has(key)) {
        return false;
      }
      seenGreeting.add(key);
      return true;
    });

    normalized.sort((a, b) => {
      const aGreeting = isGreeting(a) ? 0 : 1;
      const bGreeting = isGreeting(b) ? 0 : 1;
      if (aGreeting !== bGreeting) {
        return aGreeting - bGreeting;
      }

      const at = Date.parse(String(a?.sent_at || '').replace(' ', 'T')) || 0;
      const bt = Date.parse(String(b?.sent_at || '').replace(' ', 'T')) || 0;
      if (at !== bt) {
        return at - bt;
      }

      return Number(a?.id || 0) - Number(b?.id || 0);
    });

    return normalized;
  }

  function isInactivityMessage(message) {
    const type = String(message?.type || '').toLowerCase();
    return type === 'inactivity_nudge' || type === 'inactivity_close';
  }

  function smartScrollToLatest(box, messages, preferBottom = true) {
    if (!box || !messages.length) return;
    const nodes = box.querySelectorAll('.m');
    const lastNode = nodes[nodes.length - 1];
    const lastMessage = messages[messages.length - 1];
    if (!lastNode) return;

    const isIncomingReply = String(lastMessage?.direction || '') === 'out';
    const isLongReply = isIncomingReply && (String(lastMessage?.body||'').length>140 || lastNode.offsetHeight > Math.max(96, box.clientHeight * 0.28));

    if (isLongReply) {
      box.scrollTop = Math.max(0, lastNode.offsetTop - 14);
      return;
    }

    if (preferBottom) {
      box.scrollTop = box.scrollHeight;
    }
  }

  function renderMessages(messages, notify = true) {
    if (!state.shadow) {
      return;
    }

    messages = normalizeConversationMessages(messages);
    state.messageCache = messages;
    if (state.awaitingReplyAfter !== null && replyAfter(messages, state.awaitingReplyAfter.id)) {
      state.awaitingReplyAfter = null;
      settleReplyPresence();
    }
    const oldCount = state.lastCount;
    state.lastCount = messages.length;
    const box = state.shadow.querySelector('.msgs');
    const previousScrollTop = box.scrollTop;
    const previousScrollHeight = box.scrollHeight;
    const distanceFromBottom = previousScrollHeight - box.clientHeight - previousScrollTop;
    const wasNearBottom = oldCount === 0 || distanceFromBottom < 56;

    if (messages.length) {
      box.innerHTML = '';
      messages.forEach(message => {
        const bubble = add(
          state.shadow,
          cleanHumanMessageBody(message),
          message.direction === 'in' ? 'out' : 'in',
          messageAuthorLabel(message),
          false,
          (()=>{try{return Array.isArray(message.media_json)?message.media_json:JSON.parse(message.media_json||'[]')}catch(_){return []}})(), message.id, message.runs
        );
        if (privateEndpoint && bubble && message.direction === 'out' && typeof message.help_url === 'string') {
          const linkUrl = new URL(message.help_url, apiUrl);
          if (linkUrl.origin === apiUrl.origin && linkUrl.pathname === apiUrl.pathname && /^\d+$/.test(linkUrl.searchParams.get('invoice') || '')) {
            const link = document.createElement('button');
            link.type = 'button';
            link.className = 'invoice-preview-action';
            link.innerHTML = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 3h8l4 4v14H6zM14 3v5h5M9 13h6m-6 4h6"/></svg>Ver factura en IZZY';
            const feedback = document.createElement('span');
            feedback.setAttribute('role', 'status');
            link.addEventListener('click', () => {
              const handled = !document.dispatchEvent(new CustomEvent('izzy:nivo-open-invoice', {
                detail: {id: Number(linkUrl.searchParams.get('invoice')), context: key, trigger: link, feedback},
                cancelable: true
              }));
              if (!handled) feedback.textContent = 'No se pudo abrir el visor de facturas.';
            });
            bubble.append(document.createElement('br'), link, feedback);
          }
        }
      });
      requestAnimationFrame(() => {
        if (state.historyMode === 'start') {
          box.scrollTop = 0;
        } else if (state.historyMode === 'end' || wasNearBottom) {
          smartScrollToLatest(box, messages, true);
          state.historyMode = 'end';
        } else {
          const heightDelta = Math.max(0, box.scrollHeight - previousScrollHeight);
          box.scrollTop = Math.min(previousScrollTop + heightDelta, Math.max(0, box.scrollHeight - box.clientHeight));
        }
      });
    }

    if (notify && messages.length > oldCount) {
      const newMessages = messages.slice(oldCount);
      const incomingMessages = newMessages.filter(message => message.direction === 'out');
      const incoming = incomingMessages.length;
      const substantiveIncoming = incomingMessages.filter(message => !isInactivityMessage(message)).length;

      if (incoming) {
        if(state.widget?.experience?.sound_human_reply!==false)beep();
        if (substantiveIncoming) {
          touchSession();
        }
        setPresence('Nuevo mensaje', true);

        if (state.widget?.experience?.page_title_alert && !state.opened) {
          document.title = `(${incoming}) NIVO · ${state.originalTitle}`;
          setTimeout(() => {
            document.title = state.originalTitle;
          }, 5000);
        }

        if (!state.opened && state.widget?.experience?.unread_counter!==false) {
          const badge = state.shadow.querySelector('.badge');
          if(badge){badge.textContent=String(Math.min(99,(parseInt(badge.textContent,10)||0)+incoming));badge.classList.add('on');}
        }
      }
    }
  }

  function mergeRealtimeMessage(message) {
    if (!message || !Number(message.id)) {
      return;
    }

    const messageConversationId = Number(message.conversation_id || 0);
    if (messageConversationId > 0) {
      if (state.conversation_id > 0 && messageConversationId !== Number(state.conversation_id)) {
        return;
      }
      state.conversation_id = messageConversationId;
    }

    const byId = new Map(
      (Array.isArray(state.messageCache) ? state.messageCache : [])
        .filter(row => Number(row?.id || 0) > 0)
        .map(row => [Number(row.id), row])
    );
    byId.set(Number(message.id), message);
    renderMessages([...byId.values()]);
    syncProfileUi();
    if (!isInactivityMessage(message)) {
      touchSession();
    }
  }

  async function refresh() {
    try {
      const data = await call({ action: 'messages' });
      const serverConversationId = Number(data.conversation_id || 0);
      if (serverConversationId > 0) {
        state.conversation_id = serverConversationId;
      }
      state.conversationClosed = Boolean(data.conversation_closed);
      state.syncFlowMenu?.(data.flow_menu||null);
      state.handoffActive = Boolean(data.conversation_pending || data.human_assigned);
      state.humanAssigned = Boolean(data.human_assigned);
      state.handoffAgent = data.handoff_agent?.name || state.handoffAgent || '';
      state.surveyConversationId = data.survey?.conversation_id || state.surveyConversationId;
      const serverMessages = Array.isArray(data.messages) ? data.messages : [];
      if (serverMessages.length || !state.conversation_id) {
        renderMessages(serverMessages);
      }
      syncProfileUi();
      const composer = state.shadow?.querySelector('.composer');
      if (composer) composer.classList.toggle('is-closed', state.conversationClosed);
      const actions = state.shadow?.querySelector('.session-actions:not(.new-chat-wrap)');
      if (actions) actions.hidden = state.conversationClosed;
      const newWrap = state.shadow?.querySelector('.new-chat-wrap');
      if (newWrap) newWrap.hidden = !state.conversationClosed;
      const surveyCard = state.shadow?.querySelector('.survey-card');
      const handoffBanner = state.shadow?.querySelector('.handoff-banner');
      if (handoffBanner) {
        handoffBanner.hidden = !state.handoffActive || state.conversationClosed;
        const title = handoffBanner.querySelector('b');
        const copy = handoffBanner.querySelector('small');
        if (title) title.textContent = state.humanAssigned ? 'Atención humana conectada' : 'Atención humana solicitada';
        if (copy) copy.textContent = state.humanAssigned && state.handoffAgent ? `${state.handoffAgent} ya tiene esta conversación. Puedes seguir escribiendo aquí en tiempo real.` : 'NIVO ya avisó al equipo. Puedes seguir escribiendo; tus mensajes quedarán en esta conversación para que un agente continúe contigo.';
      }
      if (surveyCard && state.conversationClosed && data.survey?.requested && !data.survey?.answered) surveyCard.hidden = false;
    } catch {
      // El refresco silencioso nunca debe bloquear el formulario principal.
    }
  }

  function stopRealtimeFallback() {
    if (state.realtimeFallbackTimer) {
      clearInterval(state.realtimeFallbackTimer);
      state.realtimeFallbackTimer = null;
    }
    state.realtimeFallbackBusy = false;
  }

  function startRealtimeFallback(intervalMs = 1800) {
    if (state.realtimeFallbackTimer) return;
    const delay = Math.max(1000, Math.min(5000, Number(intervalMs) || 1800));
    state.realtimeFallbackTimer = setInterval(async () => {
      if (state.wsConnected || state.realtimeFallbackBusy || !state.conversation_id) return;
      state.realtimeFallbackBusy = true;
      try {
        await refresh();
      } finally {
        state.realtimeFallbackBusy = false;
      }
    }, delay);
  }

  async function reconcileAfterSend() {
    const expected = state.awaitingReplyAfter;
    for (const wait of [250, 900, 1800]) {
      await sleep(wait);
      if (expected !== state.awaitingReplyAfter || state.humanAssigned || state.conversationClosed) return;
      await refresh();
    }
    if (expected === state.awaitingReplyAfter && expected !== null) {
      state.awaitingReplyAfter = null;
      if (state.handoffActive || state.humanAssigned || state.conversationClosed) settleReplyPresence();
      else if (state.widget?.experience?.delivery_status !== false) setPresence('Mensaje enviado');
    }
  }

  function startIntegrityReconciliation() {
    if (state.integrityTimer) return;
    state.integrityTimer = setInterval(async () => {
      if (document.hidden || !state.conversation_id || state.realtimeFallbackBusy) return;
      state.realtimeFallbackBusy = true;
      try {
        await refresh();
      } finally {
        state.realtimeFallbackBusy = false;
      }
    }, 3200);
  }

  function connect(data) {
    // La sincronización de integridad permanece activa incluso con WebSocket conectado.
    // WebSocket entrega instantáneamente; este pulso repara cualquier evento perdido.
    startIntegrityReconciliation();
    if (state.poll) {
      clearInterval(state.poll);
      state.poll = null;
    }

    const experience = state.widget?.experience || {};
    const reconnect = Math.max(1, Math.min(30, parseInt(experience.reconnect_seconds || 3, 10))) * 1000;

    if (state.wsReconnectTimer) {
      clearTimeout(state.wsReconnectTimer);
      state.wsReconnectTimer = null;
    }

    if (!data.ws_url || !data.ws_token) {
      state.wsConnected = false;
      startRealtimeFallback();
      return;
    }

    const generation = ++state.wsGeneration;

    try {
      if (state.ws && state.ws.readyState <= 1) {
        state.ws.onclose = null;
        state.ws.close();
      }

      const target = new URL(data.ws_url, location.href);
      const socket = new WebSocket(target.href, ['zynko.v2', 'ticket.' + data.ws_token]);
      state.ws = socket;

      socket.onopen = async () => {
        if (generation !== state.wsGeneration) return;
        const wasDisconnected=state.wsConnected===false;state.wsConnected=true;
        stopRealtimeFallback();
        if(wasDisconnected && (state.widget?.experience?.reconnect_notice!==false))setPresence('Tiempo real reconectado',true);
        if (state.humanAssigned && state.handoffAgent) {
          setPresence(`Conectado con ${state.handoffAgent}`);
        }
        // Recupera cualquier evento ocurrido durante una reconexión sin depender de polling.
        await refresh();
      };

      socket.onmessage = event => {
        try {
          const packet = JSON.parse(event.data);

          if (packet.type === 'connected') {
            const connectedConversation = Number(packet.conversation_id || 0);
            if (connectedConversation > 0) {
              state.conversation_id = connectedConversation;
            }
            return;
          }

          if (packet.type !== 'event') {
            return;
          }

          const eventConversation = Number(
            packet.data?.conversation_id
            || packet.data?.message?.conversation_id
            || 0
          );

          if (state.conversation_id > 0 && eventConversation > 0 && eventConversation !== Number(state.conversation_id)) {
            return;
          }

          if (eventConversation > 0 && !state.conversation_id) {
            state.conversation_id = eventConversation;
          }

          if (packet.event === 'message.created' && packet.data?.message) {
            mergeRealtimeMessage(packet.data.message);
            if (packet.data.message.direction === 'out' && !isInactivityMessage(packet.data.message)) settleReplyPresence();
            return;
          }

          if (['conversation.assigned','conversation.updated','conversation.resolved','conversation.closed'].includes(packet.event)) {
            refresh();
          }
        } catch {
          // Un frame inválido no reemplaza ni elimina el historial ya renderizado.
        }
      };

      socket.onerror = () => {
        state.wsConnected = false;
        try { socket.close(); } catch {}
      };

      socket.onclose = () => {
        if (generation !== state.wsGeneration) return;
        state.wsConnected=false;
        if(state.widget?.experience?.reconnect_notice!==false)setPresence('Reconectando tiempo real…',true);
        startRealtimeFallback();
        state.wsReconnectTimer = setTimeout(async () => {
          try {
            // Bootstrap actúa como recuperación del gap: conserva visitor_token,
            // recupera conversation_id e historial canónico y emite un token nuevo.
            const next = await call({ action: 'bootstrap' });
            state.visitor_token = next.visitor_token || state.visitor_token;
            state.conversation_id = next.conversation_id || state.conversation_id;
            state.conversationClosed = Boolean(next.conversation_closed);
            state.handoffActive = Boolean(next.conversation_pending || next.human_assigned);
            state.humanAssigned = Boolean(next.human_assigned);
            state.handoffAgent = next.handoff_agent?.name || state.handoffAgent || '';
            if (state.visitor_token) {
              localStorage.setItem(storagePrefix, state.visitor_token);
            }
            if (Array.isArray(next.messages)) {
              renderMessages(next.messages, false);
            }
            state.syncFlowMenu?.(next.flow_menu||null);
            connect(next);
          } catch {
            state.wsReconnectTimer = setTimeout(() => connect(data), reconnect);
          }
        }, reconnect);
      };
    } catch {
      state.wsConnected = false;
      startRealtimeFallback();
      state.wsReconnectTimer = setTimeout(() => connect(data), reconnect);
    }
  }

  boot();
})();
