(() => {
  const selector = '.modal-shell,.zynko-dialog-overlay,.search-modal,dialog.zc-dialog';
  const closeSelector = '.modal-close,.zynko-workspace-close,.zc-close,[data-security-close],#closeSearch';
  const states = new WeakMap();
  const opened = modal => modal.matches('dialog[open],.open') &&
    !modal.closest('[inert],[aria-hidden="true"]') && modal.getClientRects().length;
  const activeModal = () => [...document.querySelectorAll(selector)].filter(opened).reduce((active, modal) => {
    if (modal.matches(':modal')) return modal;
    if (active?.matches(':modal')) return active;
    return !active || (Number(getComputedStyle(modal).zIndex)||0) >= (Number(getComputedStyle(active).zIndex)||0) ? modal : active;
  }, null);

  const label = expanded => document.documentElement.lang === 'en'
    ? (expanded ? 'Restore dialog size' : 'Expand dialog')
    : (expanded ? 'Restaurar tamaño del modal' : 'Expandir modal');

  function update(state, expanded) {
    state.modal.toggleAttribute('data-zynko-full-modal', expanded);
    state.card.toggleAttribute('data-zynko-full-card', expanded);
    state.control.setAttribute('aria-pressed', String(expanded));
    state.control.setAttribute('aria-label', label(expanded));
    state.control.title = label(expanded);
    state.control.firstElementChild.className = 'fa-solid fa-' + (expanded ? 'compress' : 'expand');
  }

  function prepare(modal) {
    if (modal.matches('[data-zynko-swal],.swal2-container')) return;
    const current = states.get(modal);
    if (!opened(modal)) {
      if (current && modal.hasAttribute('data-zynko-full-modal') && !modal.matches('dialog[open],.open')) update(current, false);
      return;
    }
    if (current) return;
    const card = modal.querySelector('.modal-card,.zynko-dialog,.search-box') || modal;
    const header = card.querySelector('.modal-head,.legal-modal-head,.zc-dialog-head,.security-modal-head') ||
      (card.matches('.search-box') ? card.firstElementChild : null);
    const close = header?.querySelector(closeSelector);
    const control = document.createElement('button');
    control.type = 'button';
    control.className = 'zynko-modal-size' + (close ? '' : ' zynko-modal-size-corner');
    const icon = document.createElement('i');
    icon.setAttribute('aria-hidden', 'true');
    control.append(icon);
    if (close) close.before(control);
    else card.prepend(control);
    const state = {modal, card, control};
    states.set(modal, state);
    update(state, false);
    let priorFocus;
    control.addEventListener('pointerdown', () => { priorFocus = document.activeElement; });
    control.addEventListener('click', () => {
      if (activeModal() !== modal) return;
      const focus = priorFocus && modal.contains(priorFocus) ? priorFocus : control;
      priorFocus = null;
      const expanded = !modal.hasAttribute('data-zynko-full-modal');
      const scroll = [card, ...card.querySelectorAll('*')]
        .filter(el => el.scrollTop || el.scrollLeft || state.scroll?.has(el))
        .map(el => [el, el.scrollLeft, el.scrollTop]);
      if (!expanded) for (const position of scroll) {
        const [el, x, y] = position, before = state.scroll?.get(el);
        if(before && x === before.expandedX && y === before.expandedY) {
          position[1] = before.x;
          position[2] = before.y;
        }
      }
      update(state, expanded);
      focus.focus({preventScroll:true});
      for (const [el, x, y] of scroll) el.scrollTo(x, y);
      state.scroll = expanded ? new Map(scroll.map(([el,x,y])=>[el,{x,y,expandedX:el.scrollLeft,expandedY:el.scrollTop}])) : null;
    });
  }

  const scan = root => {
    if (root.matches?.(selector)) prepare(root);
    root.querySelectorAll(selector).forEach(prepare);
  };
  scan(document);
  new MutationObserver(records => {
    for (const record of records) {
      if (record.type === 'attributes') {
        if (record.target.matches(selector)) prepare(record.target);
      } else {
        for (const node of record.addedNodes) if (node instanceof Element) scan(node);
      }
    }
  }).observe(document.body, {subtree:true, childList:true, attributes:true, attributeFilter:['class','open','aria-hidden']});
})();
