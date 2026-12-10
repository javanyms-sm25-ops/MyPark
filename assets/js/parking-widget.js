(() => {
  'use strict';

  const configElement = document.getElementById('mypark-parking-chat-config');
  if (!configElement || document.querySelector('smart-parking-chat')) return;
  const config = JSON.parse(configElement.textContent);
  const t = window.MyParkLocale.text;
  const availabilityUrl = new URL('api/availability.php?view=counts', document.baseURI);

  async function loadAvailability() {
    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 8000);
    try {
      const result = await fetch(availabilityUrl, { cache: 'no-store', signal: controller.signal });
      if (!result.ok) throw new Error();
      return await result.json();
    } finally {
      clearTimeout(timeout);
    }
  }

  const conversation = {};
  const languages = Object.fromEntries(Object.entries(config.languages).map(([code, data]) => {
    const translate = (message, params = {}) => (data.messages[message] ?? message).replace(/\{(\w+)\}/g,
      (placeholder, key) => Object.hasOwn(params, key) ? String(params[key]) : placeholder);
    const locale = code === 'zh-Hans' ? 'zh-MY' : `${code}-MY`;
    return [code, {
      code, topics: data.topics, translate,
      assistant: ParkingAssistant.createAssistant({ ...data, member: config.member, locations: config.locations }, translate, loadAvailability, conversation),
      countFormat: new Intl.NumberFormat(locale),
      timeFormat: new Intl.DateTimeFormat(locale, { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Kuala_Lumpur' }),
    }];
  }));
  const pageLanguage = languages[config.language];
  let chatLanguage = pageLanguage;
  const host = document.createElement('smart-parking-chat');
  const shadow = host.attachShadow({ mode: 'open' });
  shadow.innerHTML = `
    <style>[hidden] { display: none !important; }</style>
    <section class="panel" id="parking-chat-panel" role="region" aria-labelledby="parking-chat-title" inert hidden>
      <header class="chat-header">
        <img class="parking-avatar" src="assets/images/help/parking-assistant-avatar.png" alt=""
             width="42" height="42" loading="lazy" decoding="async">
        <div class="chat-title">
          <h2 id="parking-chat-title"></h2>
          <p class="system-name"></p>
        </div>
        <button type="button" class="close"></button>
      </header>
      <div class="messages" role="log" tabindex="0">
        <div class="message thinking" aria-hidden="true" hidden><span></span><span></span><span></span></div>
      </div>
      <span class="sr-only thinking-status" role="status"></span>
      <div class="suggestions" role="group"></div>
      <form class="composer">
        <input maxlength="400" required autocomplete="off" enterkeyhint="send">
        <button type="submit" class="send"><span aria-hidden="true"></span></button>
      </form>
    </section>
    <button type="button" class="launcher" aria-expanded="false" aria-controls="parking-chat-panel" hidden>
      <span class="bubble" aria-hidden="true"></span>
      <span class="launcher-badge" aria-hidden="true" hidden>1</span>
    </button>`;

  const style = document.createElement('link');
  style.rel = 'stylesheet';
  style.href = new URL(configElement.dataset.stylesheet, document.baseURI).href;
  const panel = shadow.querySelector('.panel');
  const launcher = shadow.querySelector('.launcher');
  const launcherBadge = shadow.querySelector('.launcher-badge');
  const messages = shadow.querySelector('.messages');
  const thinking = shadow.querySelector('.thinking');
  const thinkingStatus = shadow.querySelector('.thinking-status');
  const input = shadow.querySelector('input');
  const form = shadow.querySelector('form');
  const sendButton = shadow.querySelector('.send');
  const close = shadow.querySelector('.close');
  const suggestionList = shadow.querySelector('.suggestions');
  const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');
  const segmenter = typeof Intl.Segmenter === 'function' ? new Intl.Segmenter() : null;
  let finishReply;
  let pending = false;

  shadow.querySelector('#parking-chat-title').textContent = t('Parking Assistant');
  shadow.querySelector('.system-name').textContent = config.name;
  const launcherLabel = t('Parking help');
  launcher.title = launcherLabel;
  launcher.setAttribute('aria-label', launcherLabel);
  close.setAttribute('aria-label', t('Close parking chat'));
  messages.setAttribute('aria-label', t('Chat messages'));
  suggestionList.setAttribute('aria-label', t('Suggested questions'));
  input.setAttribute('aria-label', t('Your parking question'));
  input.placeholder = t('Type your question…');
  sendButton.setAttribute('aria-label', t('Send message'));

  function setUnreadReply(unread) {
    launcherBadge.hidden = !unread;
    launcher.setAttribute('aria-label', unread ? `${launcherLabel}. ${t('One unread message.')}` : launcherLabel);
  }

  function setOpen(open) {
    if (!open) launcher.focus();
    panel.toggleAttribute('data-open', open);
    panel.inert = !open;
    launcher.setAttribute('aria-expanded', String(open));
    if (!open) finishReply?.();
    if (open) {
      setUnreadReply(false);
      input.focus();
      messages.scrollTop = messages.scrollHeight;
    }
  }

  function setThinking(visible, language) {
    thinking.hidden = !visible;
    thinkingStatus.lang = language.code;
    thinkingStatus.textContent = visible ? language.translate('Parking Assistant is thinking') : '';
    if (visible) messages.scrollTop = messages.scrollHeight;
  }

  function createChoices(choices, language, layout) {
    const group = document.createElement('div');
    group.className = 'reply-options';
    if (layout === 'duration') group.classList.add('duration-options');
    group.setAttribute('role', 'group');
    group.setAttribute('aria-label', language.translate('Reply options'));
    for (const { label, detail, action } of choices) {
      const button = document.createElement('button');
      button.type = 'button';
      button.textContent = label;
      if (detail) {
        const subtitle = document.createElement('small');
        subtitle.textContent = detail;
        button.append(subtitle);
      }
      button.addEventListener('click', () => send(label, action, language));
      group.append(button);
    }
    return group;
  }

  function createAvailability({ bays, checkedAt }, { translate, countFormat, timeFormat }) {
    const details = document.createElement('div');
    details.className = 'availability-details';
    const list = document.createElement('dl');
    for (const { label, count } of bays) {
      const metric = document.createElement('div');
      const term = document.createElement('dt');
      term.textContent = label;
      const value = document.createElement('dd');
      value.textContent = countFormat.format(count);
      metric.append(term, value);
      list.append(metric);
    }
    const label = document.createElement('p');
    label.textContent = translate('Available bays');
    label.className = 'availability-label';
    details.append(label, list);
    const timestamp = Date.parse(checkedAt);
    if (Number.isFinite(timestamp)) {
      const checked = document.createElement('p');
      checked.className = 'availability-time';
      const time = document.createElement('time');
      time.dateTime = checkedAt;
      time.textContent = `${timeFormat.format(timestamp)} MYT`;
      checked.append(`${translate('Last checked')} `, time);
      details.append(checked);
    }
    return details;
  }

  function scrollToLatest(message) {
    const transcript = messages.getBoundingClientRect();
    const reply = message.getBoundingClientRect();
    if (message.classList.contains('duration-message') && reply.height > transcript.height - 24) {
      messages.scrollTop += reply.top - transcript.top - 12;
    } else {
      messages.scrollTop = messages.scrollHeight;
    }
  }

  function addMessage(author, { text, link, choices, choiceLayout, availability }, language, typeReply = false) {
    const message = document.createElement('div');
    message.className = `message ${author}`;
    message.lang = language.code;
    if (availability) message.classList.add('availability-message');
    if (choiceLayout === 'duration') message.classList.add('duration-message');
    if (!panel.inert) message.classList.add('message-enter');
    const label = document.createElement('span');
    label.className = 'sr-only';
    label.textContent = `${language.translate(author === 'assistant' ? 'Parking Assistant' : 'You')}: `;
    const content = document.createDocumentFragment();
    content.append(label, text);
    if (availability) content.append(createAvailability(availability, language));
    if (choices?.length) content.append(createChoices(choices, language, choiceLayout));
    if (link) {
      const anchor = document.createElement('a');
      anchor.href = new URL(link.href, document.baseURI).href;
      anchor.textContent = link.label;
      content.append(anchor);
    }
    if (typeReply && !panel.inert && !reducedMotion.matches) animateReply(message, text, content);
    else message.append(content);
    messages.insertBefore(message, thinking);
    scrollToLatest(message);
  }

  function animateReply(message, text, content) {
    const letters = segmenter ? Array.from(segmenter.segment(text), part => part.segment) : Array.from(text);
    if (letters.length < 2) {
      message.append(content);
      return;
    }
    const preview = document.createElement('span');
    preview.className = 'reply-preview';
    preview.setAttribute('aria-hidden', 'true');
    preview.textContent = letters[0];
    message.append(preview);

    const duration = Math.min(letters.length * 20, 4000);
    const startedAt = performance.now();
    const nearBottom = () => messages.scrollHeight - messages.scrollTop - messages.clientHeight < 32;
    let shown = 1;
    let frame;

    finishReply = () => {
      cancelAnimationFrame(frame);
      const follow = nearBottom();
      message.replaceChildren(content);
      if (follow) scrollToLatest(message);
      finishReply = undefined;
    };

    function tick(now) {
      const count = 1 + Math.floor(Math.max(0, now - startedAt) / duration * letters.length);
      if (count >= letters.length || reducedMotion.matches) {
        finishReply();
        return;
      }
      if (count > shown) {
        const follow = nearBottom();
        preview.firstChild.appendData(letters.slice(shown, count).join(''));
        shown = count;
        if (follow) messages.scrollTop = messages.scrollHeight;
      }
      frame = requestAnimationFrame(tick);
    }

    frame = requestAnimationFrame(tick);
  }

  function setPending(value) {
    pending = value;
    sendButton.disabled = value;
    shadow.querySelectorAll('.suggestions button, .reply-options button').forEach(button => { button.disabled = value; });
  }

  function countTopic(topic) {
    if (!config.chatTopicToken) return;
    fetch(new URL('api/faq-topic.php', document.baseURI), {
      method: 'POST',
      credentials: 'same-origin',
      keepalive: true,
      body: new URLSearchParams({ csrf: config.chatTopicToken, topic }),
    }).catch(() => {});
  }

  async function send(question, selection, language) {
    const text = question.trim();
    if (!text || pending) return;
    language ??= languages[ParkingAssistant.replyLanguage(text, chatLanguage.code)];
    chatLanguage = language;
    finishReply?.();
    setPending(true);
    addMessage('user', { text }, language);
    input.value = '';
    input.focus();
    const thinkingStarted = performance.now();
    setThinking(true, language);
    let reply;
    try {
      reply = await language.assistant.answer(text, selection, countTopic);
    } catch (_) {
      reply = { text: language.translate('Please try again.') };
    }
    const remaining = 650 - (performance.now() - thinkingStarted);
    if (remaining > 0 && !panel.inert && !reducedMotion.matches) {
      await new Promise(resolve => setTimeout(resolve, remaining));
    }
    setThinking(false, language);
    setPending(false);
    addMessage('assistant', reply, language, true);
    if (panel.inert || document.hidden) setUnreadReply(true);
  }

  addMessage('assistant', { text: t('Hi! What can I help with?') }, pageLanguage);
  for (const [intent, label, question] of [
    ['rates', 'Parking rates'],
    ['estimate', 'Estimate a stay', 'Estimate my parking cost'],
    ['availability', 'Available bays', 'What parking spaces are available?'],
    ['payment', 'Payment methods'],
  ]) {
    const button = document.createElement('button');
    button.type = 'button';
    button.textContent = t(label);
    button.addEventListener('click', () => send(chatLanguage.topics[intent]?.question ?? chatLanguage.translate(question), intent, chatLanguage));
    suggestionList.append(button);
  }

  launcher.addEventListener('click', () => setOpen(!panel.hasAttribute('data-open')));
  close.addEventListener('click', () => setOpen(false));
  document.addEventListener('visibilitychange', () => {
    if (!document.hidden && !panel.inert) setUnreadReply(false);
  });
  panel.addEventListener('keydown', event => {
    if (event.key !== 'Escape') return;
    event.preventDefault();
    event.stopPropagation();
    setOpen(false);
  });
  form.addEventListener('submit', event => {
    event.preventDefault();
    send(input.value);
  });
  style.addEventListener('load', () => {
    panel.hidden = false;
    launcher.hidden = false;
  });
  shadow.prepend(style);
  document.body.append(host);
})();
