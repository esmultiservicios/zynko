(() => {
  'use strict';
  const selector = '.modal-shell,.zynko-dialog-overlay,.search-modal,dialog.zc-dialog';
  const closeSelector = '.modal-close,.zc-close,[data-security-close],#closeSearch';
  const states = new WeakMap();
  const open = modal => modal.matches('dialog[open],.open');
  const visible = modal => open(modal) && !modal.closest('[hidden],[inert],[aria-hidden="true"]') && modal.getClientRects().length;
  const activeModal = () => [...document.querySelectorAll(selector)].filter(visible).reduce((active, modal) => {
    if (modal.matches(':modal')) return modal;
    if (active?.matches(':modal')) return active;
    return !active || (Number(getComputedStyle(modal).zIndex)||0) >= (Number(getComputedStyle(active).zIndex)||0) ? modal : active;
  }, null);
  const tr = (es,en) => document.documentElement.lang.startsWith('en') ? en : es;

  function describe(button, kind, label) {
    button.dataset.zynkoWindow = kind;
    button.setAttribute('aria-label', label);
    button.removeAttribute('title');
    button.dataset.zynkoTooltip = label;
  }

  function update(state, expanded) {
    state.modal.toggleAttribute('data-zynko-full-modal', expanded);
    state.card.toggleAttribute('data-zynko-full-card', expanded);
    state.control.setAttribute('aria-pressed', String(expanded));
    describe(state.control, 'size', expanded ? tr('Restaurar','Restore') : tr('Expandir','Expand'));
    state.control.firstElementChild.className = 'fa-solid fa-' + (expanded ? 'compress' : 'expand');
  }

  function resize(state, focus) {
    const {modal, card, control} = state;
    if (activeModal() !== modal) return;
    const expanded = !modal.hasAttribute('data-zynko-full-modal');
    // Keep live fields and editors mounted. Remember offsets even when the larger viewport clamps them.
    const positions = new Map();
    for (const el of [card, ...card.querySelectorAll('*')]) {
      let x = el.scrollLeft, y = el.scrollTop;
      const before = state.scroll?.get(el);
      if (!x && !y && !before) continue;
      if (before && x === before.expandedX) x = before.x;
      if (before && y === before.expandedY) y = before.y;
      positions.set(el,{x,y});
    }
    update(state,expanded);
    const target = focus && card.contains(focus) && focus.getClientRects().length ? focus : control;
    if (document.activeElement !== target) target.focus({preventScroll:true});
    for (const [el, pos] of positions) {
      el.scrollTo({left:pos.x,top:pos.y,behavior:'instant'});
      pos.expandedX = el.scrollLeft;
      pos.expandedY = el.scrollTop;
    }
    state.scroll = expanded ? positions : null;
  }

  function prepare(modal) {
    const current = states.get(modal);
    if (!open(modal)) {
      if (current) {
        current.scroll = null;
        if (modal.hasAttribute('data-zynko-full-modal')) update(current,false);
      }
      return;
    }
    if (modal.matches('[data-zynko-swal]') && !modal.querySelector(':scope > .zynko-workspace')) return;
    const card = modal.querySelector('.modal-card,.zynko-dialog,.search-box') || modal;
    const header = card.querySelector('.modal-head,.legal-modal-head,.zc-dialog-head,.security-modal-head,[data-zynko-window-head]') ||
      (card.matches('.search-box') ? card.firstElementChild : null);
    if (!header) return;
    const close = header.querySelector(closeSelector);
    if (current && current.close === close && current.control.parentElement === header) return;
    header.setAttribute('data-zynko-window-head','');
    if (close) describe(close,'close',close.getAttribute('aria-label') || tr('Cerrar','Close'));
    const control = current?.control || document.createElement('button');
    if (!current) {
      control.type = 'button';
      control.className = 'zynko-modal-size';
      const icon = document.createElement('i');
      icon.setAttribute('aria-hidden','true');
      control.append(icon);
      // Pointer use must not blur the editor or collapse a rich text selection. Keyboard focus stays on the toggle.
      control.addEventListener('mousedown', event => event.preventDefault());
      let previous;
      control.addEventListener('pointerdown', () => { previous = document.activeElement; });
      control.addEventListener('click', event => {
        resize(states.get(modal), event.detail ? previous : document.activeElement);
        previous = null;
      });
    }
    if (close) close.before(control);
    else header.append(control);
    const state = {modal,card,control,close,scroll:current?.scroll};
    states.set(modal,state);
    update(state,modal.hasAttribute('data-zynko-full-modal'));
  }

  const scan = root => {
    if (root.matches?.(selector)) prepare(root);
    root.querySelectorAll(selector).forEach(prepare);
  };
  scan(document);
  new MutationObserver(records => {
    for (const record of records) {
      const target = record.target;
      if (record.type === 'attributes') {
        if (target.matches(selector)) prepare(target);
        else if (states.has(target)) {
          // A shared dialog may return to its compact popover or inline presentation.
          const state = states.get(target);
          update(state,false);
          state.control.parentElement?.removeAttribute('data-zynko-window-head');
          state.control.remove();
          states.delete(target);
        }
      } else {
        if (target.matches('.modal-head,[data-zynko-window-head]')) {
          const modal = target.closest(selector);
          if (modal) prepare(modal);
        }
        for (const node of record.addedNodes) if (node instanceof Element) scan(node);
      }
    }
  }).observe(document.body, {subtree:true,childList:true,attributes:true,attributeFilter:['class','open','aria-hidden','hidden']});
})();
