/* MyPark - browser interactions */
// Only the guest and driver homepages opt in, excluding management previews.
(function () {
  'use strict';

  if (!document.body.classList.contains('home-motion')) return;
  const motion = window.matchMedia('(prefers-reduced-motion: no-preference)');
  if (!motion.matches || !('IntersectionObserver' in window)) return;

  const targets = document.querySelectorAll(`
    .home-hero__content,
    .home-parking__panel,
    .home-section > .section-heading,
    .feature-card,
    .step-card,
    .promo-panel,
    .dashboard-hero__content,
    .member-overview > .active-parking,
    .member-overview > .dashboard-wallet,
    .parking-upcoming,
    .selected-vehicle,
    .dashboard-rewards,
    .getting-started,
    .smart-rebook,
    .dashboard-location-heading,
    .dashboard-location-filters,
    #popular-location-grid > .lot-card,
    #popular-location-grid + .section-link
  `);
  if (!targets.length) return;

  const threshold = 0.15;
  const observer = new IntersectionObserver(entries => {
    // Stagger visible siblings by row, even after filtering or a change in column count.
    const rows = new Map();
    for (const { target, isIntersecting, intersectionRatio, boundingClientRect, rootBounds } of entries) {
      // Re-arm only after a full exit, so scrolling either way can reveal the section again.
      if (!isIntersecting) {
        finish(target);
        if (!target.matches(':focus-within, :target')) target.classList.add('reveal-pending');
        continue;
      }
      if (!target.classList.contains('reveal-pending')) continue;
      if (target.matches(':focus-within, :target')) {
        finish(target);
        continue;
      }
      // At high browser zoom a card can be too tall to reach the normal threshold.
      if (intersectionRatio < threshold && boundingClientRect.height * threshold <= (rootBounds?.height ?? innerHeight)) continue;
      const group = target.parentElement;
      const row = rows.get(group);
      const top = boundingClientRect.top;
      const index = row?.top === top ? row.index + 1 : 0;
      rows.set(group, { top, index });
      if (index) target.style.setProperty('--reveal-delay', index * 70 + 'ms');
      target.classList.replace('reveal-pending', 'reveal-enter');
    }
  }, { threshold: [0, threshold] });

  function finish(target) {
    target.classList.remove('reveal-pending', 'reveal-enter');
    target.style.removeProperty('--reveal-delay');
  }

  // Alternate in document order even when several rows enter in a single scroll.
  for (const [index, target] of targets.entries()) {
    if (index % 2 === 0) target.classList.add('reveal-from-right');
    if (!target.matches(':focus-within, :target')) target.classList.add('reveal-pending');
    observer.observe(target);
    target.addEventListener('focusin', () => finish(target));
  }

  function finishAnimation(event) {
    if (event.animationName === 'mypark-home-reveal') finish(event.target);
  }
  document.addEventListener('animationend', finishAnimation);
  motion.addEventListener('change', () => {
    observer.disconnect();
    targets.forEach(target => {
      finish(target);
      target.classList.remove('reveal-from-right');
    });
  }, { once: true });
}());

// Password controls are independent and never store or change the entered value.
(function () {
  'use strict';
  const translate = window.MyParkLocale?.text ?? (message => message);


  document.querySelectorAll('.password-field__control').forEach(function (control) {
    const input = control.querySelector('input[type="password"]');
    if (!input) return;

    const toggle = document.createElement('button');
    toggle.type = 'button';
    toggle.className = 'password-field__toggle';
    toggle.setAttribute('aria-controls', input.id);
    toggle.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/><path class="password-field__slash" d="M3 3 21 21"/></svg>';

    function updateToggle() {
      const visible = input.type === 'text';
      const label = visible ? translate('Hide password') : translate('Show password');
      toggle.setAttribute('aria-label', label);
      toggle.title = label;
      toggle.classList.toggle('is-password-visible', visible);
    }

    toggle.addEventListener('click', function () {
      const start = input.selectionStart;
      const end = input.selectionEnd;
      input.type = input.type === 'password' ? 'text' : 'password';
      if (start !== null && end !== null) input.setSelectionRange(start, end);
      updateToggle();
    });

    // Reset returns the field to its original masked presentation.
    if (input.form) {
      input.form.addEventListener('reset', function () {
        input.type = 'password';
        updateToggle();
      });
    }
    updateToggle();
    control.append(toggle);
  });
}());

// Remember the member's display preference across wallet cards and AJAX updates.
(function () {
  'use strict';
  const translate = window.MyParkLocale?.text ?? (message => message);


  const initializedWallets = new WeakSet();
  function initializeWalletBalances() {
    document.querySelectorAll('[data-wallet-balance]').forEach(function (wallet) {
      if (initializedWallets.has(wallet)) return;

      const amount = wallet.querySelector('[data-wallet-amount]');
      const toggle = wallet.querySelector('.dashboard-wallet__toggle');
      if (!amount || !toggle) return;
      initializedWallets.add(wallet);
      const storageKey = 'MyPark:wallet-visibility:user:' + wallet.dataset.walletUser;
      let hidden = false;

      try {
        hidden = localStorage.getItem(storageKey) === 'hidden';
      } catch (_) {
        // The toggle still works when browser storage is unavailable.
      }

      function renderBalance() {
        amount.textContent = hidden ? 'RM ••••' : wallet.dataset.walletBalance;
        toggle.setAttribute('aria-label', hidden ? translate('Show wallet balance') : translate('Hide wallet balance'));
        toggle.title = hidden ? translate('Show wallet balance') : translate('Hide wallet balance');
        wallet.classList.toggle('is-balance-visible', !hidden);
      }

      renderBalance();
      toggle.hidden = false;
      toggle.addEventListener('click', function () {
        hidden = !hidden;
        renderBalance();
        try {
          localStorage.setItem(storageKey, hidden ? 'hidden' : 'visible');
        } catch (_) {
          // Keep the current page preference even if persistence is blocked.
        }
      });
    });
  }
  initializeWalletBalances();
  document.addEventListener('mypark:page-updated', initializeWalletBalances);
}());

(function () {
  'use strict';
  const translate = window.MyParkLocale?.text ?? (message => message);


  // Hover is an enhancement to the native click and keyboard controls.
  function enableDesktopHover(menu, compactWidth) {
    const trigger = menu.querySelector('summary');
    const desktop = window.matchMedia('(width > ' + compactWidth + 'px) and (hover: hover) and (pointer: fine)');
    const groupName = menu.getAttribute('name');
    let hoverOpened = false;
    let hoverTimer;

    menu.addEventListener('pointerenter', event => {
      if (!desktop.matches || event.pointerType !== 'mouse') return;
      clearTimeout(hoverTimer);
      if (menu.open) return;
      hoverTimer = setTimeout(() => {
        if (!desktop.matches || menu.open) return;
        // Let keyboard users finish selecting a link in an open sibling.
        const focused = document.activeElement;
        const activeGroup = groupName && focused?.closest('details[open][name]');
        if (activeGroup && activeGroup !== menu && activeGroup.getAttribute('name') === groupName &&
            focused !== activeGroup.firstElementChild) return;
        hoverOpened = true;
        menu.open = true;
      }, 100);
    });
    menu.addEventListener('pointerleave', event => {
      if (event.pointerType !== 'mouse') return;
      clearTimeout(hoverTimer);
      if (!hoverOpened) return;
      // Give the pointer time to cross the gap to the floating panel.
      hoverTimer = setTimeout(() => {
        if (hoverOpened && !menu.contains(document.activeElement)) menu.open = false;
      }, 240);
    });
    trigger.addEventListener('click', event => {
      clearTimeout(hoverTimer);
      // A mouse click keeps a hover-open menu open until the next dismissal.
      if (hoverOpened && menu.open && event.pointerType === 'mouse') event.preventDefault();
      hoverOpened = false;
    });
    menu.addEventListener('toggle', () => {
      if (!menu.open) hoverOpened = false;
    });
    desktop.addEventListener('change', () => {
      if (desktop.matches) return;
      clearTimeout(hoverTimer);
      if (hoverOpened && !menu.contains(document.activeElement)) menu.open = false;
      hoverOpened = false;
    });
  }

  // Responsive navigation and current-page indicator
  const navigation = document.getElementById('site-navigation');
  const logo = document.querySelector('.site-header .logo');
  if (navigation && logo) {
    const profileMenu = navigation.parentElement.querySelector('[data-profile-nav-menu]');
    const menuButton = document.createElement('button');
    menuButton.type = 'button';
    menuButton.className = 'nav-toggle';
    menuButton.setAttribute('aria-label', translate('Open navigation menu'));
    menuButton.setAttribute('aria-expanded', 'false');
    menuButton.setAttribute('aria-controls', navigation.id);
    menuButton.innerHTML = '☰';
    logo.insertAdjacentElement('afterend', menuButton);

    const managementPages = navigation.querySelector('[data-management-pages]');
    const groups = managementPages?.querySelectorAll('.management-nav__group') ?? [];

    function setNavigationOpen(isOpen) {
      navigation.classList.toggle('is-open', isOpen);
      if (!isOpen) {
        if (profileMenu) profileMenu.open = false;
        groups.forEach(group => { group.open = false; });
      }
      menuButton.setAttribute('aria-expanded', String(isOpen));
      menuButton.setAttribute('aria-label', isOpen ? translate('Close navigation menu') : translate('Open navigation menu'));
      menuButton.textContent = isOpen ? '×' : '☰';
    }

    menuButton.addEventListener('click', () => setNavigationOpen(!navigation.classList.contains('is-open')));

    const pagePath = pathname => pathname.replace(/\/index\.php$/, '/').replace(/\/$/, '');
    const currentPage = pagePath(window.location.pathname)
      .replace(/\/admin\/add-parking-location\.php$/, '/admin/parking-locations.php')
      .replace(/\/superadmin\/admin-permissions\.php$/, '/admin/accounts.php');
    navigation.parentElement.querySelectorAll('.site-nav a[href], .management-header-actions .profile-nav-options a[href]').forEach(function (link) {
      const destination = new URL(link.href);
      if (!managementPages?.contains(link) && destination.origin === window.location.origin &&
          pagePath(destination.pathname) === currentPage) {
        link.classList.add('nav-active');
        link.setAttribute('aria-current', 'page');
      }
      link.addEventListener('click', event => {
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        setNavigationOpen(false);
        if (managementPages?.contains(link) && destination.hash &&
            destination.pathname === window.location.pathname && destination.search === window.location.search) {
          const section = document.getElementById(destination.hash.slice(1));
          if (section) {
            event.preventDefault();
            section.tabIndex = -1;
            section.focus({ preventScroll: true });
            if (window.location.hash === destination.hash) section.scrollIntoView();
            else window.location.hash = destination.hash;
          }
        }
      });
    });

    if (managementPages) {
      const links = managementPages.querySelectorAll('a[href]');

      function updateCurrentSection() {
        const hash = window.location.hash === '#payment-history' ? '#payment-summary' : window.location.hash;
        const tab = new URLSearchParams(window.location.search).get('tab');
        let active;
        for (const link of links) {
          link.classList.remove('nav-active');
          link.removeAttribute('aria-current');
          const destination = new URL(link.href);
          if (pagePath(destination.pathname) !== currentPage) continue;
          const destinationTab = destination.searchParams.get('tab');
          if (destination.hash) {
            if (destination.hash === hash) active = link;
          } else if (destinationTab) {
            if (destinationTab === tab) active = link;
          } else {
            active ??= link;
          }
        }
        if (active) {
          active.classList.add('nav-active');
          active.setAttribute('aria-current', new URL(active.href).hash ? 'location' : 'page');
        }
      }

      updateCurrentSection();
      window.addEventListener('hashchange', updateCurrentSection);
      const language = navigation.querySelector('[data-language-switcher]');
      if (language) enableDesktopHover(language, 1120);
      groups.forEach(group => {
        enableDesktopHover(group, 1120);
        group.addEventListener('focusout', event => {
          if (event.relatedTarget && !group.contains(event.relatedTarget)) group.open = false;
        });
      });
      const compactManagement = window.matchMedia('(max-width: 1120px)');
      compactManagement.addEventListener('change', () => setNavigationOpen(false));
      menuButton.addEventListener('keydown', event => {
        if (event.key !== 'Escape' || !navigation.classList.contains('is-open')) return;
        event.preventDefault();
        setNavigationOpen(false);
      });
      navigation.addEventListener('keydown', event => {
        if (event.defaultPrevented || event.key !== 'Escape') return;
        const group = event.target.closest('.management-nav__group[open]');
        if (group) {
          group.open = false;
          group.querySelector('summary').focus();
        } else if (navigation.classList.contains('is-open')) {
          setNavigationOpen(false);
          menuButton.focus();
        } else {
          return;
        }
        event.preventDefault();
      });
      document.addEventListener('pointerdown', event => {
        groups.forEach(group => {
          if (group.open && !group.contains(event.target)) group.open = false;
        });
        if (navigation.classList.contains('is-open') && !navigation.parentElement.contains(event.target)) {
          setNavigationOpen(false);
        }
      });
    }
  }

  const driverPassMenu = document.querySelector('[data-driver-pass-menu]');
  if (driverPassMenu) {
    enableDesktopHover(driverPassMenu, 700);
    const trigger = driverPassMenu.querySelector('summary');

    driverPassMenu.addEventListener('focusout', event => {
      if (event.relatedTarget && !driverPassMenu.contains(event.relatedTarget)) driverPassMenu.open = false;
    });
    driverPassMenu.addEventListener('keydown', event => {
      if (event.defaultPrevented || event.key !== 'Escape' || !driverPassMenu.open) return;
      event.preventDefault();
      driverPassMenu.open = false;
      trigger.focus();
    });
    document.addEventListener('pointerdown', event => {
      if (driverPassMenu.open && !driverPassMenu.contains(event.target)) driverPassMenu.open = false;
    });
  }

  const staffLanguage = document.querySelector('.staff-sidebar [data-language-switcher]');
  if (staffLanguage) enableDesktopHover(staffLanguage, 900);

  document.querySelectorAll('[data-profile-nav-menu]').forEach(profileMenu => {
    const trigger = profileMenu.querySelector('summary');
    const compactWidth = driverPassMenu ? 700 : (profileMenu.closest('.staff-topbar') ? 900 : 1120);
    enableDesktopHover(profileMenu, compactWidth);
    profileMenu.addEventListener('focusout', event => {
      if (event.relatedTarget && !profileMenu.contains(event.relatedTarget)) profileMenu.open = false;
    });
    profileMenu.addEventListener('keydown', event => {
      if (event.key !== 'Escape' || !profileMenu.open) return;
      event.preventDefault();
      profileMenu.open = false;
      trigger.focus();
    });
    document.addEventListener('pointerdown', event => {
      if (profileMenu.open && !profileMenu.contains(event.target)) profileMenu.open = false;
    });
  });

  // Protect native checkout forms while preserving the submitted button value.
  const pendingForms = new Set();
  document.addEventListener('submit', event => {
    const form = event.target;
    if (event.defaultPrevented || !form.matches('[data-submit-once]')) return;
    if (pendingForms.has(form)) {
      event.preventDefault();
      return;
    }
    pendingForms.add(form);
    form.setAttribute('aria-busy', 'true');
  });
  window.addEventListener('pageshow', () => {
    for (const form of pendingForms) form.removeAttribute('aria-busy');
    pendingForms.clear();
  });

  // Parking location filters
  const lotSearch = document.getElementById('lotSearch');
  const cityFilter = document.getElementById('cityFilter');

  function filterLocations() {
    document.querySelectorAll('.lot-card').forEach(function (card) {
      const matchesName = !lotSearch || card.dataset.name.includes(lotSearch.value.toLowerCase());
      const matchesCity = !cityFilter || !cityFilter.value || card.dataset.city === cityFilter.value;
      card.hidden = !(matchesName && matchesCity);
    });
  }

  [lotSearch, cityFilter].forEach(function (control) {
    if (control) control.addEventListener(control.tagName === 'INPUT' ? 'input' : 'change', filterLocations);
  });

  let parkingTable = document.querySelector('[data-ajax-table="parking-sessions"]');
  const hasNotificationCenter = Boolean(document.querySelector('[data-notification-menu]'));

  let openCancellationReason = null;
  document.addEventListener('pointerdown', event => {
    if (openCancellationReason && !openCancellationReason.root.contains(event.target)) openCancellationReason.close();
  });

  function enhanceCancellationReason(review) {
    const select = review.querySelector('[data-cancel-reason-select]');
    if (!select || select.classList.contains('cancel-reason-picker__native')) return;
    const otherField = review.querySelector('[data-cancel-other]');
    const otherInput = otherField?.querySelector('textarea');
    const root = document.createElement('div');
    root.className = 'cancel-reason-picker';
    const trigger = document.createElement('button');
    trigger.type = 'button';
    trigger.id = `${select.id}-trigger`;
    trigger.className = 'cancel-reason-picker__trigger';
    trigger.setAttribute('role', 'combobox');
    trigger.setAttribute('aria-haspopup', 'listbox');
    trigger.setAttribute('aria-expanded', 'false');
    const label = review.querySelector(`label[for="${select.id}"]`);
    label.id = `${select.id}-label`;
    label.htmlFor = trigger.id;
    const value = document.createElement('span');
    value.id = `${select.id}-value`;
    trigger.setAttribute('aria-labelledby', `${label.id} ${value.id}`);
    trigger.append(value);
    const menu = document.createElement('div');
    menu.id = `${select.id}-options`;
    menu.className = 'cancel-reason-picker__options';
    menu.setAttribute('role', 'listbox');
    menu.setAttribute('aria-labelledby', label.id);
    menu.hidden = true;
    const usePopover = typeof menu.showPopover === 'function';
    if (usePopover) menu.setAttribute('popover', 'manual');
    trigger.setAttribute('aria-controls', menu.id);
    select.before(root);
    root.append(select, trigger, menu);
    select.classList.add('cancel-reason-picker__native');
    select.tabIndex = -1;
    select.setAttribute('aria-hidden', 'true');
    let active = -1;
    const options = [...select.options];
    const rows = options.map((option, index) => {
      const row = document.createElement('div');
      row.id = `${menu.id}-${index}`;
      row.className = 'cancel-reason-picker__option';
      row.setAttribute('role', 'option');
      row.textContent = option.textContent;
      row.addEventListener('click', () => choose(index));
      return row;
    });
    menu.append(...rows);
    function sync() {
      value.textContent = select.selectedOptions[0]?.textContent || '';
      trigger.disabled = select.disabled;
      rows.forEach((row, index) => row.setAttribute('aria-selected', String(index === select.selectedIndex)));
      if (otherField && otherInput) {
        otherField.hidden = select.value !== 'Other';
        otherInput.disabled = otherField.hidden;
      }
    }
    function close() {
      if (usePopover && menu.matches(':popover-open')) menu.hidePopover();
      menu.hidden = true;
      trigger.setAttribute('aria-expanded', 'false');
      trigger.removeAttribute('aria-activedescendant');
      rows[active]?.removeAttribute('data-active');
      if (openCancellationReason?.root === root) openCancellationReason = null;
    }
    function positionMenu() {
      if (!usePopover || menu.hidden) return;
      const rect = trigger.getBoundingClientRect();
      const below = Math.max(0, window.innerHeight - rect.bottom - 12);
      const height = Math.min(260, window.innerHeight * .45, below);
      menu.style.width = `${rect.width}px`;
      menu.style.maxHeight = `${height}px`;
      menu.style.left = `${rect.left}px`;
      menu.style.top = `${rect.bottom + 4}px`;
    }
    function highlight(index) {
      rows[active]?.removeAttribute('data-active');
      active = index;
      rows[active].setAttribute('data-active', '');
      trigger.setAttribute('aria-activedescendant', rows[active].id);
      rows[active].scrollIntoView({ block: 'nearest' });
    }
    function open() {
      openCancellationReason?.close();
      sync();
      menu.hidden = false;
      if (usePopover) { menu.showPopover(); positionMenu(); }
      trigger.setAttribute('aria-expanded', 'true');
      openCancellationReason = { root, close };
      highlight(select.selectedIndex);
    }
    function choose(index) {
      select.selectedIndex = index;
      select.dispatchEvent(new Event('input', { bubbles: true }));
      select.dispatchEvent(new Event('change', { bubbles: true }));
      close();
      if (select.value === 'Other' && otherInput) otherInput.focus();
      else trigger.focus({ preventScroll: true });
    }
    trigger.addEventListener('click', () => menu.hidden ? open() : close());
    trigger.addEventListener('keydown', event => {
      if (['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(event.key)) {
        event.preventDefault();
        const wasClosed = menu.hidden;
        if (wasClosed) open();
        if (event.key === 'Home') highlight(0);
        else if (event.key === 'End') highlight(rows.length - 1);
        else if (!wasClosed) highlight(Math.max(0, Math.min(rows.length - 1, active + (event.key === 'ArrowDown' ? 1 : -1))));
      } else if (event.key === 'Enter' || event.key === ' ') {
        event.preventDefault();
        if (menu.hidden) open(); else choose(active);
      } else if (event.key === 'Escape' && !menu.hidden) {
        event.preventDefault();
        event.stopPropagation();
        close();
      } else if (event.key === 'Tab') close();
    });
    menu.addEventListener('mousedown', event => event.preventDefault());
    root.addEventListener('focusout', event => { if (!root.contains(event.relatedTarget)) close(); });
    select.addEventListener('change', sync);
    select.form.addEventListener('reset', () => queueMicrotask(() => { close(); sync(); }));
    select.form.addEventListener('submit', close);
    window.addEventListener('resize', positionMenu);
    document.addEventListener('scroll', positionMenu, true);
    review.closest('dialog')?.addEventListener('close', () => {
      close();
      window.removeEventListener('resize', positionMenu);
      document.removeEventListener('scroll', positionMenu, true);
    }, { once: true });
    sync();
  }

  function showCancellationDialog(root, { trigger = null, inPlace = false } = {}) {
    const review = root.matches?.('.parking-cancellation-review') ? root : root.querySelector('.parking-cancellation-review');
    if (!review || review.closest('dialog')) return null;
    const dialog = document.createElement('dialog');
    if (typeof dialog.showModal !== 'function') return null;
    dialog.className = 'parking-cancellation-dialog';
    dialog.setAttribute('aria-labelledby', 'cancel-parking-title');
    const returnLink = review.querySelector('[data-keep-parking]') ?? review.querySelector('a.btn-secondary');
    review.before(dialog);
    dialog.append(review);
    enhanceCancellationReason(review);
    dialog.addEventListener('click', event => {
      if (!returnLink || event.target.closest('a') !== returnLink) return;
      dialog.close();
      if (inPlace) event.preventDefault();
    });
    dialog.addEventListener('cancel', event => {
      event.preventDefault();
      if (inPlace || !returnLink) dialog.close();
      else returnLink.click();
    });
    dialog.addEventListener('close', () => {
      if (!inPlace) return;
      dialog.remove();
      if (trigger?.isConnected) trigger.focus({ preventScroll: true });
    });
    review.closest('[data-ajax-page]')?.addEventListener('mypark:page-replacing', () => dialog.close(), { once: true });
    dialog.showModal();
    returnLink?.focus({ preventScroll: true });
    return dialog;
  }

  let cancellationRequest;
  document.addEventListener('click', async event => {
    if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    const link = event.target.closest('a[data-cancel-review]');
    if (!link || (link.target && link.target !== '_self') || link.hasAttribute('download')) return;
    const url = new URL(link.href, document.baseURI);
    if (url.origin !== location.origin || !url.searchParams.has('cancel_session') || typeof document.createElement('dialog').showModal !== 'function') return;
    event.preventDefault();
    if (cancellationRequest?.link === link) return;
    cancellationRequest?.controller.abort();
    const request = { link, controller: new AbortController(), timedOut: false };
    cancellationRequest = request;
    link.setAttribute('aria-busy', 'true');
    const timeout = window.setTimeout(() => { request.timedOut = true; request.controller.abort(); }, 15000);
    try {
      const response = await fetch(url, { credentials: 'same-origin', cache: 'no-store', signal: request.controller.signal });
      if (response.status >= 500) throw new Error('Cancellation review unavailable');
      const responseTime = performance.now();
      const fragment = new DOMParser().parseFromString(await response.text(), 'text/html');
      const next = fragment.querySelector('.parking-cancellation-review');
      if (!next) throw new Error('Missing cancellation review');
      if (cancellationRequest !== request || !link.isConnected) return;
      const review = document.importNode(next, true);
      const host = link.closest('[data-ajax-page]') ?? document.querySelector('main') ?? document.body;
      host.append(review);
      const dialog = showCancellationDialog(review, { trigger: link, inPlace: true });
      if (!dialog) { review.remove(); throw new Error('Cancellation dialog unavailable'); }
      startCancellationTimer(dialog, responseTime);
    } catch (error) {
      if (cancellationRequest === request && (error.name !== 'AbortError' || request.timedOut)) location.assign(url.href);
    } finally {
      window.clearTimeout(timeout);
      if (cancellationRequest === request) cancellationRequest = null;
      if (cancellationRequest?.link !== link) link.removeAttribute('aria-busy');
    }
  });
  showCancellationDialog(document);

  function startCancellationTimer(root, responseTime) {
    const cancelReview = root.querySelector('[data-cancel-review-deadline]');
    if (!cancelReview) return;
    const remaining = Number(cancelReview.dataset.cancelReviewDeadline) - Number(cancelReview.dataset.serverTime);
    setTimeout(() => {
      if (!cancelReview.isConnected) return;
      if (document.activeElement === cancelReview) root.querySelector('[data-keep-parking]').focus();
      cancelReview.disabled = true;
      root.querySelector('[data-cancel-refund-preview]').hidden = true;
      root.querySelector('[data-cancel-review-status]').textContent = translate(
        'The refund window has closed. Review the cancellation again to confirm without a refund.'
      );
    }, Math.max(0, remaining * 1000 - (performance.now() - responseTime)));
  }
  startCancellationTimer(document, performance.getEntriesByType('navigation')[0]?.responseStart ?? performance.now());

  // Parking countdown timers
  const activeParking = document.querySelector('[data-active-parking]');
  const dashboardSessions = Array.from(activeParking?.querySelectorAll('[data-dashboard-parking-session]') ?? []);
  const dashboardLoadedAt = performance.getEntriesByType('navigation')[0]?.responseStart ?? performance.now();
  const dashboardServerTime = Number(activeParking?.dataset.serverTime);
  const dashboardReminder = Number(activeParking?.dataset.reminderSeconds);
  const dashboardEmpty = activeParking?.querySelector('[data-parking-empty]');
  const dashboardMore = activeParking?.querySelector('[data-parking-session-list]');
  const dashboardCount = dashboardMore?.querySelector('[data-parking-session-count]');
  const dashboardAnnouncement = activeParking?.querySelector('[data-parking-announcement]');
  let shownSession = dashboardSessions[0];

  function updateParkingRefundPolicy(session, now) {
    const policy = session?.querySelector('[data-cancellation-policy][data-refund-deadline]');
    if (!policy || now < Number(policy.dataset.refundDeadline)) return;
    policy.removeAttribute('data-refund-deadline');
    policy.classList.remove('validation-sr-only');
    policy.textContent = translate('Cancelling now will not issue a refund.');
  }

  function formatDashboardCountdown(seconds) {
    const hours = Math.floor(seconds / 3600);
    const minutes = Math.floor(seconds / 60) % 60;
    const remainingSeconds = String(seconds % 60).padStart(2, '0');
    const template = hours ? '{hours} hr {minutes} min {seconds} sec' : '{minutes} min {seconds} sec';
    return translate(template, { hours, minutes, seconds: remainingSeconds });
  }

  function updateDashboardParking() {
    if (!dashboardSessions.length) return;

    // Align with the server's clock even if the driver's device time is wrong.
    const now = dashboardServerTime + Math.floor((performance.now() - dashboardLoadedAt) / 1000);
    const available = dashboardSessions.filter(session => !session.dataset.expires || Number(session.dataset.expires) > now);
    const next = available[0];
    const remaining = next?.dataset.expires ? Number(next.dataset.expires) - now : null;
    if (shownSession !== next) {
      const moveFocus = shownSession?.contains(document.activeElement);
      if (shownSession) shownSession.hidden = true;
      if (next) next.hidden = false;
      shownSession = next;
      dashboardEmpty.hidden = Boolean(next);
      activeParking.toggleAttribute('data-parking-idle', !next && !activeParking.querySelector('[data-parking-action-error]:not([hidden])'));
      dashboardAnnouncement.textContent = translate('Parking time expired');
      if (moveFocus) (next?.querySelector('.btn') ?? activeParking.querySelector('h2')).focus();
    }

    if (available.length < 2 && dashboardMore.contains(document.activeElement)) {
      (next?.querySelector('.btn') ?? activeParking.querySelector('h2')).focus();
    }
    dashboardMore.hidden = available.length < 2;
    if (!dashboardMore.hidden) {
      dashboardCount.textContent = translate('{count} active sessions', { count: available.length });
    }
    updateParkingRefundPolicy(next, now);
    if (remaining === null) return;

    const soon = remaining <= dashboardReminder;
    if (soon !== next.hasAttribute('data-ending-soon')) {
      next.toggleAttribute('data-ending-soon', soon);
      const label = translate(soon ? 'Parking ends soon' : 'Time remaining');
      next.querySelector('[data-parking-time-label]').textContent = label;
      if (soon) dashboardAnnouncement.textContent = label;
    }
    const countdown = next.querySelector('[data-parking-countdown]');
    const timeText = formatDashboardCountdown(remaining);
    if (countdown.textContent !== timeText) countdown.textContent = timeText;
    countdown.hidden = false;
    const progress = next.querySelector('progress');
    if (progress) progress.value = Math.min(remaining, progress.max);
  }

  function formatRemainingTime(seconds) {
    const hours = Math.floor(seconds / 3600);
    const minutes = Math.floor((seconds % 3600) / 60);
    const remainingSeconds = seconds % 60;
    return [hours, minutes, remainingSeconds]
      .map(function (value) { return String(value).padStart(2, '0'); })
      .join(':');
  }

  function updateParkingTimers() {
    updateDashboardParking();
    const now = Math.floor(Date.now() / 1000);
    let statusChanged = false;
    document.querySelectorAll('.parking-timer').forEach(function (timer) {
      const secondsLeft = Math.max(0, Number(timer.dataset.expires) - now);
      const parkingRow = timer.closest('[data-parking-session][data-status="active"]');
      if (secondsLeft === 0 && parkingRow) {
        parkingRow.dataset.status = 'completed';
        const badge = parkingRow.querySelector('.tag');
        badge.classList.replace('active', 'completed');
        badge.textContent = translate('Completed');
        parkingRow.querySelectorAll('[data-active-parking-action]').forEach(form => {
          if (form.contains(document.activeElement)) parkingRow.querySelector('.btn')?.focus();
          form.remove();
        });
        parkingRow.querySelector('[data-cancellation-policy]')?.remove();
        timer.nextElementSibling?.remove();
        timer.remove();
        statusChanged = true;
        return;
      }

      updateParkingRefundPolicy(parkingRow, now);
      timer.textContent = formatRemainingTime(secondsLeft);
      timer.classList.toggle('timer-warning', secondsLeft > 0 && secondsLeft <= 300);
      timer.classList.toggle('timer-expired', secondsLeft === 0);

      if (window.MyParkToast && secondsLeft > 0 && secondsLeft <= 600 && (!hasNotificationCenter || secondsLeft > 300)) {
        const threshold = secondsLeft <= 300 ? '5' : '10';
        if (timer.dataset.toastThreshold !== threshold) {
          timer.dataset.toastThreshold = threshold;
          const plate = parkingRow?.dataset.plate || translate('Your vehicle');
          window.MyParkToast.show(plate + ': your parking session ends in ' + threshold + ' minutes or less.', 'warning', {
            key: 'parking:' + plate + ':' + timer.dataset.expires + ':' + threshold,
            details: true
          });
        }
      }

      const label = timer.nextElementSibling;
      if (label && label.classList.contains('timer-label')) {
        label.textContent = secondsLeft === 0 ? translate('Parking time expired') :
          (secondsLeft <= 300 ? translate('Less than 5 minutes remaining') : translate('Time remaining'));
      }
    });
    if (statusChanged) parkingTable?.dispatchEvent(new Event('mypark:table-refresh'));
  }

  if (parkingTable || dashboardSessions.length || document.querySelector('.parking-timer, [data-ajax-page="receipts"]')) {
    updateParkingTimers();
    window.setInterval(updateParkingTimers, 1000);
  }
  document.addEventListener('mypark:table-updated', event => {
    if (event.target === parkingTable) updateParkingTimers();
  });
  document.addEventListener('mypark:page-updated', event => {
    const { root } = event.detail;
    if (root.dataset.ajaxPage !== 'receipts') return;
    parkingTable = root.querySelector('[data-ajax-table="parking-sessions"]');
    showCancellationDialog(root);
    startCancellationTimer(root, event.detail.responseTime);
    updateParkingTimers();
  });
  if (activeParking) {
    activeParking.querySelector('[data-parking-action-error]')?.focus();
    window.addEventListener('pageshow', event => {
      if (event.persisted) window.location.reload();
    });
  }

  // Operations table search and status filter
  const operationsSearch = document.getElementById('opsSearch');
  const operationsStatus = document.getElementById('opsStatus');

  function filterOperations() {
    document.querySelectorAll('#opsTable tr[data-status]').forEach(function (row) {
      const matchesStatus = !operationsStatus || !operationsStatus.value || row.dataset.status === operationsStatus.value;
      const matchesText = !operationsSearch || row.dataset.search.includes(operationsSearch.value.toLowerCase());
      row.hidden = !(matchesStatus && matchesText);
    });
  }

  if (operationsSearch) operationsSearch.addEventListener('input', filterOperations);
  if (operationsStatus) operationsStatus.addEventListener('change', filterOperations);

  const topupAmount = document.getElementById('topupAmount');
  if (topupAmount) {
    const topupForm = topupAmount.form;
    const feedback = document.getElementById('topupAmountFeedback');
    const options = topupForm.querySelector('.topup-options');
    const presets = [...options.querySelectorAll('[data-topup]')];
    const other = options.querySelector('[data-topup-custom]');
    const choices = [...presets, other];
    const customField = document.getElementById(other.getAttribute('aria-controls'));
    const submit = topupForm.querySelector('.wallet-topup__submit');
    const defaultSubmitLabel = submit.textContent.trim();
    const restoredError = topupAmount.getAttribute('aria-invalid') === 'true';

    function amountIsValid() {
      return topupAmount.validity.valid && /^[1-9][0-9]{0,2}(?:\.[0-9]{1,2})?$/.test(topupAmount.value);
    }

    let selected = presets.find(preset => Number(preset.dataset.topup) === topupAmount.valueAsNumber) ?? null;
    if (restoredError || location.hash === '#topupAmount' || (!selected && topupAmount.value)) selected = other;
    let customAmount = selected === other ? topupAmount.value : '';

    function renderAmount(showError = false) {
      const valid = amountIsValid();
      const invalid = showError && !valid;
      customField.hidden = selected !== other;
      choices.forEach(choice => choice.setAttribute('aria-pressed', String(choice === selected)));
      if (invalid) topupAmount.setAttribute('aria-invalid', 'true');
      else topupAmount.removeAttribute('aria-invalid');
      const message = invalid ? feedback.dataset.message : '';
      if (feedback.textContent !== message) feedback.textContent = message;
      submit.textContent = valid
        ? translate('Top up {amount}', { amount: 'RM ' + topupAmount.valueAsNumber.toFixed(2) })
        : defaultSubmitLabel;
    }

    choices.forEach(choice => {
      choice.addEventListener('click', () => {
        if (selected === other) customAmount = topupAmount.value;
        selected = choice;
        topupAmount.value = selected === other ? customAmount : choice.dataset.topup;
        renderAmount();
        if (selected === other) topupAmount.focus();
      });
    });
    topupAmount.addEventListener('input', () => renderAmount(Boolean(topupAmount.value) || topupAmount.validity.badInput));
    topupForm.addEventListener('submit', event => {
      if (amountIsValid()) return;
      event.preventDefault();
      selected = other;
      renderAmount(true);
      topupAmount.focus();
    });

    topupForm.noValidate = true;
    options.hidden = false;
    renderAmount(restoredError);
  }

  const photoPreview = document.getElementById('account-photo-preview');
  if (typeof photoPreview?.showModal === 'function') {
    const photoError = photoPreview.querySelector('[role="status"]');
    let photoTrigger;

    document.addEventListener('click', event => {
      const trigger = event.target.closest('[data-account-photo-preview]');
      const thumbnail = trigger?.querySelector('img');
      if (!thumbnail || photoPreview.open) return;

      photoTrigger = trigger;
      photoError.hidden = true;
      const image = document.createElement('img');
      image.className = 'account-photo-preview__image';
      image.alt = trigger.dataset.accountPhotoPreview;
      image.addEventListener('error', () => {
        if (!image.isConnected) return;
        image.remove();
        photoError.hidden = false;
      }, { once: true });
      image.src = thumbnail.currentSrc || thumbnail.src;
      photoPreview.querySelector('img')?.remove();
      photoPreview.append(image);
      photoPreview.showModal();
    });

    photoPreview.addEventListener('close', () => {
      if (photoPreview.open) return;
      photoPreview.querySelector('img')?.remove();
      const focusTarget = photoTrigger?.isConnected ? photoTrigger : document.querySelector('#account-management .ops-search input');
      focusTarget?.focus({ preventScroll: true });
      photoTrigger = null;
    });
  }

  const photoDrop = document.querySelector('[data-photo-drop]');
  if (photoDrop) {
    const photoInput = photoDrop.querySelector('input[type="file"]');
    const preview = photoDrop.querySelector('[data-photo-preview]');
    const initial = photoDrop.querySelector('[data-photo-initial]');
    const filename = photoDrop.querySelector('[data-photo-filename]');
    const rotate = photoDrop.querySelector('[data-rotate]');
    const feedback = photoDrop.querySelector('.field-feedback');
    const savedPhoto = preview.getAttribute('src');
    let previewUrl = null;
    let rotation = 0;
    if (rotate) rotate.hidden = preview.hidden;

    function validatePhoto(files) {
      if (files.length > 1) return 'Choose one photo at a time.';
      const file = files[0];
      if (!file) return '';
      if (file.size > 2000000) return 'Photo must be under 2 MB.';
      const allowedType = file.type
        ? photoInput.accept.split(',').includes(file.type)
        : /\.(jpe?g|png|webp)$/i.test(file.name);
      return allowedType && file.size > 0 ? '' : 'Use a valid JPG, PNG or WebP image.';
    }

    photoInput.addEventListener('change', function () {
      const error = validatePhoto(photoInput.files);
      if (error) photoInput.value = '';
      feedback.textContent = translate(error);

      const file = photoInput.files[0];
      if (previewUrl) URL.revokeObjectURL(previewUrl);
      previewUrl = file ? URL.createObjectURL(file) : null;
      const source = previewUrl || savedPhoto;
      if (source) preview.src = source;
      else preview.removeAttribute('src');
      preview.hidden = !source;
      initial.hidden = Boolean(source);
      if (rotate) rotate.hidden = !source;
      filename.textContent = file?.name ?? '';
      rotation = 0;
      preview.style.transform = '';
    });

    photoDrop.addEventListener('dragover', function (event) {
      if (!event.dataTransfer?.types.includes('Files')) return;
      event.preventDefault();
      event.dataTransfer.dropEffect = 'copy';
      photoDrop.classList.add('is-dragover');
    });
    photoDrop.addEventListener('dragleave', function (event) {
      if (!photoDrop.contains(event.relatedTarget)) photoDrop.classList.remove('is-dragover');
    });
    photoDrop.addEventListener('drop', function (event) {
      event.preventDefault();
      photoDrop.classList.remove('is-dragover');
      const files = event.dataTransfer?.files;
      if (!files?.length) return;
      const error = validatePhoto(files);
      if (error) {
        feedback.textContent = translate(error);
        return;
      }
      photoInput.files = files;
      photoInput.dispatchEvent(new Event('change', { bubbles: true }));
    });

    rotate?.addEventListener('click', function () {
      if (preview.hidden) return;
      rotation += 90;
      preview.style.transform = 'rotate(' + rotation + 'deg)';
    });
  }

  // QR ticket
  const qrContainer = document.getElementById('qr');
  if (qrContainer && window.QRCode) {
    new QRCode(qrContainer, { text: qrContainer.dataset.text, width: 160, height: 160 });
  }

  // Live availability refresh for the legacy slot-grid view, if present.
  const slotGrid = document.getElementById('grid');
  if (!slotGrid) return;

  const slotSearch = document.getElementById('search');
  const zoneFilter = document.getElementById('zoneSel');
  const availableCount = document.getElementById('avail');
  const totalSlots = slotGrid.querySelectorAll('.slot').length;

  function filterSlots() {
    const query = slotSearch.value.toUpperCase();
    const zone = zoneFilter.value;
    slotGrid.querySelectorAll('.slot').forEach(function (slot) {
      slot.hidden = !((!zone || slot.dataset.zone === zone) && slot.dataset.code.includes(query));
    });
  }

  function refreshAvailability() {
    fetch('api/availability.php')
      .then(function (response) { return response.json(); })
      .then(function (slots) {
        slots.forEach(function (item) {
          const slot = slotGrid.querySelector('[data-id="' + item.id + '"]');
          if (!slot) return;
          const occupied = Number(item.busy) > 0;
          slot.classList.toggle('free', !occupied);
          slot.classList.toggle('busy', occupied);
          slot.disabled = occupied;
        });
        if (availableCount) {
          availableCount.textContent = slotGrid.querySelectorAll('.slot.free').length + ' of ' + totalSlots + ' slots available';
        }
      })
      .catch(function () { /* Keep the last displayed availability when offline. */ });
  }

  if (slotSearch) slotSearch.addEventListener('input', filterSlots);
  if (zoneFilter) zoneFilter.addEventListener('change', filterSlots);
  refreshAvailability();
  window.setInterval(refreshAvailability, 5000);
}());
