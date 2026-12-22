(() => {
  const root = document.querySelector('[data-bo-messenger]');
  if (!root) return;
  const config = JSON.parse(root.dataset.config);
  const find = (selector) => root.querySelector(selector);
  const launch = find('[data-bo-messenger-launch]');
  const panel = find('.bo-messenger-window');
  const history = find('[data-bo-messenger-history]');
  const compose = find('[data-bo-messenger-compose]');
  const body = compose.elements.body;
  const status = find('[data-bo-messenger-status]');
  const rail = find('[data-bo-messenger-threads]');
  const popupPicker = find('[data-bo-popup-picker]');
  const popupSearch = popupPicker?.querySelector('input');
  let popupCustomers = [];
  let draftCustomer;
  const popupTooltip = document.createElement('span');
  popupTooltip.className = 'bo-messenger-floating-tooltip';
  popupTooltip.setAttribute('aria-hidden', 'true');
  popupTooltip.hidden = true;
  root.append(popupTooltip);

  function showRailTooltip(control, text) {
    popupTooltip.textContent = text;
    popupTooltip.hidden = false;
    const bounds = control.getBoundingClientRect();
    const width = popupTooltip.offsetWidth;
    const left = bounds.left > width + 12 ? bounds.left - width - 10 : Math.min(bounds.right + 8, window.innerWidth - width - 8);
    popupTooltip.style.left = Math.max(8, left) + 'px';
    popupTooltip.style.top = Math.min(bounds.top, window.innerHeight - popupTooltip.offsetHeight - 8) + 'px';
  }

  function hideRailTooltip() {
    popupTooltip.hidden = true;
  }
  const readCursors = new Map();
  const fullLink = find('[data-bo-messenger-full]');
  const role = config.manager ? 'manager' : 'customer';
  const storageKey = 'bakery-ordering-messages-' + config.user + '-' + role;
  const full = document.querySelector('[data-bo-full-conversation]');
  const drafts = new Map();
  const pendingIds = new WeakMap();
  const attachmentDrafts = new Map();
  const replyDrafts = new Map();
  const orderRefDrafts = new Map();
  const bakery_ordering_message_edits = new WeakMap();
  const attachmentPickers = new WeakMap();
  let last = config.last;
  let revision = config.revision;
  let unread = config.unread;
  let thread = config.manager ? Number(full?.dataset.thread || 0) : 0;
  let customer = config.manager ? Number(full?.dataset.customer || 0) : config.user;
  let threads = [];
  let open = false;
  let timer;
  let failures = 0;
  let polling = false;
  let pollAgain = false;
  let generation = 0;
  let latest = 0;
  let interacted = false;
  const originalTitle = document.title;
  const titlePrefix = /^\(\d+\)\s*/;
  const baseTitle = originalTitle.replace(titlePrefix, '');
  const announce = find('[data-bo-messenger-announcement]');
  let bakery_ordering_message_audio;
  let bakery_ordering_message_audio_resume;
  let bakery_ordering_last_audible_message = 0;
  const muteStorageKey = storageKey + '-muted';
  let bakery_ordering_messages_muted = false;
  try {
    bakery_ordering_messages_muted = localStorage.getItem(muteStorageKey) === '1';
  } catch (_) {}

  function bakery_ordering_sync_mute_buttons() {
    const label = bakery_ordering_messages_muted ? 'Unmute message sounds' : 'Mute message sounds';
    document.querySelectorAll('[data-bo-message-mute]').forEach((button) => {
      button.hidden = false;
      button.setAttribute('aria-pressed', String(bakery_ordering_messages_muted));
      button.setAttribute('aria-label', label);
      button.title = label;
    });
  }

  function bakery_ordering_set_muted(muted, persist = true) {
    bakery_ordering_messages_muted = Boolean(muted);
    if (persist) {
      try {
        localStorage.setItem(muteStorageKey, bakery_ordering_messages_muted ? '1' : '0');
      } catch (_) {}
    }
    bakery_ordering_sync_mute_buttons();
  }

  function bakery_ordering_enable_message_audio(event) {
    if (bakery_ordering_messages_muted || !event.isTrusted || bakery_ordering_message_audio?.state === 'running' || bakery_ordering_message_audio_resume) return;
    const Audio = window.AudioContext || window.webkitAudioContext;
    if (!Audio) return;
    try {
      bakery_ordering_message_audio ??= new Audio();
      bakery_ordering_message_audio_resume = bakery_ordering_message_audio.resume().catch(() => {}).finally(() => {
        bakery_ordering_message_audio_resume = undefined;
      });
    } catch (_) {
      // Browser audio restrictions should never affect messaging.
    }
  }

  function bakery_ordering_play_message_sound(received) {
    if (bakery_ordering_messages_muted) return;
    const audio = bakery_ordering_message_audio;
    if (!audio || document.visibilityState !== 'visible') return;
    // A send gesture may have just started resuming Safari's audio context.
    if (audio.state !== 'running' && (received || !bakery_ordering_message_audio_resume)) return;
    try {
      const notes = received ? [660, 880] : [880, 660];
      const duration = received ? .12 : .15;
      const onset = audio.currentTime + .025;
      notes.forEach((frequency, index) => {
        const start = onset + index * .085;
        const tone = audio.createOscillator();
        const volume = audio.createGain();
        tone.frequency.value = frequency;
        volume.gain.setValueAtTime(0, start);
        volume.gain.linearRampToValueAtTime(received ? .055 : .085, start + .012);
        volume.gain.linearRampToValueAtTime(0, start + duration);
        tone.connect(volume);
        volume.connect(audio.destination);
        tone.onended = () => {
          tone.disconnect();
          volume.disconnect();
        };
        tone.start(start);
        tone.stop(start + duration);
      });
    } catch (_) {
      // An unavailable audio output should never interrupt sending or polling.
    }
  }

  bakery_ordering_sync_mute_buttons();
  document.querySelectorAll('[data-bo-message-mute]').forEach((button) => {
    button.addEventListener('click', (event) => {
      bakery_ordering_set_muted(!bakery_ordering_messages_muted);
      if (!bakery_ordering_messages_muted) bakery_ordering_enable_message_audio(event);
    });
  });
  document.addEventListener('click', bakery_ordering_enable_message_audio, true);
  document.addEventListener('keydown', bakery_ordering_enable_message_audio, true);

  const inboxShell = document.querySelector('.bo-inbox-shell');
  const inboxSearch = document.querySelector('[data-bo-inbox-search]');
  const picker = document.querySelector('[data-bo-inbox-picker]');
  const inboxToggle = document.querySelector('[data-bo-inbox-toggle]');
  const inboxRows = document.querySelector('[data-bo-thread-rows]');
  const stream = full?.querySelector('[data-bo-inbox-stream]');
  const bakery_ordering_full_history = full?.querySelector('[data-bo-message-history]');
  const bakery_ordering_typing_live = document.createElement('span');
  bakery_ordering_typing_live.className = 'bo-messenger-sr';
  bakery_ordering_typing_live.setAttribute('aria-live', 'polite');
  root.append(bakery_ordering_typing_live);
  const bakery_ordering_typing_dots = '<i></i><i></i><i></i>';
  let bakery_ordering_typing_snapshot = {};
  let bakery_ordering_typing_expiry;
  let bakery_ordering_typing_announced = 0;
  let bakery_ordering_typing_draft;
  let bakery_ordering_typing_queue = Promise.resolve();
  let bakery_ordering_typing_last_ping = -Infinity;

  function bakery_ordering_visible_threads() {
    if (document.visibilityState !== 'visible' || root.hidden) return { full: 0, popup: 0 };
    return {
      full: stream?.getClientRects().length ? Number(full.dataset.thread) : 0,
      popup: open && !compose.hidden && !history.hidden ? Number(thread) : 0
    };
  }

  function bakery_ordering_publish_typing(draft, active) {
    bakery_ordering_typing_queue = bakery_ordering_typing_queue.then(() => {
      if (document.visibilityState !== 'visible') return;
      if (active) {
        if (draft !== bakery_ordering_typing_draft || !draft.form.elements.body.value.trim()) return;
        const now = performance.now();
        if (now - bakery_ordering_typing_last_ping < 3000) return;
        bakery_ordering_typing_last_ping = now;
        draft.published = true;
      } else if (!draft.published) return;
      return request('typing', { thread_id: draft.id, typing: active ? 1 : 0 });
    }).catch(() => {});
  }

  function bakery_ordering_stop_typing(form) {
    const draft = bakery_ordering_typing_draft;
    if (!draft || (form && draft.form !== form)) return;
    bakery_ordering_typing_draft = undefined;
    clearTimeout(draft.timer);
    bakery_ordering_publish_typing(draft, false);
  }

  function bakery_ordering_track_typing(form) {
    const views = bakery_ordering_visible_threads();
    const id = form === compose ? views.popup : views.full;
    if (!id || form.dataset.sending || !form.elements.body.value.trim()) {
      bakery_ordering_stop_typing(form);
      return;
    }
    if (bakery_ordering_typing_draft?.form !== form || bakery_ordering_typing_draft.id !== id) {
      bakery_ordering_stop_typing();
      bakery_ordering_typing_draft = { form, id };
    }
    const draft = bakery_ordering_typing_draft;
    clearTimeout(draft.timer);
    draft.timer = setTimeout(() => bakery_ordering_stop_typing(form), 5000);
    if (performance.now() - bakery_ordering_typing_last_ping >= 3000) {
      bakery_ordering_publish_typing(draft, true);
    }
  }

  function bakery_ordering_near_bottom(scroller) {
    return scroller.scrollHeight - scroller.clientHeight - scroller.scrollTop < 60;
  }

  function bakery_ordering_typing_bubble(container, scroller, id) {
    if (!container) return;
    const existing = container.querySelector('.bakery_ordering_typing_bubble');
    const snapshot = bakery_ordering_typing_snapshot[id];
    const state = snapshot && (!config.manager || snapshot.name) ? snapshot : undefined;
    if (!state || existing?.dataset.thread !== String(id)) existing?.remove();
    if (!state || existing?.dataset.thread === String(id)) return;
    const follow = bakery_ordering_near_bottom(scroller);
    const row = document.createElement('div');
    row.className = 'bo-inbox-message bakery_ordering_typing_bubble';
    row.dataset.thread = id;
    row.setAttribute('aria-hidden', 'true');
    const bubble = document.createElement('div');
    bubble.className = 'bo-inbox-bubble-text';
    const avatar = document.createElement('span');
    avatar.className = 'bo-message-sender-avatar';
    avatar.textContent = config.manager ? initials(state.name || 'Customer') : '❧';
    if (state.avatar) {
      const image = document.createElement('img');
      image.src = state.avatar;
      image.alt = '';
      image.addEventListener('error', () => image.remove());
      avatar.append(image);
    }
    const animation = document.createElement('span');
    animation.className = 'bakery_ordering_typing_animation';
    animation.innerHTML = bakery_ordering_typing_dots;
    bubble.append(avatar, animation);
    row.append(bubble);
    container.append(row);
    if (follow) scroller.scrollTop = scroller.scrollHeight;
  }

  function bakery_ordering_render_typing() {
    clearTimeout(bakery_ordering_typing_expiry);
    const now = Date.now();
    let next = Infinity;
    for (const [id, state] of Object.entries(bakery_ordering_typing_snapshot)) {
      if (state.expires <= now) delete bakery_ordering_typing_snapshot[id];
      else next = Math.min(next, state.expires);
    }
    const views = bakery_ordering_visible_threads();
    bakery_ordering_typing_bubble(bakery_ordering_full_history, stream, views.full);
    bakery_ordering_typing_bubble(history, history, views.popup);
    const replying = [views.popup, views.full].find((id) => {
      const state = bakery_ordering_typing_snapshot[id];
      return state && (!config.manager || state.name);
    }) || 0;
    if (replying !== bakery_ordering_typing_announced) {
      bakery_ordering_typing_announced = replying;
      bakery_ordering_typing_live.textContent = replying ? 'Replying…' : '';
    }
    rail?.querySelectorAll('[data-bakery_ordering_typing_rail]').forEach((badge) => {
      const id = Number(badge.dataset.bakery_ordering_typing_rail);
      badge.hidden = !open || history.hidden || !bakery_ordering_typing_snapshot[id] || id === Number(thread) || id === views.full;
    });
    if (Number.isFinite(next)) bakery_ordering_typing_expiry = setTimeout(bakery_ordering_render_typing, next - now);
  }

  function bakery_ordering_schedule_poll(immediate = false) {
    clearTimeout(timer);
    timer = undefined;
    if (document.visibilityState !== 'visible') {
      pollAgain = false;
      return;
    }
    if (immediate && polling) {
      pollAgain = true;
      return;
    }
    const views = bakery_ordering_visible_threads();
    const interval = views.full || views.popup ? 6000 : 30000;
    const delay = !root.hidden
      ? Math.min(60000, interval * 2 ** Math.min(failures, 3)) : 30000;
    timer = setTimeout(poll, immediate && !root.hidden ? 0 : delay);
  }

  function bakery_ordering_clear_typing_for_message(id, message) {
    const typing = bakery_ordering_typing_snapshot[id];
    if (typing && message.role !== role && Number(message.id) > Number(typing.after_id || 0)) {
      delete bakery_ordering_typing_snapshot[id];
      bakery_ordering_render_typing();
    }
  }

  const siteZone = config.timezone || 'UTC';
  function siteDay() {
    const parts = new Intl.DateTimeFormat('en-CA', { timeZone: siteZone, year: 'numeric', month: '2-digit', day: '2-digit' }).formatToParts();
    return ['year', 'month', 'day'].map((type) => parts.find((part) => part.type === type).value).join('-');
  }

  function siteTime(at) {
    return new Intl.DateTimeFormat(undefined, { timeZone: siteZone, hour: 'numeric', minute: '2-digit' }).format(new Date(at));
  }

  function filterInbox() {
    if (!inboxSearch) return;
    const activeList = picker.hidden ? inboxRows : picker;
    const term = inboxSearch.value.trim().toLocaleLowerCase();
    let matches = 0;
    activeList.querySelectorAll('.bo-inbox-row').forEach((row) => {
      row.hidden = !row.querySelector('strong').textContent.toLocaleLowerCase().includes(term);
      if (!row.hidden) matches++;
    });
    document.querySelector('[data-bo-inbox-no-results]').hidden = !term || matches > 0;
  }

  function togglePicker(show) {
    picker.hidden = !show;
    inboxRows.hidden = show;
    inboxToggle.textContent = show ? 'Close' : '+ New';
    inboxToggle.setAttribute('aria-expanded', String(show));
    inboxSearch.value = '';
    filterInbox();
    (show ? inboxSearch : inboxToggle).focus();
  }

  if (inboxSearch) {
    inboxSearch.hidden = false;
    inboxSearch.addEventListener('input', filterInbox);
    inboxToggle.addEventListener('click', (event) => {
      if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
      event.preventDefault();
      togglePicker(picker.hidden);
    });
    document.querySelector('[data-bo-inbox-cancel]').addEventListener('click', (event) => {
      event.preventDefault();
      togglePicker(false);
    });
  }

  function addReceipt(article, message) {
    if (message.role !== role) return;
    const receipt = document.createElement('span');
    receipt.className = 'bo-message-receipt';
    receipt.dataset.boMessageReceipt = '';
    receipt.textContent = message.receipt;
    article.append(receipt);
  }

  function refreshReceipt(container, message) {
    const receipt = container?.querySelector('[data-message-id="' + Number(message.id) + '"] [data-bo-message-receipt]');
    if (receipt && message.receipt) receipt.textContent = message.receipt;
  }

  function renderMessageFiles(files) {
    const list = document.createElement('div');
    list.className = 'bo-message-attachments';
    files.forEach((file) => {
      const card = document.createElement('div');
      card.className = 'bo-message-file';
      if (file.image) {
        const view = document.createElement('a');
        view.href = file.url;
        view.target = '_blank';
        view.rel = 'noopener noreferrer';
        view.setAttribute('aria-label', 'Open image: ' + file.name);
        const image = document.createElement('img');
        image.src = file.preview || file.url;
        image.alt = file.name;
        image.loading = 'lazy';
        image.addEventListener('load', () => {
          if (history.contains(image) && history.scrollHeight - history.scrollTop - history.clientHeight < image.height + 24) {
            history.scrollTop = history.scrollHeight;
          }
        });
        view.append(image);
        card.append(view);
      }
      const label = document.createElement('div');
      label.textContent = file.name + ' · ' + file.size_label;
      const download = document.createElement('a');
      download.href = file.download;
      download.textContent = 'Download';
      download.setAttribute('aria-label', 'Download ' + file.name);
      card.append(label, download);
      list.append(card);
    });
    return list;
  }

  function quoteBlock(reply) {
    const quote = document.createElement('blockquote');
    quote.className = 'bo-message-quote';
    quote.dataset.boQuoteId = reply.id;
    quote.dataset.bakeryOrderingEditVersion = reply.edit_version || 0;
    const author = document.createElement('strong');
    author.textContent = 'Reply to ' + reply.name;
    const excerpt = document.createElement('span');
    excerpt.textContent = reply.excerpt;
    quote.append(author, excerpt);
    return quote;
  }

  function bindOrderCard(node) {
    if (node.dataset.orderCardBound) return;
    node.dataset.orderCardBound = '1';
    node.addEventListener('click', (event) => event.stopPropagation());
    node.addEventListener('pointerdown', (event) => event.stopPropagation());
  }

  function orderQuantitySummary(card) {
    if (Number.isFinite(card.item_count) && Number.isFinite(card.quantity_total)) {
      const count = card.item_count;
      const quantity = new Intl.NumberFormat(undefined, { maximumFractionDigits: 8 }).format(card.quantity_total);
      return count + (count === 1 ? ' item' : ' items') + ' - ' + quantity + ' qty';
    }
    return (card.summary || '').replace(/^(\d[\d.,]* items?) \(([\d.,]+)(?:\s+[^)]*)?\)$/, '$1 - $2 qty');
  }

  function orderTypeClass(type) {
    const value = String(type || '').toLowerCase();
    return value === 'weekly' ? 'is-type-weekly' : value === 'standing' ? 'is-type-standing' : 'is-type-one-off';
  }

  function orderCardNode(card) {
    if (!card) return null;
    const tone = ['ok', 'warning', 'danger'].includes(card.status_tone || card.tone) ? (card.status_tone || card.tone) : 'ok';
    let url;
    try {
      const candidate = new URL(card.url || '', window.location.href);
      if (card.url && ['http:', 'https:'].includes(candidate.protocol)) url = candidate.href;
    } catch (_) {}
    const node = document.createElement(!card.unavailable && url ? 'a' : 'div');
    const typeClass = orderTypeClass(card.type_label || card.source);
    node.className = 'bo-message-order-card bo-order-card ' + (card.unavailable ? 'is-unavailable' : typeClass);
    node.classList.toggle('is-urgent', !card.unavailable && /conflict|urgent/i.test(card.status_label || ''));
    node.dataset.tone = tone;
    if (card.unavailable) {
      node.textContent = card.label || 'Order no longer available';
      return node;
    }
    if (url) node.href = url;
    bindOrderCard(node);
    const heading = document.createElement('span');
    heading.className = 'bo-message-order-card-heading';
    const customer = document.createElement('div');
    customer.className = 'bo-order-card-customer';
    customer.textContent = card.customer_name || 'Customer';
    const label = document.createElement('span');
    label.className = 'bo-order-card-number';
    label.textContent = card.order_number_display || (card.order_number ? '#' + card.order_number : card.label || 'Order');
    const type = document.createElement('span');
    type.className = 'bo-message-order-card-type bo-order-card-type ' + typeClass;
    type.textContent = typeClass === 'is-type-one-off' ? 'One-off' : card.type_label;
    const status = document.createElement('span');
    status.className = 'bo-message-order-status bo-order-card-status';
    status.textContent = (tone === 'warning' ? '● ' : tone === 'danger' ? '⚠ ' : '') + (card.status_label || '');
    heading.append(label, type, status);
    node.append(customer, heading);
    const meta = document.createElement('span');
    meta.className = 'bo-message-order-card-meta';
    meta.textContent = orderQuantitySummary(card);
    node.append(meta);
    if (url || card.date_label) {
      const footer = document.createElement('span');
      footer.className = 'bo-message-order-card-footer';
      const date = document.createElement('span');
      date.className = 'bo-order-card-date';
      date.textContent = card.date_label || '';
      footer.append(date);
      if (url) {
        const open = document.createElement('span');
        open.className = 'bo-message-order-card-open';
        open.textContent = 'Open Order';
        footer.append(open);
      }
      node.append(footer);
    }
    return node;
  }

  function deletedMessage(article) {
    const label = document.createElement('div');
    label.className = 'bo-message-deleted';
    label.textContent = 'Message deleted';
    article.dataset.messageDeleted = '';
    article.replaceChildren(label);
  }

  function bakery_ordering_reaction_bubble(article) {
    return article.querySelector(':scope > .bo-inbox-bubble-text') ||
      article.querySelector(':scope > .bo-message-attachments');
  }

  function bakery_ordering_render_reactions(article, reactions) {
    if (article.hasAttribute('data-message-deleted')) return;
    const json = JSON.stringify(reactions);
    const previous = article.querySelector('.bakery_ordering_reaction_chips');
    if (previous && article.getAttribute('data-bakery_ordering_reactions') === json) return;
    article.setAttribute('data-bakery_ordering_reactions', json);
    const focused = previous?.contains(document.activeElement);
    previous?.remove();
    if (reactions.length) {
      const bubble = bakery_ordering_reaction_bubble(article);
      if (!bubble) return;
      const canReact = !article.classList.contains('is-own');
      const chips = document.createElement('div');
      chips.className = 'bakery_ordering_reaction_chips';
      chips.setAttribute('role', 'group');
      chips.setAttribute('aria-label', 'Message reactions');
      reactions.forEach(({ emoji, count, mine }) => {
        const badge = document.createElement(canReact ? 'button' : 'span');
        badge.className = 'bakery_ordering_reaction_badge';
        badge.textContent = emoji;
        if (count > 1) {
          const total = document.createElement('span');
          total.className = 'bakery_ordering_reaction_count';
          total.setAttribute('aria-hidden', 'true');
          total.textContent = count;
          badge.append(total);
        }
        badge.setAttribute('aria-label', emoji + ', ' + count + (count === 1 ? ' reaction' : ' reactions'));
        if (canReact) {
          badge.type = 'button';
          badge.title = mine ? 'Remove your reaction' : 'React with ' + emoji;
          badge.setAttribute('aria-pressed', String(mine));
          badge.addEventListener('click', () => bakery_ordering_react(article, emoji));
        } else {
          badge.setAttribute('role', 'img');
        }
        chips.append(badge);
      });
      bubble.append(chips);
    }
    if (focused) article.querySelector('[data-bakery_ordering_react], [data-bakery_ordering_more_actions]')?.focus({ preventScroll: true });
  }

  function bakery_ordering_message_controls(article) {
    if (article.hasAttribute('data-message-deleted') || article.querySelector('[data-bakery_ordering_more_actions]')) return;
    bakery_ordering_render_reactions(article, JSON.parse(article.getAttribute('data-bakery_ordering_reactions') || '[]'));
    const bubble = bakery_ordering_reaction_bubble(article);
    if (!bubble) return;
    const isOwn = article.classList.contains('is-own');
    if (isOwn) {
      article.tabIndex = 0;
    }
    const controls = document.createElement('div');
    controls.className = 'bakery_ordering_message_controls';
    if (!isOwn) {
      const button = document.createElement('button');
      button.type = 'button';
      button.className = 'bakery_ordering_reaction_trigger';
      button.setAttribute('data-bakery_ordering_react', '');
      button.setAttribute('aria-label', 'React to message');
      button.setAttribute('aria-haspopup', 'dialog');
      button.setAttribute('aria-expanded', 'false');
      button.title = 'React to message';
      button.innerHTML = '<svg aria-hidden="true" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"><circle cx="12" cy="12" r="9"/><path d="M8 14c1.7 2.7 6.3 2.7 8 0M9 10h.01m6 0h.01" stroke-width="2.1"/></svg>';
      const reply = document.createElement('button');
      reply.type = 'button';
      reply.className = 'bakery_ordering_reply_trigger';
      reply.setAttribute('aria-label', 'Reply to message');
      reply.title = 'Reply to message';
      reply.innerHTML = '<svg aria-hidden="true" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="m10 5-6 6 6 6M4 11h10a6 6 0 0 1 6 6v2"/></svg>';
      reply.addEventListener('click', () => bakery_ordering_reply_to_message(article));
      controls.append(button, reply);
    }
    const more = document.createElement('button');
    more.type = 'button';
    more.className = 'bakery_ordering_more_trigger';
    more.setAttribute('data-bakery_ordering_more_actions', '');
    more.setAttribute('aria-label', 'More actions');
    more.setAttribute('aria-haspopup', 'dialog');
    more.setAttribute('aria-expanded', 'false');
    more.title = 'More actions';
    more.innerHTML = '<svg aria-hidden="true" width="15" height="15" viewBox="0 0 24 24" fill="currentColor"><circle cx="7" cy="12" r="1.7"/><circle cx="12" cy="12" r="1.7"/><circle cx="17" cy="12" r="1.7"/></svg>';
    controls.append(more);
    bubble.append(controls);
  }

  function tabBubble(message) {
    const article = document.createElement('article');
    article.className = 'bo-inbox-message' + (message.role === role ? ' is-own' : '');
    article.dataset.messageId = message.id;
    article.dataset.sender = message.role + ':' + message.name;
    article.dataset.senderName = message.name;
    article.dataset.messageDay = message.at.slice(0, 10);
    if (message.role === role && Number(message.sender_id) === Number(config.user)) article.dataset.canDelete = '';
    if (message.deleted) {
      deletedMessage(article);
      return article;
    }
    let avatar;
    if (message.role !== role) {
      avatar = document.createElement('span');
      avatar.className = 'bo-message-sender-avatar';
      avatar.setAttribute('role', 'img');
      avatar.setAttribute('aria-label', message.name);
      avatar.textContent = message.sender_initials || initials(message.name);
      if (message.sender_avatar) {
        const image = document.createElement('img');
        image.src = message.sender_avatar;
        image.alt = '';
        image.loading = 'lazy';
        image.addEventListener('error', () => image.remove());
        avatar.append(image);
      }
    }
    if (message.reply) article.append(quoteBlock(message.reply));
    if (message.order_card) {
      if (avatar && !message.body && !message.attachments?.length) article.append(avatar);
      const card = orderCardNode(message.order_card);
      if (message.body) card.classList.add('has-message-text');
      article.append(card);
    }
    const time = document.createElement('time');
    time.className = 'bo-message-time';
    time.dateTime = message.at;
    time.textContent = siteTime(message.at).toUpperCase();
    if (message.order_card && !message.body && !message.attachments?.length) article.append(time);
    if (message.body) {
      const bubble = document.createElement('div');
      bubble.className = 'bo-inbox-bubble-text';
      const text = document.createElement('span');
      text.className = 'bo-message-body';
      text.textContent = message.body;
      text.dataset.bakeryOrderingEditVersion = message.edit_version || 0;
      if (avatar) bubble.append(avatar);
      bubble.append(text);
      if (message.edit_version) text.after(bakery_ordering_edited_label());
      if (!message.attachments?.length) bubble.append(time);
      article.append(bubble);
    }
    if (message.attachments?.length) {
      if (avatar && !message.body) article.append(avatar);
      const files = renderMessageFiles(message.attachments);
      files.lastElementChild.append(time);
      article.append(files);
    }
    addReceipt(article, message);
    bakery_ordering_message_controls(article);
    bakery_ordering_render_reactions(article, message.reactions || []);
    return article;
  }

  function linkMessageReplies(container) {
    const messages = new Map();
    const firstReplies = new Map();
    const view = container === history ? 'popup' : 'full';
    container.querySelectorAll('[data-message-id]').forEach((message) => {
      const id = message.dataset.messageId;
      message.id = 'bo-' + view + '-message-' + id;
      messages.set(id, message);
      const quote = message.querySelector(':scope > [data-bo-quote-id]');
      if (quote && !firstReplies.has(quote.dataset.boQuoteId)) {
        firstReplies.set(quote.dataset.boQuoteId, message);
      }
    });
    messages.forEach((message, id) => {
      let link = message.querySelector(':scope > .bo-message-reply-link');
      const reply = firstReplies.get(id);
      if (!reply) {
        link?.remove();
        return;
      }
      if (!link) {
        link = document.createElement('a');
        link.className = 'bo-message-reply-link';
        link.textContent = 'Reply';
        link.setAttribute('aria-label', 'Jump to the reply to this message');
        link.addEventListener('click', (event) => {
          const target = document.getElementById(link.hash.slice(1));
          if (!target || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
          event.preventDefault();
          target.tabIndex = -1;
          target.focus({ preventScroll: true });
          target.scrollIntoView({ block: 'nearest' });
        });
        message.append(link);
      }
      link.href = '#' + reply.id;
    });
  }

  function groupMessages(container = stream) {
    if (!container) return;
    container.querySelectorAll('.bo-message-order-card').forEach(bindOrderCard);
    container.querySelectorAll('.bo-inbox-date').forEach((node) => node.remove());
    const today = siteDay();
    const yesterday = new Date(today + 'T00:00:00Z');
    yesterday.setUTCDate(yesterday.getUTCDate() - 1);
    let previous;
    let previousDay = '';
    container.querySelectorAll('[data-message-id]').forEach((item) => {
      const day = item.dataset.messageDay;
      const sameGroup = day === previousDay && item.dataset.sender === previous?.dataset.sender &&
        !item.hasAttribute('data-message-deleted') && !previous?.hasAttribute('data-message-deleted') &&
        !item.querySelector(':scope > .bo-message-order-card') && !previous?.querySelector(':scope > .bo-message-order-card') &&
        !item.querySelector(':scope > .bo-message-quote, :scope > .bo-message-attachments') &&
        !previous?.querySelector(':scope > .bo-message-attachments');
      item.classList.toggle('bo-inbox-continuation', sameGroup);
      item.classList.remove('bo-inbox-grouped');
      if (sameGroup) previous.classList.add('bo-inbox-grouped');
      if (day !== previousDay) {
        const divider = document.createElement('div');
        divider.className = 'bo-inbox-date';
        divider.textContent = day === today ? 'Today' : day === yesterday.toISOString().slice(0, 10)
          ? 'Yesterday' : new Intl.DateTimeFormat(undefined, { weekday: 'short', month: 'short', day: 'numeric', timeZone: 'UTC' }).format(new Date(day + 'T00:00:00Z'));
        item.before(divider);
      }
      previous = item;
      previousDay = day;
    });
    linkMessageReplies(container);
  }

  if (stream) {
    groupMessages();
    stream.querySelectorAll('[data-message-id]').forEach(bakery_ordering_message_controls);
    if (!new URLSearchParams(location.search).has('before_id')) stream.scrollTop = stream.scrollHeight;
  }
  if (inboxShell && stream && stream.getClientRects().length) inboxShell.classList.add('is-enhanced');

  async function request(action, values = {}) {
    const data = values instanceof FormData ? values : new URLSearchParams(values);
    data.set('action', action === 'typing' ? 'bakery_ordering_message_typing' : 'bakery_ordering_messages_' + action);
    data.set('nonce', config.nonce);
    data.set('message_side', role);
    const response = await fetch(config.url, { method: 'POST', body: data, credentials: 'same-origin', cache: 'no-store' });
    const result = await response.json();
    if (!response.ok || !result.success) throw new Error(result.data?.message || 'Request failed');
    return result.data;
  }

  function updateUnread(count) {
    unread = Math.max(0, Number(count) || 0);
    const badge = find('[data-bo-messenger-count]');
    badge.textContent = String(unread);
    badge.hidden = !unread;
    document.querySelectorAll('[data-bo-messages-badge]').forEach((item) => {
      item.textContent = String(unread);
      item.hidden = !unread;
    });
    document.title = (unread ? '(' + unread + ') ' : '') + baseTitle;
  }

  function bubble(message) {
    return tabBubble(message);
  }

  function updatePopupGroups() {
    groupMessages(history);
    const receipts = [...history.querySelectorAll('[data-bo-message-receipt]')];
    receipts.forEach((receipt, index) => { receipt.hidden = index !== receipts.length - 1; });
  }

  function initials(name) {
    return (name.match(/[\p{L}\p{N}]+/gu) || []).slice(0, 2).map((word) => Array.from(word)[0]).join('').toUpperCase();
  }

  function locationTag(item, list) {
    const tagFor = (entry) => {
      if (entry.tag) return Array.from(entry.tag).slice(0, 3).join('').toUpperCase();
      const location = entry.name.split(/\s+[–—-]\s+/, 2)[1];
      if (location?.includes(' ')) return initials(location);
      const suffix = location || entry.name.trim().split(/\s+/).at(-1);
      return Array.from(suffix).slice(0, 3).join('').toUpperCase();
    };
    const peers = list.filter((other) => Number(other.customer_id) !== Number(item.customer_id) &&
      ((item.avatar && other.avatar === item.avatar) || initials(other.name) === initials(item.name)));
    if (!item.tag && !peers.length) return '';
    const tag = tagFor(item);
    if (!peers.some((other) => tagFor(other) === tag)) return tag;
    return Number(item.customer_id).toString(36).slice(-3).toUpperCase();
  }

  function popupAvatarPeers(items) {
    return [...new Map([...popupCustomers, ...items].map((item) => [Number(item.customer_id), item])).values()];
  }

  function avatarFor(item, list) {
    const avatar = document.createElement('span');
    avatar.className = 'bo-messenger-avatar';
    avatar.dataset.tone = Number(item.customer_id) % 4;
    avatar.setAttribute('aria-hidden', 'true');
    avatar.textContent = initials(item.name);
    if (item.avatar) {
      const image = document.createElement('img');
      image.alt = '';
      image.src = item.avatar;
      image.addEventListener('error', () => image.remove());
      avatar.append(image);
    }
    const tag = locationTag(item, list);
    if (tag) {
      const label = document.createElement('span');
      label.className = 'bo-messenger-tag';
      label.textContent = tag;
      avatar.append(label);
    }
    return avatar;
  }

  function setPopupHeader(name, subtitle, item) {
    find('[data-bo-popup-name]').textContent = name;
    find('[data-bo-popup-subtitle]').textContent = subtitle;
    const current = find('[data-bo-popup-avatar]');
    const avatar = item ? avatarFor(item, popupAvatarPeers(threads)) : document.createElement('span');
    avatar.classList.add('bo-messenger-avatar');
    avatar.dataset.boPopupAvatar = '';
    avatar.setAttribute('aria-hidden', 'true');
    if (!item) avatar.textContent = name === 'Hos Bakery' ? '❧' : '+';
    current.replaceWith(avatar);
  }

  function renderRail(restoreFocus = true) {
    if (!rail) return;
    const focused = document.activeElement?.dataset.popupCustomer;
    const items = draftCustomer && !threads.some((item) => item.customer_id === draftCustomer.customer_id)
      ? [draftCustomer, ...threads] : threads;
    const peers = popupAvatarPeers(items);
    hideRailTooltip();
    rail.replaceChildren(...items.map((item) => {
      const control = document.createElement('button');
      control.type = 'button';
      control.dataset.popupCustomer = item.customer_id;
      control.setAttribute('aria-label', item.name + (item.unread ? ', ' + item.unread + ' unread' : ''));
      control.setAttribute('aria-pressed', String(popupPicker.hidden && Number(customer) === Number(item.customer_id)));
      control.append(avatarFor(item, peers));
      if (item.unread) {
        const badge = document.createElement('span');
        badge.className = 'bo-messenger-unread';
        badge.setAttribute('aria-hidden', 'true');
        badge.textContent = item.unread;
        control.append(badge);
      }
      const typingBadge = document.createElement('span');
      typingBadge.className = 'bakery_ordering_typing_animation bakery_ordering_typing_rail';
      typingBadge.dataset.bakery_ordering_typing_rail = item.id;
      typingBadge.setAttribute('aria-hidden', 'true');
      typingBadge.hidden = true;
      typingBadge.innerHTML = bakery_ordering_typing_dots;
      control.append(typingBadge);
      const tooltip = item.name + (item.preview ? ' · ' + item.preview : '');
      control.addEventListener('pointerenter', () => showRailTooltip(control, tooltip));
      control.addEventListener('pointerleave', hideRailTooltip);
      control.addEventListener('focus', () => showRailTooltip(control, tooltip));
      control.addEventListener('blur', hideRailTooltip);
      control.addEventListener('click', () => selectPopupCustomer(item));
      return control;
    }));
    if (restoreFocus && focused) rail.querySelector('[data-popup-customer="' + Number(focused) + '"]')?.focus({ preventScroll: true });
    bakery_ordering_render_typing();
  }

  function selectPopupCustomer(item) {
    bakery_ordering_restore_message_draft(compose);
    bakery_ordering_stop_typing(compose);
    drafts.set(customer, body.value);
    customer = Number(item.customer_id);
    thread = Number(item.id);
    draftCustomer = thread ? null : item;
    latest = 0;
    body.value = drafts.get(customer) || '';
    attachmentPickers.get(compose)?.render();
    renderReply(compose);
    renderOrderRef(compose);
    pendingIds.delete(compose);
    interacted = true;
    popupPicker.hidden = true;
    history.hidden = false;
    compose.hidden = true;
    history.textContent = 'Loading messages…';
    setPopupHeader(item.name, 'Approved wholesale customer', item);
    renderRail();
    rail.querySelector('[data-popup-customer="' + customer + '"]')?.focus({ preventScroll: true });
    return loadPopup(true).catch(showPopupError);
  }

  function showPopupError() {
    history.hidden = false;
    history.textContent = 'Could not load messages. Try again.';
  }

  function renderPopupCustomers() {
    const list = find('[data-bo-popup-customers]');
    const query = popupSearch.value.trim().toLocaleLowerCase();
    const matches = popupCustomers.filter((item) => item.name.toLocaleLowerCase().includes(query));
    list.replaceChildren(...matches.map((item) => {
      const row = document.createElement('button');
      row.type = 'button';
      const label = document.createElement('span');
      label.textContent = item.name;
      const detail = document.createElement('small');
      detail.textContent = item.id ? 'Existing conversation' : 'Approved wholesale customer';
      label.append(detail);
      row.append(avatarFor(item, popupCustomers), label);
      row.addEventListener('click', () => selectPopupCustomer(item));
      return row;
    }));
    if (!matches.length) list.textContent = 'No matching customers.';
  }

  let popupDirectoryRequest;
  function loadPopupDirectory() {
    if (!popupDirectoryRequest) {
      popupDirectoryRequest = request('customers').then((list) => {
        popupCustomers = list;
        return list;
      }).catch((error) => {
        popupDirectoryRequest = undefined;
        throw error;
      });
    }
    return popupDirectoryRequest;
  }

  async function openPopupPicker() {
    bakery_ordering_restore_message_draft(compose);
    bakery_ordering_stop_typing(compose);
    generation++;
    history.hidden = true;
    compose.hidden = true;
    popupPicker.hidden = false;
    setPopupHeader('New conversation', 'Choose a wholesale customer');
    fullLink.href = config.fullUrl;
    renderRail();
    bakery_ordering_schedule_poll();
    popupSearch.value = '';
    popupSearch.focus();
    const list = find('[data-bo-popup-customers]');
    list.textContent = 'Loading customers…';
    try {
      await loadPopupDirectory();
      if (!popupPicker.hidden) renderPopupCustomers();
    } catch (_) {
      list.textContent = 'Could not load customers. Try again.';
    }
  }

  find('[data-bo-messenger-new]')?.addEventListener('click', openPopupPicker);
  rail?.addEventListener('scroll', hideRailTooltip);
  popupSearch?.addEventListener('input', renderPopupCustomers);
  find('[data-bo-popup-cancel]')?.addEventListener('click', () => {
    popupPicker.hidden = true;
    history.hidden = false;
    find('[data-bo-messenger-new]').focus();
    loadPopup(false).catch(showPopupError);
  });

  function appendMessage(container, message) {
    const existing = container.querySelector('[data-message-id="' + Number(message.id) + '"]');
    if (message.hidden_for_me) {
      existing?.remove();
      return;
    }
    if (existing) {
      if (message.deleted && !existing.hasAttribute('data-message-deleted')) deletedMessage(existing);
      refreshReceipt(container, message);
      bakery_ordering_render_reactions(existing, message.reactions || []);
      return;
    }
    bakery_ordering_clear_typing_for_message(container === history ? thread : full?.dataset.thread, message);
    if (stream?.contains(container)) {
      const follow = bakery_ordering_near_bottom(stream);
      const next = Array.from(container.querySelectorAll('[data-message-id]')).find((item) => Number(item.dataset.messageId) > Number(message.id));
      const node = tabBubble(message);
      if (next) next.before(node);
      else container.insertBefore(node, container.querySelector('.bakery_ordering_typing_bubble'));
      groupMessages();
      if (follow || message.role === role) stream.scrollTop = stream.scrollHeight;
    } else {
      container.querySelector('.bo-messenger-empty')?.remove();
      container.insertBefore(bubble(message), container.querySelector('.bakery_ordering_typing_bubble'));
      updatePopupGroups();
    }
  }

  function renderThreads(list) {
    threads = list;
    if (!config.manager) return;
    renderRail();
    const inbox = document.querySelector('[data-bo-inbox-list][data-page="1"]');
    if (inbox) {
      const rows = list.map((item) => {
        const row = document.createElement('a');
        row.className = 'bo-inbox-row';
        row.href = item.url;
        row.dataset.threadId = item.id;
        if (Number(inbox.dataset.activeThread) === Number(item.id)) row.setAttribute('aria-current', 'true');
        const avatar = document.createElement('span');
        avatar.className = 'bo-inbox-avatar';
        avatar.setAttribute('aria-hidden', 'true');
        avatar.textContent = (item.name.match(/[\p{L}\p{N}]+/gu) || []).slice(0, 2).map((word) => Array.from(word)[0]).join('');
        const label = document.createElement('span');
        label.className = 'bo-inbox-row-text';
        const name = document.createElement('strong');
        name.textContent = item.name;
        const preview = document.createElement('span');
        const previousPreview = inbox.querySelector('[data-thread-id="' + Number(item.id) + '"] .bo-inbox-row-text > span');
        preview.textContent = previousPreview?.textContent === 'You: ' + item.preview ? previousPreview.textContent : item.preview;
        label.append(name, preview);
        const meta = document.createElement('span');
        meta.className = 'bo-inbox-row-meta';
        const at = document.createElement('time');
        at.dateTime = item.at;
        const date = new Date(item.at);
        const day = item.at.slice(0, 10);
        const today = siteDay();
        const yesterday = new Date(today + 'T00:00:00Z');
        yesterday.setUTCDate(yesterday.getUTCDate() - 1);
        at.textContent = day === today ? siteTime(item.at) : day === yesterday.toISOString().slice(0, 10)
          ? 'Yesterday' : new Intl.DateTimeFormat(undefined, { month: 'short', day: 'numeric', timeZone: siteZone }).format(date);
        const badge = document.createElement('span');
        badge.dataset.boThreadUnread = '';
        badge.textContent = item.unread;
        badge.setAttribute('aria-label', item.unread + ' unread');
        badge.hidden = !item.unread;
        meta.append(at, badge);
        row.append(avatar, label, meta);
        return row;
      });
      const listNode = inbox.querySelector('[data-bo-thread-rows]');
      const focused = document.activeElement?.closest('[data-thread-id]')?.dataset.threadId;
      const pages = listNode.querySelector('nav');
      listNode.replaceChildren(...(rows.length ? rows : [document.createTextNode('No active conversations.')]));
      if (pages) listNode.append(pages);
      filterInbox();
      if (focused) listNode.querySelector('[data-thread-id="' + Number(focused) + '"]')?.focus({ preventScroll: true });
    }
  }

  async function loadThreads() {
    // Poll from zero supplies the recent manager conversation list.
    const data = await request('poll', { since_id: 0 });
    if (config.manager) renderThreads(data.threads || []);
    return data;
  }

  async function markRead(id, customerId, readId) {
    if (!readId || !document.hasFocus() || document.visibilityState !== 'visible') return;
    try {
      const data = await request('mark_read', { thread_id: id, customer_id: customerId, last_read_id: readId });
      updateUnread(data.unread);
      const badge = document.querySelector('[data-thread-id="' + Number(data.thread) + '"] [data-bo-thread-unread]');
      if (badge) {
        badge.textContent = data.thread_unread;
        badge.setAttribute('aria-label', data.thread_unread + ' unread');
        badge.hidden = !data.thread_unread;
      }
      try { localStorage.setItem(storageKey + '-read', JSON.stringify({ count: data.unread, at: Date.now() })); } catch (_) {}
    } catch (_) {}
  }

  async function loadPopup(read = false, keepScroll = false) {
    if (!open || (popupPicker && !popupPicker.hidden)) return;
    if (config.manager && !thread && !customer) {
      await loadThreads();
      if (!threads.length) {
        setPopupHeader('Messages', 'Wholesale conversations');
        history.textContent = 'No conversations yet. Select + to start one.';
        compose.hidden = true;
        return;
      }
      thread = threads[0].id;
      customer = threads[0].customer_id;
    }
    const token = ++generation;
    const id = thread;
    const customerId = customer;
    const data = await request('thread', { thread_id: id, customer_id: customerId });
    if (token !== generation || !open) return;
    const follow = !keepScroll || bakery_ordering_near_bottom(history);
    const top = history.scrollTop;
    thread = data.thread;
    if (config.manager) customer = data.customer_id || customerId;
    history.replaceChildren(...data.messages.filter((message) => !message.hidden_for_me).map(bubble));
    if (!history.childElementCount) {
      const empty = document.createElement('div');
      empty.className = 'bo-messenger-empty';
      empty.textContent = 'No messages yet. Write the first message below.';
      history.append(empty);
    }
    updatePopupGroups();
    latest = data.messages.at(-1)?.id || 0;
    history.scrollTop = follow ? history.scrollHeight : top;
    compose.hidden = false;
    fitMessageDraft(compose);
    const item = config.manager ? threads.find((entry) => Number(entry.id) === Number(thread)) || draftCustomer : null;
    const name = config.manager ? data.name : 'Hos Bakery';
    setPopupHeader(name, config.manager ? 'Wholesale customer' : 'Direct message', item);
    fullLink.href = config.fullUrl + (config.manager ? (thread ? '&thread=' + thread : '&customer=' + customer) : '');
    renderRail();
    bakery_ordering_render_typing();
    if (!keepScroll && !polling) bakery_ordering_schedule_poll(true);
    if (read) await markRead(thread, customer, latest);
  }

  function showPopup(id = 0, customerId = 0, manual = true) {
    if (config.manager && id && id !== thread) {
      bakery_ordering_restore_message_draft(compose);
      bakery_ordering_stop_typing(compose);
      compose.hidden = true;
      drafts.set(customer, body.value);
      draftCustomer = null;
      latest = 0;
      thread = Number(id);
      customer = Number(customerId || threads.find((item) => Number(item.id) === thread)?.customer_id || 0);
      body.value = drafts.get(customer) || '';
      attachmentPickers.get(compose)?.render();
      renderReply(compose);
      renderOrderRef(compose);
      pendingIds.delete(compose);
    }
    open = true;
    interacted = manual;
    panel.hidden = false;
    if (popupPicker) popupPicker.hidden = true;
    history.hidden = false;
    launch.setAttribute('aria-expanded', 'true');
    status.textContent = '';
    const loading = config.manager ? Promise.all([loadThreads(), loadPopupDirectory().catch(() => {})]) : Promise.resolve();
    return loading.then(() => {
      if (config.manager && open) renderRail();
      if (config.manager && thread && !threads.some((item) => Number(item.id) === thread) && !id) {
        bakery_ordering_restore_message_draft(compose);
        drafts.set(customer, body.value);
        thread = 0;
        customer = 0;
        body.value = '';
        attachmentPickers.get(compose)?.render();
        renderReply(compose);
        renderOrderRef(compose);
      }
      return loadPopup(manual);
    }).catch(showPopupError);
  }

  function hidePopup() {
    bakery_ordering_restore_message_draft(compose);
    bakery_ordering_stop_typing(compose);
    open = false;
    hideRailTooltip();
    closeMessageActions();
    generation++;
    panel.hidden = true;
    launch.setAttribute('aria-expanded', 'false');
    bakery_ordering_render_typing();
    bakery_ordering_schedule_poll();
  }

  if (config.manager) {
    window.addEventListener('bo:open-messenger', async (event) => {
      const customerId = Number(event.detail?.customerId);
      if (!customerId) return;
      event.preventDefault();
      if (!open) await showPopup();
      let item = threads.find((entry) => Number(entry.customer_id) === customerId);
      if (!item) {
        try {
          await loadPopupDirectory();
          item = popupCustomers.find((entry) => Number(entry.customer_id) === customerId);
        } catch (_) {}
      }
      await selectPopupCustomer(item || { id: 0, customer_id: customerId, name: event.detail.customerName || 'Customer' });
      if (event.detail.orderRef) {
        const ref = event.detail.orderRef;
        orderRefDrafts.set(customerId, { ...ref, customer_name: ref.customer_name || event.detail.customerName || 'Customer' });
        if (customer === customerId) renderOrderRef(compose);
      }
      if (!compose.hidden) body.focus({ preventScroll: true });
    });
  }

  launch.setAttribute('aria-expanded', 'false');
  launch.addEventListener('click', (event) => {
    if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    if (open) hidePopup();
    else {
      showPopup();
      fullLink.focus({ preventScroll: true });
    }
  });
  function dismissPopup() {
    hidePopup();
    launch.focus({ preventScroll: true });
  }
  find('[data-bo-messenger-minimize]').addEventListener('click', dismissPopup);
  find('[data-bo-messenger-close]').addEventListener('click', dismissPopup);
  panel.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') dismissPopup();
  });
  document.querySelectorAll('[data-bo-messenger-open]').forEach((link) => {
    link.addEventListener('click', (event) => {
      if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || root.hidden) return;
      event.preventDefault();
      showPopup();
      fullLink.focus({ preventScroll: true });
    });
  });
  panel.addEventListener('focusin', () => {
    if (!interacted && open) {
      interacted = true;
      markRead(thread, customer, latest);
    }
  });
  panel.addEventListener('click', () => {
    if (!interacted && open) {
      interacted = true;
      markRead(thread, customer, latest);
    }
  });

  function clientId(form) {
    if (!pendingIds.has(form)) {
      const id = globalThis.crypto?.randomUUID?.() || 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
        const r = Math.random() * 16 | 0;
        return (c === 'x' ? r : (r & 3 | 8)).toString(16);
      });
      pendingIds.set(form, id);
    }
    return pendingIds.get(form);
  }

  function setupAttachments(form) {
    const control = form.querySelector('[data-bo-attachment-control]');
    const input = control.querySelector('input[type="file"]');
    const button = control.querySelector('[data-bo-attach]');
    const tray = form.querySelector('[data-bo-attachment-preview]');
    const feedback = form.querySelector('[data-bo-message-status], [data-bo-messenger-status]');
    const key = () => form === compose ? customer : form;
    const files = () => attachmentDrafts.get(key()) || [];
    let previewUrls = [];
    const sizeLabel = (bytes) => bytes >= 1048576 ? (bytes / 1048576).toFixed(1) + ' MB' : Math.ceil(bytes / 1024) + ' KB';

    function render() {
      previewUrls.forEach((url) => URL.revokeObjectURL(url));
      previewUrls = [];
      const pending = files();
      tray.hidden = !pending.length;
      tray.replaceChildren(...pending.map((file, index) => {
        const chip = document.createElement('div');
        chip.className = 'bo-message-file-preview';
        if (file.type.startsWith('image/')) {
          const thumbnail = document.createElement('img');
          thumbnail.alt = '';
          thumbnail.src = URL.createObjectURL(file);
          previewUrls.push(thumbnail.src);
          chip.append(thumbnail);
        }
        const name = document.createElement('span');
        name.textContent = file.name + ' · ' + sizeLabel(file.size);
        const remove = document.createElement('button');
        remove.type = 'button';
        remove.textContent = '×';
        remove.setAttribute('aria-label', 'Remove ' + file.name);
        remove.addEventListener('click', () => {
          if (form.dataset.sending) return;
          attachmentDrafts.set(key(), files().filter((_, position) => position !== index));
          pendingIds.delete(form);
          render();
          button.focus();
        });
        chip.append(name, remove);
        return chip;
      }));
    }

    function add(incoming) {
      if (form.dataset.sending || bakery_ordering_message_edits.has(form)) return;
      const pending = [...files()];
      const errors = new Set();
      incoming.forEach((file) => {
        if (pending.length >= Number(control.dataset.maxCount)) {
          errors.add('Attach up to ' + control.dataset.maxCount + ' files.');
        } else if (!/\.(png|jpe?g|webp|gif|pdf)$/i.test(file.name)) {
          errors.add('Choose a PNG, JPEG, WebP, GIF, or PDF file.');
        } else if (!file.size || file.size > Number(control.dataset.maxBytes)) {
          errors.add('Choose a file under ' + sizeLabel(Number(control.dataset.maxBytes)) + '.');
        } else {
          pending.push(file);
        }
      });
      if (pending.length !== files().length) pendingIds.delete(form);
      attachmentDrafts.set(key(), pending);
      feedback.textContent = [...errors].join(' ');
      render();
    }

    input.closest('label').classList.add('bo-message-file-input-enhanced');
    button.hidden = false;
    button.addEventListener('click', () => { if (!form.dataset.sending) input.click(); });
    input.addEventListener('change', () => {
      add(Array.from(input.files));
      input.value = '';
    });
    form.addEventListener('paste', (event) => {
      const pasted = Array.from(event.clipboardData?.files || []);
      if (!pasted.length) return;
      const text = event.clipboardData.getData('text/plain');
      if (!text) event.preventDefault();
      add(pasted);
    });
    form.addEventListener('dragover', (event) => {
      if (Array.from(event.dataTransfer?.types || []).includes('Files')) event.preventDefault();
    });
    form.addEventListener('drop', (event) => {
      const dropped = Array.from(event.dataTransfer?.files || []);
      if (!dropped.length) return;
      event.preventDefault();
      add(dropped);
    });
    attachmentPickers.set(form, { files, key, render });
  }

  const actionMenu = document.createElement('div');
  actionMenu.className = 'bo-message-action-menu';
  actionMenu.hidden = true;
  actionMenu.setAttribute('role', 'dialog');
  document.body.append(actionMenu);
  let activeTrigger;

  function closeMessageActions(restoreFocus = false) {
    if (actionMenu.querySelector('.bakery_ordering_emoji_picker:not([hidden])')) bakery_ordering_close_active_emoji?.();
    actionMenu.hidden = true;
    if (activeTrigger?.matches('[data-bakery_ordering_react], [data-bakery_ordering_more_actions]')) {
      activeTrigger.setAttribute('aria-expanded', 'false');
    }
    if (restoreFocus && activeTrigger?.isConnected) activeTrigger.focus({ preventScroll: true });
    activeTrigger = null;
  }

  function replyKey(form) {
    return form === compose ? customer : form;
  }

  function renderOrderRef(form) {
    const preview = form?.querySelector('[data-bo-order-ref-preview]');
    if (!preview) return;
    const field = form.querySelector('textarea');
    if (!field.dataset.defaultPlaceholder) field.dataset.defaultPlaceholder = field.placeholder;
    const ref = orderRefDrafts.get(replyKey(form));
    preview.hidden = !ref;
    field.placeholder = field.dataset.defaultPlaceholder;
    if (!ref) return;
    const card = ref.card || ref.order_card || ref;
    const number = card.order_number_display || '#' + (card.order_number || ref.id || ref.order_id);
    const label = card.label || 'Order ' + number;
    const tone = ['ok', 'warning', 'danger'].includes(card.status_tone || card.tone) ? (card.status_tone || card.tone) : 'ok';
    preview.dataset.tone = tone;
    const typeClass = orderTypeClass(card.type_label || ref.source);
    preview.classList.remove('is-type-weekly', 'is-type-standing', 'is-type-one-off', 'is-urgent');
    preview.classList.add(typeClass);
    preview.classList.toggle('is-urgent', /conflict|urgent/i.test(card.status_label || ''));
    preview.querySelector('[data-bo-order-ref-type]').classList.remove('is-type-weekly', 'is-type-standing', 'is-type-one-off');
    preview.querySelector('[data-bo-order-ref-type]').classList.add(typeClass);
    preview.querySelector('[data-bo-order-ref-customer]').textContent = card.customer_name || ref.customer_name || 'Customer';
    preview.querySelector('[data-bo-order-ref-label]').textContent = number;
    preview.querySelector('[data-bo-order-ref-type]').textContent = typeClass === 'is-type-one-off' ? 'One-off' : (card.type_label || ({ weekly: 'Weekly', standing: 'Standing' }[ref.source]));
    preview.querySelector('[data-bo-order-ref-status]').textContent = card.status_label || '';
    preview.querySelector('[data-bo-order-ref-date]').textContent = card.date_label || ref.date || '';
    preview.querySelector('[data-bo-order-ref-meta]').textContent = orderQuantitySummary(card);
    const open = preview.querySelector('[data-bo-order-ref-open]');
    open.hidden = true;
    open.removeAttribute('href');
    try {
      const url = new URL(card.url || ref.url || '', window.location.href);
      if ((card.url || ref.url) && ['http:', 'https:'].includes(url.protocol)) {
        open.href = url.href;
        open.hidden = false;
      }
    } catch (_) {}
    field.placeholder = 'Add a note about ' + label + '…';
  }

  document.addEventListener('click', (event) => {
    const remove = event.target.closest('[data-bo-order-ref-remove]');
    if (!remove) return;
    const form = remove.closest('form');
    orderRefDrafts.delete(replyKey(form));
    renderOrderRef(form);
    form.querySelector('textarea')?.focus();
  });

  function renderReply(form) {
    const preview = form.querySelector('[data-bo-reply-preview]');
    const reply = replyDrafts.get(replyKey(form));
    preview.hidden = !reply;
    if (!reply) return;
    preview.querySelector('[data-bo-reply-author]').textContent = 'Replying to ' + (reply.name || 'this message');
    preview.querySelector('[data-bo-reply-excerpt]').textContent = reply.excerpt;
  }

  function bakery_ordering_reply_to_message(article) {
    const isPopup = history.contains(article);
    const form = isPopup ? compose : document.querySelector('[data-bo-message-compose]');
    if (!form || article.hasAttribute('data-message-deleted')) return;
    bakery_ordering_restore_message_draft(form);
    const text = article.querySelector('.bo-message-body')?.textContent || 'Attachment';
    replyDrafts.set(replyKey(form), {
      id: Number(article.dataset.messageId),
      name: article.dataset.senderName,
      excerpt: Array.from(text).slice(0, 120).join('')
    });
    pendingIds.delete(form);
    closeMessageActions();
    renderReply(form);
    form.elements.body.focus({ preventScroll: true });
    form.querySelector('[data-bo-reply-preview]')?.scrollIntoView({ block: 'nearest' });
    if (isPopup) history.scrollTop = history.scrollHeight;
  }

  function applyDeleted(container, ids) {
    if (!container) return;
    ids.forEach((id) => {
      const article = container.querySelector('[data-message-id="' + Number(id) + '"]');
      if (article && !article.hasAttribute('data-message-deleted')) deletedMessage(article);
      container.querySelectorAll('[data-bo-quote-id="' + Number(id) + '"] > span').forEach((excerpt) => {
        excerpt.textContent = 'Message deleted';
      });
    });
    if (ids.length) groupMessages(container === history ? history : stream || container);
  }

  function applyHidden(container, ids) {
    if (!container || !ids.length) return;
    ids.forEach((id) => container.querySelector('[data-message-id="' + Number(id) + '"]')?.remove());
    groupMessages(container === history ? history : stream);
  }

  function bakery_ordering_edited_label() {
    const label = document.createElement('span');
    label.className = 'bakery-ordering-message-edited';
    label.textContent = 'Edited';
    return label;
  }

  function bakery_ordering_apply_message_edit(container, form, id, edit) {
    if (!container || !edit) return;
    const article = container.querySelector('[data-message-id="' + Number(id) + '"]');
    let body = article?.querySelector('.bo-message-body');
    if (!body && edit.body && article?.querySelector(':scope > .bo-message-order-card')) {
      const bubble = document.createElement('div');
      bubble.className = 'bo-inbox-bubble-text';
      body = document.createElement('span');
      body.className = 'bo-message-body';
      body.dataset.bakeryOrderingEditVersion = '0';
      bubble.append(body);
      article.querySelector(':scope > .bo-message-order-card').after(bubble);
    }
    if (body && Number(body.dataset.bakeryOrderingEditVersion || 0) < edit.version) {
      body.textContent = edit.body;
      body.dataset.bakeryOrderingEditVersion = edit.version;
      if (!body.nextElementSibling?.classList.contains('bakery-ordering-message-edited')) {
        body.after(bakery_ordering_edited_label());
      }
    }
    container.querySelectorAll('[data-bo-quote-id="' + Number(id) + '"]').forEach((quote) => {
      if (Number(quote.dataset.bakeryOrderingEditVersion || 0) >= edit.version) return;
      quote.querySelector('span').textContent = edit.excerpt;
      quote.dataset.bakeryOrderingEditVersion = edit.version;
    });
    const draft = form && replyDrafts.get(replyKey(form));
    if (draft?.id === Number(id) && (draft.editVersion || 0) < edit.version) {
      draft.excerpt = edit.excerpt;
      draft.editVersion = edit.version;
      renderReply(form);
    }
  }

  function bakery_ordering_restore_message_draft(form, focus = false) {
    const edit = bakery_ordering_message_edits.get(form);
    if (!edit) return;
    bakery_ordering_message_edits.delete(form);
    form.removeAttribute('data-bakery-ordering-editing');
    edit.banner.remove();
    edit.submit.textContent = edit.submitLabel;
    edit.submit.disabled = false;
    edit.feedback.textContent = edit.previousFeedback;
    const field = form.elements.body;
    field.value = edit.draft;
    field.readOnly = false;
    field.setSelectionRange(...edit.selection);
    fitMessageDraft(form);
    if (focus) field.focus({ preventScroll: true });
  }

  function bakery_ordering_edit_message(form, article, threadId, customerId) {
    if (form.dataset.sending) return;
    const existing = bakery_ordering_message_edits.get(form);
    const field = form.elements.body;
    const id = Number(article.dataset.messageId);
    closeMessageActions();
    if (existing?.id === id || existing?.saving) {
      field.focus({ preventScroll: true });
      return;
    }
    bakery_ordering_restore_message_draft(form);
    bakery_ordering_stop_typing(form);

    const message = article.querySelector('.bo-message-body');
    const submit = form.querySelector('button[type="submit"]');
    const feedback = form.querySelector('[data-bo-message-status], [data-bo-messenger-status]');
    const banner = document.createElement('div');
    banner.className = 'bo-message-reply-preview';
    const heading = document.createElement('strong');
    heading.className = 'bo-message-reply-context';
    heading.textContent = 'Editing message';
    heading.setAttribute('role', 'status');
    const cancel = document.createElement('button');
    cancel.type = 'button';
    cancel.textContent = 'Cancel';
    cancel.setAttribute('aria-label', 'Cancel edit');
    cancel.addEventListener('click', () => bakery_ordering_restore_message_draft(form, true));
    banner.append(heading, cancel);
    bakery_ordering_message_edits.set(form, {
      id, threadId, customerId, version: Number(message.dataset.bakeryOrderingEditVersion || 0),
      draft: field.value, selection: [field.selectionStart, field.selectionEnd, field.selectionDirection],
      submit, submitLabel: submit.textContent, feedback, previousFeedback: feedback.textContent, banner, cancel
    });

    form.setAttribute('data-bakery-ordering-editing', '');
    form.prepend(banner);
    submit.textContent = 'Save';
    feedback.textContent = '';
    field.value = message.textContent;
    fitMessageDraft(form);
    field.focus({ preventScroll: true });
    field.setSelectionRange(field.value.length, field.value.length);
  }

  async function bakery_ordering_save_message_edit(form, edit) {
    if (edit.saving) return;
    const field = form.elements.body;
    const text = field.value.trim();
    if (!text) {
      edit.feedback.textContent = 'Enter a message.';
      field.focus({ preventScroll: true });
      return;
    }
    edit.saving = field.readOnly = edit.cancel.disabled = edit.submit.disabled = true;
    edit.feedback.textContent = 'Saving…';
    try {
      const update = await request('edit', {
        message_id: edit.id, thread_id: edit.threadId, customer_id: edit.customerId,
        body: text, version: edit.version
      });
      if (Number(full?.dataset.thread) === edit.threadId) bakery_ordering_apply_message_edit(full, fullForm, edit.id, update);
      if (open && Number(thread) === edit.threadId) bakery_ordering_apply_message_edit(history, compose, edit.id, update);
      if (bakery_ordering_message_edits.get(form) === edit) {
        bakery_ordering_restore_message_draft(form, true);
      }
      bakery_ordering_schedule_poll(true);
    } catch (error) {
      if (bakery_ordering_message_edits.get(form) !== edit) return;
      edit.feedback.textContent = error.message;
      edit.saving = field.readOnly = edit.cancel.disabled = edit.submit.disabled = false;
      field.focus({ preventScroll: true });
    }
  }

  const bakery_ordering_reaction_pending = new Set();
  let bakery_ordering_reaction_version = 0;

  function bakery_ordering_apply_reactions(container, updates) {
    if (!container || !updates) return;
    container.querySelectorAll('[data-message-id]:not([data-message-deleted])').forEach((article) => {
      bakery_ordering_render_reactions(article, updates[article.dataset.messageId] || []);
    });
  }

  async function bakery_ordering_react(article, emoji) {
    const id = Number(article.dataset.messageId);
    if (bakery_ordering_reaction_pending.has(id)) return;
    const isPopup = history.contains(article);
    const feedback = isPopup ? status : full.querySelector('[data-bo-message-status]');
    const own = JSON.parse(article.getAttribute('data-bakery_ordering_reactions') || '[]').find((item) => item.mine);
    bakery_ordering_reaction_pending.add(id);
    try {
      const reactions = await request('react', {
        message_id: id, emoji: own?.emoji === emoji ? '' : emoji,
        thread_id: isPopup ? thread : full.dataset.thread,
        customer_id: isPopup ? customer : full.dataset.customer
      });
      [stream, history].filter(Boolean).forEach((container) => {
        const node = container.querySelector('[data-message-id="' + id + '"]:not([data-message-deleted])');
        if (node) bakery_ordering_render_reactions(node, reactions);
      });
    } catch (error) {
      if (feedback) feedback.textContent = error.message;
    } finally {
      bakery_ordering_reaction_version++;
      bakery_ordering_reaction_pending.delete(id);
    }
  }

  function bakery_ordering_show_reaction_menu(article, contextMenu) {
    const quick = document.createElement('div');
    quick.className = 'bakery_ordering_reaction_quick';
    quick.setAttribute('role', 'group');
    quick.setAttribute('aria-label', 'Quick reactions');
    const mine = JSON.parse(article.getAttribute('data-bakery_ordering_reactions') || '[]').find((item) => item.mine)?.emoji;
    ['👍', '❤️', '😂', '😮', '😢', '🙏'].forEach((emoji) => {
      const button = document.createElement('button');
      button.type = 'button';
      button.textContent = emoji;
      button.title = bakery_ordering_emoji_names.get(emoji);
      button.setAttribute('aria-label', button.title);
      button.setAttribute('aria-pressed', String(mine === emoji));
      button.addEventListener('click', () => {
        closeMessageActions(true);
        bakery_ordering_react(article, emoji);
      });
      quick.append(button);
    });
    quick.append(bakery_ordering_reaction_custom_field);
    bakery_ordering_custom_reaction = (emoji) => {
      closeMessageActions(true);
      bakery_ordering_react(article, emoji);
    };
    actionMenu.setAttribute('aria-label', contextMenu ? 'Message actions and reactions' : 'React to message');
    actionMenu.append(quick);
  }

  function openMessageActions(article, event) {
    if (article.hasAttribute('data-message-deleted')) return;
    const isPopup = history.contains(article);
    const form = isPopup ? compose : document.querySelector('[data-bo-message-compose]');
    if (!form) return;
    const id = Number(article.dataset.messageId);
    const chatThread = isPopup ? thread : Number(full.dataset.thread);
    const chatCustomer = isPopup ? customer : Number(full.dataset.customer);
    const feedback = form.querySelector('[data-bo-message-status], [data-bo-messenger-status]');
    const clickedMore = event.type === 'click' ? event.target.closest('[data-bakery_ordering_more_actions]') : null;
    const clickedReact = event.type === 'click' ? event.target.closest('[data-bakery_ordering_react]') : null;
    const showFullMenu = event.type !== 'click' || Boolean(clickedMore);
    const reactTrigger = article.querySelector('[data-bakery_ordering_react]');
    const moreTrigger = article.querySelector('[data-bakery_ordering_more_actions]');
    const trigger = clickedReact || clickedMore || moreTrigger || reactTrigger;
    if (event.type === 'click' && !actionMenu.hidden && activeTrigger === trigger) {
      closeMessageActions(true);
      return;
    }
    closeMessageActions();
    activeTrigger = trigger || article;
    if (trigger?.hasAttribute('aria-expanded')) trigger.setAttribute('aria-expanded', 'true');
    actionMenu.replaceChildren();
    if (reactTrigger) bakery_ordering_show_reaction_menu(article, showFullMenu);
    else actionMenu.setAttribute('aria-label', 'Message actions');
    if (showFullMenu) {
      const addAction = (text, handler, className = '') => {
        const button = document.createElement('button');
        button.type = 'button';
        button.textContent = text;
        button.className = className;
        button.addEventListener('click', handler);
        actionMenu.append(button);
      };
      addAction('Reply', () => bakery_ordering_reply_to_message(article));
      const deleteForEveryone = article.hasAttribute('data-can-delete');
      if (deleteForEveryone && article.querySelector('.bo-message-body')) {
        addAction('Edit', () => bakery_ordering_edit_message(form, article, chatThread, chatCustomer));
      }
      const deleteLabel = deleteForEveryone ? 'Delete for everyone' : 'Hide for me';
      addAction(deleteLabel, async () => {
        closeMessageActions(true);
        const prompt = deleteForEveryone
          ? 'Delete this message for everyone? Nobody in the conversation will be able to see it.'
          : 'Hide this message for you? Other people in the conversation will still see it.';
        if (!window.confirm(prompt)) return;
        try {
          const result = await request('delete', { message_id: id, thread_id: chatThread, customer_id: chatCustomer });
          if (result.hidden_for_me) {
            applyHidden(full, [id]);
            applyHidden(history, [id]);
          } else {
            applyDeleted(full, [id]);
            applyDeleted(history, [id]);
          }
          [form, isPopup ? document.querySelector('[data-bo-message-compose]') : compose].filter(Boolean).forEach((composer) => {
            if (replyDrafts.get(replyKey(composer))?.id === id) {
              replyDrafts.delete(replyKey(composer));
              renderReply(composer);
            }
          });
          form.elements.body.focus({ preventScroll: true });
        } catch (error) {
          feedback.textContent = error.message;
        }
      }, 'bakery-ordering-message-delete-action');
    }
    const anchor = activeTrigger.getBoundingClientRect();
    actionMenu.hidden = false;
    const defaultX = article.classList.contains('is-own') ? anchor.left - actionMenu.offsetWidth - 4 : anchor.right + 4;
    const x = event.type === 'contextmenu' && event.clientX ? event.clientX : defaultX;
    const quickRow = actionMenu.querySelector('.bakery_ordering_reaction_quick');
    const y = quickRow
      ? (anchor.top + anchor.bottom - quickRow.offsetHeight) / 2 - quickRow.offsetTop
      : (event.type === 'contextmenu' && event.clientY ? event.clientY : anchor.top);
    const toolbar = document.getElementById('wpadminbar')?.getBoundingClientRect().bottom ?? 0;
    actionMenu.style.left = Math.max(8, Math.min(x, document.documentElement.clientWidth - actionMenu.offsetWidth - 8)) + 'px';
    actionMenu.style.top = Math.max(8, toolbar + 8, Math.min(y, window.innerHeight - actionMenu.offsetHeight - 8)) + 'px';
    actionMenu.querySelector('button').focus({ preventScroll: true });
  }

  [stream, history].filter(Boolean).forEach((container) => {
    container.addEventListener('contextmenu', (event) => {
      const article = event.target.closest('[data-message-id]:not([data-message-deleted])');
      if (!article || event.target.closest('a')) return;
      event.preventDefault();
      openMessageActions(article, event);
    });
    container.addEventListener('keydown', (event) => {
      const article = event.target.closest('[data-message-id]:not([data-message-deleted])');
      if (article && (event.key === 'ContextMenu' || (event.shiftKey && event.key === 'F10'))) {
        event.preventDefault();
        openMessageActions(article, event);
      }
    });
    container.addEventListener('click', (event) => {
      const button = event.target.closest('[data-bakery_ordering_react], [data-bakery_ordering_more_actions]');
      if (button) openMessageActions(button.closest('[data-message-id]'), event);
    });
  });
  document.addEventListener('pointerdown', (event) => {
    const onTrigger = activeTrigger?.matches('[data-bakery_ordering_react], [data-bakery_ordering_more_actions]') && activeTrigger.contains(event.target);
    if (!actionMenu.hidden && !actionMenu.contains(event.target) && !onTrigger) closeMessageActions();
  });
  actionMenu.addEventListener('focusout', (event) => {
    // Some browsers blur a focused button before dispatching a click on another button.
    // Pointer dismissal is handled separately so a missing focus target cannot swallow Reply.
    if (event.relatedTarget && !actionMenu.contains(event.relatedTarget) && event.relatedTarget !== activeTrigger) closeMessageActions();
  });
  actionMenu.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
      event.preventDefault();
      closeMessageActions(true);
    }
  });

  async function send(form, values, statusNode, onSuccess) {
    if (form.dataset.sending) return;
    bakery_ordering_stop_typing(form);
    form.dataset.sending = '1';
    statusNode.textContent = 'Sending…';
    const button = form.querySelector('button[type="submit"]');
    const picker = attachmentPickers.get(form);
    const draftKey = picker.key();
    const data = new FormData();
    const quoteKey = replyKey(form);
    const reply = replyDrafts.get(quoteKey);
    if (reply) data.append('reply_to', reply.id);
    const orderRef = orderRefDrafts.get(quoteKey);
    if (orderRef) {
      data.append('order_ref_source', orderRef.source || '');
      data.append('order_ref_id', orderRef.id || orderRef.order_id || '');
      data.append('order_ref_date', orderRef.date || '');
    }
    Object.entries({ ...values, client_id: clientId(form) }).forEach(([name, value]) => data.append(name, value));
    picker.files().forEach((file) => data.append('attachments[]', file));
    const textarea = form.querySelector('textarea');
    textarea.readOnly = true;
    button.disabled = true;
    try {
      // Play inside the Send click or Enter gesture so Safari can authorize playback.
      bakery_ordering_play_message_sound(false);
      const result = await request('send', data);
      attachmentDrafts.delete(draftKey);
      replyDrafts.delete(quoteKey);
      if (orderRefDrafts.get(quoteKey) === orderRef) orderRefDrafts.delete(quoteKey);
      if (replyKey(form) === quoteKey) renderOrderRef(form);
      renderReply(form);
      picker.render();
      pendingIds.delete(form);
      statusNode.textContent = 'Sent';
      await onSuccess(result);
    } catch (error) {
      statusNode.textContent = error instanceof TypeError || error instanceof SyntaxError || error.message === 'Request failed' ? "Couldn't send — try again" : error.message;
    } finally {
      delete form.dataset.sending;
      button.disabled = false;
      textarea.readOnly = false;
    }
  }

  const bakery_ordering_emoji_categories = [
    ['Smileys & Faces', `
😀 Grinning face smile
😃 Happy face smile
😄 Smiling eyes laugh
😁 Beaming smile grin
😆 Squinting laugh
😅 Nervous laugh sweat
😂 Tears of joy funny
🤣 Rolling on the floor laughing
🙂 Slight smile
🙃 Upside-down face
😉 Winking face
😊 Smiling eyes blush thanks
😇 Halo angel
🥰 Smiling face with hearts love
😍 Heart eyes love
🤩 Star-struck excited
😘 Blowing a kiss
😋 Yummy delicious
😛 Tongue out
🤪 Zany silly face
🤗 Hugging face thanks
🤭 Hand over mouth giggle
🤫 Shushing face quiet
🤔 Thinking face question
🤐 Zipped mouth secret
🤨 Raised eyebrow
😐 Neutral face
😑 Expressionless face
🙄 Rolling eyes
😏 Smirking face
😬 Grimacing face awkward
😮 Surprised open mouth
😲 Astonished face
😴 Sleeping face
😪 Sleepy face
😌 Relieved face
😎 Sunglasses cool
🥳 Party face celebration
😕 Confused face
🙁 Frowning face
🥺 Pleading face please
😟 Worried face
😔 Pensive face sorry
😥 Sad relieved face sorry
😢 Crying face sad
😭 Loudly crying face
😤 Steam from nose frustrated
😡 Angry face
😳 Flushed face embarrassed
🤯 Exploding head amazed
😱 Screaming face shock
🥵 Hot face
🥶 Cold face
🤒 Thermometer sick
`],
    ['Bakery & Food', `
🥐 Croissant pastry
🥖 Baguette French bread
🍞 Bread loaf toast
🥯 Bagel bread
🥨 Pretzel snack
🫓 Flatbread pita
🥞 Pancakes breakfast
🧇 Waffle breakfast
🧁 Cupcake muffin frosting
🎂 Birthday cake candles
🍰 Shortcake slice dessert
🥧 Pie tart dessert
🍪 Cookie biscuit
🍩 Doughnut donut
🍫 Chocolate bar
🍬 Candy sweets
🍭 Lollipop candy
🍮 Custard flan pudding
🍦 Soft serve ice cream
🍨 Ice cream sundae
☕ Hot coffee tea espresso latte
🫖 Teapot tea
🍵 Green tea matcha
🥛 Glass of milk dairy
🧃 Juice box
🧋 Bubble tea boba
🍯 Honey pot
🧈 Butter dairy
🥚 Egg ingredient
🍳 Fried egg cooking
🧀 Cheese dairy
🍓 Strawberry berry
🫐 Blueberries berry
🍎 Red apple fruit
🍌 Banana fruit
🍋 Lemon citrus
🍊 Orange citrus
🍒 Cherries fruit
🍑 Peach fruit
🍇 Grapes fruit
🥑 Avocado
🌽 Corn
🥕 Carrot vegetable
🥪 Sandwich lunch
🍕 Pizza slice
🥗 Green salad
🧂 Salt seasoning
🌾 Wheat grain flour
`],
    ['Reactions & Symbols', `
👍 Thumbs up yes approval
👎 Thumbs down no
👌 OK hand
🙌 Raised hands celebration
👏 Clapping hands applause
🙏 Folded hands please thanks sorry
🤝 Handshake agreement
👋 Waving hand hello goodbye
✌️ Victory peace
🤞 Crossed fingers hope
💪 Flexed biceps strong
👀 Eyes looking
💯 Hundred points perfect
✅ Green check mark done yes confirmed
✔️ Check mark correct
☑️ Checked box complete
❌ Cross mark no cancel
⚠️ Warning caution attention
❗ Exclamation mark important
❓ Question mark help
➕ Plus add
➖ Minus remove
🔄 Refresh repeat
❤️ Red heart love
💚 Green heart love
💛 Yellow heart
💙 Blue heart
🤍 White heart
💕 Two hearts affection
💔 Broken heart
🎉 Party popper congratulations
🎊 Confetti ball celebration
🎈 Balloon party
🎁 Wrapped gift present
✨ Sparkles stars
⭐ Star favorite
🌟 Glowing star
🔥 Fire hot popular
💥 Collision bang
💡 Light bulb idea
💬 Speech bubble chat
💭 Thought bubble
🔔 Bell notification
📣 Megaphone announcement
☀️ Sun sunny
🌧️ Rain cloud
❄️ Snowflake cold
☃️ Snowman winter
`],
    ['Delivery & Work', `
📦 Package box order
🚚 Delivery truck shipping
🚛 Articulated truck freight delivery
🚐 Minibus van delivery
🚗 Car pickup
⛽ Fuel pump gas
📍 Round pin location
🗺️ World map directions route
🏪 Convenience store shop
🏠 House home
🏢 Office building
📅 Calendar date schedule
🗓️ Spiral calendar appointment
⏰ Alarm clock deadline reminder
🕒 Three o’clock time
⌚ Watch time
⏳ Hourglass waiting
💵 Dollar banknote cash money
💰 Money bag payment
💳 Credit card payment
🧾 Receipt invoice bill
📝 Memo note order
📋 Clipboard checklist
📌 Pushpin reminder
📎 Paperclip attachment
📁 Folder file
📄 Document page
✉️ Envelope email mail
📩 Incoming envelope message
📬 Open mailbox delivery
☎️ Telephone call
📱 Mobile phone
💻 Laptop computer
🖨️ Printer print
📷 Camera photo
🔍 Magnifying glass search
🔒 Lock closed secure
🔑 Key access
🛒 Shopping cart order
🛍️ Shopping bags
⚖️ Balance scale weigh
📏 Ruler measure
🌡️ Thermometer temperature
🧊 Ice cube cold
🧤 Gloves
`]
  ].map(([name, entries]) => [name, entries.trim().split('\n').map((line) => {
    const space = line.indexOf(' ');
    return [line.slice(0, space), line.slice(space + 1)];
  })]);
  const bakery_ordering_emoji_entries = bakery_ordering_emoji_categories.flatMap(([, entries]) => entries);
  const bakery_ordering_emoji_names = new Map(bakery_ordering_emoji_entries);
  const bakery_ordering_emoji_key = 'bakery_ordering_emoji_recent_' + config.user;
  let bakery_ordering_emoji_recent = [];
  let bakery_ordering_close_active_emoji = null;

  function bakery_ordering_read_emoji_recent() {
    try {
      const saved = JSON.parse(localStorage.getItem(bakery_ordering_emoji_key));
      if (Array.isArray(saved)) {
        bakery_ordering_emoji_recent = [...new Set(saved)].filter((emoji) => bakery_ordering_emoji_names.has(emoji)).slice(0, 16);
      }
    } catch (_) { /* Keep the in-memory history when storage is unavailable. */ }
  }

  function bakery_ordering_setup_emoji(form, index) {
    const draft = form.elements.body;
    const field = document.createElement('div');
    field.className = 'bakery_ordering_emoji_field';
    draft.before(field);
    field.append(draft);

    const trigger = document.createElement('button');
    trigger.type = 'button';
    trigger.className = 'bakery_ordering_emoji_trigger';
    trigger.title = 'Add emoji';
    trigger.setAttribute('aria-label', 'Add emoji');
    trigger.setAttribute('aria-haspopup', 'dialog');
    trigger.setAttribute('aria-expanded', 'false');
    trigger.innerHTML = '<svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><circle cx="12" cy="12" r="9"/><path d="M8 14c1.7 2.7 6.3 2.7 8 0M9 10h.01m6 0h.01" stroke-width="2"/></svg>';

    field.append(trigger);
    bakery_ordering_mount_emoji_picker(field, trigger, draft, index, (emoji, feedback) => {
      if (draft.readOnly) return false;
      const start = draft.selectionStart;
      const end = draft.selectionEnd;
      if (draft.value.length - (end - start) + emoji.length > draft.maxLength) {
        feedback.textContent = 'The message has reached its character limit.';
        return false;
      }
      draft.setRangeText(emoji, start, end, 'end');
      draft.dispatchEvent(new Event('input', { bubbles: true }));
      return () => {
        draft.focus({ preventScroll: true });
        draft.setSelectionRange(start + emoji.length, start + emoji.length);
      };
    });
  }

  function bakery_ordering_mount_emoji_picker(field, trigger, anchorElement, index, choose) {
    const picker = document.createElement('div');
    picker.id = 'bakery_ordering_emoji_picker_' + index;
    picker.className = 'bakery_ordering_emoji_picker';
    picker.hidden = true;
    picker.setAttribute('role', 'dialog');
    picker.setAttribute('aria-label', trigger.getAttribute('aria-label'));
    trigger.setAttribute('aria-controls', picker.id);
    field.append(picker);

    const search = document.createElement('input');
    search.type = 'search';
    search.placeholder = 'Search emojis';
    search.setAttribute('aria-label', 'Search emojis');
    search.autocomplete = 'off';
    const categories = document.createElement('div');
    categories.className = 'bakery_ordering_emoji_categories';
    categories.setAttribute('role', 'group');
    categories.setAttribute('aria-label', 'Emoji categories');
    const results = document.createElement('div');
    results.className = 'bakery_ordering_emoji_results';
    const feedback = document.createElement('div');
    feedback.className = 'bakery_ordering_emoji_feedback';
    feedback.setAttribute('role', 'status');
    picker.append(search, categories, results, feedback);

    let selected = 0;
    const tabs = bakery_ordering_emoji_categories.map(([name], category) => {
      const tab = document.createElement('button');
      tab.type = 'button';
      tab.textContent = name;
      tab.addEventListener('click', () => {
        selected = category;
        search.value = '';
        bakery_ordering_render_emoji();
      });
      categories.append(tab);
      return tab;
    });

    function bakery_ordering_render_emoji_group(entries, heading) {
      if (!entries.length) return;
      if (heading) {
        const label = document.createElement('strong');
        label.textContent = heading;
        results.append(label);
      }
      const grid = document.createElement('div');
      grid.className = 'bakery_ordering_emoji_grid';
      entries.forEach(([emoji, name]) => {
        const button = document.createElement('button');
        button.type = 'button';
        button.textContent = emoji;
        button.title = name;
        button.setAttribute('aria-label', name);
        button.setAttribute('data-bakery_ordering_emoji', emoji);
        grid.append(button);
      });
      results.append(grid);
    }

    function bakery_ordering_render_emoji() {
      const query = search.value.trim().toLowerCase();
      tabs.forEach((tab, category) => tab.setAttribute('aria-pressed', String(!query && selected === category)));
      results.replaceChildren();
      results.scrollTop = 0;
      const entries = query ? bakery_ordering_emoji_entries.filter(([emoji, name]) =>
        query.split(/\s+/).every((word) => (emoji + ' ' + name.toLowerCase()).includes(word))
      ) : bakery_ordering_emoji_categories[selected][1];
      if (!query) {
        bakery_ordering_render_emoji_group(bakery_ordering_emoji_recent.map((emoji) => [emoji, bakery_ordering_emoji_names.get(emoji)]), 'Recent');
      }
      bakery_ordering_render_emoji_group(entries, query ? '' : bakery_ordering_emoji_categories[selected][0]);
      feedback.textContent = entries.length ? '' : 'No matching emojis.';
    }

    const viewport = window.visualViewport;
    let frame;
    function bakery_ordering_position_emoji() {
      const anchor = anchorElement.getBoundingClientRect();
      if (!anchor.width || !anchor.height) {
        bakery_ordering_close_emoji();
        return;
      }
      const edge = 8;
      const viewportTop = viewport?.offsetTop ?? 0;
      const toolbarBottom = document.getElementById('wpadminbar')?.getBoundingClientRect().bottom ?? 0;
      const top = Math.max(viewportTop, toolbarBottom) + edge;
      const left = (viewport?.offsetLeft ?? 0) + edge;
      const right = left + (viewport?.width ?? document.documentElement.clientWidth) - 2 * edge;
      const bottom = viewportTop + (viewport?.height ?? document.documentElement.clientHeight) - edge;
      if (anchor.bottom <= top || anchor.top >= bottom) {
        bakery_ordering_close_emoji();
        return;
      }
      const width = Math.min(344, right - left);
      const above = Math.max(0, anchor.top - top - edge);
      const below = Math.max(0, bottom - anchor.bottom - edge);
      picker.style.width = width + 'px';
      picker.style.left = Math.max(left, Math.min(anchor.right - width, right - width)) + 'px';
      // Prefer above the input. At the top of a short viewport, use the larger space.
      const placeAbove = above >= 180 || above >= below;
      picker.style.maxHeight = Math.min(350, placeAbove ? above : below) + 'px';
      picker.style.top = (placeAbove ? anchor.top - edge - picker.offsetHeight : anchor.bottom + edge) + 'px';
    }

    function bakery_ordering_schedule_emoji_position(event) {
      if (event.target instanceof Node && picker.contains(event.target)) return;
      cancelAnimationFrame(frame);
      frame = requestAnimationFrame(bakery_ordering_position_emoji);
    }

    function bakery_ordering_close_emoji(restoreFocus = false) {
      picker.hidden = true;
      trigger.setAttribute('aria-expanded', 'false');
      bakery_ordering_close_active_emoji = null;
      cancelAnimationFrame(frame);
      window.removeEventListener('scroll', bakery_ordering_schedule_emoji_position, true);
      window.removeEventListener('resize', bakery_ordering_schedule_emoji_position);
      viewport?.removeEventListener('resize', bakery_ordering_schedule_emoji_position);
      viewport?.removeEventListener('scroll', bakery_ordering_schedule_emoji_position);
      if (restoreFocus) trigger.focus({ preventScroll: true });
    }

    trigger.addEventListener('click', () => {
      if (!picker.hidden) {
        bakery_ordering_close_emoji(true);
        return;
      }
      if (anchorElement.readOnly) return;
      bakery_ordering_close_active_emoji?.();
      bakery_ordering_read_emoji_recent();
      search.value = '';
      bakery_ordering_render_emoji();
      picker.hidden = false;
      trigger.setAttribute('aria-expanded', 'true');
      bakery_ordering_close_active_emoji = bakery_ordering_close_emoji;
      bakery_ordering_position_emoji();
      if (picker.hidden) return;
      window.addEventListener('scroll', bakery_ordering_schedule_emoji_position, true);
      window.addEventListener('resize', bakery_ordering_schedule_emoji_position);
      viewport?.addEventListener('resize', bakery_ordering_schedule_emoji_position);
      viewport?.addEventListener('scroll', bakery_ordering_schedule_emoji_position);
      search.focus({ preventScroll: true });
    });
    search.addEventListener('input', bakery_ordering_render_emoji);
    field.addEventListener('keydown', (event) => {
      if (event.key === 'Escape' && !picker.hidden) {
        event.preventDefault();
        event.stopPropagation();
        bakery_ordering_close_emoji(true);
      } else if (event.key === 'Enter' && event.target === search) {
        event.preventDefault();
      }
    });
    document.addEventListener('pointerdown', (event) => {
      if (!picker.hidden && !picker.contains(event.target) && !trigger.contains(event.target)) bakery_ordering_close_emoji();
    });
    field.addEventListener('focusout', (event) => {
      if (!picker.hidden && event.relatedTarget && !field.contains(event.relatedTarget)) bakery_ordering_close_emoji();
    });
    results.addEventListener('click', (event) => {
      const emoji = event.target.closest('[data-bakery_ordering_emoji]')?.getAttribute('data-bakery_ordering_emoji');
      if (!bakery_ordering_emoji_names.has(emoji)) return;
      const finish = choose(emoji, feedback);
      if (!finish) return;
      bakery_ordering_read_emoji_recent();
      bakery_ordering_emoji_recent = [emoji, ...bakery_ordering_emoji_recent.filter((item) => item !== emoji)].slice(0, 16);
      try {
        localStorage.setItem(bakery_ordering_emoji_key, JSON.stringify(bakery_ordering_emoji_recent));
      } catch (_) { /* Keep the in-memory history when storage is unavailable. */ }
      bakery_ordering_close_emoji();
      finish();
    });
  }

  const bakery_ordering_reaction_custom_field = document.createElement('div');
  const bakery_ordering_reaction_plus = document.createElement('button');
  bakery_ordering_reaction_plus.type = 'button';
  bakery_ordering_reaction_plus.textContent = '+';
  bakery_ordering_reaction_plus.title = 'Choose another emoji';
  bakery_ordering_reaction_plus.setAttribute('aria-label', 'Choose another emoji');
  bakery_ordering_reaction_plus.setAttribute('aria-haspopup', 'dialog');
  bakery_ordering_reaction_plus.setAttribute('aria-expanded', 'false');
  bakery_ordering_reaction_custom_field.append(bakery_ordering_reaction_plus);
  let bakery_ordering_custom_reaction;
  bakery_ordering_mount_emoji_picker(
    bakery_ordering_reaction_custom_field, bakery_ordering_reaction_plus, actionMenu, 'reaction',
    (emoji) => () => bakery_ordering_custom_reaction(emoji)
  );

  // A failed retry keeps its ID unless the draft changes.
  document.querySelectorAll('[data-bo-messenger-compose], [data-bo-message-compose]').forEach((form, index) => {
    bakery_ordering_setup_emoji(form, index);
    setupAttachments(form);
    form.querySelector('[data-bo-reply-cancel]').addEventListener('click', () => {
      replyDrafts.delete(replyKey(form));
      pendingIds.delete(form);
      renderReply(form);
      form.elements.body.focus({ preventScroll: true });
    });
    const draft = form.elements.body;
    draft.addEventListener('input', () => {
      fitMessageDraft(form);
      if (bakery_ordering_message_edits.has(form)) return;
      pendingIds.delete(form);
      bakery_ordering_track_typing(form);
    });
    draft.addEventListener('keydown', (event) => {
      const edit = bakery_ordering_message_edits.get(form);
      if (event.key === 'Escape' && !event.isComposing && edit &&
          !form.querySelector('.bakery_ordering_emoji_picker:not([hidden])')) {
        event.preventDefault();
        event.stopPropagation();
        if (!edit.saving) bakery_ordering_restore_message_draft(form, true);
        return;
      }
      // Safari can report the IME confirmation key after composition has ended.
      if (event.key !== 'Enter' || event.shiftKey || event.altKey || event.ctrlKey || event.metaKey ||
          event.isComposing || event.keyCode === 229) return;
      event.preventDefault();
      if (!event.repeat && !form.dataset.sending) form.requestSubmit();
    });
  });
  function fitMessageDraft(form) {
    const field = form.elements.body;
    field.style.height = 'auto';
    field.style.height = Math.min(form === compose ? 108 : 118, field.scrollHeight + 2) + 'px';
  }

  compose.addEventListener('submit', (event) => {
    event.preventDefault();
    const edit = bakery_ordering_message_edits.get(compose);
    if (edit) {
      bakery_ordering_save_message_edit(compose, edit);
      return;
    }
    const text = body.value.trim();
    if (config.manager && !customer) return;
    if (!text && !attachmentPickers.get(compose).files().length && !orderRefDrafts.has(replyKey(compose))) {
      status.textContent = 'Enter a message or attach a file.';
      return;
    }
    const id = thread;
    const customerId = customer;
    const previouslyLoaded = latest;
    send(compose, { body: text, thread_id: id, customer_id: customerId }, status, async (result) => {
      drafts.delete(customerId);
      if (config.manager && (customer !== customerId || !popupPicker.hidden)) {
        loadThreads().catch(() => {});
        return;
      }
      body.value = '';
      fitMessageDraft(compose);
      thread = result.thread;
      if (config.manager) {
        fullLink.href = config.fullUrl + '&thread=' + thread;
        draftCustomer = null;
        loadThreads().catch(() => {});
      }
      appendMessage(history, result.message);
      if (full && (!config.manager || Number(full.dataset.thread) === Number(result.thread))) {
        full.dataset.thread = result.thread;
        appendMessage(full.querySelector('[data-bo-message-history]'), result.message);
      }
      latest = Math.max(latest, result.message.id);
      history.scrollTop = history.scrollHeight;
      await markRead(thread, customer, previouslyLoaded);
    });
  });

  const fullForm = document.querySelector('[data-bo-message-compose]');
  if (fullForm && full) {
    const fullHistory = full.querySelector('[data-bo-message-history]');
    const fullStatus = fullForm.querySelector('[data-bo-message-status]');
    fullForm.addEventListener('submit', (event) => {
      event.preventDefault();
      const edit = bakery_ordering_message_edits.get(fullForm);
      if (edit) {
        bakery_ordering_save_message_edit(fullForm, edit);
        return;
      }
      const text = fullForm.elements.body.value.trim();
      if (!text && !attachmentPickers.get(fullForm).files().length && !orderRefDrafts.has(replyKey(fullForm))) {
        fullStatus.textContent = 'Enter a message or attach a file.';
        return;
      }
      send(fullForm, { body: text, thread_id: full.dataset.thread, customer_id: full.dataset.customer }, fullStatus, async (result) => {
        fullForm.elements.body.value = '';
        fitMessageDraft(fullForm);
        full.dataset.thread = result.thread;
        fullForm.elements.thread_id.value = result.thread;
        const previouslyLoaded = Number([...fullHistory.querySelectorAll('[data-message-id]')].at(-1)?.dataset.messageId || 0);
        appendMessage(fullHistory, result.message);
        await markRead(result.thread, full.dataset.customer, previouslyLoaded);
      });
    });
  }
  const older = document.querySelector('[data-bo-load-older]');
  if (older && full) {
    older.addEventListener('click', async (event) => {
      event.preventDefault();
      const before = Number(new URL(older.href).searchParams.get('before_id') || 0);
      try {
        const data = await request('thread', { thread_id: full.dataset.thread, customer_id: full.dataset.customer, before_id: before });
        const previousHeight = stream.scrollHeight;
        const previousTop = stream.scrollTop;
        full.querySelector('[data-bo-message-history]').prepend(...data.messages.filter((message) => !message.hidden_for_me).map(tabBubble));
        groupMessages();

        stream.scrollTop = previousTop + stream.scrollHeight - previousHeight;
        if (!data.has_more) older.remove();
        else {
          const next = new URL(older.href);
          next.searchParams.set('before_id', data.before_id);
          older.href = next.toString();
        }
      } catch (_) { older.textContent = 'Try loading older messages again'; }
    });
  }

  function claim(id, suffix = '-popup') {
    try {
      const key = storageKey + suffix;
      if (Number(localStorage.getItem(key) || 0) >= id) return false;
      localStorage.setItem(key, String(id));
    } catch (_) {}
    return true;
  }

  async function refreshFull() {
    if (!full || !stream?.getClientRects().length) return;
    const data = await request('thread', { thread_id: full.dataset.thread, customer_id: full.dataset.customer });
    full.dataset.thread = data.thread;
    const container = full.querySelector('[data-bo-message-history]');
    data.messages.forEach((message) => appendMessage(container, message));

    if (document.hasFocus()) await markRead(data.thread, full.dataset.customer, data.messages.at(-1)?.id || 0);
  }

  async function poll() {
    if (polling) return;
    if (document.visibilityState !== 'visible' || root.hidden) {
      bakery_ordering_schedule_poll();
      return;
    }
    polling = true;
    try {
      const reactionVersion = bakery_ordering_reaction_version;
      const views = bakery_ordering_visible_threads();
      const data = await request('poll', {
        since_id: last, revision, receipt_thread: full?.dataset.thread || 0, receipt_popup: open ? thread : 0,
        typing_full: views.full, typing_popup: views.popup,
        typing_rail: config.manager && views.popup ? threads.map((item) => item.id).join(',') : ''
      });
      const now = Date.now();
      const visible = bakery_ordering_visible_threads();
      bakery_ordering_typing_snapshot = visible.full || visible.popup ? data.typing || {} : {};
      Object.values(bakery_ordering_typing_snapshot).forEach((state) => { state.expires = now + state.seconds * 1000; });
      if (data.incoming) bakery_ordering_clear_typing_for_message(data.incoming.thread, data.incoming.message);

      if (data.unread !== undefined) updateUnread(data.unread);
      if (data.threads) renderThreads(data.threads);
      applyDeleted(full, data.deleted?.[full?.dataset.thread] || []);
      if (open) applyDeleted(history, data.deleted?.[thread] || []);
      applyHidden(full, data.hidden?.[full?.dataset.thread] || []);
      if (open) applyHidden(history, data.hidden?.[thread] || []);
      const fullId = Number(full?.dataset.thread || 0);
      const changedReceipts = new Set();
      Object.entries(data.receipts || {}).forEach(([id, cursor]) => {
        if (readCursors.get(Number(id)) !== cursor) changedReceipts.add(Number(id));

      });
      const incoming = data.incoming;
      if (incoming) {
        const incomingId = Number(incoming.message.id);
        if (!bakery_ordering_messages_muted && bakery_ordering_message_audio?.state === 'running' && document.visibilityState === 'visible' &&
            !incoming.message.hidden_for_me && incomingId > bakery_ordering_last_audible_message) {
          bakery_ordering_last_audible_message = incomingId;
          if (claim(incomingId, '-sound')) bakery_ordering_play_message_sound(true);
        } else if (incomingId > bakery_ordering_last_audible_message) {
          bakery_ordering_last_audible_message = incomingId;
        }
        const exactFull = full && stream?.getClientRects().length && (!config.manager || Number(full.dataset.thread) === Number(incoming.thread));
        if (exactFull) {
          await refreshFull();
        } else if (!inboxShell && !bakery_ordering_message_edits.has(compose) &&
            document.visibilityState === 'visible' && claim(incoming.message.id)) {
          announce.textContent = 'New message from ' + incoming.message.name;
          showPopup(incoming.thread, data.threads?.find((item) => Number(item.id) === Number(incoming.thread))?.customer_id || 0, false);
        }
      }
      if (fullId && changedReceipts.has(fullId)) await refreshFull();
      if (open && (changedReceipts.has(Number(thread)) || (incoming && (!config.manager || Number(thread) === Number(incoming.thread))))) await loadPopup(interacted || document.hasFocus(), true);
      Object.entries(data.edits?.[full?.dataset.thread] || {}).forEach(([id, edit]) => bakery_ordering_apply_message_edit(full, fullForm, id, edit));
      if (open) {
        Object.entries(data.edits?.[thread] || {}).forEach(([id, edit]) => bakery_ordering_apply_message_edit(history, compose, id, edit));
      }
      Object.entries(data.receipts || {}).forEach(([id, cursor]) => readCursors.set(Number(id), cursor));
      last = data.last_id;
      // Keep the old revision if this snapshot may predate a local reaction write.
      if (!data.reactions || (!bakery_ordering_reaction_pending.size && reactionVersion === bakery_ordering_reaction_version)) {
        bakery_ordering_apply_reactions(stream, data.reactions?.[full?.dataset.thread]);
        if (open) bakery_ordering_apply_reactions(history, data.reactions?.[thread]);
        revision = data.revision;
      }
      failures = 0;
    } catch (_) {
      failures++;
    } finally {
      polling = false;
      bakery_ordering_render_typing();
      const immediate = pollAgain && document.visibilityState === 'visible' && !root.hidden;
      pollAgain = false;
      bakery_ordering_schedule_poll(immediate);
    }
  }

  window.addEventListener('storage', (event) => {
    if (event.key === storageKey + '-read' && event.newValue) {
      try { updateUnread(JSON.parse(event.newValue).count); } catch (_) {}
    } else if (event.key === muteStorageKey) {
      bakery_ordering_set_muted(event.newValue === '1', false);
    }
  });
  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState !== 'visible') {
      clearTimeout(timer);
      timer = undefined;
      pollAgain = false;
      bakery_ordering_stop_typing();
      bakery_ordering_typing_snapshot = {};
      bakery_ordering_render_typing();
      return;
    }
    if (!polling && !root.hidden) {
      clearTimeout(timer);
      timer = undefined;
      poll();
    } else {
      bakery_ordering_schedule_poll(true);
    }
  });
  window.addEventListener('focus', () => {
    const views = bakery_ordering_visible_threads();
    if ((views.full || views.popup) && !polling) bakery_ordering_schedule_poll(true);
    if (full) refreshFull().catch(() => {});
  });
  // Native cart dialogs and workspace drawers take precedence.
  const syncLayers = () => {
    const blocked = !!document.querySelector('dialog.bo-cart-drawer[open], [data-bo-drawer], dialog[data-standing-drawer][open]');
    const wasHidden = root.hidden;
    root.hidden = blocked;
    if (blocked && !wasHidden) {
      bakery_ordering_stop_typing();
      bakery_ordering_typing_snapshot = {};
      bakery_ordering_render_typing();
      bakery_ordering_schedule_poll();
    }
    if (blocked && open) hidePopup();
    if (wasHidden && !blocked && document.visibilityState === 'visible') {
      clearTimeout(timer);
      poll();
    }
  };
  new MutationObserver(syncLayers).observe(document.body, { subtree: true, childList: true, attributes: true, attributeFilter: ['open'] });
  syncLayers();
  updateUnread(unread);
  if (full) refreshFull().catch(() => {});
  bakery_ordering_schedule_poll(document.visibilityState === 'visible');
})();
