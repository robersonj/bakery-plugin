(() => {
	const app = document.querySelector('.bo-standing-app');
	if (!app) return;

	const revealControls = (root) => {
		root.querySelectorAll('[data-step], [data-remove-product], [data-close-adjustment]').forEach((control) => {
			control.hidden = false;
		});
	};
	revealControls(app);

	const drawer = app.querySelector('[data-standing-drawer]');
	if (drawer && typeof drawer.showModal === 'function') {
		drawer.removeAttribute('open');
		drawer.showModal();
		drawer.querySelector('h2').focus();
		drawer.addEventListener('cancel', (event) => {
			event.preventDefault();
			window.location.assign(drawer.querySelector('.bo-standing-close').href);
		});
	}
	if (window.location.hash === '#bo-standing-day-panel') {
		app.querySelector('#bo-standing-day-heading')?.focus({ preventScroll: true });
	}

	const editor = app.querySelector('[data-standing-editor]');
	const picker = editor?.querySelector('[data-standing-picker]');
	const scopeDialog = drawer?.querySelector('[data-standing-edit-scope]');
	if (scopeDialog && typeof scopeDialog.showModal === 'function') {
		let recurringConfirmed = false;
		editor.addEventListener('submit', (event) => {
			if (event.submitter?.matches('[data-scope-week]')) {
				if (event.submitter.disabled) {
					event.preventDefault();
					return;
				}
				const action = 'bakery_ordering_standing_order_edit_week';
				editor.elements.namedItem('action').value = action;
				editor.querySelector('[name="_wpnonce"]').value = scopeDialog.dataset.weekNonce;
				return;
			}
			if (recurringConfirmed) return;
			event.preventDefault();
			const openDays = new Set(scopeDialog.dataset.openWeekdays.split(' '));
			const draft = new Map(Array.from(editor.querySelectorAll('[data-schedule-items] [data-original]'), (input) => [input.name, { day: input.dataset.day, value: Number(input.value) }]));
			const blocked = new Set();
			const selected = selectedDays();
			let changed = false;
			for (const name of new Set([...initialQuantities.keys(), ...draft.keys()])) {
				const original = initialQuantities.get(name);
				const next = draft.get(name);
				const day = next?.day ?? original.day;
				if (!initialDays.has(day) || !selected.has(day) || (original?.value ?? 0) === (next?.value ?? 0)) continue;
				changed = true;
				if (!openDays.has(day)) blocked.add(day[0].toUpperCase() + day.slice(1));
			}
			const warning = scopeDialog.querySelector('[data-week-blocked]');
			warning.hidden = changed && !blocked.size;
			warning.textContent = blocked.size
				? 'Just this week is unavailable. This week’s delivery is past cutoff or closed for: ' + [...blocked].join(', ') + '. You can still submit a permanent change for future deliveries.'
				: 'There are no quantity changes for an existing delivery this week.';
			scopeDialog.querySelector('[data-scope-week]').disabled = !warning.hidden;
			scopeDialog.showModal();
		});
		scopeDialog.querySelector('[data-scope-cancel]').addEventListener('click', () => scopeDialog.close());
		scopeDialog.addEventListener('cancel', (event) => {
			event.preventDefault();
			event.stopPropagation();
			scopeDialog.close();
		});
		scopeDialog.querySelector('[data-scope-recurring]').addEventListener('click', () => {
			scopeDialog.close();
			recurringConfirmed = true;
			try {
				editor.requestSubmit();
			} finally {
				recurringConfirmed = false;
			}
		});
	}

	const pickerTrigger = picker?.querySelector('summary');
	pickerTrigger?.addEventListener('click', (event) => {
		if (!['daily', 'weekly'].includes(editor.elements.order_type.value)) event.preventDefault();
	});
	pickerTrigger?.addEventListener('keydown', (event) => {
		if (!['daily', 'weekly'].includes(editor.elements.order_type.value) && ['Enter', ' '].includes(event.key)) event.preventDefault();
	});
	const selectedDays = () => {
		if (editor.elements.order_type.value === 'weekly') {
			return new Set(editor.elements.weekly_day.value ? [editor.elements.weekly_day.value] : []);
		}
		if (editor.elements.order_type.value !== 'daily') return new Set();
		return new Set(Array.from(editor.querySelectorAll('[name="weekdays[]"]:checked'), (day) => day.value));
	};
	const initialDays = editor ? selectedDays() : new Set();
	const productChoices = picker ? Array.from(picker.querySelectorAll('[data-picker-product]')) : [];
	const productInputs = productChoices.map((choice) => choice.querySelector('input'));
	const pickerAll = picker?.querySelector('[data-select-visible]');
	const pickerAdd = picker?.querySelector('[data-add-product]');
	const search = picker?.querySelector('[data-product-search]');
	const updatePicker = () => {
		if (!picker) return;
		const query = search.value.trim().toLocaleLowerCase();
		const category = picker.querySelector('[data-product-category]').value;
		const added = new Set(Array.from(editor.querySelectorAll('[data-product]'), (row) => row.dataset.product));
		productChoices.forEach((choice, index) => {
			const input = productInputs[index];
			input.disabled = added.has(input.value);
			if (input.disabled) input.checked = false;
			choice.hidden = input.disabled || !choice.dataset.search.toLocaleLowerCase().includes(query) ||
				(category !== '' && !choice.dataset.categories.split(' ').includes(category));
		});
		const visible = productInputs.filter((input) => !input.closest('[data-picker-product]').hidden);
		const marked = visible.filter((input) => input.checked).length;
		const selected = productInputs.filter((input) => input.checked).length;
		pickerAll.checked = visible.length > 0 && marked === visible.length;
		pickerAll.indeterminate = marked > 0 && marked < visible.length;
		pickerAll.disabled = !visible.length;
		pickerAdd.disabled = !selected;
		picker.querySelector('[data-product-count]').textContent = selected + ' selected';
		picker.querySelector('[data-no-products]').hidden = visible.length > 0;
	};
	const initialQuantities = new Map();
	const initialName = editor?.elements.name.value ?? '';
	if (editor) {
		if (picker) picker.hidden = false;

		editor.querySelectorAll('[data-original]').forEach((input) => {
			initialQuantities.set(input.name, { label: input.getAttribute('aria-label'), day: input.dataset.day, value: Number(input.value) });
		});
	}

	const currency = new Intl.NumberFormat(document.documentElement.lang || undefined, { style: 'currency', currency: 'USD' });

	const updateEditor = () => {
		if (!editor) return;
		const type = editor.elements.order_type.value;
		const checkedDays = selectedDays();
		const weeklyBilling = editor.elements.billing_frequency.value === 'weekly';
		editor.elements.billing_day.required = weeklyBilling;
		editor.elements.billing_day.closest('label').hidden = !weeklyBilling;
		const canAddProducts = ['daily', 'weekly'].includes(type);
		if (picker) {
			picker.classList.toggle('is-locked', !canAddProducts);
			pickerTrigger.setAttribute('aria-disabled', String(!canAddProducts));
			pickerTrigger.tabIndex = canAddProducts ? 0 : -1;
			if (!canAddProducts) picker.open = false;
			editor.querySelector('[data-order-type-required]').hidden = canAddProducts;
		}
		editor.querySelectorAll('[data-order-days]').forEach((group) => { group.hidden = group.dataset.orderDays !== type; });
		if (editor.elements.weekly_day) editor.elements.weekly_day.required = type === 'weekly';
		const changes = [];
		const estimates = new Map(Array.from(checkedDays, (day) => [day, 0]));
		let hasUnselectedQuantities = false;
		if (editor.elements.name.value !== initialName) changes.push('Standing order name changed');
		editor.querySelectorAll('[name="weekdays[]"]').forEach((day) => {
			if (day.checked !== initialDays.has(day.value)) {
				changes.push(day.closest('label').textContent.trim() + (day.checked ? ' added' : ' removed'));
			}
		});
		const remaining = new Map(initialQuantities);
		editor.querySelectorAll('[data-product]').forEach((row) => {
			let total = 0;
			row.querySelectorAll('[data-original]').forEach((input) => {
				const selected = checkedDays.has(input.dataset.day);
				input.disabled = false;
				input.closest('[data-stepper]').querySelectorAll('button').forEach((button) => { button.disabled = false; });
				const original = initialQuantities.get(input.name)?.value ?? 0;
				const enteredValue = Number(input.value);
				const value = selected ? enteredValue : 0;
				input.closest('[data-stepper]').classList.toggle('is-changed', value !== original);
				total += value;
				if (enteredValue > 0 && !selected) hasUnselectedQuantities = true;
				if (value && estimates.get(input.dataset.day) !== null) {
					const price = row.dataset.price;
					estimates.set(input.dataset.day, price === '' ? null : estimates.get(input.dataset.day) + value * Number(price));
				}
				if (value !== original) changes.push(input.getAttribute('aria-label') + ' · ' + original + ' → ' + value);
				if (enteredValue !== original && ! selected) changes.push(input.getAttribute('aria-label') + ' · ' + original + ' → ' + enteredValue + ' (day not selected)');
				remaining.delete(input.name);
			});
			row.querySelector('[data-week-total]').value = total;
		});
		remaining.forEach(({ label, value }) => {
			if (value) changes.push(label + ' · ' + value + ' → 0');
		});
		const estimateRow = editor.querySelector('[data-editor-estimate]');
		estimateRow.hidden = !checkedDays.size;
		estimateRow.querySelectorAll('[data-day-estimate]').forEach((output) => {
			const estimate = estimates.get(output.dataset.dayEstimate);
			output.value = estimate == null ? '—' : currency.format(estimate);
		});
		const dayEstimates = Array.from(estimates.values());
		estimateRow.querySelector('[data-week-estimate]').value = dayEstimates.includes(null) ? '—' : currency.format(dayEstimates.reduce((sum, value) => sum + value, 0));
		const summary = editor.querySelector('[data-change-summary]');
		summary.hidden = !changes.length;
		summary.querySelector('[data-change-count]').textContent = changes.length + (changes.length === 1 ? ' change to submit' : ' changes to submit');
		summary.querySelector('[data-change-list]').replaceChildren(...changes.map((change) => {
			const item = document.createElement('li');
			item.textContent = change;
			return item;
		}));
		const hasProducts = Boolean(editor.querySelector('[data-schedule-items] [data-product]'));
		editor.querySelector('[data-unselected-quantity-note]').hidden = !hasUnselectedQuantities;
		editor.querySelector('[data-empty-schedule]').hidden = hasProducts;
		editor.querySelector('[data-clear-all-quantities]').disabled = !hasProducts;
		editor.querySelector('[data-remove-all-products]').disabled = !hasProducts;
	};
	if (editor?.elements.order_type) editor.elements.order_type.addEventListener('change', updateEditor);

	const updateAdjustment = (form) => {
		let estimate = 0;
		let hasPrice = true;
		form.querySelectorAll('[data-standing-quantity]').forEach((row) => {
			const input = row.querySelector('[data-original]');
			const value = Number(input.value);
			const delta = value - Number(row.dataset.standingQuantity);
			row.querySelector('[data-delta]').value = delta > 0 ? '+' + delta : delta || '—';
			input.closest('[data-stepper]').classList.toggle('is-changed', delta !== 0);
			const line = value && row.dataset.price === '' ? null : value * Number(row.dataset.price);
			row.querySelector('[data-line-estimate]').value = line === null ? '—' : currency.format(line);
			if (line === null) hasPrice = false;
			else estimate += line;
		});
		const price = hasPrice ? currency.format(estimate) : '—';
		form.querySelector('[data-adjustment-estimate]').value = 'Est. subtotal ' + price;
	};

	app.addEventListener('click', (event) => {
		const button = event.target.closest('button');
		if (!button) return;
		if (button.matches('[data-step]')) {
			const input = button.closest('[data-stepper]').querySelector('input');
			if (button.dataset.step === '1') input.stepUp();
			else input.stepDown();
			input.dispatchEvent(new Event('input', { bubbles: true }));
		} else if (button.matches('[data-add-product]')) {
			const rows = editor.querySelector('[data-schedule-items]');
			productInputs.filter((input) => input.checked && !input.disabled).forEach((input) => {
				const row = editor.querySelector('[data-catalog-product="' + CSS.escape(input.value) + '"]').content.querySelector('tr').cloneNode(true);
				revealControls(row);
				rows.append(row);
			});
			updateEditor();
			updatePicker();
			picker.open = false;
			picker.querySelector('summary').focus();
		} else if (button.matches('[data-remove-product]')) {
			button.closest('tr').remove();
			picker?.querySelector('summary').focus();
			updateEditor();
			updatePicker();
		} else if (button.matches('[data-clear-all-quantities]')) {
			editor.querySelectorAll('[data-schedule-items] [data-original]').forEach((input) => { input.value = '0'; });
			updateEditor();
		} else if (button.matches('[data-remove-all-products]')) {
			if (!window.confirm('Remove every product from this standing order? You can add products again before submitting.')) return;
			editor.querySelector('[data-schedule-items]').replaceChildren();
			updateEditor();
			updatePicker();
			if (picker) picker.querySelector('summary').focus();
			else editor.querySelector('[type="submit"]').focus();
		} else if (button.matches('[data-close-adjustment]')) {
			const details = button.closest('details');
			details.open = false;
			details.querySelector('summary').focus();
		}
	});

	app.addEventListener('input', (event) => {
		if (picker?.contains(event.target)) {
			if (event.target === pickerAll) {
				productChoices.forEach((choice, index) => {
					if (!choice.hidden) productInputs[index].checked = pickerAll.checked;
				});
			}
			updatePicker();
		} else if (editor?.contains(event.target)) updateEditor();
		const adjustment = event.target.closest('[data-adjustment]');
		if (adjustment) updateAdjustment(adjustment);
	});
	app.querySelectorAll('[data-adjustment]').forEach((form) => {
		updateAdjustment(form);
		form.addEventListener('reset', () => requestAnimationFrame(() => updateAdjustment(form)));
	});
	search?.addEventListener('keydown', (event) => { if (event.key === 'Enter') event.preventDefault(); });
	updateEditor();
	updatePicker();
})();
