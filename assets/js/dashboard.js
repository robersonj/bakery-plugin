(() => {
  document.querySelectorAll('.bo-dashboard').forEach((dashboard) => {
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
      problem.addEventListener('change', markAffected);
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
