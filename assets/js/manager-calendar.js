(() => {
  let bindings;
  let saving = false;
  let navigation;
  let hideSunday = false;
  try { hideSunday = localStorage.getItem('bo_calendar_hide_sunday') === '1'; } catch (_) {}
  const validFilters = ['all', 'attention', 'weekly', 'standing'];
  const urlFilter = new URLSearchParams(window.location.search).get('filter');
  let calendarFilter = validFilters.includes(urlFilter) ? urlFilter : 'all';
  let calendarLocation = window.location.pathname + window.location.search;
  document.addEventListener('click', (event) => {
    const link = event.target.closest('[data-bo-open-chat]');
    if (!link || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    const detail = { customerId: Number(link.dataset.boCustomerId), customerName: link.dataset.boCustomerName };
    if (link.dataset.boOrderSource && Number(link.dataset.boOrderId) > 0) {
      let orderUrl;
      if (/^\d{4}-\d{2}-\d{2}$/.test(link.dataset.boOrderDate || '')) {
        orderUrl = new URL(window.location.href);
        orderUrl.searchParams.set('month', link.dataset.boOrderDate.slice(0, 7));
        orderUrl.searchParams.set('day', link.dataset.boOrderDate);
        orderUrl.hash = 'bo-manager-calendar-day';
      }
      detail.orderRef = {
        source: link.dataset.boOrderSource,
        order_id: Number(link.dataset.boOrderId),
        order_number: link.dataset.boOrderNumber || link.dataset.boOrderId,
        order_number_display: '#' + (link.dataset.boOrderNumber || link.dataset.boOrderId),
        url: orderUrl?.href || '',
        delivery_date: link.dataset.boOrderDate,
        date: link.dataset.boOrderDate,
        label: link.dataset.boOrderLabel,
        date_label: link.dataset.boOrderDateLabel,
        status_label: link.dataset.boOrderStatus,
        tone: link.dataset.boOrderTone,
        summary: link.dataset.boOrderSummary
      };
    }
    const openChat = new CustomEvent('bo:open-messenger', {
      cancelable: true,
      detail
    });
    window.dispatchEvent(openChat);
    if (openChat.defaultPrevented) {
      event.preventDefault();
      link.closest('.bo-latest-order-preview')?.dispatchEvent(new Event('bo:calendar-hide-preview'));
      const dialog = link.closest('.bo-calendar-day-dialog');
      if (dialog?.open) dialog.close();
    } else if (link.tagName === 'BUTTON' && link.dataset.boFallbackUrl) {
      event.preventDefault();
      window.location.assign(link.dataset.boFallbackUrl);
    }
  });
  const pendingMoves = new Map();
  let moveRequests = 0;
  const formActionUrl = (form) => form?.getAttribute('action') || '';
  const toastStack = () => document.querySelector('[data-bo-calendar-toasts]');
  const placeToasts = () => {
    const stack = toastStack();
    const dialog = document.querySelector('.bo-calendar-day-dialog');
    if (stack) (dialog?.open ? dialog : document.body).appendChild(stack);
  };
  const replaceDayContent = (dialog, content) => {
    const stack = toastStack();
    if (stack && dialog.contains(stack)) document.body.appendChild(stack);
    dialog.replaceChildren(content.content.cloneNode(true));
    if (dialog.open) placeToasts();
  };
  const moveEndpoint = (action, token, nonceName) => {
    const form = document.querySelector('[data-bo-calendar-move-form]');
    return { url: formActionUrl(form), data: new URLSearchParams({
      action, undo_token: token, _wpnonce: form.elements[nonceName].value, background: '1'
    }) };
  };
  const dateLabel = (date) => new Intl.DateTimeFormat(undefined, { weekday: 'long', month: 'short', day: 'numeric' }).format(new Date(date + 'T12:00:00'));
  const isoCalendarDate = (date) => [
    date.getFullYear(), String(date.getMonth() + 1).padStart(2, '0'), String(date.getDate()).padStart(2, '0')
  ].join('-');
  const renderCalendarPicker = (popover, month, current, minimum, changeMonth, pickDate) => {
    popover.replaceChildren();
    const header = document.createElement('div');
    header.className = 'bo-date-popover-header';
    const monthButton = (text, label, delta) => {
      const button = document.createElement('button');
      button.type = 'button';
      button.textContent = text;
      button.setAttribute('aria-label', label);
      button.setAttribute(delta < 0 ? 'data-prev-month' : 'data-next-month', '');
      button.addEventListener('click', () => {
        changeMonth(new Date(month.getFullYear(), month.getMonth() + delta, 1, 12));
        popover.querySelector(delta < 0 ? '[data-prev-month]' : '[data-next-month]')?.focus();
      });
      return button;
    };
    const title = document.createElement('strong');
    title.textContent = new Intl.DateTimeFormat(undefined, { month: 'short', year: 'numeric' }).format(month);
    header.append(monthButton('‹', 'Previous month', -1), title, monthButton('›', 'Next month', 1));
    const grid = document.createElement('div');
    grid.className = 'bo-date-popover-grid';
    ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'].forEach((name) => {
      const label = document.createElement('span');
      label.textContent = name;
      grid.append(label);
    });
    for (let i = 0; i < month.getDay(); i++) grid.append(document.createElement('span'));
    const days = new Date(month.getFullYear(), month.getMonth() + 1, 0).getDate();
    for (let day = 1; day <= days; day++) {
      const date = isoCalendarDate(new Date(month.getFullYear(), month.getMonth(), day, 12));
      const button = document.createElement('button');
      button.type = 'button';
      button.textContent = day;
      button.setAttribute('aria-label', dateLabel(date));
      button.disabled = Boolean(minimum && date < minimum);
      if (date === current) {
        button.classList.add('is-selected');
        button.setAttribute('aria-current', 'date');
      }
      if (date === minimum) button.classList.add('is-today');
      button.addEventListener('click', () => pickDate(date));
      grid.append(button);
    }
    popover.append(header, grid);
  };
  const flashToast = (message) => {
    const toast = document.createElement('div');
    toast.className = 'bo-calendar-toast';
    toast.textContent = message;
    toastStack()?.appendChild(toast);
    window.setTimeout(() => toast.remove(), 4000);
  };
  const notifyMove = async (token) => {
    const entry = pendingMoves.get(token);
    if (!entry || entry.busy) return;
    entry.busy = true;
    window.clearInterval(entry.timer);
    entry.button.disabled = true;
    entry.label.textContent = 'Notifying customer…';
    const request = moveEndpoint('bakery_ordering_calendar_move_notify', token, '_bo_notify_nonce');
    try {
      await postCalendarAction(request.url, request.data);
      pendingMoves.delete(token);
      entry.toast.remove();
    } catch (error) {
      entry.notifyFailures = (entry.notifyFailures || 0) + 1;
      if (error.status === 409 || entry.notifyFailures > 2) {
        pendingMoves.delete(token);
        entry.toast.remove();
        if (error.status !== 409) flashToast('Customer notification could not be confirmed. Check the delivery.');
        return;
      }
      entry.busy = false;
      entry.label.textContent = 'Notification pending. Retrying…';
      window.setTimeout(() => notifyMove(token), 5000);
    }
  };
  const addMoveToast = (result, customer, date) => {
    const token = result.undo_token;
    if (!token) {
      flashToast('Delivery moved. The server did not return an Undo token.');
      return;
    }
    const toast = document.createElement('div');
    toast.className = 'bo-calendar-toast';
    const label = document.createElement('span');
    const button = document.createElement('button');
    button.type = 'button';
    button.textContent = 'Undo';
    toast.append(label, button);
    toastStack()?.appendChild(toast);
    const deadline = Date.now() + 8000;
    const entry = { toast, label, button, busy: false };
    pendingMoves.set(token, entry);
    let lastSecond;
    const tick = () => {
      const seconds = Math.max(0, Math.ceil((deadline - Date.now()) / 1000));
      if (seconds === lastSecond) return;
      lastSecond = seconds;
      label.textContent = 'Moved ' + (result.customer_name || customer) + ' to ' + dateLabel(result.new_date || date) + '. Customer notified in ' + seconds + 's…';
      if (!seconds) notifyMove(token);
    };
    button.addEventListener('click', async () => {
      if (entry.busy) return;
      entry.busy = true;
      window.clearInterval(entry.timer);
      button.disabled = true;
      const request = moveEndpoint('bakery_ordering_calendar_move_undo', token, '_bo_undo_nonce');
      try {
        await postCalendarAction(request.url, request.data);
        pendingMoves.delete(token);
        toast.remove();
        flashToast('Move undone — customer was not notified.');
        try { await refreshOpenDay(document.querySelector('.bo-calendar-day-dialog')?.dataset.boDay); }
        catch { flashToast('Calendar could not refresh. Reload to see the latest changes.'); }
      } catch (error) {
        entry.busy = false;
        button.disabled = false;
        label.textContent = error.message || 'Undo failed. Please try again.';
        entry.timer = window.setInterval(() => notifyMove(token), 5000);
      }
    });
    entry.timer = window.setInterval(tick, 250);
    tick();
  };
  window.addEventListener('pagehide', () => {
    pendingMoves.forEach((entry, token) => {
      const request = moveEndpoint('bakery_ordering_calendar_move_notify', token, '_bo_notify_nonce');
      navigator.sendBeacon(request.url, request.data);
    });
  });
  const postCalendarAction = async (url, data) => {
    data.set('background', '1');
    const response = await fetch(url, { method: 'POST', body: data });
    const text = await response.text();
    let result;
    try {
      result = JSON.parse(text);
    } catch {
      const error = new Error('The server returned an unexpected response. Reload and try again.');
      error.status = response.status;
      throw error;
    }
    if (!response.ok || !result?.success) {
      const error = new Error(result?.data?.message || 'The action could not be saved.');
      error.status = response.status;
      throw error;
    }
    return result;
  };
  let duplicateOrder = null;
  let duplicateSaving = false;
  let duplicatePicker = null;
  const duplicateDialog = () => document.querySelector('.bo-calendar-duplicate-dialog');
  const closeDuplicatePicker = (focus = false) => {
    if (!duplicatePicker) return;
    duplicatePicker.remove();
    duplicatePicker = null;
    const button = duplicateDialog()?.querySelector('.bo-duplicate-date-btn');
    button?.setAttribute('aria-expanded', 'false');
    if (focus) button?.focus();
  };
  const updateDuplicateCustomer = (form) => {
    const different = form.elements.customer_choice.value === 'different';
    form.elements.different_customer_id.hidden = !different;
    form.elements.different_customer_id.required = different;
    form.querySelector('[data-bo-duplicate-customer-name]').hidden = different;
  };
  const duplicateWeekday = (date) => ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'][new Date(date + 'T12:00:00').getDay()];
  const setDuplicateWeekdays = (form, days) => {
    form.querySelectorAll('[name="weekdays[]"]').forEach((input) => { input.checked = days.includes(input.value); });
  };
  const updateDuplicateType = (form) => {
    const standing = form.elements.target_order_type.value === 'standing';
    form.querySelector('.bo-duplicate-standing-fields').hidden = !standing;
    form.querySelector('[data-bo-duplicate-date-caption]').textContent = standing ? 'Start date' : 'Delivery date';
  };
  const setDuplicateDate = (form, date) => {
    form.elements.target_date.value = date;
    form.querySelector('[data-bo-duplicate-date-label]').textContent = new Intl.DateTimeFormat('en-US', {
      weekday: 'short', month: 'short', day: 'numeric', year: 'numeric'
    }).format(new Date(date + 'T12:00:00'));
    if (duplicateOrder?.source !== 'standing' && !form.dataset.weekdaysEdited) {
      setDuplicateWeekdays(form, [duplicateWeekday(date)]);
    }
  };
  const openDuplicatePicker = (button) => {
    if (duplicatePicker) { closeDuplicatePicker(true); return; }
    const dialog = duplicateDialog();
    const form = button.closest('form');
    const current = form.elements.target_date.value;
    const initial = new Date(current + 'T12:00:00');
    let month = new Date(initial.getFullYear(), initial.getMonth(), 1, 12);
    const picker = document.createElement('div');
    duplicatePicker = picker;
    picker.className = 'bo-date-popover';
    picker.setAttribute('role', 'dialog');
    picker.setAttribute('aria-label', 'Choose delivery date');
    dialog.append(picker);
    button.setAttribute('aria-expanded', 'true');
    const position = () => {
      const bounds = dialog.getBoundingClientRect();
      const anchor = button.getBoundingClientRect();
      const box = picker.getBoundingClientRect();
      const left = Math.max(4, Math.min(anchor.left - bounds.left - dialog.clientLeft, dialog.clientWidth - box.width - 4));
      const below = anchor.bottom - bounds.top - dialog.clientTop + 6;
      const above = anchor.top - bounds.top - dialog.clientTop - box.height - 6;
      const top = below + box.height <= dialog.clientHeight - 4 ? below : above >= 4 ? above : Math.max(4, dialog.clientHeight - box.height - 4);
      picker.style.left = left + 'px';
      picker.style.top = top + 'px';
    };
    const render = () => {
      renderCalendarPicker(picker, month, current, '', (next) => { month = next; render(); }, (date) => {
        setDuplicateDate(form, date);
        closeDuplicatePicker(true);
      });
      position();
    };
    render();
    picker.querySelector('.is-selected')?.focus();
  };
  document.addEventListener('click', (event) => {
    const trigger = event.target.closest('.bo-calendar-duplicate-trigger');
    const dialog = duplicateDialog();
    if (!dialog) return;
    const form = dialog.querySelector('[data-bo-duplicate-form]');
    if (trigger) {
      event.preventDefault();
      if (duplicateSaving) return;
      trigger.closest('.bo-latest-order-preview')?.dispatchEvent(new Event('bo:calendar-hide-preview'));
      try { duplicateOrder = JSON.parse(trigger.dataset.duplicateOrder); }
      catch { flashToast('Could not open this order for duplication.'); return; }
      form.reset();
      delete form.dataset.weekdaysEdited;
      const sourceType = duplicateOrder.source === 'standing' ? 'standing' : duplicateOrder.source === 'weekly' ? 'weekly' : 'one_off';
      form.elements.target_order_type.value = sourceType;
      setDuplicateWeekdays(form, duplicateOrder.weekdays || []);
      if (sourceType === 'standing') form.elements.standing_name.value = duplicateOrder.label || '';
      updateDuplicateType(form);
      const same = form.querySelector('[value="same"]');
      same.disabled = !Number(duplicateOrder.customerId);
      form.elements.customer_choice.value = same.disabled ? 'different' : 'same';
      dialog.querySelector('[data-bo-duplicate-subtitle]').textContent =
        (duplicateOrder.customerName || 'Customer') + ' · #' + duplicateOrder.orderNumber;
      form.querySelector('[data-bo-duplicate-customer-name]').textContent = duplicateOrder.customerName || 'No linked customer';
      updateDuplicateCustomer(form);
      const date = new Date(duplicateOrder.sourceDate + 'T12:00:00');
      date.setDate(date.getDate() + 7);
      setDuplicateDate(form, isoCalendarDate(date));
      const error = form.querySelector('[data-bo-duplicate-error]');
      error.hidden = true;
      error.textContent = '';
      dialog.showModal();
      return;
    }
    if (!dialog.open) return;
    if (event.target.closest('.bo-duplicate-date-btn')) {
      openDuplicatePicker(event.target.closest('.bo-duplicate-date-btn'));
    } else if (event.target.closest('[data-bo-duplicate-close]') && !duplicateSaving) {
      dialog.close();
    } else if (duplicatePicker && !duplicatePicker.contains(event.target)) {
      closeDuplicatePicker();
    } else if (event.target === dialog && !duplicateSaving) {
      const bounds = dialog.getBoundingClientRect();
      if (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom) dialog.close();
    }
  });
  document.addEventListener('change', (event) => {
    if (event.target.matches('.bo-calendar-duplicate-dialog [name="customer_choice"]')) {
      updateDuplicateCustomer(event.target.closest('form'));
    }
    if (event.target.matches('.bo-calendar-duplicate-dialog [name="target_order_type"]')) {
      const form = event.target.closest('form');
      updateDuplicateType(form);
      if (form.elements.target_order_type.value === 'standing' && !form.querySelector('[name="weekdays[]"]:checked')) {
        setDuplicateWeekdays(form, [duplicateWeekday(form.elements.target_date.value)]);
      }
    }
    if (event.target.matches('.bo-calendar-duplicate-dialog [name="weekdays[]"]')) {
      event.target.closest('form').dataset.weekdaysEdited = '1';
    }
  });
  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && duplicatePicker) {
      event.preventDefault();
      event.stopPropagation();
      closeDuplicatePicker(true);
    }
  }, true);
  document.addEventListener('cancel', (event) => {
    if (!event.target.matches('.bo-calendar-duplicate-dialog')) return;
    if (duplicatePicker || duplicateSaving) {
      event.preventDefault();
      if (duplicatePicker) closeDuplicatePicker(true);
    }
  }, true);
  document.addEventListener('close', (event) => {
    if (event.target.matches('.bo-calendar-duplicate-dialog')) {
      closeDuplicatePicker();
      duplicateOrder = null;
    }
  }, true);
  window.addEventListener('resize', () => closeDuplicatePicker());
  document.addEventListener('submit', async (event) => {
    const form = event.target.closest('[data-bo-duplicate-form]');
    if (!form) return;
    event.preventDefault();
    if (!duplicateOrder || duplicateSaving) return;
    const customer = form.elements.customer_choice.value === 'same' ? duplicateOrder.customerId : form.elements.different_customer_id.value;
    const error = form.querySelector('[data-bo-duplicate-error]');
    if (!Number(customer)) {
      error.textContent = 'Choose a customer.';
      error.hidden = false;
      return;
    }
    const save = form.querySelector('[type="submit"]');
    const data = new URLSearchParams({
      action: 'bakery_ordering_calendar_duplicate_order', _wpnonce: form.dataset.nonce,
      source: duplicateOrder.source, order_id: duplicateOrder.orderId, source_date: duplicateOrder.sourceDate,
      target_customer_id: customer, target_date: form.elements.target_date.value,
      target_order_type: form.elements.target_order_type.value, standing_name: form.elements.standing_name.value
    });
    const weekdays = [...form.querySelectorAll('[name="weekdays[]"]:checked')];
    if (data.get('target_order_type') === 'standing' && !weekdays.length) {
      error.textContent = 'Choose at least one delivery weekday.';
      error.hidden = false;
      return;
    }
    weekdays.forEach((input) => data.append('weekdays[]', input.value));
    error.hidden = true;
    duplicateSaving = true;
    save.disabled = true;
    save.textContent = 'Duplicating…';
    try {
      await postCalendarAction(form.dataset.actionUrl, data);
      const date = data.get('target_date');
      const url = new URL(window.location.href);
      url.searchParams.set('month', date.slice(0, 7));
      url.searchParams.set('day', date);
      url.searchParams.set('week', date);
      url.searchParams.set('filter', 'all');
      url.hash = '';
      form.closest('dialog').close();
      flashToast('Order duplicated.');
      await navigate(url.href);
    } catch (failure) {
      error.textContent = failure.message || 'The order could not be duplicated.';
      error.hidden = false;
    } finally {
      duplicateSaving = false;
      save.disabled = false;
      save.textContent = 'Duplicate Order';
    }
  });
  let editPayload;
  let editSaving = false;
  const openEditOrderModal = (payload) => {
    const dialog = document.querySelector('.bo-calendar-edit-dialog');
    if (!dialog || !payload || editSaving) return;
    const form = dialog.querySelector('[data-bo-edit-form]');
    const list = form.querySelector('[data-bo-edit-items]');
    const error = form.querySelector('[data-bo-edit-error]');
    editPayload = payload;
    dialog.querySelector('[data-bo-edit-subtitle]').textContent =
      [payload.customer, payload.label, payload.delivery_date ? dateLabel(payload.delivery_date) : ''].filter(Boolean).join(' · ');
    form.reset();
    error.hidden = true;
    error.textContent = '';
    list.replaceChildren();
    (payload.items || []).forEach((item) => {
      const row = document.createElement('label');
      row.className = 'bo-calendar-edit-item';
      const description = document.createElement('span');
      const name = document.createElement('strong');
      name.textContent = item.name || item.key;
      const unit = document.createElement('small');
      unit.textContent = item.unit || '';
      description.append(name, unit);
      const quantity = document.createElement('input');
      quantity.type = 'number';
      quantity.min = '0';
      quantity.step = '1';
      quantity.required = true;
      quantity.value = item.quantity;
      quantity.dataset.boEditKey = item.key;
      quantity.setAttribute('aria-label', 'Quantity for ' + name.textContent);
      row.append(description, quantity);
      list.append(row);
    });
    if (!dialog.open) dialog.showModal();
    list.querySelector('input')?.focus();
  };
  window.bakeryOrderingOpenEditOrderModal = openEditOrderModal;
  document.addEventListener('click', (event) => {
    const trigger = event.target.closest('.bo-calendar-edit-trigger');
    if (trigger) {
      event.preventDefault();
      try { openEditOrderModal(JSON.parse(trigger.dataset.editOrder)); }
      catch { flashToast('Could not open this order for editing.'); }
      return;
    }
    const dialog = document.querySelector('.bo-calendar-edit-dialog');
    if (!dialog?.open || editSaving) return;
    if (event.target.closest('[data-bo-edit-close]')) {
      dialog.close();
    } else if (event.target === dialog) {
      const bounds = dialog.getBoundingClientRect();
      if (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom) dialog.close();
    }
  });
  document.addEventListener('cancel', (event) => {
    if (event.target.matches('.bo-calendar-edit-dialog') && editSaving) event.preventDefault();
  }, true);
  document.addEventListener('submit', async (event) => {
    const form = event.target.closest('[data-bo-edit-form]');
    if (!form) return;
    event.preventDefault();
    if (!editPayload || editSaving) return;
    const error = form.querySelector('[data-bo-edit-error]');
    const save = form.querySelector('[type="submit"]');
    const items = {};
    form.querySelectorAll('[data-bo-edit-key]').forEach((input) => { items[input.dataset.boEditKey] = Number(input.value); });
    if (!Object.values(items).some((qty) => qty > 0)) {
      error.textContent = 'Keep at least one item with a quantity greater than zero.';
      error.hidden = false;
      return;
    }
    const data = new URLSearchParams({
      action: 'bakery_ordering_calendar_edit_order', _wpnonce: form.dataset.nonce,
      source: editPayload.source, order_id: editPayload.order_id,
      delivery_date: editPayload.delivery_date || '', items: JSON.stringify(items),
      note: form.elements.note.value
    });
    error.hidden = true;
    editSaving = true;
    save.disabled = true;
    save.textContent = 'Saving…';
    try {
      await postCalendarAction(form.dataset.actionUrl, data);
      form.closest('dialog').close();
      flashToast('Order updated.');
      window.setTimeout(() => window.location.reload(), 800);
    } catch (failure) {
      error.textContent = failure.message || 'The order could not be updated.';
      error.hidden = false;
    } finally {
      editSaving = false;
      save.disabled = false;
      save.textContent = 'Save changes';
    }
  });
  const postCalendarMove = async (data, customer = '') => {
    if (pendingMoves.size + moveRequests >= 3) throw new Error('Wait for an active Undo to finish before moving another delivery.');
    const form = document.querySelector('[data-bo-calendar-move-form]');
    data.set('action', 'bakery_ordering_calendar_move');
    data.set('defer_notify', '1');
    ++moveRequests;
    try {
      const result = await postCalendarAction(formActionUrl(form), data);
      addMoveToast(result.data || {}, customer, data.get('new_date'));
      return result;
    } finally {
      --moveRequests;
    }
  };
  const weeklyApprovalData = (container) => {
    const fields = container.querySelector('[data-bo-approval-fields]');
    if (!fields) throw new Error('Approval details are unavailable. Reload the calendar.');
    const data = new URLSearchParams();
    fields.querySelectorAll('input[name]').forEach((input) => data.set(input.name, input.value));
    return data;
  };
  const refreshOpenDay = async (date) => {
    const response = await fetch(window.location.href, { cache: 'no-store' });
    if (!response.ok) throw new Error('The calendar could not be refreshed.');
    const page = new DOMParser().parseFromString(await response.text(), 'text/html');
    const next = page.querySelector('.bo-manager-calendar-layout');
    const current = document.querySelector('.bo-manager-calendar-layout');
    const dialog = document.querySelector('.bo-calendar-day-dialog');
    if (!next || !current) throw new Error('The calendar could not be refreshed.');
    const content = next.querySelector('template[data-bo-day-content="' + date + '"]');
    const scroll = current.querySelector('.bo-manager-calendar-scroll')?.scrollLeft || 0;
    current.replaceWith(next);
    const scroller = next.querySelector('.bo-manager-calendar-scroll');
    if (scroller) scroller.scrollLeft = scroll;
    if (dialog.open && content) {
      const previous = new Map([...dialog.querySelectorAll('.bo-day-card[data-bo-day-key]')].map((card) => [card.dataset.boDayKey, card.open]));
      const dialogScroll = dialog.scrollTop;
      replaceDayContent(dialog, content);
      dialog.querySelectorAll('.bo-day-card[data-bo-day-key]').forEach((card) => {
        if (previous.has(card.dataset.boDayKey)) card.open = previous.get(card.dataset.boDayKey);
      });
      dialog.scrollTop = dialogScroll;
    } else if (dialog.open) {
      dialog.close();
      placeToasts();
    }
    bindCalendar();
    if (dialog.open) dialog.querySelector('[data-bo-day-close]')?.focus();
  };
  const confirmClosedDate = (date) => new Promise((resolve) => {
    const dialog = document.querySelector('.bo-calendar-closed-dialog');
    if (!dialog?.showModal) { resolve(false); return; }
    dialog.querySelector('[data-bo-closed-question]').textContent = dateLabel(date) + ' is marked Closed — move anyway?';
    let accepted = false;
    const controller = new AbortController();
    dialog.querySelector('[data-bo-closed-confirm]').addEventListener('click', () => {
      accepted = true;
      dialog.close();
    }, { signal: controller.signal });
    dialog.querySelector('[data-bo-closed-cancel]').addEventListener('click', () => dialog.close(), { signal: controller.signal });
    dialog.addEventListener('close', () => {
      controller.abort();
      resolve(accepted);
    }, { once: true });
    dialog.showModal();
    dialog.querySelector('[data-bo-closed-cancel]').focus();
  });
  const navigate = async (url, push = true) => {
    if (saving) return;
    navigation?.abort();
    navigation = new AbortController();
    const request = navigation;
    try {
      const response = await fetch(url, { signal: request.signal, cache: 'no-store' });
      if (!response.ok) throw new Error('Calendar request failed');
      const page = new DOMParser().parseFromString(await response.text(), 'text/html');
      const next = page.querySelector('.bo-manager-calendar-layout');
      const current = document.querySelector('.bo-manager-calendar-layout');
      if (!next || !current) throw new Error('Calendar unavailable');
      current.replaceWith(next);
      if (push) window.history.pushState({ bakeryCalendar: true }, '', url);
      const filter = new URL(url, window.location.href).searchParams.get('filter');
      calendarFilter = validFilters.includes(filter) ? filter : 'all';
      calendarLocation = window.location.pathname + window.location.search;
      bindCalendar();
    } catch (error) {
      if (error.name !== 'AbortError') window.location.assign(url);
    }
  };
  window.addEventListener('popstate', () => {
    const location = window.location.pathname + window.location.search;
    if (location !== calendarLocation) navigate(window.location.href, false);
  });
  const bindSundayToggle = (signal) => {
    const layout = document.querySelector('.bo-manager-calendar-layout');
    const weekGrid = layout?.querySelector('.bo-calendar-week-grid');
    const button = document.querySelector('.bo-calendar-sunday-toggle');
    if (!layout || !button) return;
    const update = () => {
      layout.classList.toggle('is-hide-sunday', hideSunday);
      weekGrid?.classList.toggle('is-hide-sunday', hideSunday);
      button.setAttribute('aria-pressed', String(hideSunday));
      const count = Number(button.dataset.sundayOrders) || 0;
      button.textContent = hideSunday ? 'Show Sun' + (count ? ' (' + count + ')' : '') : 'Hide Sun';
    };
    update();
    button.addEventListener('click', () => {
      hideSunday = !hideSunday;
      try { localStorage.setItem('bo_calendar_hide_sunday', hideSunday ? '1' : '0'); } catch (_) {}
      update();
    }, { signal });
  };
  const bindCalendar = () => {
    bindings?.abort();
    bindings = new AbortController();
    const { signal } = bindings;
    bindSundayToggle(signal);
    bindPreviews(signal);
    bindDates(signal);
    bindDayActions(signal);
    bindFilters(signal);
    bindDrag(signal);
  };

  const bindDayActions = (signal) => {
    const dialog = document.querySelector('.bo-calendar-day-dialog');
    const moveForm = document.querySelector('[data-bo-calendar-move-form]');
    if (!dialog || !moveForm) return;
    const setPanel = (card, selector) => {
      card.querySelectorAll('.bo-day-inline-panel').forEach((panel) => { panel.hidden = !selector || !panel.matches(selector); });
      card.querySelectorAll('[data-bo-day-skip]').forEach((button) => {
        button.setAttribute('aria-expanded', String(selector === '[data-bo-day-skip-panel]'));
      });
    };
    const validateDate = async (card) => {
      const input = card.querySelector('[data-bo-day-new-date]');
      const warning = card.querySelector('[data-bo-day-warning]');
      const confirm = card.querySelector('[data-bo-day-move-confirm]');
      if (!input || !warning || !confirm) return false;
      const date = input.value;
      let message = '';
      if (!date || !input.validity.valid || date < (moveForm.dataset.today || '') || date === card.dataset.boDayDate) message = 'Choose a different date today or later.';
      if (!message) {
        const chosen = new Date(date + 'T12:00:00');
        const names = ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'];
        const blocked = JSON.parse(card.dataset.boWeekdayItems || '[]').filter((item) => {
          const allowed = item.days.map((day) => String(day).toLowerCase().trim());
          return !allowed.some((day) => day === names[chosen.getDay()] || day === names[chosen.getDay()].slice(0, 3) || day === String(chosen.getDay()) || (chosen.getDay() === 0 && day === '7'));
        });
        if (blocked.length) message = 'Unavailable on this weekday · ' + blocked.map((item) => item.name).join(', ') + '.';
        let cell = document.querySelector('[data-bo-calendar-drop="' + date + '"]');
        if (!cell) {
          confirm.disabled = true;
          try {
            const url = new URL(window.location.href);
            url.searchParams.set('month', date.slice(0, 7));
            url.searchParams.set('day', date);
            if (url.searchParams.get('cal_view') === 'week') url.searchParams.set('week', date);
            const response = await fetch(url, { cache: 'no-store' });
            if (!response.ok) throw new Error();
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            cell = page.querySelector('[data-bo-calendar-drop="' + date + '"]');
            if (!cell) throw new Error();
          } catch {
            message = message || 'Could not check this date for closures. Please try again.';
          }
          if (input.value !== date) return false;
        }
        if (cell?.classList.contains('is-closed')) message = 'The bakery is closed on this date. Choose another date.';
      }
      warning.textContent = message;
      warning.hidden = !message;
      confirm.disabled = Boolean(message);
      return !message;
    };
    let popover;
    let dateTrigger;
    let swallowPickerClick = false;
    const closeDatePicker = (restoreFocus = false) => {
      if (!popover) return;
      popover.remove();
      popover = null;
      dateTrigger?.setAttribute('aria-expanded', 'false');
      if (restoreFocus) dateTrigger?.focus();
      dateTrigger = null;
    };
    const openDatePicker = (trigger) => {
      if (dateTrigger === trigger) { closeDatePicker(true); return; }
      closeDatePicker();
      const form = trigger.closest('[data-bo-date-form]');
      if (!form || !dialog.open) return;
      dateTrigger = trigger;
      trigger.setAttribute('aria-expanded', 'true');
      const current = form.dataset.boDayDate;
      const minimum = moveForm.dataset.today || '';
      const initial = new Date(current + 'T12:00:00');
      let month = new Date(initial.getFullYear(), initial.getMonth(), 1, 12);
      popover = document.createElement('div');
      popover.className = 'bo-date-popover';
      popover.setAttribute('role', 'dialog');
      popover.setAttribute('aria-label', 'Choose delivery date');
      dialog.appendChild(popover);
      const position = () => {
        if (!popover) return;
        const bounds = dialog.getBoundingClientRect();
        const anchor = trigger.getBoundingClientRect();
        const box = popover.getBoundingClientRect();
        const left = Math.max(4, Math.min(anchor.left - bounds.left - dialog.clientLeft, dialog.clientWidth - box.width - 4));
        const below = anchor.bottom - bounds.top - dialog.clientTop + 6;
        const above = anchor.top - bounds.top - dialog.clientTop - box.height - 6;
        const top = below + box.height <= dialog.clientHeight - 4 ? below : above >= 4 ? above : Math.max(4, dialog.clientHeight - box.height - 4);
        popover.style.left = left + 'px';
        popover.style.top = top + 'px';
      };
      const render = () => {
        renderCalendarPicker(popover, month, current, minimum, (next) => {
          month = next;
          render();
        }, (date) => {
          if (date === current) { closeDatePicker(true); return; }
          form.elements.to_date.value = date;
          closeDatePicker(true);
          form.requestSubmit();
        });
        position();
      };
      render();
      popover.querySelector('.is-selected:not(:disabled)')?.focus();
      if (!popover.contains(document.activeElement)) popover.querySelector('button:not(:disabled)')?.focus();
    };
    dialog.addEventListener('pointerdown', (event) => {
      if (popover && !popover.contains(event.target) && !dateTrigger?.contains(event.target)) {
        closeDatePicker();
        swallowPickerClick = true;
        event.preventDefault();
        event.stopPropagation();
        window.setTimeout(() => { swallowPickerClick = false; }, 500);
      }
    }, { capture: true, signal });
    dialog.addEventListener('click', (event) => {
      if (!swallowPickerClick) return;
      swallowPickerClick = false;
      event.preventDefault();
      event.stopImmediatePropagation();
    }, { capture: true, signal });
    dialog.addEventListener('keydown', (event) => {
      if (popover && event.key === 'Escape') {
        event.preventDefault();
        event.stopPropagation();
        closeDatePicker(true);
      }
    }, { capture: true, signal });
    dialog.addEventListener('cancel', (event) => {
      if (popover) {
        event.preventDefault();
        event.stopImmediatePropagation();
        closeDatePicker(true);
      }
    }, { capture: true, signal });
    dialog.addEventListener('scroll', (event) => {
      if (!popover?.contains(event.target)) closeDatePicker();
    }, { capture: true, signal });
    dialog.addEventListener('close', () => closeDatePicker(), { signal });
    signal.addEventListener('abort', () => closeDatePicker(), { once: true });
    dialog.addEventListener('submit', async (event) => {
      const form = event.target.closest('[data-bo-date-form]');
      if (!form) return;
      event.preventDefault();
      const button = form.querySelector('[data-bo-day-move-confirm]');
      const status = form.querySelector('[data-bo-day-action-status]');
      if (form.dataset.submitting) return;
      form.dataset.submitting = '1';
      try {
        if (!await validateDate(form)) {
          flashToast(form.querySelector('[data-bo-day-warning]').textContent);
          form.querySelector('[data-bo-day-warning]').hidden = true;
          return;
        }
        button.disabled = true;
        const data = new URLSearchParams(new FormData(moveForm));
        const fields = new FormData(form);
        data.set('source', fields.get('source'));
        data.set('order_id', fields.get('order_id'));
        data.set('from_date', fields.get('from_date'));
        data.set('delivery_date', fields.get('from_date'));
        data.set('new_date', fields.get('to_date'));
        status.hidden = false;
        status.textContent = 'Moving delivery…';
        await postCalendarMove(data, form.dataset.boDayCustomer);
        status.textContent = 'Delivery moved.';
        try { await refreshOpenDay(fields.get('from_date')); }
        catch { flashToast('Delivery moved. Reload to see the latest calendar.'); }
      } catch (error) {
        status.textContent = error.message || 'The delivery could not be moved.';
        flashToast(status.textContent);
      } finally {
        delete form.dataset.submitting;
        button.disabled = false;
      }
    }, { signal });
    dialog.addEventListener('click', async (event) => {
      const button = event.target.closest('button');
      if (button?.matches('[data-bo-date-picker]')) {
        openDatePicker(button);
        return;
      }
      if (button?.closest('[data-bo-date-form]')) return;
      const card = button?.closest('.bo-day-card');
      if (!card) return;
      if (button.matches('[data-bo-day-skip]')) {
        const panel = card.querySelector('[data-bo-day-skip-panel]');
        setPanel(card, panel?.hidden ? '[data-bo-day-skip-panel]' : '');
        if (!panel?.hidden) panel.querySelector('button')?.focus();
        return;
      }
      if (button.matches('[data-bo-day-panel-cancel]')) {
        const panel = button.closest('.bo-day-inline-panel');
        setPanel(card, '');
        card.querySelector(panel.matches('[data-bo-day-move-panel]') ? '[data-bo-day-move]' : '[data-bo-day-skip]')?.focus();
        return;
      }
      if (!button.matches('[data-bo-day-confirm], [data-bo-day-move-confirm], [data-bo-day-skip-confirm]')) return;
      const confirming = button.matches('[data-bo-day-confirm]');
      if (confirming && button.disabled) return;
      const status = (confirming ? card.querySelector('.bo-day-action-status') : null) || card.querySelector('[data-bo-day-action-status]');
      button.disabled = true;
      if (confirming) status.textContent = 'Confirming…';
      try {
        const date = card.dataset.boDayDate;
        const data = new URLSearchParams({ order_id: card.dataset.boDayOrder, source: card.dataset.boDaySource, delivery_date: date });
        let result;
        if (button.matches('[data-bo-day-skip-confirm]')) {
          data.set('action', 'bakery_ordering_calendar_skip_delivery');
          data.set('_wpnonce', card.querySelector('[name="_bo_skip_nonce"]').value);
          result = await postCalendarAction(formActionUrl(moveForm), data);
        } else {
          result = await postCalendarAction(formActionUrl(moveForm), weeklyApprovalData(card));
        }
        status.textContent = 'Saved. Updating calendar…';
        try {
          await refreshOpenDay(date);
        } catch {
          status.textContent = 'Saved, but the calendar could not refresh. Reload to see the latest changes.';
          return;
        }
      } catch (error) {
        status.textContent = error.message || 'The action could not be saved.';
      } finally {
        if (button.isConnected && !status.textContent.startsWith('Saved,')) {
          button.disabled = button.matches('[data-bo-day-move-confirm]') && !card.querySelector('[data-bo-day-warning]')?.hidden;
        }
      }
    }, { signal });
  };

  const bindFilters = (signal) => {
    const layout = document.querySelector('.bo-manager-calendar-layout');
    if (!layout) return;
    const buttons = [...layout.querySelectorAll('[data-bo-calendar-filter]')];
    const chips = [...layout.querySelectorAll('[data-bo-calendar-preview]')];
    const attention = (chip) => ['needs_attention', 'closure_conflict'].includes(chip.dataset.boStatus);
    const count = chips.filter(attention).length;
    const attentionButton = buttons.find((button) => button.dataset.boCalendarFilter === 'attention');
    if (attentionButton) attentionButton.textContent = 'Needs attention' + (count ? ' (' + count + ')' : '');
    const refresh = () => {
      let matches = 0;
      buttons.forEach((button) => button.setAttribute('aria-pressed', String(button.dataset.boCalendarFilter === calendarFilter)));
      const weekView = Boolean(layout.querySelector('.bo-calendar-week-grid'));
      layout.querySelectorAll('[data-bo-calendar-drop]').forEach((cell) => {
        let visible = 0;
        cell.querySelectorAll('[data-bo-calendar-preview]').forEach((chip) => {
          const match = calendarFilter === 'all' || (calendarFilter === 'attention' ? attention(chip) : chip.dataset.boSource === calendarFilter);
          if (match) matches++;
          chip.hidden = !match || (!weekView && visible >= 3);
          if (match) visible++;
        });
        let more = cell.querySelector('[data-bo-open-day]');
        if (!weekView && !more && visible > 3) {
          more = document.createElement('button');
          more.type = 'button';
          more.className = 'bo-calendar-more';
          more.dataset.boOpenDay = cell.dataset.boCalendarDrop;
          cell.appendChild(more);
        }
        if (more) {
          more.hidden = visible <= 3;
          more.textContent = '+' + Math.max(0, visible - 3) + ' more';
        }
      });
      const empty = layout.querySelector('[data-bo-calendar-filter-empty]');
      if (empty) {
        empty.hidden = calendarFilter === 'all' || matches > 0;
        const label = buttons.find((button) => button.dataset.boCalendarFilter === calendarFilter)?.textContent.replace(/ \(\d+\)$/, '');
        empty.querySelector('span').textContent = 'No orders match "' + label + '" this ' + (weekView ? 'week.' : 'month.');
      }
    };
    layout.addEventListener('click', (event) => {
      const filter = event.target.closest('[data-bo-calendar-filter]');
      if (filter || event.target.closest('[data-bo-calendar-show-all]')) {
        calendarFilter = filter?.dataset.boCalendarFilter || 'all';
        const url = new URL(window.location.href);
        if (calendarFilter === 'all') url.searchParams.delete('filter');
        else url.searchParams.set('filter', calendarFilter);
        window.history.replaceState(window.history.state, '', url);
        calendarLocation = window.location.pathname + window.location.search;
        layout.querySelectorAll('.bo-calendar-month-nav a, .bo-calendar-view-toggle a').forEach((link) => {
          const target = new URL(link.href);
          if (calendarFilter === 'all') target.searchParams.delete('filter');
          else target.searchParams.set('filter', calendarFilter);
          link.href = target.href;
        });
        refresh();
      }
    }, { signal });
    refresh();
  };

  const bindPreviews = (signal) => {
    document.querySelectorAll('[data-bo-calendar-preview]').forEach((wrap) => {
      const chip = wrap.querySelector('a');
      const card = wrap.querySelector('.bo-latest-order-preview');
      if (!chip || !card) return;
      let timer;
      let pinned = false;
      const panel = card.querySelector('[data-bo-preview-confirm]');
      const skip = card.querySelector('[data-bo-preview-skip]');
      const scheduleHide = () => {
        window.clearTimeout(timer);
        if (pinned) return;
        timer = window.setTimeout(() => {
          if (!pinned && !card.matches(':hover') && !chip.matches(':hover') && !card.contains(document.activeElement) && !chip.matches(':focus-visible')) card.hidden = true;
        }, 350);
      };
      const closePanel = () => {
        pinned = false;
        if (panel) panel.hidden = true;
        skip?.setAttribute('aria-expanded', 'false');
      };
      const hide = (force = false) => {
        window.clearTimeout(timer);
        if (pinned && !force) return;
        closePanel();
        card.hidden = true;
      };
      const show = () => {
        window.clearTimeout(timer);
        card.hidden = false;
        const anchor = chip.getBoundingClientRect();
        const box = card.getBoundingClientRect();
        const left = Math.max(12, Math.min(anchor.left, window.innerWidth - box.width - 12));
        const top = anchor.top >= box.height + 22
          ? anchor.top - box.height - 10
          : Math.min(anchor.bottom + 10, window.innerHeight - box.height - 12);
        card.style.left = left + 'px';
        card.style.top = Math.max(12, top) + 'px';
      };
      wrap.addEventListener('mouseenter', () => {
        window.clearTimeout(timer);
        timer = window.setTimeout(show, 600);
      });
      signal.addEventListener('abort', () => hide(true), { once: true });
      card.addEventListener('bo:calendar-hide-preview', () => hide(true), { signal });
      wrap.addEventListener('mouseleave', scheduleHide, { signal });
      card.addEventListener('mouseenter', () => window.clearTimeout(timer), { signal });
      card.addEventListener('mouseleave', scheduleHide, { signal });
      card.addEventListener('focusin', () => window.clearTimeout(timer), { signal });
      card.addEventListener('focusout', scheduleHide, { signal });
      chip.addEventListener('focus', show, { signal });
      chip.addEventListener('blur', scheduleHide, { signal });
      chip.addEventListener('keydown', (event) => { if (event.key === 'Escape') hide(true); }, { signal });
      card.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') return;
        event.preventDefault();
        chip.focus();
        hide(true);
      }, { signal });
      card.addEventListener('click', async (event) => {
        const button = event.target.closest('button');
        if (button?.matches('[data-bo-preview-approve]')) {
          const status = card.querySelector('[data-bo-preview-approval-status]');
          const form = document.querySelector('[data-bo-calendar-move-form]');
          if (button.disabled) return;
          button.disabled = true;
          pinned = true;
          status.textContent = 'Confirming…';
          try {
            await postCalendarAction(formActionUrl(form), weeklyApprovalData(card));
            hide(true);
            flashToast('Order confirmed.');
            try { await refreshOpenDay(document.querySelector('.bo-calendar-day-dialog')?.dataset.boDay); }
            catch { flashToast('Calendar could not refresh. Reload to see the latest changes.'); }
          } catch (error) {
            status.textContent = error.message || 'The order could not be confirmed.';
            button.disabled = false;
            pinned = false;
          }
          return;
        }
        if (!button || !panel || !skip) return;
        if (button.matches('[data-bo-preview-skip]')) {
          pinned = true;
          window.clearTimeout(timer);
          panel.hidden = false;
          skip.setAttribute('aria-expanded', 'true');
          panel.querySelector('[data-bo-preview-keep]')?.focus();
        } else if (button.matches('[data-bo-preview-keep]')) {
          closePanel();
          skip.focus();
        } else if (button.matches('[data-bo-preview-yes]')) {
          button.disabled = true;
          const error = panel.querySelector('[data-bo-preview-error]');
          error.textContent = '';
          try {
            const form = document.querySelector('[data-bo-calendar-move-form]');
            const data = new URLSearchParams({
              action: 'bakery_ordering_calendar_skip_delivery',
              source: skip.dataset.boSource,
              order_id: skip.dataset.boOrderId,
              delivery_date: skip.dataset.boDate,
              _wpnonce: panel.querySelector('[name="_bo_preview_skip_nonce"]').value
            });
            await postCalendarAction(formActionUrl(form), data);
            hide(true);
            flashToast('Delivery skipped.');
            try { await refreshOpenDay(document.querySelector('.bo-calendar-day-dialog')?.dataset.boDay); }
            catch { flashToast('Calendar could not refresh. Reload to see the latest changes.'); }
          } catch (failure) {
            error.textContent = failure.message || 'The delivery could not be skipped.';
            button.disabled = false;
          }
        }
      }, { signal });
      window.addEventListener('scroll', () => hide(), { capture: true, signal });
      window.addEventListener('resize', () => hide(), { signal });
    });
  };

  const bindDates = (signal) => {
    const layout = document.querySelector('.bo-manager-calendar-layout');
    const dialog = document.querySelector('.bo-calendar-day-dialog');
    if (!layout || !dialog) return;
    let opener;
    let activeDate = null;
    const clearDayHash = () => {
      if (window.location.hash === '#bo-manager-calendar-day') {
        window.history.replaceState(null, '', window.location.pathname + window.location.search);
      }
    };
    const closeDayDialog = () => {
      clearDayHash();
      activeDate = null;
      if (dialog.open) dialog.close();
      dialog.removeAttribute('open');
      delete dialog.dataset.boDay;
    };
    const openDay = (cell, trigger, key = null) => {
      const content = cell.querySelector('template[data-bo-day-content]');
      if (!content || dialog.open) return;
      opener = trigger;
      activeDate = cell.dataset.boCalendarDrop;
      replaceDayContent(dialog, content);
      dialog.dataset.boDay = cell.dataset.boCalendarDrop;
      const selected = key ? [...dialog.querySelectorAll('[data-bo-day-key]')].find((card) => card.dataset.boDayKey === key) : null;
      if (selected) selected.open = true;
      dialog.showModal();
      placeToasts();
      if (selected) {
        selected.querySelector(':scope > summary')?.focus({ preventScroll: true });
        selected.scrollIntoView({ block: 'nearest' });
      } else {
        dialog.querySelector('[data-bo-day-close]')?.focus();
      }
    };
    const openLinkedDay = () => {
      if (window.location.hash !== '#bo-manager-calendar-day' || dialog.open || activeDate) return;
      const day = new URLSearchParams(window.location.search).get('day');
      if (!day) return;
      const cell = layout.querySelector('[data-bo-calendar-drop="' + CSS.escape(day) + '"]');
      if (cell && !dialog.open) {
        openDay(cell, null);
        clearDayHash();
      }
    };
    window.addEventListener('hashchange', openLinkedDay, { signal });
    window.addEventListener('popstate', openLinkedDay, { signal });
    openLinkedDay();
    layout.addEventListener('click', (event) => {
      if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
      const link = event.target.closest('.bo-calendar-month-nav a, .bo-calendar-view-toggle a, .bo-manager-calendar-day');
      const cell = event.target.closest('[data-bo-calendar-drop]');
      const orderCard = event.target.closest('.bo-manager-calendar-preview > .bo-manager-calendar-customer');
      if (cell && (orderCard || (!event.target.closest('[data-bo-calendar-preview]') &&
          (!link || link.matches('.bo-manager-calendar-day'))))) {
        event.preventDefault();
        const selectedKey = orderCard ? orderCard.parentElement.getAttribute('data-bo-delivery-key') : null;
        openDay(cell, event.target.closest('a, button') || cell.querySelector('.bo-manager-calendar-day'), selectedKey);
      } else if (link) {
        event.preventDefault();
        navigate(link.href);
      }
    }, { signal });
    dialog.addEventListener('click', (event) => {
      if (event.target.closest('[data-bo-day-close], [data-bo-calendar-day-close]')) {
        event.preventDefault();
        event.stopPropagation();
        closeDayDialog();
        return;
      }
      if (event.target === dialog) {
        const bounds = dialog.getBoundingClientRect();
        if (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom) {
          event.preventDefault();
          event.stopPropagation();
          closeDayDialog();
          return;
        }
      }
      const expand = event.target.closest('[data-bo-day-expand]');
      if (expand) {
        const cards = [...dialog.querySelectorAll('.bo-day-card')];
        const shouldOpen = cards.some((card) => !card.open);
        cards.forEach((card) => { card.open = shouldOpen; });
        expand.textContent = shouldOpen ? 'Collapse all' : 'Expand all';
      }
    }, { signal });
    dialog.addEventListener('toggle', () => {
      const expand = dialog.querySelector('[data-bo-day-expand]');
      if (expand) expand.textContent = [...dialog.querySelectorAll('.bo-day-card')].some((card) => !card.open) ? 'Expand all' : 'Collapse all';
    }, { capture: true, signal });
    dialog.addEventListener('cancel', (event) => {
      event.preventDefault();
      event.stopPropagation();
      closeDayDialog();
    }, { signal });
    dialog.addEventListener('close', () => {
      // Native close events can arrive after the dialog has already reopened.
      if (dialog.open) return;
      activeDate = null;
      delete dialog.dataset.boDay;
      const stack = toastStack();
      if (stack && dialog.contains(stack)) document.body.appendChild(stack);
      dialog.replaceChildren();
      clearDayHash();
      if (opener && !opener.matches('[data-bo-calendar-drop]')) opener.focus();
      opener = null;
    }, { signal });
  };

  const bindDrag = (signal) => {
    const form = document.querySelector('[data-bo-calendar-move-form]');
    if (!form) return;
    let gesture;
    let suppressClick;
    let highlighted;

    const clearTarget = () => {
      highlighted?.classList.remove('is-drop-target');
      highlighted = null;
    };
    const rejectDrop = (message) => {
      const status = document.querySelector('[data-bo-calendar-move-status]');
      if (status) status.textContent = message;
      flashToast(message);
    };
    const move = async (chip, destination) => {
      const layout = document.querySelector('.bo-manager-calendar-layout');
      const status = document.querySelector('[data-bo-calendar-move-status]');
      const date = destination.dataset.boCalendarDrop;
      saving = true;
      let saved = false;
      try {
        if (destination.classList.contains('is-closed') && !await confirmClosedDate(date)) return;
        const data = new URLSearchParams(new FormData(form));
        const target = JSON.parse(chip.dataset.boMoveTarget);
        data.set('source', target.source);
        data.set('order_id', target.order_id);
        data.set('delivery_date', chip.dataset.boMoveDate);
        data.set('new_date', date);
        data.set('calendar_day', layout?.dataset.selectedDay || date);
        data.set('background', '1');
        await postCalendarMove(data, chip.dataset.boMoveName);
        saved = true;
        status.textContent = 'Delivery moved. Updating calendar…';
        await refreshOpenDay(document.querySelector('.bo-calendar-day-dialog')?.dataset.boDay);
        status.textContent = 'Delivery moved.';
      } catch (error) {
        const message = saved
          ? 'Delivery moved. Reload to see the latest calendar.'
          : error.message || 'Could not verify the delivery change. Reload the calendar to check the saved date.';
        if (saved) status.textContent = message;
        else rejectDrop(message);
      } finally {
        saving = false;
      }
    };
    const targetAt = (x, y) => {
      const cell = document.elementFromPoint(x, y)?.closest('[data-bo-calendar-drop]');
      if (!cell || cell.dataset.boCalendarDrop === gesture.chip.dataset.boMoveDate
        || cell.dataset.boCalendarDrop < form.dataset.today) return null;
      return cell;
    };
    const finish = (event, canceled = false) => {
      if (!gesture || event.pointerId !== gesture.id) return;
      const current = gesture;
      current.ghost?.remove();
      const destination = current.ghost && !canceled ? (targetAt(event.clientX, event.clientY) || highlighted) : null;
      if (current.ghost) {
        current.chip.classList.remove('is-dragging');
        suppressClick = current.chip;
        window.setTimeout(() => { if (suppressClick === current.chip) suppressClick = null; }, 400);
      }
      if (current.chip.hasPointerCapture?.(current.id)) current.chip.releasePointerCapture(current.id);
      clearTarget();
      gesture = null;
      if (destination) {
        move(current.chip, destination);
      } else if (current.ghost && !canceled) {
        const cell = document.elementFromPoint(event.clientX, event.clientY)?.closest('[data-bo-calendar-drop]');
        const date = cell?.dataset.boCalendarDrop;
        rejectDrop(date === current.chip.dataset.boMoveDate ? 'Choose a different delivery date.'
          : date && date < form.dataset.today ? 'Delivery dates cannot be in the past.'
          : 'Drop the order on a different date in this calendar view.');
      } else if (current.ghost && canceled) {
        rejectDrop('Drag canceled. The delivery was not moved.');
      }
    };

    document.querySelectorAll('[data-bo-move-target]').forEach((chip) => {
      chip.addEventListener('dragstart', (event) => event.preventDefault());
      chip.addEventListener('pointerdown', (event) => {
        if (event.pointerType !== 'mouse' || event.button !== 0 || !event.isPrimary || gesture || saving) return;
        event.preventDefault();
        gesture = { chip, id: event.pointerId, x: event.clientX, y: event.clientY, ghost: null };
      });
      chip.addEventListener('click', (event) => {
        if (suppressClick !== chip) return;
        event.preventDefault();
        event.stopPropagation();
        suppressClick = null;
      });
    });
    document.addEventListener('pointermove', (event) => {
      if (!gesture || event.pointerId !== gesture.id) return;
      if (!gesture.ghost && Math.hypot(event.clientX - gesture.x, event.clientY - gesture.y) < 6) return;
      if (!gesture.ghost) {
        gesture.chip.closest('[data-bo-calendar-preview]')?.querySelector('.bo-latest-order-preview')?.setAttribute('hidden', '');
        gesture.ghost = document.createElement('div');
        gesture.ghost.className = 'bo-calendar-drag-ghost';
        gesture.ghost.textContent = gesture.chip.dataset.boMoveName;
        document.body.appendChild(gesture.ghost);
        gesture.chip.classList.add('is-dragging');
        gesture.chip.setPointerCapture(event.pointerId);
      }
      event.preventDefault();
      gesture.ghost.style.left = (event.clientX + 12) + 'px';
      gesture.ghost.style.top = (event.clientY + 12) + 'px';
      const cell = targetAt(event.clientX, event.clientY);
      if (cell !== highlighted) {
        clearTarget();
        highlighted = cell;
        highlighted?.classList.add('is-drop-target');
      }
    }, { passive: false, signal });
    document.addEventListener('pointerup', (event) => finish(event), { signal });
    document.addEventListener('pointercancel', (event) => finish(event, true), { signal });
    window.addEventListener('blur', () => {
      if (gesture) finish({ pointerId: gesture.id }, true);
    }, { signal });
  };
  bindCalendar();
})();
