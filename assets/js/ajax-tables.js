(() => {
  'use strict';

  const translate = window.MyParkLocale?.text ?? (message => message);

  function createRequest() {
    let current;
    return {
      cancel() {
        current?.abort();
        current = null;
      },
      async run(load, success, error, setBusy) {
        current?.abort();
        const request = new AbortController();
        current = request;
        setBusy(true);
        try {
          const result = await load(request.signal);
          if (current === request) success(result);
        } catch (failure) {
          if (current === request && failure.name !== 'AbortError') error(failure);
        } finally {
          if (current === request) {
            current = null;
            setBusy(false);
          }
        }
      }
    };
  }

  function pageLabel(page) {
    return page.total ? translate('Showing {first}–{last} of {total} results', {
      first: page.first, last: page.last, total: page.total
    }) : translate('0 results');
  }

  function setSearchLoading(input, busy) {
    input?.closest('.table-search-field')?.toggleAttribute('data-searching', busy && input.value.trim() !== '');
  }

  window.MyParkTableRequest = { create: createRequest, pageLabel, setSearchLoading };

  const navigationFilter = '[data-table-search-navigation], [data-table-filter-navigation]';

  function setNavigationLoading(scope, busy, forceFilter = false) {
    const search = scope.querySelector('input[type="search"]');
    const searching = busy && !forceFilter && search?.value.trim() && search.value !== search.defaultValue;
    const status = scope.querySelector('[data-table-filter-status]');
    if (status) {
      const filtering = busy && !searching;
      status.hidden = !filtering;
      status.toggleAttribute('data-filtering', filtering);
    }
    setSearchLoading(search, busy && (Boolean(searching) || !status));
  }

  document.addEventListener('submit', event => {
    const form = event.target;
    const scope = form.closest(navigationFilter);
    if (!scope || form.method !== 'get' || event.submitter?.value === 'download') return;
    queueMicrotask(() => {
      if (!event.defaultPrevented) setNavigationLoading(scope, true);
    });
  });
  document.addEventListener('click', event => {
    if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    const link = event.target.closest('a[data-table-filter-link]');
    const scope = link?.closest(navigationFilter);
    if (!scope || event.defaultPrevented) return;
    const target = new URL(link.href);
    if (target.hash && target.origin === location.origin && target.pathname === location.pathname && target.search === location.search) return;
    queueMicrotask(() => {
      if (!event.defaultPrevented) setNavigationLoading(scope, true, true);
    });
  });
  window.addEventListener('pageshow', () => {
    document.querySelectorAll(navigationFilter).forEach(scope => setNavigationLoading(scope, false));
  });

  // Prefer opening below the field without scrolling past the end of the page.
  if (CSS.supports('appearance', 'base-select') && CSS.supports('selector(::picker(select))')) {
    let pickerStart;
    const scrollablePicker = 'select:not([data-picker-below])';

    function rememberPickerPosition(event) {
      const select = event.target.closest(scrollablePicker);
      if (select && !select.matches(':open') && getComputedStyle(select).appearance === 'base-select') {
        pickerStart = { select, top: window.scrollY };
      }
    }

    document.addEventListener('pointerdown', rememberPickerPosition);
    document.addEventListener('keydown', rememberPickerPosition);
    document.addEventListener('focusin', event => {
      const select = event.target.closest(scrollablePicker);
      if (!select?.matches(':open') || getComputedStyle(select).appearance !== 'base-select') return;

      const start = pickerStart?.select === select ? pickerStart.top : window.scrollY;
      pickerStart = null;

      requestAnimationFrame(() => {
        if (!select.matches(':open')) return;
        const pickerHeight = parseFloat(getComputedStyle(select, '::picker(select)').height);
        const viewport = window.visualViewport;
        const visibleBottom = viewport ? viewport.offsetTop + viewport.height : window.innerHeight;
        const overflow = Math.ceil(select.getBoundingClientRect().bottom + pickerHeight + 8 - visibleBottom);
        const page = document.scrollingElement;
        if (!Number.isFinite(overflow) || !page) return;
        const maxScroll = Math.max(0, page.scrollHeight - page.clientHeight);
        const top = Math.min(maxScroll, Math.max(start, window.scrollY + overflow));
        if (top !== window.scrollY) window.scrollTo({ top, behavior: 'instant' });
      });
    });

    const belowPicker = document.querySelector('select[data-picker-below]');
    if (belowPicker) {
      let frame = 0;
      function placeBelowPicker() {
        if (frame) return;
        frame = requestAnimationFrame(() => {
          frame = 0;
          if (!belowPicker.matches(':open')) {
            belowPicker.style.removeProperty('--picker-shift');
            return;
          }
          const picker = getComputedStyle(belowPicker, '::picker(select)');
          const height = parseFloat(picker.height);
          if (!Number.isFinite(height)) return;
          const previousShift = parseFloat(belowPicker.style.getPropertyValue('--picker-shift')) || 0;
          const unshiftedBottom = belowPicker.getBoundingClientRect().bottom + previousShift;
          const viewport = window.visualViewport;
          const visibleBottom = viewport ? viewport.offsetTop + viewport.height : window.innerHeight;
          // Move the field and its anchored picker together without reflowing the page.
          const shift = Math.max(0, Math.ceil(unshiftedBottom + height + parseFloat(picker.marginBlockStart) + 4 - visibleBottom));
          belowPicker.style.setProperty('--picker-shift', `${shift}px`);
        });
      }
      for (const event of ['click', 'focusin', 'keyup']) belowPicker.addEventListener(event, placeBelowPicker);
      window.addEventListener('scroll', placeBelowPicker, { passive: true });
      window.addEventListener('resize', placeBelowPicker);
    }
  }

  const resetTableBusy = new WeakMap();

  function enhanceTable(table) {
    if (resetTableBusy.has(table)) return;
    const id = table.dataset.ajaxTable;
    const prefix = id + '_';
    const form = table.querySelector('[data-table-form]');
    const search = form.querySelector('[data-table-search]');
    const order = form.querySelector('[data-table-order]');
    const failure = table.querySelector('[data-table-error]');
    const loading = table.querySelector('[data-table-loading]');
    const request = createRequest();
    let results = table.querySelector('[data-table-results]');
    let timer, retry;

    function setBusy(busy, filtering = false) {
      if (!busy) setSearchLoading(search, false);
      loading.toggleAttribute('data-filtering', busy && filtering);
      loading.classList.toggle('validation-sr-only', !(busy && filtering));
      results.setAttribute('aria-busy', String(busy));
      loading.textContent = busy ? translate('Refreshing records…') : '';
    }

    function withTableParams(params) {
      const url = new URL(window.location.href);
      for (const key of [...url.searchParams.keys()]) {
        if (key.startsWith(prefix) || key === '_table') url.searchParams.delete(key);
      }
      for (const [key, value] of params) {
        if (key.startsWith(prefix) && (value !== '' || key === prefix + 'filter')) url.searchParams.set(key, value);
      }
      return url;
    }

    function refresh(params, { focusSort, focusPage = false, filtering = false } = {}) {
      clearTimeout(timer);
      failure.hidden = true;
      if (filtering) setSearchLoading(search, false);
      const searching = search.closest('.table-search-field')?.hasAttribute('data-searching');
      retry = () => {
        setSearchLoading(search, searching);
        refresh(params, { focusSort, focusPage, filtering });
      };
      const url = withTableParams(params);
      url.searchParams.set('_table', id);
      request.run(async signal => {
        const response = await fetch(url, { credentials: 'same-origin', cache: 'no-store', signal });
        if (!response.ok || response.headers.get('X-MyPark-Table') !== id) {
          throw new Error(translate('The table could not be updated.'));
        }
        const documentFragment = new DOMParser().parseFromString(await response.text(), 'text/html');
        const nextResults = documentFragment.querySelector('[data-table-results]');
        const nextOrder = documentFragment.querySelector('[data-table-order]');
        if (!nextResults || !nextOrder) throw new Error(translate('The table could not be updated.'));
        return { nextResults, nextOrder };
      }, ({ nextResults, nextOrder }) => {
        if (!table.isConnected) return;
        const active = document.activeElement;
        const restore = results.contains(active);
        if (focusPage && results.dataset.currentPage !== nextResults.dataset.currentPage) {
          nextResults.querySelector('table > tbody, [data-table-card-list]')?.classList.add('ajax-table-rows-slide-in');
        }
        results.replaceWith(nextResults);
        results = nextResults;
        order.value = nextOrder.value;
        const current = withTableParams(params);
        current.searchParams.delete(prefix + 'sort');
        if (order.value) current.searchParams.set(prefix + 'order', order.value);
        else current.searchParams.delete(prefix + 'order');
        if (results.dataset.currentPage === '1') current.searchParams.delete(prefix + 'page');
        else current.searchParams.set(prefix + 'page', results.dataset.currentPage);
        history.replaceState(history.state, '', current);
        if (restore && focusSort) results.querySelector('[data-table-sort="' + CSS.escape(focusSort) + '"]')?.focus();
        if (restore && focusPage) (results.querySelector('[aria-current="page"]') ?? search).focus();
        if (restore && active.matches('[data-table-size]')) results.querySelector('[data-table-size]')?.focus({ preventScroll: true });
        table.dispatchEvent(new CustomEvent('mypark:table-updated', { bubbles: true }));
      }, () => { failure.hidden = false; }, busy => setBusy(busy, filtering));
    }

    function formParams(submitter) {
      const params = new URLSearchParams(new FormData(form));
      if (submitter?.dataset.tableSort) params.set(submitter.name, submitter.value);
      return params;
    }

    form.addEventListener('submit', event => {
      event.preventDefault();
      const focusSort = event.submitter?.dataset.tableSort;
      const filtering = Boolean(event.submitter?.hasAttribute('data-table-apply-filters'));
      if (!focusSort && !filtering) setSearchLoading(search, true);
      refresh(formParams(event.submitter), { focusSort, filtering });
    });
    search.addEventListener('input', () => {
      request.cancel();
      setBusy(false);
      setSearchLoading(search, true);
      clearTimeout(timer);
      timer = setTimeout(() => refresh(formParams()), 300);
    });
    table.addEventListener('change', event => {
      const control = event.target;
      if (control.matches('[data-table-change]') && control.form === form) {
        refresh(formParams(), { filtering: !control.matches('[data-table-size], [data-table-order]') });
      }
    });
    table.addEventListener('click', event => {
      if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
      if (event.target.closest('[data-table-clear]')) {
        clearTimeout(timer);
        request.cancel();
        setSearchLoading(search, false);
        queueMicrotask(() => setBusy(!event.defaultPrevented, true));
        return;
      }
      const page = event.target.closest('[data-table-page]');
      if (!page) return;
      event.preventDefault();
      const params = formParams();
      params.set(prefix + 'page', new URL(page.href).searchParams.get(prefix + 'page'));
      refresh(params, { focusPage: true });
    });
    failure.querySelector('[data-table-retry]').addEventListener('click', () => retry?.());
    table.addEventListener('mypark:table-refresh', () => refresh(window.location.search ? new URLSearchParams(location.search) : formParams()));
    resetTableBusy.set(table, () => setBusy(false));
  }

  const mountTables = root => root.querySelectorAll('[data-ajax-table]').forEach(enhanceTable);
  mountTables(document);
  document.addEventListener('mypark:attendance-updated', event => mountTables(event.detail.root));
  document.addEventListener('mypark:page-updated', event => mountTables(event.detail.root));
  window.addEventListener('pageshow', event => {
    if (event.persisted) document.querySelectorAll('[data-ajax-table]').forEach(table => resetTableBusy.get(table)?.());
  });
})();
