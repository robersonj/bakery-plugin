(() => {
  const customerDeleteLink = document.querySelector('[data-bo-open-customer-delete]');
  const customerDeleteDialog = document.querySelector('#bo-customer-delete-confirmation');
  if (customerDeleteLink && customerDeleteDialog && typeof customerDeleteDialog.showModal === 'function') {
    const cancelCustomerDelete = customerDeleteDialog.querySelector('[data-bo-cancel-customer-delete]');
    let savedScrollLock = null;
    const lockCustomerDeleteScroll = () => {
      if (savedScrollLock) return;
      savedScrollLock = {
        html: document.documentElement.style.overflow,
        body: document.body.style.overflow,
      };
      document.documentElement.style.overflow = 'hidden';
      document.body.style.overflow = 'hidden';
    };
    const unlockCustomerDeleteScroll = () => {
      if (!savedScrollLock) return;
      document.documentElement.style.overflow = savedScrollLock.html;
      document.body.style.overflow = savedScrollLock.body;
      savedScrollLock = null;
    };
    const openCustomerDeleteModal = () => {
      lockCustomerDeleteScroll();
      customerDeleteDialog.showModal();
      cancelCustomerDelete?.focus();
    };
    if (customerDeleteDialog.open) {
      customerDeleteDialog.removeAttribute('open');
      openCustomerDeleteModal();
    }
    customerDeleteLink.addEventListener('click', (event) => {
      if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
      event.preventDefault();
      openCustomerDeleteModal();
    });
    cancelCustomerDelete?.addEventListener('click', (event) => {
      event.preventDefault();
      customerDeleteDialog.close();
    });
    customerDeleteDialog.addEventListener('close', () => {
      unlockCustomerDeleteScroll();
      const url = new URL(window.location.href);
      if (url.searchParams.get('customer_action') === 'delete') {
        url.searchParams.delete('customer_action');
        if (url.hash === '#bo-customer-delete-confirmation') url.hash = '';
        window.history.replaceState(null, '', url);
      }
      customerDeleteLink.focus();
    });
  }

  const importTrigger = document.querySelector('[data-bo-open-qbo-import]');
  const importDialog = document.querySelector('#bo-qbo-import-dialog');
  if (importTrigger && importDialog) {
    const uploadForm = importDialog.querySelector('form');
    const fileInput = uploadForm.elements.qbo_products_file;
    const previewCheckbox = uploadForm.elements.qbo_preview;
    const fileName = uploadForm.querySelector('[data-bo-qbo-file-name]');
    const submitButton = uploadForm.querySelector('[data-bo-qbo-submit]');
    const updateUploadForm = () => {
      fileName.textContent = fileInput.files[0]?.name || 'No file selected';
      submitButton.textContent = previewCheckbox.checked ? 'Preview import' : 'Import products';
    };
    importTrigger.addEventListener('click', () => {
      updateUploadForm();
      importDialog.showModal();
    });
    importDialog.querySelector('[data-bo-close-qbo-import]').addEventListener('click', () => importDialog.close());
    importDialog.addEventListener('close', () => importTrigger.focus());
    fileInput.addEventListener('change', updateUploadForm);
    previewCheckbox.addEventListener('change', updateUploadForm);
  }

  const bulkDialog = document.querySelector('[data-bo-bulk-edit-dialog]');
  const bulkTrigger = document.querySelector('[data-bo-open-bulk-edit]');
  if (bulkDialog && bulkTrigger) {
    const bulkForm = bulkDialog.querySelector('[data-bo-bulk-edit-form]');
    const deleteBoxes = Array.from(bulkDialog.querySelectorAll('[data-bo-bulk-delete]'));
    const selectedCount = bulkDialog.querySelector('[data-bo-bulk-selected-count]');
    const selectAll = bulkDialog.querySelector('[data-bo-bulk-select-all]');
    const deleteButton = bulkDialog.querySelector('[data-bo-bulk-delete-submit]');
    const updateSelection = () => {
      const count = deleteBoxes.filter((box) => box.checked).length;
      selectedCount.textContent = count + ' selected';
      selectAll.checked = count === deleteBoxes.length;
      selectAll.indeterminate = count > 0 && count < deleteBoxes.length;
      deleteButton.hidden = count === 0;
      deleteButton.textContent = count ? 'Delete ' + count + ' selected' : 'Delete selected';
    };
    const photoInputs = Array.from(bulkForm.querySelectorAll('[data-bo-bulk-photo]'));
    photoInputs.forEach((input) => {
      const preview = input.parentElement.querySelector('img');
      const original = preview.getAttribute('src');
      const initial = input.parentElement.querySelector('.bo-bulk-photo-initial');
      const productName = input.closest('tr').querySelector('[aria-label="Product name"]');
      productName.addEventListener('input', () => {
        initial.textContent = productName.value.match(/\p{L}/u)?.[0] || '?';
      });
      let previewUrl;
      const updatePreview = (file) => {
        if (previewUrl) URL.revokeObjectURL(previewUrl);
        previewUrl = file ? URL.createObjectURL(file) : undefined;
        const photo = previewUrl || original;
        if (photo) preview.src = photo;
        else preview.removeAttribute('src');
        preview.hidden = !photo;
        initial.hidden = Boolean(photo);
      };
      input.addEventListener('change', () => updatePreview(input.files[0]));
      bulkForm.addEventListener('reset', () => {
        updatePreview();
        queueMicrotask(() => { initial.textContent = productName.value.match(/\p{L}/u)?.[0] || '?'; });
      });
    });
    let initialValues = new Map();
    bulkTrigger.addEventListener('click', () => {
      const fields = bulkForm.querySelectorAll('[name^="products["]');
      initialValues = new Map(Array.from(fields, (field) => [field, field.value]));
      bulkDialog.showModal();
    });
    const cancelBulkEdit = () => {
      const hasEdits = Array.from(initialValues).some(([field, originalValue]) =>
        field.isConnected && (field.value !== originalValue || field.validity.badInput)
      );
      const hasPhotos = photoInputs.some((input) => input.isConnected && input.files.length);
      if ((hasEdits || hasPhotos) && !window.confirm('Discard your unsaved product changes and close Bulk Edit?')) return;
      bulkForm.reset();
      updateSelection();
      bulkDialog.close();
    };
    bulkDialog.querySelectorAll('[data-bo-close-bulk-edit]').forEach((button) => button.addEventListener('click', cancelBulkEdit));
    bulkDialog.addEventListener('cancel', (event) => {
      event.preventDefault();
      cancelBulkEdit();
    });
    bulkDialog.addEventListener('close', () => bulkTrigger.focus());
    deleteBoxes.forEach((box) => box.addEventListener('change', updateSelection));
    selectAll.addEventListener('change', () => {
      deleteBoxes.forEach((box) => { box.checked = selectAll.checked; });
      updateSelection();
    });
    bulkForm.addEventListener('submit', (event) => {
      const selected = deleteBoxes.filter((box) => box.checked);
      if (event.submitter === deleteButton && selected.length === 0) {
        event.preventDefault();
        return;
      }
      if (event.submitter !== deleteButton) {
        deleteBoxes.forEach((box) => { box.disabled = true; });
      }
      if (event.submitter === deleteButton) {
        if (!window.confirm('Permanently delete ' + selected.length + ' selected products and their linked WooCommerce products?')) {
          event.preventDefault();
          return;
        }
        event.preventDefault();
        deleteButton.disabled = true;
        deleteButton.textContent = 'Deleting…';
        const payload = new FormData();
        payload.append('action', 'bakery_ordering_bulk_delete_products');
        payload.append('nonce', bulkForm.elements.delete_nonce.value);
        selected.forEach((box) => payload.append('product_ids[]', box.value));
        fetch(bulkForm.elements.ajax_url.value, { method: 'POST', credentials: 'same-origin', body: payload })
          .then((response) => response.json())
          .then((result) => {
            if (!result.success) throw new Error(result.data?.message || 'Products could not be deleted.');
            const deleted = new Set(result.data.deleted.map(String));
            deleteBoxes.filter((box) => deleted.has(box.value)).forEach((box) => box.closest('tr').remove());
            bulkDialog.querySelector('[data-bo-bulk-message]').textContent = deleted.size + ' products deleted.';
            selectAll.checked = false;
            selectAll.indeterminate = false;
            updateSelection();
          })
          .catch((error) => {
            bulkDialog.querySelector('[data-bo-bulk-message]').textContent = error.message;
          })
          .finally(() => {
            deleteButton.disabled = false;
            updateSelection();
          });
        return;
      }
      bulkForm.querySelectorAll('[data-bo-bulk-row]').forEach((row) => {
        const fields = Array.from(row.querySelectorAll('[name^="products["]'));
        if (!fields.some((field) => field.value !== initialValues.get(field))) {
          fields.forEach((field) => { field.disabled = true; });
        }
      });
      bulkForm.elements.bulk_photo_count.value = photoInputs.filter((input) => input.isConnected && input.files.length).length;
    });
    updateSelection();
  }

  const optionDialog = document.querySelector('[data-bo-bulk-option-dialog]');
  if (optionDialog && bulkDialog) {
    const optionForm = optionDialog.querySelector('form');
    const nameInput = optionForm.elements.option_name;
    const addButton = optionForm.querySelector('[type="submit"]');
    const message = optionForm.querySelector('[data-bo-bulk-option-message]');
    const headings = { category: 'Add category', unit: 'Add selling unit', packaged_by: 'Add packaging type' };
    const selectedValues = new WeakMap();
    let sourceSelect;
    const picker = document.createElement('div');
    const triggers = new Map();
    if (typeof picker.showPopover === 'function') {
      picker.className = 'bo-bulk-option-picker';
      picker.setAttribute('popover', 'auto');
      picker.id = 'bo-bulk-option-picker';
      picker.setAttribute('role', 'group');
      bulkDialog.append(picker);
    }
    const focusSelect = (select) => (triggers.get(select) || select)?.focus();
    const refreshTrigger = (select) => {
      const trigger = triggers.get(select);
      if (!trigger) return;
      trigger.textContent = select.selectedOptions[0]?.textContent || '';
      trigger.setAttribute('aria-label', select.getAttribute('aria-label') + ': ' + trigger.textContent);
    };
    let activeTrigger;

    const configurePicker = (select) => {
      if (!picker.isConnected) return;
      const trigger = document.createElement('button');
      trigger.type = 'button';
      trigger.className = 'bo-bulk-option-trigger';
      trigger.setAttribute('aria-controls', picker.id);
      trigger.setAttribute('aria-expanded', 'false');
      select.hidden = true;
      select.after(trigger);
      triggers.set(select, trigger);
      refreshTrigger(select);

      trigger.addEventListener('click', () => {
        const wasOpen = picker.matches(':popover-open');
        if (wasOpen) picker.hidePopover();
        if (wasOpen && activeTrigger === trigger) return;
        activeTrigger?.setAttribute('aria-expanded', 'false');
        activeTrigger = trigger;
        picker.setAttribute('aria-label', select.getAttribute('aria-label'));
        picker.replaceChildren();
        Array.from(select.options).forEach((option) => {
          if (option.disabled) return;
          const item = document.createElement('button');
          const isAdd = option.hasAttribute('data-bo-add-option');
          item.type = 'button';
          item.textContent = option.textContent;
          item.classList.toggle('bo-bulk-option-add', isAdd);
          if (option.selected) item.setAttribute('aria-current', 'true');
          item.addEventListener('click', () => {
            picker.hidePopover();
            select.selectedIndex = option.index;
            select.dispatchEvent(new Event('change'));
            if (!isAdd) trigger.focus();
          });
          picker.append(item);
        });
        const bounds = trigger.getBoundingClientRect();
        picker.style.minWidth = Math.min(bounds.width, window.innerWidth - 16) + 'px';
        picker.showPopover();
        const left = Math.max(8, Math.min(bounds.left, window.innerWidth - picker.offsetWidth - 8));
        const bottom = bounds.bottom + 4;
        const top = bottom + picker.offsetHeight > window.innerHeight - 8
          ? Math.max(8, bounds.top - picker.offsetHeight - 4) : bottom;
        picker.style.left = left + 'px';
        picker.style.top = top + 'px';
        trigger.setAttribute('aria-expanded', 'true');
        (picker.querySelector('[aria-current]') || picker.firstElementChild).focus();
      });
    };

    picker.addEventListener('toggle', (event) => {
      if (event.newState === 'closed') activeTrigger?.setAttribute('aria-expanded', 'false');
    });
    picker.addEventListener('keydown', (event) => {
      if (event.key === 'Escape') {
        event.preventDefault();
        event.stopPropagation();
        picker.hidePopover();
        activeTrigger?.focus();
        return;
      }
      const items = Array.from(picker.children);
      const index = items.indexOf(document.activeElement);
      const next = { ArrowDown: index + 1, ArrowUp: index - 1, Home: 0, End: items.length - 1 }[event.key];
      if (next === undefined) return;
      event.preventDefault();
      items[(next + items.length) % items.length]?.focus();
    });


    bulkDialog.querySelectorAll('[data-bo-bulk-option]').forEach((select) => {
      selectedValues.set(select, select.value);
      configurePicker(select);
      select.addEventListener('change', () => {
        if (!select.selectedOptions[0].hasAttribute('data-bo-add-option')) {
          selectedValues.set(select, select.value);
          refreshTrigger(select);
          return;
        }
        select.value = selectedValues.get(select);
        sourceSelect = select;
        const type = select.dataset.boBulkOption;
        optionDialog.querySelector('h3').textContent = headings[type];
        nameInput.maxLength = type === 'category' ? 80 : 40;
        optionForm.reset();
        message.textContent = '';
        optionDialog.showModal();
      });
    });

    bulkDialog.querySelector('[data-bo-bulk-edit-form]').addEventListener('reset', () => {
      queueMicrotask(() => {
        bulkDialog.querySelectorAll('[data-bo-bulk-option]').forEach((select) => {
          selectedValues.set(select, select.value);
          refreshTrigger(select);
        });
      });
    });

    optionDialog.querySelector('[data-bo-cancel-bulk-option]').addEventListener('click', () => optionDialog.close());
    optionDialog.addEventListener('cancel', (event) => {
      if (addButton.disabled) event.preventDefault();
    });
    optionDialog.addEventListener('close', () => focusSelect(sourceSelect));
    optionForm.addEventListener('submit', async (event) => {
      event.preventDefault();
      if (addButton.disabled) return;
      const type = sourceSelect.dataset.boBulkOption;
      const payload = new FormData(optionForm);
      payload.set('action', 'bakery_ordering_add_bulk_option');
      payload.set('type', type);
      payload.set('name', nameInput.value.trim());
      payload.delete('option_name');
      const cancelButton = optionForm.querySelector('[data-bo-cancel-bulk-option]');
      addButton.disabled = true;
      cancelButton.disabled = true;
      message.textContent = '';
      try {
        const response = await fetch(bulkDialog.querySelector('[name="ajax_url"]').value, { method: 'POST', body: payload });
        const result = await response.json();
        if (!result.success) throw new Error(result.data?.message || 'The option could not be saved.');
        const { value, label } = result.data;
        bulkDialog.querySelectorAll('[data-bo-bulk-option]').forEach((select) => {
          if (select.dataset.boBulkOption === type && !Array.from(select.options).some((option) => option.value === value && !option.hasAttribute('data-bo-add-option'))) {
            select.add(new Option(label, value), select.querySelector('[data-bo-option-divider]'));
          }
        });
        sourceSelect.value = value;
        selectedValues.set(sourceSelect, value);
        refreshTrigger(sourceSelect);
        optionDialog.close();
      } catch (error) {
        message.textContent = error instanceof SyntaxError ? 'The option could not be saved.' : error.message;
      } finally {
        addButton.disabled = false;
        cancelButton.disabled = false;
      }
    });
  }

  const dismissPreview = document.querySelector('[data-bo-dismiss-qbo-preview]');
  dismissPreview?.addEventListener('click', () => {
    const url = new URL(window.location.href);
    url.searchParams.delete('qbo_results');
    window.history.replaceState(window.history.state, '', url);
    dismissPreview.closest('.bo-qbo-results').remove();
    importTrigger?.focus();
  });

  const previewForm = document.querySelector('[data-bo-qbo-preview-form]');
  if (previewForm) {
    const importButton = previewForm.querySelector('button[type="submit"]');
    importButton.disabled = false;
    previewForm.addEventListener('keydown', (event) => {
      if (event.key === 'Enter' && event.target.matches('[data-bo-qbo-field]')) event.preventDefault();
    });
    previewForm.addEventListener('submit', () => {
      const edits = {};
      previewForm.querySelectorAll('[data-bo-qbo-field]').forEach((input) => {
        if (input.value === input.defaultValue) return;
        const row = input.closest('[data-bo-qbo-row]').dataset.boQboRow;
        edits[row] ??= {};
        edits[row][input.dataset.boQboField] = input.value;
      });
      previewForm.elements.qbo_edits.value = JSON.stringify(edits);
      importButton.disabled = true;
    });
  }

  const formatPhone = (value) => {
    let digits = value.replace(/\D/g, '');
    if (digits.length > 10 && digits.startsWith('1')) digits = digits.slice(1);
    digits = digits.slice(0, 10);
    if (digits.length > 6) return '(' + digits.slice(0, 3) + ') ' + digits.slice(3, 6) + '-' + digits.slice(6);
    if (digits.length > 3) return '(' + digits.slice(0, 3) + ') ' + digits.slice(3);
    if (digits.length) return '(' + digits;
    return '';
  };
  document.querySelectorAll('[data-bo-phone]').forEach((input) => {
    input.addEventListener('input', () => { input.value = formatPhone(input.value); });
  });
  document.querySelectorAll('[data-bo-tax-upload]').forEach((input) => {
    input.addEventListener('change', () => {
      if (!input.files || !input.files[0]) return;
      const form = input.closest('form');
      const label = input.closest('[data-bo-tax-upload-label]');
      const text = label?.querySelector('[data-bo-tax-upload-text]');
      if (text) text.textContent = 'Uploading…';
      if (label) label.setAttribute('aria-busy', 'true');
      if (form) form.requestSubmit();
    });
  });
  document.querySelectorAll('[data-bo-confirm-tax-delete]').forEach((button) => {
    button.addEventListener('click', (event) => {
      if (!window.confirm('Delete this tax-exempt form? This cannot be undone.')) event.preventDefault();
    });
  });
  document.querySelectorAll('[data-bo-tax-status]').forEach((select) => {
    const form = select.closest('form');
    const uploadSection = form?.querySelector('[data-bo-tax-exempt-upload-section]');
    const updateTaxUploadVisibility = () => {
      if (uploadSection) uploadSection.hidden = select.value !== 'exempt';
    };
    select.addEventListener('change', updateTaxUploadVisibility);
    updateTaxUploadVisibility();
  });
  document.querySelectorAll('[data-bo-customer-history-tabs]').forEach((history) => {
    const tabs = Array.from(history.querySelectorAll('[data-bo-history-tab]'));
    const panels = Array.from(history.querySelectorAll('[data-bo-history-panel]'));
    tabs.forEach((tab) => {
      tab.addEventListener('click', () => {
        tabs.forEach((item) => item.setAttribute('aria-selected', String(item === tab)));
        panels.forEach((panel) => { panel.hidden = panel.id !== tab.dataset.boHistoryTab; });
      });
    });
  });
  document.querySelectorAll('[data-bo-order-preview]').forEach((preview) => {
    const card = preview.querySelector('[data-bo-order-preview-card]');
    if (!card) return;
    let openTimer;
    let closeTimer;
    const cancelOpenTimer = () => {
      if (openTimer) window.clearTimeout(openTimer);
      openTimer = undefined;
    };
    const cancelCloseTimer = () => {
      if (closeTimer) window.clearTimeout(closeTimer);
      closeTimer = undefined;
    };
    const showAfterDelay = () => {
      cancelCloseTimer();
      if (!card.hidden) return;
      cancelOpenTimer();
      openTimer = window.setTimeout(() => { card.hidden = false; }, 1500);
    };
    const scheduleHide = () => {
      cancelOpenTimer();
      cancelCloseTimer();
      closeTimer = window.setTimeout(() => { card.hidden = true; }, 350);
    };
    preview.addEventListener('mouseenter', showAfterDelay);
    preview.addEventListener('mouseleave', scheduleHide);
    preview.addEventListener('focusin', () => {
      cancelOpenTimer();
      cancelCloseTimer();
      card.hidden = false;
    });
    preview.addEventListener('focusout', (event) => {
      if (!preview.contains(event.relatedTarget)) scheduleHide();
    });
  });
  document.querySelectorAll('.bo-catalog-app').forEach((app) => {
	app.querySelectorAll('.bo-product-status-action.is-activate').forEach((button) => {
	  button.addEventListener('click', (event) => {
		const endDate = button.closest('form')?.querySelector('[name="product_end_date"]')?.value;
		const today = new Date();
		const localToday = [today.getFullYear(), String(today.getMonth() + 1).padStart(2, '0'), String(today.getDate()).padStart(2, '0')].join('-');
		if (endDate && endDate < localToday) {
		  event.preventDefault();
		  window.alert('Update the product dates before making it active. Its current end date has already passed.');
		}
	  });
	});
    const categoryFilter = app.querySelector('[data-bo-product-category-filter]');
    if (categoryFilter) {
      const cards = Array.from(app.querySelectorAll('[data-bo-product-categories]'));
      const productSearch = app.querySelector('[data-bo-product-search]');
      const sortAz = app.querySelector('[data-bo-sort-az]');
      const sortRecent = app.querySelector('[data-bo-sort-recent]');
      const clearFilters = app.querySelector('[data-bo-clear-filters]');
      const sortCards = (compare, active) => {
        const grid = app.querySelector('#bo-product-grid');
		const divider = grid?.querySelector('[data-bo-inactive-divider]');
        cards.sort(compare);
		cards.filter((card) => card.dataset.boProductStatus === 'active').forEach((card) => grid?.insertBefore(card, divider));
		cards.filter((card) => card.dataset.boProductStatus === 'inactive').forEach((card) => grid?.appendChild(card));
        [sortAz, sortRecent].forEach((button) => {
          if (!button) return;
          button.classList.toggle('is-active', button === active);
          button.setAttribute('aria-pressed', String(button === active));
        });
      };
      if (sortAz) sortAz.addEventListener('click', () => sortCards((a, b) => a.dataset.boProductName.localeCompare(b.dataset.boProductName, undefined, { sensitivity: 'base' }), sortAz));
      if (sortRecent) sortRecent.addEventListener('click', () => sortCards((a, b) => Number(b.dataset.boProductAdded) - Number(a.dataset.boProductAdded), sortRecent));
      const filterProducts = () => {
        const selected = categoryFilter.value;
        const query = productSearch ? productSearch.value.trim().toLowerCase() : '';
        let visible = 0;
		let visibleInactive = 0;
        cards.forEach((card) => {
          const matchesCategory = !selected || card.dataset.boProductCategories.split(' ').includes(selected);
          const matchesSearch = !query || card.dataset.boProductName.toLowerCase().includes(query)
            || (card.dataset.boProductSku || '').toLowerCase().includes(query);
          const matches = matchesCategory && matchesSearch;
          card.hidden = !matches;
          if (matches) visible += 1;
		  if (matches && card.dataset.boProductStatus === 'inactive') visibleInactive += 1;
          if (!matches) card.querySelectorAll('.bo-product-menu, .bo-card-category-popover, [data-bo-card-schedule-popover]').forEach((panel) => { panel.hidden = true; });
        });
        app.querySelector('[data-bo-filter-count]').textContent = visible + ' of ' + cards.length + ' products';
        app.querySelector('[data-bo-filter-empty]').hidden = visible !== 0;
		const divider = app.querySelector('[data-bo-inactive-divider]');
		if (divider) divider.hidden = visibleInactive === 0;
      };
      const picker = document.createElement('div');
      picker.className = 'bo-filter-picker';
      const trigger = document.createElement('button');
      trigger.type = 'button';
      trigger.className = 'bo-filter-trigger';
      trigger.id = categoryFilter.id;
      categoryFilter.removeAttribute('id');
      categoryFilter.hidden = true;
      trigger.setAttribute('aria-haspopup', 'listbox');
      trigger.setAttribute('aria-expanded', 'false');
      trigger.setAttribute('aria-label', 'Category: ' + categoryFilter.selectedOptions[0].textContent);
      trigger.textContent = categoryFilter.selectedOptions[0].textContent;
      const list = document.createElement('div');
      list.className = 'bo-filter-options';
      list.id = 'bo-category-filter-options';
      list.setAttribute('role', 'listbox');
      list.setAttribute('aria-label', 'Category');
      list.hidden = true;
      trigger.setAttribute('aria-controls', list.id);
      const closePicker = () => {
        list.hidden = true;
        trigger.setAttribute('aria-expanded', 'false');
      };
      const options = Array.from(categoryFilter.options).map((option) => {
        const button = document.createElement('button');
        button.type = 'button';
        button.setAttribute('role', 'option');
        button.setAttribute('aria-selected', String(option.selected));
        button.textContent = option.textContent;
        button.addEventListener('click', () => {
          categoryFilter.value = option.value;
          trigger.textContent = option.textContent;
          trigger.setAttribute('aria-label', 'Category: ' + option.textContent);
          options.forEach((item) => item.setAttribute('aria-selected', String(item === button)));
          filterProducts();
          closePicker();
          trigger.focus();
        });
        list.appendChild(button);
        return button;
      });
      const openPicker = (last = false) => {
        list.hidden = false;
        trigger.setAttribute('aria-expanded', 'true');
        (last ? options[options.length - 1] : options[categoryFilter.selectedIndex]).focus();
      };
      trigger.addEventListener('click', () => list.hidden ? openPicker() : closePicker());
      trigger.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
          event.preventDefault();
          openPicker(event.key === 'ArrowUp');
        }
      });
      list.addEventListener('keydown', (event) => {
        const index = options.indexOf(document.activeElement);
        const moves = { ArrowDown: Math.min(options.length - 1, index + 1), ArrowUp: Math.max(0, index - 1), Home: 0, End: options.length - 1 };
        if (event.key in moves) {
          event.preventDefault();
          options[moves[event.key]].focus();
        } else if (event.key === 'Escape') {
          event.preventDefault();
          closePicker();
          trigger.focus();
        }
      });
      picker.addEventListener('focusout', (event) => {
        if (!picker.contains(event.relatedTarget)) closePicker();
      });
      document.addEventListener('click', (event) => {
        if (!picker.contains(event.target)) closePicker();
      });
      categoryFilter.after(picker);
      picker.append(trigger, list);
      categoryFilter.addEventListener('change', filterProducts);
      if (productSearch) productSearch.addEventListener('input', filterProducts);
      if (clearFilters) clearFilters.addEventListener('click', () => {
        categoryFilter.value = '';
        trigger.textContent = 'All categories';
        trigger.setAttribute('aria-label', 'Category: All categories');
        options.forEach((item, index) => item.setAttribute('aria-selected', String(index === 0)));
        if (productSearch) productSearch.value = '';
        [sortAz, sortRecent].forEach((button) => button?.classList.remove('is-active'));
        filterProducts();
      });
      app.querySelector('[data-bo-product-filters]').hidden = false;
	  sortCards((a, b) => a.dataset.boProductName.localeCompare(b.dataset.boProductName, undefined, { sensitivity: 'base' }));
      filterProducts();
    }
    const photoField = app.querySelector('.bo-live-photo-picker > .bo-field-wide');
    if (photoField && photoField.tagName !== 'FIELDSET') {
      const fieldset = document.createElement('fieldset');
      fieldset.className = photoField.className + ' bo-product-photo-field';
      const legend = document.createElement('legend');
      legend.textContent = photoField.querySelector('.bo-field-label')?.textContent || 'Product photo';
      fieldset.appendChild(legend);
      Array.from(photoField.childNodes).forEach((node) => {
        if (!node.matches || !node.matches('.bo-field-label')) fieldset.appendChild(node);
      });
      photoField.replaceWith(fieldset);
    }
    const baseField = app.querySelector('.bo-base-price-field');
    if (baseField && baseField.tagName !== 'FIELDSET') {
      const fieldset = document.createElement('fieldset');
      fieldset.className = baseField.className;
      const legend = document.createElement('legend');
      legend.textContent = 'Base price';
      fieldset.appendChild(legend);
      Array.from(baseField.childNodes).forEach((node) => {
        if (node.nodeType !== Node.TEXT_NODE && !(node.matches && node.matches('.bo-field-hint'))) fieldset.appendChild(node);
      });
      baseField.replaceWith(fieldset);
    }
    app.querySelectorAll('.bo-product-form legend').forEach((legend) => legend.classList.add('bo-form-section-header'));
    const availabilityField = app.querySelector('.bo-product-weekdays');
    if (availabilityField && !availabilityField.querySelector('[data-bo-product-schedule]')) {
      const schedule = window.bakeryOrderingProductSchedule || {};
      const scheduleRow = document.createElement('div');
      scheduleRow.className = 'bo-product-schedule';
      scheduleRow.dataset.boProductSchedule = '';
      const scheduleHeadingRow = document.createElement('div');
      scheduleHeadingRow.className = 'bo-product-schedule-heading-row';
      const scheduleHeading = document.createElement('strong');
      scheduleHeading.className = 'bo-product-schedule-heading';
      scheduleHeading.textContent = 'Schedule Product (Optional)';
      const seasonalLabel = document.createElement('label');
      seasonalLabel.className = 'bo-product-schedule-recurring';
      const seasonalInput = document.createElement('input');
      seasonalInput.type = 'checkbox';
      seasonalInput.name = 'product_seasonal';
      seasonalInput.value = '1';
      seasonalInput.checked = !!schedule.seasonal;
      seasonalInput.setAttribute('aria-describedby', 'bo-product-seasonal-help');
      seasonalLabel.append(seasonalInput, document.createTextNode('Seasonal product'));
      const recurringLabel = document.createElement('label');
      recurringLabel.className = 'bo-product-schedule-recurring';
      const recurringInput = document.createElement('input');
      recurringInput.type = 'checkbox';
      recurringInput.name = 'product_schedule_recurring';
      recurringInput.checked = !!schedule.recurring;
      recurringLabel.append(recurringInput, document.createTextNode('Recurring'));
      const scheduleActions = document.createElement('div');
      scheduleActions.className = 'bo-product-schedule-actions';
      const clearDatesButton = document.createElement('button');
      clearDatesButton.type = 'button';
      clearDatesButton.className = 'bo-schedule-clear';
      clearDatesButton.textContent = 'Clear Dates';
      clearDatesButton.addEventListener('click', () => {
        scheduleRow.querySelectorAll('input[type="date"]').forEach((input) => {
          input.value = '';
          input.classList.add('is-empty');
          input.dispatchEvent(new Event('input', { bubbles: true }));
        });
      });
      scheduleActions.append(seasonalLabel, recurringLabel, clearDatesButton);
      scheduleHeadingRow.append(scheduleHeading, scheduleActions);
      scheduleRow.appendChild(scheduleHeadingRow);
      [['product_start_date', 'Start date', schedule.start || ''], ['product_end_date', 'End date', schedule.end || '']].forEach(([name, labelText, value]) => {
        const label = document.createElement('label');
        label.textContent = labelText;
        const input = document.createElement('input');
        input.type = 'date';
        input.name = name;
        input.value = value;
        input.classList.toggle('is-empty', !value);
        input.addEventListener('input', () => input.classList.toggle('is-empty', !input.value));
        label.appendChild(input);
        scheduleRow.appendChild(label);
      });
      const scheduleHint = document.createElement('p');
      scheduleHint.className = 'bo-product-schedule-hint';
      scheduleHint.id = 'bo-product-seasonal-help';
      const start = scheduleRow.querySelector('[name="product_start_date"]');
      const end = scheduleRow.querySelector('[name="product_end_date"]');
      const updateSeasonalDates = () => {
        start.required = seasonalInput.checked;
        end.required = seasonalInput.checked;
        end.min = seasonalInput.checked ? start.value : '';
        scheduleHint.textContent = seasonalInput.checked
          ? 'Choose a start date and an end date before saving this seasonal product.'
          : 'Leave both dates blank for year-round availability.';
      };
      seasonalInput.addEventListener('change', updateSeasonalDates);
      start.addEventListener('input', updateSeasonalDates);
      updateSeasonalDates();
      scheduleRow.appendChild(scheduleHint);
      availabilityField.appendChild(scheduleRow);
    }
    const pricingBaseField = app.querySelector('.bo-base-price-field');
    if (pricingBaseField && !pricingBaseField.querySelector('[data-bo-attached-pricing-groups]')) {
      const pricingSpot = document.createElement('div');
      pricingSpot.className = 'bo-attached-pricing-groups';
      pricingSpot.dataset.boAttachedPricingGroups = '';
      const groupLabels = Array.from(app.querySelectorAll('.bo-price-grid > label'));
      if (groupLabels.length) {
        const heading = document.createElement('strong');
        heading.textContent = 'Pricing groups';
        pricingSpot.appendChild(heading);
        groupLabels.forEach((label) => {
          const row = document.createElement('div');
          row.className = 'bo-attached-pricing-group';
          const name = document.createElement('span');
          name.textContent = Array.from(label.childNodes).find((node) => node.nodeType === Node.TEXT_NODE)?.textContent.trim() || 'Pricing group';
          const price = document.createElement('span');
          price.className = 'bo-attached-pricing-value';
          const input = label.querySelector('input');
          const updatePrice = () => { price.textContent = input && input.value !== '' ? '$' + Number(input.value).toFixed(2) : '—'; };
          updatePrice();
          input?.addEventListener('input', updatePrice);
          row.append(name, price);
          pricingSpot.appendChild(row);
        });
      } else {
        const emptyMessage = document.createElement('div');
        emptyMessage.textContent = 'No pricing groups attached.';
        pricingSpot.appendChild(emptyMessage);
      }
      const addPricingGroup = document.createElement('button');
      addPricingGroup.type = 'button';
      addPricingGroup.className = 'bo-card-add-category bo-add-pricing-group';
      addPricingGroup.textContent = '+ Pricing Group';
      const pricingPicker = document.createElement('div');
      pricingPicker.className = 'bo-pricing-group-picker';
      pricingPicker.hidden = true;
      pricingPicker.textContent = groupLabels.length ? 'Choose a pricing group.' : 'No pricing groups available.';
      addPricingGroup.addEventListener('click', () => { pricingPicker.hidden = !pricingPicker.hidden; });
      pricingSpot.append(addPricingGroup, pricingPicker);
      pricingBaseField.appendChild(pricingSpot);
    }
    const selectedCategories = app.querySelector('[data-bo-selected-categories]');
    const categorySearch = app.querySelector('[data-bo-category-search]');
    const categoryResults = app.querySelector('[data-bo-category-results]');
    const addSelectedCategory = (name, id, isNew = false) => {
      if (!selectedCategories) return false;
      const key = isNew ? name.toLowerCase() : String(id);
      const exists = Array.from(selectedCategories.querySelectorAll('input')).some((input) => String(input.value).toLowerCase() === key);
      if (exists) return false;
      const label = document.createElement('label');
      label.className = 'bo-selected-category';
      const checkbox = document.createElement('input');
      checkbox.type = 'checkbox';
      checkbox.checked = true;
      checkbox.name = isNew ? 'new_product_categories[]' : 'product_categories[]';
      checkbox.value = isNew ? name : id;
      const text = document.createElement('span');
      text.textContent = name;
      const remove = document.createElement('button');
      remove.type = 'button';
      remove.textContent = '×';
      remove.setAttribute('aria-label', 'Remove ' + name);
      remove.dataset.boRemoveSelectedCategory = '';
      label.append(checkbox, text, remove);
      selectedCategories.append(label);
      return true;
    };
    const refreshCategoryResults = () => {
      if (!categorySearch || !categoryResults) return;
      const query = categorySearch.value.trim().toLowerCase();
      const selected = new Set(Array.from(selectedCategories?.querySelectorAll('input[name="product_categories[]"]') || []).map((input) => String(input.value)));
      let visible = 0;
      categoryResults.querySelectorAll('[data-bo-select-category]').forEach((option) => {
        const matches = option.dataset.categoryName.toLowerCase().includes(query) && !selected.has(String(option.dataset.categoryId));
        option.hidden = !matches;
        if (matches) visible++;
      });
      const empty = categoryResults.querySelector('[data-bo-category-no-results]');
      if (empty) empty.hidden = visible > 0;
    };
    app.addEventListener('click', (event) => {
      const open = event.target.closest('[data-bo-open-form]');
      if (open) {
        const selector = open.dataset.boOpenForm === 'group' ? '.bo-group-form-wrap' : '.bo-product-form-wrap';
        const form = app.querySelector(selector);
        if (form) {
          form.hidden = false;
          if (open.dataset.boOpenForm === 'product') {
            const preview = app.querySelector('.bo-live-preview-wrap');
            if (preview) preview.hidden = false;
          }
          form.scrollIntoView({ behavior: 'smooth', block: 'start' });
          const field = form.querySelector('input:not([type=hidden]):not([type=file])');
          if (field) field.focus({ preventScroll: true });
        }
      }
      const categoryOption = event.target.closest('[data-bo-select-category]');
      if (categoryOption) {
        addSelectedCategory(categoryOption.dataset.categoryName, categoryOption.dataset.categoryId);
        if (categorySearch) {
          categorySearch.value = '';
          categorySearch.setAttribute('aria-expanded', 'false');
        }
        if (categoryResults) categoryResults.hidden = true;
        refreshCategoryResults();
      }
      const removeSelectedCategory = event.target.closest('[data-bo-remove-selected-category]');
      if (removeSelectedCategory) {
        removeSelectedCategory.closest('.bo-selected-category')?.remove();
        refreshCategoryResults();
      }
      const addCategoryButton = event.target.closest('[data-bo-add-category]');
      if (addCategoryButton) {
        const row = app.querySelector('[data-bo-new-category-row]');
        if (row) {
          row.hidden = false;
          row.querySelector('[data-bo-new-category]')?.focus();
        }
      }
      const confirmCategoryButton = event.target.closest('[data-bo-confirm-category]');
      if (confirmCategoryButton) {
        const row = confirmCategoryButton.closest('[data-bo-new-category-row]');
        const input = row?.querySelector('[data-bo-new-category]');
        const name = input ? input.value.trim().slice(0, 80) : '';
        if (!name || !selectedCategories) {
          input?.focus();
          return;
        }
        const existingOption = Array.from(categoryResults?.querySelectorAll('[data-bo-select-category]') || []).find((option) => option.dataset.categoryName.toLowerCase() === name.toLowerCase());
        const added = existingOption
          ? addSelectedCategory(existingOption.dataset.categoryName, existingOption.dataset.categoryId)
          : addSelectedCategory(name, '', true);
        if (!added) {
          input.setCustomValidity('This category is already selected.');
          input.reportValidity();
          return;
        }
        input.setCustomValidity('');
        input.value = '';
        row.hidden = true;
        refreshCategoryResults();
      }
      const addUnitButton = event.target.closest('[data-bo-add-unit]');
      if (addUnitButton) {
        const row = app.querySelector('[data-bo-new-unit-row]');
        if (row) {
          row.hidden = false;
          row.querySelector('[data-bo-new-unit]')?.focus();
        }
      }
      const confirmUnitButton = event.target.closest('[data-bo-confirm-unit]');
      if (confirmUnitButton) {
        const row = confirmUnitButton.closest('[data-bo-new-unit-row]');
        const input = row?.querySelector('[data-bo-new-unit]');
        const select = app.querySelector('[data-bo-unit]');
        const unit = input ? input.value.trim().slice(0, 40) : '';
        if (!unit || !select) {
          input?.focus();
          return;
        }
        let option = Array.from(select.options).find((item) => item.value.toLowerCase() === unit.toLowerCase());
        if (!option) {
          option = new Option(unit, unit);
          select.add(option);
        }
        select.value = option.value;
        input.value = '';
        row.hidden = true;
        updatePreview();
      }
      const addPackagingButton = event.target.closest('[data-bo-add-packaging]');
      if (addPackagingButton) {
        const row = app.querySelector('[data-bo-new-packaging-row]');
        if (row) {
          row.hidden = false;
          row.querySelector('[data-bo-new-packaging]')?.focus();
        }
      }
      const confirmPackagingButton = event.target.closest('[data-bo-confirm-packaging]');
      if (confirmPackagingButton) {
        const row = confirmPackagingButton.closest('[data-bo-new-packaging-row]');
        const input = row?.querySelector('[data-bo-new-packaging]');
        const select = app.querySelector('[data-bo-packaging-select]');
        const name = input ? input.value.trim().slice(0, 40) : '';
        if (!name || !select) {
          input?.focus();
          return;
        }
        let option = Array.from(select.options).find((item) => item.value.toLowerCase() === name.toLowerCase());
        if (!option) {
          option = new Option(name, name);
          select.add(option);
        }
        select.value = option.value;
        input.value = '';
        row.hidden = true;
      }
      const removeImageButton = event.target.closest('[data-bo-remove-image]');
      if (removeImageButton) {
        if (removeImageButton.disabled) return;
        if (!window.confirm('Remove this product photo? The change will take effect when you save the product.')) return;
        const flag = app.querySelector('[data-bo-remove-image-flag]');
        if (flag) flag.value = '1';
        removeImageButton.disabled = true;
        const pickerPreview = app.querySelector('.bo-upload-preview');
        if (pickerPreview) {
          const icon = pickerPreview.querySelector('.bo-upload-placeholder-overlay');
          if (icon) icon.hidden = false;
          pickerPreview.querySelectorAll('img').forEach((image) => image.remove());
        }
        const status = app.querySelector('[data-bo-image-status]');
        if (status) status.textContent = 'Photo will be removed when you save.';
        const liveImage = app.querySelector('[data-preview-image]');
        if (liveImage) liveImage.src = liveImage.dataset.defaultSrc || '';
      }
      const editCardCategoryButton = event.target.closest('[data-bo-edit-card-category]');
      if (editCardCategoryButton) {
        const card = editCardCategoryButton.closest('.bo-product-card');
        const popover = card?.querySelector('[data-bo-card-category-edit-popover]');
        const shouldOpen = popover?.hidden;
        app.querySelectorAll('[data-bo-card-category-popover], [data-bo-card-category-edit-popover]').forEach((panel) => { panel.hidden = true; });
        app.querySelectorAll('[data-bo-card-schedule-popover]').forEach((panel) => { panel.hidden = true; });
        if (popover) {
          popover.hidden = !shouldOpen;
          const idInput = popover.querySelector('[data-bo-edit-category-id]');
          const nameInput = popover.querySelector('[data-bo-edit-category-name]');
          const categorySelect = popover.querySelector('select[name="new_category_id"]');
          if (idInput) idInput.value = editCardCategoryButton.dataset.categoryId || '';
          if (nameInput) {
            nameInput.value = editCardCategoryButton.dataset.categoryName || '';
            if (shouldOpen) (categorySelect || nameInput).focus();
          }
        }
      }
      const switchCategoryButton = event.target.closest('button[value="switch_category"]');
      if (switchCategoryButton) {
        const categoryNameInput = switchCategoryButton.closest('form')?.querySelector('[data-bo-edit-category-name]');
        if (categoryNameInput) categoryNameInput.required = false;
      }
      const cardCategoryButton = event.target.closest('[data-bo-open-card-category]');
      if (cardCategoryButton) {
        const card = cardCategoryButton.closest('.bo-product-card');
        const popover = card?.querySelector('[data-bo-card-category-popover]');
        const shouldOpen = popover?.hidden;
        app.querySelectorAll('[data-bo-card-category-popover], [data-bo-card-category-edit-popover]').forEach((panel) => { panel.hidden = true; });
        app.querySelectorAll('[data-bo-card-schedule-popover]').forEach((panel) => { panel.hidden = true; });
        if (popover) {
          popover.hidden = !shouldOpen;
          if (shouldOpen) popover.querySelector('select, input')?.focus();
        }
      }
      if (!editCardCategoryButton && !cardCategoryButton && !event.target.closest('.bo-card-category-popover')) {
        app.querySelectorAll('[data-bo-card-category-popover], [data-bo-card-category-edit-popover]').forEach((panel) => { panel.hidden = true; });
      }
      const cardScheduleButton = event.target.closest('[data-bo-open-card-schedule]');
      if (cardScheduleButton) {
        const card = cardScheduleButton.closest('.bo-product-card');
        const popover = card?.querySelector('[data-bo-card-schedule-popover]');
        const shouldOpen = popover?.hidden;
        app.querySelectorAll('[data-bo-card-schedule-popover]').forEach((panel) => {
          panel.hidden = true;
          panel.closest('.bo-product-card')?.querySelector('[data-bo-open-card-schedule]')?.setAttribute('aria-expanded', 'false');
        });
        app.querySelectorAll('[data-bo-card-category-popover], [data-bo-card-category-edit-popover]').forEach((panel) => { panel.hidden = true; });
        if (popover) {
          popover.hidden = !shouldOpen;
          cardScheduleButton.setAttribute('aria-expanded', shouldOpen ? 'true' : 'false');
          if (shouldOpen) popover.querySelector('input[type="date"]')?.focus();
        }
      }
      if (!cardScheduleButton && !event.target.closest('.bo-card-schedule-popover')) {
        app.querySelectorAll('[data-bo-card-schedule-popover]').forEach((panel) => {
          panel.hidden = true;
          panel.closest('.bo-product-card')?.querySelector('[data-bo-open-card-schedule]')?.setAttribute('aria-expanded', 'false');
        });
      }
      const menuButton = event.target.closest('[data-bo-menu]');
      app.querySelectorAll('.bo-product-menu').forEach((menu) => {
        if (!menuButton || menu !== menuButton.parentElement.querySelector('.bo-product-menu')) menu.hidden = true;
      });
      if (menuButton) {
        const menu = menuButton.parentElement.querySelector('.bo-product-menu');
        menu.hidden = !menu.hidden;
      }
      if (event.target.matches('[data-bo-image]')) return;
    });
    if (categorySearch && categoryResults) {
      categorySearch.addEventListener('focus', () => {
        refreshCategoryResults();
        categoryResults.hidden = false;
        categorySearch.setAttribute('aria-expanded', 'true');
      });
      categorySearch.addEventListener('input', () => {
        refreshCategoryResults();
        categoryResults.hidden = false;
        categorySearch.setAttribute('aria-expanded', 'true');
      });
      categorySearch.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
          categoryResults.hidden = true;
          categorySearch.setAttribute('aria-expanded', 'false');
        }
      });
      document.addEventListener('click', (event) => {
        if (!event.target.closest('.bo-category-picker')) {
          categoryResults.hidden = true;
          categorySearch.setAttribute('aria-expanded', 'false');
        }
      });
    }
    const livePreview = app.querySelector('.bo-live-preview-wrap');
    const updatePreview = () => {
      const productForm = app.querySelector('.bo-product-form');
      if (!productForm || !livePreview) return;
      const value = (name) => {
        const element = productForm.querySelector('[name="' + name + '"]');
        return element ? element.value : '';
      };
      const productName = value('product_name').trim();
      const unitName = value('item_unit').trim() || 'Each';
      const packagedBy = value('packaged_by').trim();
      const quantity = Math.max(1, parseInt(value('order_increment'), 10) || 1);
      const includedQuantity = Math.max(0, parseInt(value('unit_quantity'), 10) || 0);
      const previewName = livePreview.querySelector('[data-preview-name]');
      if (previewName) previewName.textContent = productName || 'Product name';
      const description = livePreview.querySelector('[data-preview-description]');
      if (description) description.textContent = value('description').trim() || 'Product description will appear here.';
      let rule = 'Sold by ' + unitName.toLowerCase() + '.';
      if (quantity > 1) {
        rule += ' Ordered in multiples of ' + quantity + '.';
      } else if (includedQuantity > 0) {
        if (packagedBy) {
          rule += ' Packaged in ' + packagedBy.toLowerCase() + ' of ' + includedQuantity + '.';
        } else {
          const packageLabel = unitName;
          rule += ' ' + packageLabel.charAt(0).toUpperCase() + packageLabel.slice(1) + ' includes ' + includedQuantity + (includedQuantity === 1 ? ' piece.' : ' pieces.');
        }
      }
      livePreview.querySelectorAll('[data-preview-unit], [data-preview-rule]').forEach((node) => { node.textContent = rule; });
      const unitSuffixes = { each: 'ea', dozen: 'doz', pound: 'lb' };
      const unitSuffix = unitSuffixes[unitName.toLowerCase()] || unitName.toLowerCase();
      const baseMoney = productForm.querySelector('.bo-base-price-field .bo-money-input');
      if (baseMoney) {
        let baseUnit = baseMoney.querySelector('[data-bo-base-price-unit]');
        if (!baseUnit) {
          baseUnit = document.createElement('span');
          baseUnit.className = 'bo-money-unit-suffix';
          baseUnit.setAttribute('data-bo-base-price-unit', '');
          baseMoney.appendChild(baseUnit);
        }
        baseUnit.textContent = unitName.toLowerCase();
      }
      livePreview.querySelectorAll('[data-preview-price-unit]').forEach((node) => { node.textContent = ' / ' + unitSuffix; });
      const baseValue = value('base_price');
      const base = livePreview.querySelector('[data-preview-base]');
      if (base) base.textContent = baseValue !== '' ? '$' + Number(baseValue).toFixed(2) : '—';
      const baseSuffix = base?.parentElement.querySelector('[data-preview-price-unit]');
      if (baseSuffix) baseSuffix.hidden = baseValue === '';
      const weekdayNames = { monday: 'Monday', tuesday: 'Tuesday', wednesday: 'Wednesday', thursday: 'Thursday', friday: 'Friday', saturday: 'Saturday', sunday: 'Sunday' };
      const selectedWeekdays = Array.from(productForm.querySelectorAll('[name="available_weekdays[]"]:checked')).map((input) => weekdayNames[input.value]).filter(Boolean);
      const availability = livePreview.querySelector('[data-preview-availability]');
      if (availability) availability.textContent = selectedWeekdays.length === 7 ? 'Available every day' : (selectedWeekdays.length ? 'Available ' + selectedWeekdays.join(', ') : 'No weekdays selected');
      productForm.querySelectorAll('[name^="group_prices["]').forEach((input) => {
        const match = input.name.match(/^group_prices\[(\d+)\]$/);
        if (!match) return;
        const output = livePreview.querySelector('[data-preview-group="' + match[1] + '"]');
        if (output) output.textContent = input.value !== '' ? '$' + Number(input.value).toFixed(2) : '—';
        const suffix = output?.parentElement.querySelector('[data-preview-price-unit]');
        if (suffix) suffix.hidden = input.value === '';
      });
    };
    app.addEventListener('input', (event) => {
      if (event.target.closest('.bo-product-form')) updatePreview();
    });
    app.addEventListener('change', (event) => {
      if (event.target.closest('.bo-product-form')) updatePreview();
    });
    updatePreview();
    app.addEventListener('change', (event) => {
      if (!event.target.matches('[data-bo-image]') || !event.target.files || !event.target.files[0]) return;
      const file = event.target.files[0];
      if (!file.type.startsWith('image/')) return;
      const preview = app.querySelector('.bo-upload-preview');
      const removeFlag = app.querySelector('[data-bo-remove-image-flag]');
      if (removeFlag) removeFlag.value = '0';
      const removeButton = app.querySelector('[data-bo-remove-image]');
      if (removeButton) removeButton.disabled = false;
      const status = app.querySelector('[data-bo-image-status]');
      if (status) status.textContent = '';
      if (preview) {
        const image = document.createElement('img');
        image.alt = 'Selected product photo preview';
        image.src = URL.createObjectURL(file);
        preview.querySelectorAll('img').forEach((oldImage) => oldImage.remove());
        const emptyIcon = preview.querySelector('.bo-upload-placeholder-overlay');
        if (emptyIcon) emptyIcon.hidden = true;
        preview.append(image);
        const liveImage = app.querySelector('[data-preview-image]');
        if (liveImage) liveImage.src = image.src;
      }
    });
    app.querySelectorAll('[data-bo-card-category-edit-popover]').forEach((form) => {
      form.addEventListener('submit', (event) => {
        if (event.submitter?.value === 'remove_from_product' && !window.confirm('Remove this category from the product?')) event.preventDefault();
      });
    });
    app.querySelectorAll('[data-bo-confirm]').forEach((form) => {
      form.addEventListener('submit', (event) => {
        if (!window.confirm(form.dataset.boConfirm)) event.preventDefault();
      });
    });
    const groupForm = app.querySelector('.bo-group-form-wrap:not([hidden])');
    if (groupForm) groupForm.scrollIntoView({ block: 'start' });
    const productForm = app.querySelector('.bo-product-form-wrap:not([hidden])');
    if (productForm) productForm.scrollIntoView({ block: 'start' });
  });
  document.querySelectorAll('.bo-customer-search').forEach((search) => {
    const grid = search.closest('.bo-customer-panel')?.querySelector('.bo-customer-grid');
    if (!grid) return;
    const cards = Array.from(grid.querySelectorAll('[data-bo-customer-card]'));
    let empty = grid.querySelector('.bo-customer-live-empty');
    if (!empty) {
      empty = document.createElement('p');
      empty.className = 'bo-customer-live-empty';
      empty.textContent = 'No customers match that search.';
      empty.hidden = true;
      grid.append(empty);
    }
    const filterCustomers = () => {
      const query = search.querySelector('input')?.value.trim().toLowerCase() || '';
      let visible = 0;
      cards.forEach((card) => {
        const matches = !query || card.dataset.boCustomerCard.includes(query);
        card.hidden = !matches;
        if (matches) visible += 1;
      });
      empty.hidden = visible !== 0 || !query;
    };
    search.querySelector('input')?.addEventListener('input', filterCustomers);
  });
})();

(() => {
  document.querySelectorAll('[data-bo-calendar-preview]').forEach((wrap) => {
    const chip = wrap.querySelector('a');
    const card = wrap.querySelector('[role="tooltip"]');
    if (!chip || !card) return;
    let timer;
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
    wrap.addEventListener('mouseleave', () => {
      if (document.activeElement !== chip) hide();
      else if (!card.hidden && !chip.matches(':focus-visible')) hide();
    });
    chip.addEventListener('focus', show);
    chip.addEventListener('blur', hide);
    chip.addEventListener('keydown', (event) => { if (event.key === 'Escape') hide(); });
    window.addEventListener('scroll', hide, true);
    window.addEventListener('resize', hide);
  });
})();

(() => {
  const dialog = document.querySelector('[data-bo-calendar-move-dialog]');
  if (!dialog || typeof dialog.showModal !== 'function') return;
  const form = dialog.querySelector('form');
  const description = dialog.querySelector('[data-bo-calendar-move-description]');
  let dragging;
  let returnFocus;
  const clearTargets = () => {
    document.querySelectorAll('.is-drop-target').forEach((cell) => cell.classList.remove('is-drop-target'));
  };
  const open = (chip, date = '') => {
    let target;
    try { target = JSON.parse(chip.dataset.boMoveTarget); } catch { return; }
    form.elements.source.value = target.source;
    form.elements.order_id.value = target.order_id;
    form.elements.delivery_date.value = target.delivery_date || '';
    form.elements.new_date.value = date || '';
    form.elements.customer_approved.checked = false;
    description.textContent = chip.dataset.boMoveName + ' · ' + chip.dataset.boMoveDate;
    returnFocus = chip;
    dialog.showModal();
  };
  document.querySelectorAll('[data-bo-move-target]').forEach((chip) => {
    chip.addEventListener('dragstart', (event) => {
      dragging = chip;
      event.dataTransfer.effectAllowed = 'move';
      event.dataTransfer.setData('text/plain', chip.dataset.boMoveName);
    });
    chip.addEventListener('dragend', () => { dragging = null; clearTargets(); });
    chip.closest('[data-bo-calendar-preview]')?.querySelector('[data-bo-calendar-move-button]')
      ?.addEventListener('click', () => open(chip));
  });
  document.querySelectorAll('[data-bo-calendar-drop]').forEach((cell) => {
    const allowed = () => dragging && !cell.classList.contains('is-closed')
      && cell.dataset.boCalendarDrop !== dragging.dataset.boMoveDate
      && cell.dataset.boCalendarDrop >= form.elements.new_date.min;
    cell.addEventListener('dragover', (event) => {
      if (!allowed()) return;
      event.preventDefault();
      event.dataTransfer.dropEffect = 'move';
      cell.classList.add('is-drop-target');
    });
    cell.addEventListener('dragleave', (event) => {
      if (!cell.contains(event.relatedTarget)) cell.classList.remove('is-drop-target');
    });
    cell.addEventListener('drop', (event) => {
      if (!allowed()) return;
      event.preventDefault();
      const chip = dragging;
      dragging = null;
      clearTargets();
      open(chip, cell.dataset.boCalendarDrop);
    });
  });
  dialog.querySelector('[data-bo-calendar-move-cancel]').addEventListener('click', () => dialog.close());
  dialog.addEventListener('close', () => returnFocus?.focus());
})();
