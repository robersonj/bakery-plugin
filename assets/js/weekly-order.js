(() => {
	const form = document.querySelector('[data-weekly-form]');
	if (!form) return;

	const panels = Array.from(form.querySelectorAll('[data-weekly-panel]'));
	const radios = Array.from(form.querySelectorAll('input[type="radio"][name="late_choice"]'));
	const submit = form.querySelector('[data-weekly-submit]');
	const empty = form.querySelector('[data-weekly-empty]');
	const total = form.querySelector('[data-weekly-total]');
	const decimals = Number(form.dataset.decimals);
	const currency = new Intl.NumberFormat(document.documentElement.lang || undefined, {
		style: 'currency',
		currency: /^[A-Z]{3}$/.test(form.dataset.currency) ? form.dataset.currency : 'USD',
		minimumFractionDigits: decimals,
		maximumFractionDigits: decimals,
	});
	const numbers = new Intl.NumberFormat(document.documentElement.lang || undefined);
	const precision = 10 ** decimals;
	const undo = new WeakMap();
	const quantity = (input) => Number(input.value) || 0;
	const round = (value) => Math.round((value + Number.EPSILON) * precision) / precision;

	function refresh() {
		const selected = radios.length ? radios.find((radio) => radio.checked)?.value : (form.dataset.defaultPanel || 'on_time');
		let count = 0;
		let subtotal = 0;
		let label = 'Choose a delivery';
		let fee = 0;
		panels.forEach((panel) => {
			const active = panel.dataset.weeklyPanel === selected;
			panel.hidden = !active;
			panel.disabled = !active;
			if (!active) return;

			label = panel.dataset.submitLabel;
			panel.querySelectorAll('[data-weekly-category]').forEach((group) => {
				group.hidden = !group.querySelector('[data-weekly-row]:not([hidden])');
				const divider = group.querySelector('[data-weekly-seasonal-divider]');
				if (divider) divider.hidden = !group.querySelector('[data-weekly-seasonal]:not([hidden])');
			});
			panel.querySelectorAll('[data-weekly-row][hidden] [data-weekly-icing] input').forEach((input) => {
				input.disabled = true;
			});
			panel.querySelectorAll('[data-weekly-row]:not([hidden])').forEach((row) => {
				const qty = quantity(row.querySelector('[data-weekly-qty]'));
				const line = round(qty * Number(row.dataset.price));
				count += qty;
				subtotal += line;
				row.classList.toggle('is-zero', !qty);
				row.querySelector('[data-weekly-line]').textContent = currency.format(line);
				const icing = row.querySelector('[data-weekly-icing]');
				if (icing) {
					icing.hidden = qty <= 0;
					icing.querySelector('input').disabled = qty <= 0;
				}
			});
			panel.querySelectorAll('[data-weekly-card]:not([hidden])').forEach((card) => {
				const row = panel.querySelector('[data-weekly-row="' + card.dataset.weeklyCard + '"]');
				const input = row.querySelector('[data-weekly-qty]');
				const cardInput = card.querySelector('[data-weekly-new-qty]');
				if (cardInput.value !== input.value) cardInput.value = input.value;
				card.querySelector('[data-weekly-add]').disabled = !quantity(input) || !input.validity.valid;
			});
			const amount = Number(panel.dataset.feeAmount);
			fee = count ? round(panel.dataset.feeType === 'percent' ? subtotal * (amount / 100) : amount) : 0;
		});
		const summary = `${numbers.format(count)} ${count === 1 ? 'item' : 'items'} · ${currency.format(subtotal + fee)}`;
		if (total.textContent.trim() !== summary) total.textContent = summary;
		empty.hidden = count > 0;
		submit.disabled = !count;
		submit.textContent = label;
	}

	function updatePicker(panel, id, available) {
		const select = panel.querySelector('[data-weekly-select]');
		const option = Array.from(select.options).find((entry) => entry.value === id);
		option.disabled = !available;
		option.hidden = !available;
		const group = option.parentElement;
		group.hidden = !group.querySelector('option:not(:disabled)');
		select.value = '';
		panel.querySelector('[data-weekly-pick]').disabled = true;
		const toggle = panel.querySelector('[data-weekly-picker-toggle]');
		toggle.hidden = !Array.from(select.options).some((entry) => entry.value && !entry.disabled);
		if (toggle.hidden) {
			panel.querySelector('[data-weekly-picker]').hidden = true;
			toggle.setAttribute('aria-expanded', 'false');
		}
	}

	function addProduct(panel, id, qty) {
		const row = Array.from(panel.querySelectorAll('[data-weekly-row]')).find((candidate) => candidate.dataset.weeklyRow === id);
		if (!row) return;
		const input = row.querySelector('[data-weekly-qty]');
		if (qty !== undefined) input.value = qty;
		input.disabled = false;
		row.hidden = false;
		row.classList.add('is-added');

		row.querySelector('[data-weekly-hidden]').disabled = true;
		panel.querySelector('[data-weekly-removed-note]').textContent = '';
		updatePicker(panel, id, false);
		const card = Array.from(panel.querySelectorAll('[data-weekly-card]')).find((candidate) => candidate.dataset.weeklyCard === id);
		if (card) {
			card.hidden = false;
			card.querySelector('[data-weekly-add]').textContent = 'Added ✓';
		}
		refresh();
		input.focus();
	}

	function updateQuantity(panel, input) {
		const card = input.closest('[data-weekly-card]');
		if (card) {
			const row = panel.querySelector('[data-weekly-row="' + card.dataset.weeklyCard + '"]');
			row.querySelector('[data-weekly-qty]').value = input.value;
		}
		refresh();
	}

	form.addEventListener('click', (event) => {
		const button = event.target.closest('button[type="button"]');
		const panel = button?.closest('[data-weekly-panel]');
		if (!panel) return;

		if (button.hasAttribute('data-weekly-step')) {
			const input = button.parentElement.querySelector('input');
			const step = Number(input.step);
			const current = quantity(input);
			const direction = Number(button.dataset.weeklyStep);
			const slots = direction > 0 ? Math.floor(current / step) + 1 : Math.ceil(current / step) - 1;
			input.value = Math.max(0, slots * step);
			updateQuantity(panel, input);
		}
		if (button.hasAttribute('data-weekly-add')) {
			const input = button.closest('[data-weekly-card]').querySelector('[data-weekly-new-qty]');
			if (input.reportValidity()) addProduct(panel, button.dataset.weeklyAdd, quantity(input));
		}
		if (button.hasAttribute('data-weekly-picker-toggle')) {
			const picker = panel.querySelector('[data-weekly-picker]');
			picker.hidden = !picker.hidden;
			button.setAttribute('aria-expanded', String(!picker.hidden));
			if (!picker.hidden) picker.querySelector('select').focus();
		}
		if (button.hasAttribute('data-weekly-pick')) {
			addProduct(panel, panel.querySelector('[data-weekly-select]').value);
		}
		if (button.hasAttribute('data-weekly-remove')) {
			const row = button.closest('[data-weekly-row]');
			const visibleRows = Array.from(panel.querySelectorAll('[data-weekly-row]:not([hidden])'));
			const position = visibleRows.indexOf(row);
			const neighbor = visibleRows[position + 1] ?? visibleRows[position - 1];
			const focusTarget = neighbor?.querySelector('[data-weekly-remove]') ?? panel.querySelector('[data-weekly-picker-toggle]');
			const anchor = neighbor ?? row.closest('[data-weekly-rows]');
			const anchorTop = anchor.getBoundingClientRect().top;
			const id = row.dataset.weeklyRow;
			const input = row.querySelector('[data-weekly-qty]');
			input.value = 0;
			input.disabled = true;
			row.querySelector('[data-weekly-hidden]').disabled = false;
			row.hidden = true;
			updatePicker(panel, id, true);
			const card = Array.from(panel.querySelectorAll('[data-weekly-card]')).find((entry) => entry.dataset.weeklyCard === id);
			if (card) card.hidden = true;
			panel.querySelector('[data-weekly-removed-note]').textContent =
				`${button.dataset.productName} removed. Use Add another product to bring it back.`;
			refresh();
			focusTarget.focus({ preventScroll: true });
			window.scrollTo({ top: window.scrollY + anchor.getBoundingClientRect().top - anchorTop, behavior: 'instant' });
		}
		if (button.hasAttribute('data-weekly-dismiss')) {
			button.closest('[data-weekly-removals]').hidden = true;
			panel.querySelector('[data-weekly-zero]').focus();
		}
		if (button.hasAttribute('data-weekly-zero')) {
			const inputs = Array.from(panel.querySelectorAll('[data-weekly-qty]:not([disabled])'));
			if (!inputs.some(quantity)) return;
			undo.set(panel, inputs.map((input) => [input, input.value]));
			inputs.forEach((input) => { input.value = 0; });
			panel.querySelector('[data-weekly-undo-bar]').hidden = false;
			refresh();
		}
		if (button.hasAttribute('data-weekly-undo')) {
			undo.get(panel).forEach(([input, value]) => { input.value = value; });
			undo.delete(panel);
			panel.querySelector('[data-weekly-undo-bar]').hidden = true;
			panel.querySelector('[data-weekly-zero]').focus();
			refresh();
		}
	});

	form.addEventListener('input', (event) => {
		const input = event.target;
		if (input.matches('[data-weekly-qty], [data-weekly-new-qty]')) {
			updateQuantity(input.closest('[data-weekly-panel]'), input);
		}
	});
	form.addEventListener('change', (event) => {
		if (radios.includes(event.target)) refresh();
		if (event.target.hasAttribute('data-weekly-select')) {
			event.target.closest('[data-weekly-picker]').querySelector('[data-weekly-pick]').disabled = !event.target.value;
		}
	});
	form.addEventListener('submit', (event) => {
		refresh();
		if (submit.disabled) event.preventDefault();
	});

	form.querySelectorAll('[data-weekly-fallback-choice]').forEach((input) => { input.disabled = true; });
	radios.forEach((radio) => { radio.disabled = false; });
	form.querySelectorAll('[data-weekly-enhanced], [data-weekly-step], [data-weekly-dismiss]').forEach((control) => { control.hidden = false; });
	refresh();
})();
