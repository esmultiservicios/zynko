(() => {
  const center = document.querySelector('[data-doc-center]');
  if (!center) return;
  const articles = [...center.querySelectorAll('[data-doc-article]')];
  const navigation = [...center.querySelectorAll('[data-doc-link]')];
  const search = center.querySelector('[data-doc-search]');
  const results = center.querySelector('[data-doc-results]');
  const empty = center.querySelector('[data-doc-no-results]');
  const fold = value => value.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase();
  const index = articles.map(article => ({
    article,
    title: article.querySelector('h2').textContent,
    text: fold(article.textContent),
  }));
  let initialized = false;
  center.querySelector('[data-doc-enhancement]').hidden = false;

  function showFromLocation(scroll = false, focus = false) {
    let hash = location.hash.slice(1);
    try { hash = decodeURIComponent(hash); } catch { /* Keep the literal fragment. */ }
    const target = document.getElementById(hash);
    const article = target?.closest('[data-doc-article]');
    if (initialized && hash && hash !== 'documentacion' && !article) return;
    const active = article || document.getElementById('guia-integraciones');
    initialized = true;
    for (const item of articles) item.hidden = item !== active;
    for (const link of navigation) {
      if (link.hash === '#' + (active.dataset.docParent || active.id)) link.setAttribute('aria-current', 'location');
      else link.removeAttribute('aria-current');
    }
    for (let section = target?.closest('details'); section; section = section.parentElement.closest('details')) section.open = true;
    if (scroll && target && article) target.scrollIntoView({block: 'start'});
    if (focus) active.querySelector('h2').focus({preventScroll: true});
  }

  function openLink(link) {
    if (link.hash !== location.hash) history.pushState(null, '', link.hash);
    showFromLocation(true, true);
    results.hidden = true;
    empty.hidden = true;
  }

  search.addEventListener('input', () => {
    const query = fold(search.value).trim();
    const words = query.split(/\s+/);
    const matches = query ? index.filter(entry => words.every(word => entry.text.includes(word))) : [];
    results.replaceChildren(...matches.map(({article, title}) => {
      const row = document.createElement('li');
      const link = document.createElement('a');
      link.href = '#' + article.id;
      link.dataset.docLink = '';
      link.textContent = title;
      row.append(link);
      return row;
    }));
    results.hidden = !matches.length;
    empty.hidden = !query || Boolean(matches.length);
  });
  search.addEventListener('keydown', event => {
    if ((event.key === 'Enter' || event.key === 'ArrowDown') && !results.hidden) {
      event.preventDefault();
      const first = results.querySelector('a');
      if (event.key === 'Enter') openLink(first);
      else first.focus();
    }
    if (event.key === 'Escape') {
      results.hidden = true;
      empty.hidden = true;
    }
  });
  center.addEventListener('click', event => {
    const link = event.target.closest('[data-doc-link]');
    if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    openLink(link);
  });
  center.addEventListener('keydown', event => {
    const summary = event.target.closest('.doc-faq > summary');
    if (!summary || (event.key !== 'Enter' && event.key !== ' ') || event.altKey || event.ctrlKey || event.metaKey) return;
    event.preventDefault();
    if (!event.repeat) summary.parentElement.open = !summary.parentElement.open;
  });
  window.addEventListener('hashchange', () => showFromLocation(true));
  showFromLocation(Boolean(location.hash));
})();
