(() => {
  let bindings;
  let saving = false;
  let navigation;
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
      bindCalendar();
    } catch (error) {
      if (error.name !== 'AbortError') window.location.assign(url);
    }
  };
  window.addEventListener('popstate', () => navigate(window.location.href, false));
  const bindCalendar = () => {
    bindings?.abort();
    bindings = new AbortController();
    const { signal } = bindings;
    bindPreviews(signal);
    bindDates(signal);
    bindDrag(signal);
  };

  const bindPreviews = (signal) => {
    document.querySelectorAll('[data-bo-calendar-preview]').forEach((wrap) => {
      const chip = wrap.querySelector('a');
      const card = wrap.querySelector('.bo-latest-order-preview');
      if (!chip || !card) return;
      let timer;
      const scheduleHide = () => {
        window.clearTimeout(timer);
        timer = window.setTimeout(() => {
          if (!card.matches(':hover') && !chip.matches(':hover') && !card.contains(document.activeElement) && !chip.matches(':focus-visible')) card.hidden = true;
        }, 350);
      };
      const hide = () => {
        window.clearTimeout(timer);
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
      signal.addEventListener('abort', hide, { once: true });
      wrap.addEventListener('mouseleave', scheduleHide, { signal });
      card.addEventListener('mouseenter', () => window.clearTimeout(timer), { signal });
      card.addEventListener('mouseleave', scheduleHide, { signal });
      card.addEventListener('focusin', () => window.clearTimeout(timer), { signal });
      card.addEventListener('focusout', scheduleHide, { signal });
      chip.addEventListener('focus', show, { signal });
      chip.addEventListener('blur', scheduleHide, { signal });
      chip.addEventListener('keydown', (event) => { if (event.key === 'Escape') hide(); }, { signal });
      window.addEventListener('scroll', hide, { capture: true, signal });
      window.addEventListener('resize', hide, { signal });
    });
  };

  const bindDates = (signal) => {
    document.querySelector('.bo-manager-calendar-layout')?.addEventListener('click', (event) => {
      const link = event.target.closest('.bo-calendar-month-nav a, .bo-manager-calendar-day');
      if (!link || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
      event.preventDefault();
      navigate(link.href);
    }, { signal });
    document.querySelectorAll('.bo-manager-calendar-grid td').forEach((cell) => {
      cell.addEventListener('click', (event) => {
        if (event.target !== cell) return;
        const day = cell.querySelector('.bo-manager-calendar-day');
        if (day) navigate(day.href);
      });
    });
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
    const move = async (chip, destination) => {
      const layout = document.querySelector('.bo-manager-calendar-layout');
      const status = document.querySelector('[data-bo-calendar-move-status]');
      const date = destination.dataset.boCalendarDrop;
      const original = chip.closest('[data-bo-calendar-preview]');
      const data = new URLSearchParams(new FormData(form));
      const target = JSON.parse(chip.dataset.boMoveTarget);
      data.set('source', target.source);
      data.set('order_id', target.order_id);
      data.set('delivery_date', chip.dataset.boMoveDate);
      data.set('new_date', date);
      data.set('calendar_day', layout.dataset.selectedDay);
      data.set('background', '1');
      // Keep the original pointer target in place until its click event has passed.
      const pending = document.createElement('span');
      pending.className = 'bo-manager-calendar-customer';
      pending.textContent = chip.dataset.boMoveName;
      destination.appendChild(pending);
      original.hidden = true;
      saving = true;
      let saved = false;
      let calendarUpdated = false;
      try {
        const response = await fetch(form.action, { method: 'POST', body: data });
        const result = await response.json();
        if (!response.ok || !result.success) {
          status.textContent = result.data?.message || 'The calendar could not save this delivery change.';
          return;
        }
        saved = result.data.result === 'moved';
        const calendarResponse = await fetch(result.data.calendar_url, { cache: 'no-store' });
        if (!calendarResponse.ok) throw new Error('Calendar could not be loaded');
        const page = new DOMParser().parseFromString(await calendarResponse.text(), 'text/html');
        const updatedLayout = page.querySelector('.bo-manager-calendar-layout');
        const updatedStatus = page.querySelector('[data-bo-calendar-move-status]');
        if (!updatedLayout || !updatedStatus?.textContent.trim()) throw new Error('Calendar response missing');
        const key = target.source === 'standing'
          ? 'standing:' + target.order_id + ':' + date
          : original.dataset.boDeliveryKey;
        const updatedDate = updatedLayout.querySelector('[data-bo-calendar-drop="' + date + '"]');
        const updatedChips = updatedDate?.querySelectorAll('[data-bo-delivery-key]') || [];
        if (![...updatedChips].some((entry) => entry.dataset.boDeliveryKey === key)) {
          throw new Error('Calendar still shows the previous delivery date');
        }
        const scroll = layout.querySelector('.bo-manager-calendar-scroll').scrollLeft;
        layout.replaceWith(updatedLayout);
        calendarUpdated = true;
        updatedLayout.querySelector('.bo-manager-calendar-scroll').scrollLeft = scroll;
        status.textContent = updatedStatus.textContent;
        bindCalendar();
      } catch {
        status.textContent = saved
          ? 'Delivery moved. The calendar details could not be updated.'
          : 'Could not verify the delivery change. Reload the calendar to check the saved date.';
      } finally {
        if (!saved || calendarUpdated) {
          pending.remove();
          original.hidden = false;
        }
        saving = false;
      }
    };
    const targetAt = (x, y) => {
      const cell = document.elementFromPoint(x, y)?.closest('[data-bo-calendar-drop]');
      if (!cell || cell.classList.contains('is-closed')
        || cell.dataset.boCalendarDrop === gesture.chip.dataset.boMoveDate
        || cell.dataset.boCalendarDrop < form.dataset.today) return null;
      return cell;
    };
    const finish = (event, canceled = false) => {
      if (!gesture || event.pointerId !== gesture.id) return;
      const current = gesture;
      const destination = current.ghost && !canceled ? targetAt(event.clientX, event.clientY) : null;
      if (current.ghost) {
        current.ghost.remove();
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
        const status = document.querySelector('[data-bo-calendar-move-status]');
        status.textContent = 'Drop the order on a different open date in this month.';
      }
    };

    document.querySelectorAll('[data-bo-move-target]').forEach((chip) => {
      chip.addEventListener('dragstart', (event) => event.preventDefault());
      chip.addEventListener('pointerdown', (event) => {
        if (event.button !== 0 || !event.isPrimary || gesture || saving) return;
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
