(function () {
	'use strict';

	var form = document.querySelector('[data-bo-manager-refund]');
	if (!form) {
		return;
	}

	var rows = Array.prototype.slice.call(form.querySelectorAll('[data-bo-refund-row]'));
	var toggleBtn = form.querySelector('[data-bo-refund-toggle]');
	var totalEl = form.querySelector('[data-bo-refund-total]');
	var submitBtn = form.querySelector('[data-bo-refund-submit]');
	var hintEl = form.querySelector('[data-bo-refund-hint]');
	var confirmedInput = form.querySelector('[data-bo-refund-confirmed]');
	var expectedTotal = form.querySelector('[data-bo-refund-expected-total]');
	var dialog = document.querySelector('[data-bo-refund-dialog]');
	var dialogTitle = dialog ? dialog.querySelector('[data-bo-dialog-title]') : null;
	var dialogBody = dialog ? dialog.querySelector('[data-bo-dialog-body]') : null;
	var dialogCancel = dialog ? dialog.querySelector('[data-bo-dialog-cancel]') : null;
	var dialogConfirm = dialog ? dialog.querySelector('[data-bo-dialog-confirm]') : null;

	var customer = form.getAttribute('data-customer') || 'Customer';
	var isManual = form.getAttribute('data-is-manual') === '1';
	var currencySymbol = form.getAttribute('data-currency-symbol') || '$';
	var decimals = parseInt(form.getAttribute('data-decimals') || '2', 10);
	var maxOrderTotal = parseFloat(form.getAttribute('data-max-total') || '0');
	var factor = Math.pow(10, decimals);

	function roundMoney(value) {
		// Round non-negative amounts using the same steps as PHP 8.4.
		if (value === 0) {
			return 0;
		}
		var integral = Math.floor(decimals > 0 ? value * factor : value);
		if (decimals > 0 && (integral + 1) / factor === value) {
			integral++;
		} else if ((decimals > 0 ? integral / factor : integral) > value) {
			integral--;
		}
		var midpoint = decimals > 0 ? (integral + 0.5) / factor : integral + 0.5;
		if (value >= midpoint) {
			integral++;
		}
		return decimals > 0 ? integral / factor : integral;
	}

	function formatMoney(value) {
		return currencySymbol + roundMoney(value).toFixed(decimals);
	}

	function lineAmount(charge, qty) {
		if (!charge || !charge.qty || qty <= 0) {
			return 0;
		}
		if (charge.amounts && Number.isInteger(qty) && typeof charge.amounts[qty] === 'number') {
			return charge.amounts[qty];
		}
		var ratio = qty / charge.qty;
		var sum = 0;
		for (var i = 0; i < charge.parts.length; i++) {
			sum += roundMoney(charge.parts[i] * ratio);
		}
		return roundMoney(sum);
	}

	function parseQty(input, maxQty) {
		var raw = parseFloat(input.value);
		if (isNaN(raw) || raw < 0) {
			raw = 0;
		}
		if (raw > maxQty) {
			raw = maxQty;
		}
		return raw;
	}

	function formatQty(value) {
		return String(Number(value.toFixed(8)));
	}

	function getState() {
		var total = 0;
		var selectedLines = 0;
		var selectedUnits = 0;
		var refundableRows = 0;
		var maxedRows = 0;

		rows.forEach(function (row) {
			var input = row.querySelector('[data-bo-refund-qty]');
			var amountEl = row.querySelector('[data-bo-line-total]');
			var maxQty = parseFloat(row.getAttribute('data-max-qty') || '0');
			var charge = null;
			try {
				charge = JSON.parse(row.getAttribute('data-charge') || 'null');
			} catch (e) {
				charge = null;
			}
			if (!input || maxQty <= 0) {
				return;
			}
			refundableRows++;
			var qty = parseQty(input, maxQty);
			if (Math.abs(qty - maxQty) < 1e-9) {
				maxedRows++;
			}
			var decBtn = row.querySelector('[data-bo-step="-1"]');
			var incBtn = row.querySelector('[data-bo-step="1"]');
			if (decBtn) {
				decBtn.disabled = qty <= 0;
			}
			if (incBtn) {
				incBtn.disabled = qty >= maxQty - 1e-9;
			}
			var amt = lineAmount(charge, qty);
			if (amountEl) {
				amountEl.textContent = formatMoney(amt);
			}
			if (qty > 0) {
				selectedLines++;
				selectedUnits += qty;
				total = roundMoney(total + amt);
			}
		});

		return {
			total: total,
			overMax: total > maxOrderTotal + 0.00000001,
			selectedLines: selectedLines,
			selectedUnits: selectedUnits,
			allMaxed: refundableRows > 0 && maxedRows === refundableRows,
			refundableRows: refundableRows
		};
	}

	function render() {
		var state = getState();
		var money = formatMoney(state.total);

		if (totalEl) {
			totalEl.textContent = money;
		}
		if (expectedTotal) {
			expectedTotal.value = roundMoney(state.total).toFixed(decimals);
		}
		if (submitBtn) {
			submitBtn.textContent = isManual ? ('Record ' + money + ' refund') : ('Refund ' + money);
			submitBtn.disabled = state.total <= 0 || state.overMax;
		}
		if (hintEl) {
			hintEl.hidden = state.total > 0 && !state.overMax;
			hintEl.textContent = state.overMax
				? 'This refund exceeds the ' + formatMoney(maxOrderTotal) + ' available to refund. Reduce the quantities.'
				: 'Choose at least one item to refund.';
		}
		if (toggleBtn) {
			toggleBtn.hidden = state.refundableRows === 0;
			toggleBtn.textContent = state.allMaxed ? 'Clear all' : 'Refund all items';
		}
		return state;
	}

	function normalizeInputs() {
		rows.forEach(function (row) {
			var input = row.querySelector('[data-bo-refund-qty]');
			if (input) {
				input.value = formatQty(parseQty(input, parseFloat(row.getAttribute('data-max-qty') || '0')));
			}
		});
	}

	// Quantity control events.
	rows.forEach(function (row) {
		var input = row.querySelector('[data-bo-refund-qty]');
		var maxQty = parseFloat(row.getAttribute('data-max-qty') || '0');
		if (!input) {
			return;
		}
		row.querySelectorAll('[data-bo-step]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				var delta = parseFloat(btn.getAttribute('data-bo-step') || '0');
				var current = parseQty(input, maxQty);
				var next = Math.max(0, Math.min(maxQty, current + delta));
				input.value = formatQty(next);
				render();
			});
		});
		input.addEventListener('input', function () {
			render();
		});
		input.addEventListener('blur', function () {
			input.value = formatQty(parseQty(input, maxQty));
			render();
		});
	});

	if (toggleBtn) {
		toggleBtn.addEventListener('click', function () {
			var state = getState();
			var fillAll = !state.allMaxed;
			rows.forEach(function (row) {
				var input = row.querySelector('[data-bo-refund-qty]');
				var maxQty = parseFloat(row.getAttribute('data-max-qty') || '0');
				if (input && maxQty > 0) {
					input.value = fillAll ? formatQty(maxQty) : '0';
				}
			});
			render();
		});
	}

	// Confirmation and submission.
	var sending = false;
	var dialogTotal = '';

	// Normalize before the browser checks the input's min and max attributes.
	if (submitBtn) {
		submitBtn.addEventListener('click', function () {
			normalizeInputs();
			render();
		});
	}

	form.addEventListener('submit', function (event) {
		if (sending) {
			event.preventDefault();
			return;
		}
		normalizeInputs();
		var state = render();
		if (state.total <= 0 || state.overMax) {
			event.preventDefault();
			return;
		}
		if (!dialog || typeof dialog.showModal !== 'function') {
			return;
		}
		event.preventDefault();
		var money = formatMoney(state.total);
		var items = formatQty(state.selectedUnits) + (state.selectedUnits === 1 ? ' item' : ' items');
		dialogTotal = expectedTotal ? expectedTotal.value : '';

		if (dialogTitle) {
			dialogTitle.textContent = isManual
				? 'Record a ' + money + ' refund for ' + customer + '?'
				: 'Refund ' + money + ' to ' + customer + '?';
		}
		if (dialogBody) {
			dialogBody.textContent = isManual
				? items + " from this order will be recorded as refunded. You'll need to return the money yourself."
				: items + " from this order will be refunded to " + customer + "'s original payment method.";
		}
		if (dialogConfirm) {
			dialogConfirm.textContent = isManual ? ('Yes, record ' + money + ' refund') : ('Yes, refund ' + money);
			dialogConfirm.disabled = false;
		}
		dialog.showModal();
		if (dialogCancel) {
			dialogCancel.focus();
		}
	});

	if (dialog && dialogCancel) {
		dialogCancel.addEventListener('click', function () {
			if (!sending) {
				dialog.close();
			}
		});
	}

	if (dialog && dialogConfirm) {
		dialogConfirm.addEventListener('click', function () {
			if (sending) {
				return;
			}
			normalizeInputs();
			var state = render();
			if (state.total <= 0 || state.overMax || !expectedTotal || expectedTotal.value !== dialogTotal) {
				dialog.close();
				return;
			}
			sending = true;
			dialogConfirm.disabled = true;
			if (dialogCancel) {
				dialogCancel.disabled = true;
			}
			if (submitBtn) {
				submitBtn.disabled = true;
			}
			if (confirmedInput) {
				confirmedInput.value = '1';
			}
			form.submit();
		});
	}

	window.addEventListener('pageshow', function (event) {
		if (event.persisted) {
			sending = false;
			if (confirmedInput) {
				confirmedInput.value = '0';
			}
			if (dialog && dialog.open) {
				dialog.close();
			}
			if (dialogCancel) {
				dialogCancel.disabled = false;
			}
			render();
		}
	});

	render();

})();
