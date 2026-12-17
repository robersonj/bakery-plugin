(() => {
  document.querySelectorAll('.bo-dashboard').forEach((dashboard) => {
    const deleteDialog = dashboard.querySelector('[data-bo-delete-update-dialog]');
    if (deleteDialog && typeof deleteDialog.showModal === 'function') {
      const description = deleteDialog.querySelector('[data-bo-delete-description]');
      const error = deleteDialog.querySelector('[data-bo-delete-error]');
      const submit = deleteDialog.querySelector('[data-bo-delete-submit]');
      let pending = null;
      let busy = false;
      dashboard.querySelectorAll('[data-bo-delete-update-form]').forEach((form) => {
        form.addEventListener('submit', (event) => {
          const button = event.submitter || form.querySelector('button[name="notification_id"]');
          if (!button) return;
          event.preventDefault();
          pending = { form, button };
          const title = form.closest('.bo-customer-update')?.querySelector('.bo-update-title')?.textContent || 'This update';
          description.textContent = title + ' will be removed from your Bakery Updates.';
          error.hidden = true;
          deleteDialog.showModal();
          deleteDialog.querySelector('[data-bo-delete-cancel]').focus({ preventScroll: true });
        });
      });
      deleteDialog.querySelector('[data-bo-delete-cancel]').addEventListener('click', () => {
        if (!busy) deleteDialog.close();
      });
      deleteDialog.addEventListener('cancel', (event) => {
        if (busy) event.preventDefault();
      });
      deleteDialog.addEventListener('close', () => {
        pending?.button.focus({ preventScroll: true });
        pending = null;
      });
      submit.addEventListener('click', async () => {
        if (!pending || busy) return;
        busy = true;
        submit.disabled = true;
        const { form, button } = pending;
        const data = new FormData(form);
        data.set('notification_id', button.value);
        data.set('confirm_delete', '1');
        data.set('delete_in_place', '1');
        try {
          const response = await fetch(form.action, { method: 'POST', body: data, credentials: 'same-origin' });
          const result = await response.json();
          if (!response.ok || !result.success) throw new Error('Delete failed');
          const count = dashboard.querySelector('[data-bo-unread-count]');
          if (count && Number.isInteger(result.data?.unread)) count.textContent = new Intl.NumberFormat(document.documentElement.lang || undefined).format(result.data.unread);
          const update = form.closest('.bo-customer-update');
          const next = update?.nextElementSibling || update?.previousElementSibling;
          pending = null;
          deleteDialog.close();
          update?.remove();
          next?.querySelector('summary')?.focus({ preventScroll: true });
        } catch (failure) {
          error.textContent = 'This update could not be deleted. Please refresh and try again.';
          error.hidden = false;
        } finally {
          busy = false;
          submit.disabled = false;
        }
      });
    }
    const deleteConfirmation = dashboard.querySelector('[data-bo-delete-update-confirm]');
    if (deleteConfirmation && typeof deleteConfirmation.showModal === 'function') {
      const cancel = deleteConfirmation.querySelector('a');
      deleteConfirmation.removeAttribute('open');
      deleteConfirmation.showModal();
      cancel?.focus();
      deleteConfirmation.addEventListener('cancel', (event) => {
        event.preventDefault();
        if (cancel) window.location.assign(cancel.href);
      });
    }
    const confirmation = dashboard.querySelector('[data-bo-broadcast-confirmation]');
    if (confirmation && typeof confirmation.showModal === 'function') {
      const close = confirmation.querySelector('[data-bo-broadcast-confirmation-close]');
      confirmation.removeAttribute('open');
      confirmation.showModal();
      close.addEventListener('click', (event) => {
        event.preventDefault();
        confirmation.close();
      });
      confirmation.addEventListener('close', () => {
        const url = new URL(window.location.href);
        url.searchParams.delete('broadcast_notice');
        window.history.replaceState(null, '', url);
        dashboard.querySelector('[data-bo-broadcast-open]')?.focus();
      });
    }
    const broadcastDialog = dashboard.querySelector('[data-bo-broadcast-dialog]');
    const broadcastOpen = dashboard.querySelector('[data-bo-broadcast-open]');
    if (broadcastDialog && broadcastOpen && typeof broadcastDialog.showModal === 'function') {
      if (broadcastDialog.open) {
        broadcastDialog.removeAttribute('open');
        broadcastDialog.showModal();
      }
      broadcastOpen.addEventListener('click', (event) => {
        if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        broadcastDialog.showModal();
      });
      broadcastDialog.querySelector('[data-bo-broadcast-close]').addEventListener('click', (event) => {
        event.preventDefault();
        broadcastDialog.close();
      });
      broadcastDialog.addEventListener('close', () => {
        if (new URL(window.location.href).searchParams.get('compose_broadcast') === '1') {
          window.location.assign(broadcastOpen.href.replace(/([?&])compose_broadcast=1(&?)/, (_, prefix, suffix) => suffix ? prefix : ''));
        } else {
          broadcastOpen.focus();
        }
      });
    }
    const closureToggle = dashboard.querySelector('[data-bo-closure-open]');
    const closurePanel = dashboard.querySelector('#bo-customer-conflicts');
    if (closureToggle && closurePanel) {
      closureToggle.addEventListener('click', (event) => {
        event.preventDefault();
        closurePanel.hidden = false;
        closureToggle.setAttribute('aria-expanded', 'true');
        closurePanel.focus();
      });
      closurePanel.querySelector('[data-bo-closure-close]')?.addEventListener('click', (event) => {
        event.preventDefault();
        closurePanel.hidden = true;
        closureToggle.setAttribute('aria-expanded', 'false');
        closureToggle.focus();
      });
    }
    dashboard.querySelectorAll('[data-bo-print]').forEach((button) => {
      button.hidden = false;
      button.addEventListener('click', () => window.print());
    });
    const drawer = dashboard.querySelector('[data-bo-drawer]');
    if (drawer) {
      const heading = document.getElementById(drawer.getAttribute('aria-labelledby'));
      heading?.focus({ preventScroll: true });
      drawer.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
          drawer.querySelector('[data-bo-close-drawer]')?.click();
        }
        if (event.key === 'Tab') {
          const controls = Array.from(drawer.querySelectorAll('a[href], button, input, select, textarea, summary'))
            .filter((control) => !control.disabled && control.getClientRects().length);
          const first = controls[0];
          const last = controls[controls.length - 1];
          const active = document.activeElement;
          if (event.shiftKey && (active === first || active === heading) && last) {
            event.preventDefault();
            last.focus();
          } else if (!event.shiftKey && active === last && first) {
            event.preventDefault();
            first.focus();
          }
        }
      });
    }
    dashboard.querySelectorAll('[data-bo-issue-quantity]').forEach((quantity) => {
      const input = quantity.querySelector('input');
      const line = quantity.closest('fieldset');
      const problem = line.querySelector('select');
      const markAffected = () => {
        line.classList.toggle('is-affected', problem.value !== '' || (input.value !== '' && input.valueAsNumber !== Number(input.max)));
      };
      input.addEventListener('input', markAffected);
      const label = line.querySelector('[data-bo-issue-label]');
      problem.addEventListener('change', () => {
        label.textContent = {
          missing: 'How many correct items arrived?',
          wrong: 'How many items were wrong?',
          damaged: 'How many items were damaged?'
        }[problem.value] || 'Quantity';
        input.value = problem.value === 'damaged' ? '' : input.max;
        markAffected();
      });
      quantity.querySelectorAll('[data-bo-issue-step]').forEach((button) => {
        button.hidden = false;
        button.addEventListener('click', () => {
          const current = Number.isFinite(input.valueAsNumber) ? input.valueAsNumber : Number(input.max);
          const next = current + Number(button.dataset.boIssueStep);
          input.value = Math.min(Number(input.max), Math.max(0, next));
          markAffected();
        });
      });
    });
    dashboard.querySelectorAll('[data-bo-item-action]').forEach((field) => {
      const action = field.closest('fieldset').querySelector('select');
      const input = field.querySelector('input');
      const update = () => {
        const selected = action.value === field.dataset.boItemAction;
        field.hidden = !selected;
        input.disabled = !selected;
        input.required = selected && (action.value !== 'refund' || !field.closest('[data-bo-refund-charge]'));
      };
      action.addEventListener('change', update);
      update();
    });
    dashboard.querySelectorAll('[data-bo-refund-charge]').forEach((line) => {
      const charge = JSON.parse(line.dataset.boRefundCharge);
      const action = line.querySelector('select');
      const qty = line.querySelector('input[type="number"]');
      const amount = line.querySelector('[data-bo-item-action="refund"] input');
      let suggested = '';
      const update = () => {
        if (action.value !== 'refund') {
          if (amount.value === suggested) amount.value = '';
          suggested = '';
          return;
        }
        if (amount.value && amount.value !== suggested) return;
        const quantity = qty.valueAsNumber;
        if (!(quantity > 0 && quantity <= charge.qty && qty.validity.valid)) {
          amount.value = suggested = '';
          return;
        }
        const scale = 10 ** charge.decimals;
        const cents = charge.parts.reduce((total, part) => {
          const scaled = Number(part) * quantity / charge.qty * scale;
          return total + Math.round(scaled + Number.EPSILON * Math.abs(scaled));
        }, 0);
        amount.value = suggested = (cents / scale).toFixed(charge.decimals);
      };
      action.addEventListener('change', update);
      qty.addEventListener('input', update);
    });
    let timer;
    dashboard.addEventListener('click', (event) => {
      if (!event.target.closest('[data-bo-preview]')) return;
      const notice = dashboard.querySelector('.bo-toast');
      notice.hidden = false;
      clearTimeout(timer);
      timer = setTimeout(() => { notice.hidden = true; }, 4200);
    });
  });
})();
