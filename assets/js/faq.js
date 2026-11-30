(() => {
  'use strict';

  const search = document.querySelector('.faq-search');
  if (!search) return;

  const input = search.querySelector('input');
  const clear = search.querySelector('.faq-search__clear');
  const suggestions = search.querySelectorAll('[data-faq-search]');
  const status = document.querySelector('.faq-status');
  const list = document.getElementById('faq-questions');
  const normalize = text => text.normalize('NFKC').toLocaleLowerCase().trim();
  const questions = Array.from(list.querySelectorAll('.faq-item'), item => ({
    item,
    text: normalize((item.dataset.searchTerm ?? '') + ' ' + item.textContent),
  }));
  const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

  for (const { item } of questions) {
    const summary = item.querySelector('summary');
    const answer = item.querySelector('.faq-answer');
    let slide = null;
    let opening = false;

    summary.addEventListener('click', event => {
      if (!item.animate || (reducedMotion.matches && !slide)) return;
      event.preventDefault();

      const start = item.getBoundingClientRect().height;
      opening = slide ? !opening : !item.open;
      slide?.cancel();

      if (reducedMotion.matches) {
        slide = null;
        item.open = opening;
        item.classList.remove('is-sliding', 'is-closing');
        return;
      }

      item.open = true;
      const expanded = item.getBoundingClientRect().height;
      const end = opening ? expanded : expanded - answer.getBoundingClientRect().height;
      item.classList.add('is-sliding');
      item.classList.toggle('is-closing', !opening);
      const animation = item.animate(
        [{ height: `${start}px` }, { height: `${end}px` }],
        { duration: 240, easing: 'ease-in-out', fill: 'forwards' }
      );
      slide = animation;
      animation.onfinish = () => {
        if (slide !== animation) return;
        item.open = opening;
        animation.cancel();
        item.classList.remove('is-sliding', 'is-closing');
        slide = null;
      };
    });
  }

  function filter() {
    const query = normalize(input.value);
    const terms = query.split(/\s+/);
    let count = 0;
    for (const { item, text } of questions) {
      const matches = terms.every(term => text.includes(term));
      item.hidden = !matches;
      if (matches) count++;
    }
    list.hidden = count === 0;
    clear.hidden = input.value === '';
    for (const suggestion of suggestions) {
      suggestion.setAttribute('aria-pressed', String(query === normalize(suggestion.textContent)));
    }
    status.textContent = query === '' ? '' : count
      ? search.dataset.resultCount.replace('{count}', count)
      : search.dataset.noResults;
  }

  search.addEventListener('submit', event => event.preventDefault());
  input.addEventListener('input', filter);
  for (const suggestion of suggestions) {
    suggestion.addEventListener('click', () => {
      input.value = suggestion.getAttribute('aria-pressed') === 'true' ? '' : suggestion.textContent.trim();
      filter();
    });
  }
  clear.addEventListener('click', () => {
    input.value = '';
    filter();
    input.focus();
  });
  search.hidden = false;
  filter();
})();
