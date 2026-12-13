(() => {
  'use strict';

  const catalog = document.querySelector('#integration-connections');
  const modal = document.querySelector('#integrationDetails');
  if (!catalog || !modal) return;

  const search = catalog.querySelector('[data-ic-search]');
  const empty = catalog.querySelector('[data-ic-empty]');
  const cards = [...catalog.querySelectorAll('[data-ic-card]')];
  const fold = value => value.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase().trim();

  search.addEventListener('input', () => {
    const terms = fold(search.value).split(/\s+/);
    let matches = 0;

    for (const card of cards) {
      const content = fold(card.querySelector('.ic-catalog-card-head').textContent);
      card.hidden = !terms.every(term => content.includes(term));
      if (card.hidden) window.ZynkoActionMenu?.close(card);
      else matches++;
    }
    empty.hidden = matches > 0;
  });

  const tabs = [...modal.querySelectorAll('[data-ic-detail-tab]')];
  const panes = [...modal.querySelectorAll('[data-ic-detail-pane]')];
  const scrollBody = modal.querySelector('.ic-detail-body');
  const setup = modal.querySelector('[data-ic-detail-setup]');
  const icon = modal.querySelector('[data-ic-detail-icon]');
  const facts = modal.querySelector('[data-ic-facts]');
  const title = modal.querySelector('#ic-detail-title');
  const description = modal.querySelector('[data-ic-detail-description]');
  const product = key => catalog.querySelector('template[data-ic-product="' + CSS.escape(key) + '"]');
  let currentProduct;

  function selectTab(key, focus = false) {
    for (const tab of tabs) {
      const active = tab.dataset.icDetailTab === key;
      tab.setAttribute('aria-selected', String(active));
      tab.tabIndex = active ? 0 : -1;
      if (active && focus) tab.focus({preventScroll: true});
    }
    for (const pane of panes) pane.hidden = pane.dataset.icDetailPane !== key;
    scrollBody.scrollTop = 0;
  }

  function showProduct(template, preserveView = false) {
    const {icProduct: key, title: name, description: subtitle, tone, icon: glyph, setup: productKey} = template.dataset;
    const activeTab = preserveView ? tabs.find(tab => tab.getAttribute('aria-selected') === 'true').dataset.icDetailTab : 'general';
    const position = preserveView ? scrollBody.scrollTop : 0;
    currentProduct = key;
    title.textContent = name;
    description.textContent = subtitle;
    icon.dataset.tone = tone;
    icon.firstElementChild.className = 'fa-solid ' + glyph;
    setup.hidden = !productKey;
    setup.dataset.icConfigure = productKey;

    const fragment = template.content.cloneNode(true);
    facts.replaceChildren(...fragment.querySelector('[data-ic-content="facts"]').children);
    for (const pane of panes) {
      pane.replaceChildren(...fragment.querySelector('[data-ic-content="' + pane.dataset.icDetailPane + '"]').childNodes);
    }
    selectTab(activeTab);
    scrollBody.scrollTop = position;
  }

  for (const trigger of catalog.querySelectorAll('[data-ic-details]')) {
    trigger.addEventListener('click', () => showProduct(product(trigger.dataset.icDetails)));
  }
  catalog.addEventListener('zynko:connectionsaved', () => {
    search.dispatchEvent(new Event('input'));
    if (currentProduct && modal.classList.contains('open')) showProduct(product(currentProduct), true);
  });

  for (const [index, tab] of tabs.entries()) {
    tab.addEventListener('click', () => selectTab(tab.dataset.icDetailTab));
    tab.addEventListener('keydown', event => {
      const next = {
        ArrowLeft: (index + tabs.length - 1) % tabs.length,
        ArrowRight: (index + 1) % tabs.length,
        Home: 0,
        End: tabs.length - 1,
      }[event.key];
      if (next === undefined) return;
      event.preventDefault();
      selectTab(tabs[next].dataset.icDetailTab, true);
    });
  }
  modal.querySelector('[data-ic-show-docs]').addEventListener('click', () => selectTab('documentation', true));
})();
