(() => {
  const cart = document.querySelector('[data-bo-cart]');
  if (!cart) return;

  const key = 'bakery-ordering:' + cart.dataset.boCart;
  const drawer = cart.querySelector('.bo-cart-drawer');
  const lines = cart.querySelector('[data-bo-cart-lines]');
  const count = cart.querySelector('[data-bo-cart-count]');
  const status = cart.querySelector('[data-bo-cart-status]');
  const total = cart.querySelector('[data-bo-cart-total]');
  const empty = cart.querySelector('[data-bo-cart-empty]');
  const clear = cart.querySelector('[data-bo-cart-clear]');
  const close = cart.querySelector('.bo-cart-close');
  const checkoutForm = cart.querySelector('[data-bo-cart-checkout-form]');
  const checkoutButton = cart.querySelector('[data-bo-cart-checkout]');
  const checkoutItems = cart.querySelector('[data-bo-cart-checkout-items]');
  const checkoutNote = cart.querySelector('[data-bo-cart-checkout-note]');
  const money = new Intl.NumberFormat(undefined, { style: 'currency', currency: 'USD' });
  let lists = { cart: {}, standing: {} };

  try {
    const saved = JSON.parse(localStorage.getItem(key));
    if (saved?.cart && saved?.standing) lists = saved;
  } catch {}

  function persist() {
    try {
      localStorage.setItem(key, JSON.stringify(lists));
    } catch {
      status.textContent = 'This browser could not save your cart for the next page.';
    }
  }

  if (cart.hasAttribute('data-bo-cart-clear-now')) {
    lists.cart = {};
    persist();
  }

  function save() {
    persist();
    render();
  }

  function bakery_ordering_cart_image_url(value) {
    if (typeof value !== 'string' || !value) return '';
    try {
      const url = new URL(value, window.location.href);
      return url.protocol === 'http:' || url.protocol === 'https:' ? url.href : '';
    } catch {
      return '';
    }
  }

  function bakery_ordering_cart_thumbnail(item) {
    const thumbnail = document.createElement('span');
    const fallback = document.createElement('span');
    thumbnail.className = 'bo-cart-thumbnail';
    fallback.textContent = Array.from(item.name.trim())[0]?.toLocaleUpperCase() || '•';
    fallback.setAttribute('aria-hidden', 'true');
    thumbnail.append(fallback);

    const url = bakery_ordering_cart_image_url(item.image);
    if (url) {
      const image = document.createElement('img');
      image.alt = item.name;
      image.loading = 'lazy';
      image.width = image.height = 52;
      image.addEventListener('error', () => image.remove(), { once: true });
      image.src = url;
      thumbnail.append(image);
    }

    return thumbnail;
  }

  function render() {
    const entries = Object.values(lists.cart);
    count.textContent = entries.length;
    count.hidden = !entries.length;
    lines.hidden = !entries.length;
    empty.hidden = !!entries.length;
    clear.hidden = !entries.length;
    lines.replaceChildren();
    for (const item of entries) {
      const row = document.createElement('li');
      const heading = document.createElement('div');
      const details = document.createElement('div');
      const name = document.createElement('strong');
      const price = document.createElement('small');
      const actions = document.createElement('div');
      const stepper = document.createElement('div');
      const quantity = document.createElement('input');
      const lineTotal = document.createElement('strong');
      const remove = document.createElement('button');

      name.textContent = item.name;
      price.textContent = money.format(item.price) + ' / ' + item.unit;
      details.className = 'bo-cart-details';
      details.append(name, price);
      heading.className = 'bo-cart-item-heading';
      heading.append(bakery_ordering_cart_thumbnail(item), details);

      actions.className = 'bo-cart-line-actions';
      stepper.className = 'bo-cart-stepper';
      quantity.type = 'text';
      quantity.inputMode = 'numeric';
      quantity.value = item.quantity;
      quantity.setAttribute('aria-label', 'Quantity for ' + item.name);
      lineTotal.className = 'bo-cart-line-total';
      lineTotal.textContent = money.format(item.price * item.quantity);

      function updateQuantity(value) {
        quantity.value = value;
        if (value === item.quantity) return;
        item.quantity = value;
        lineTotal.textContent = money.format(item.price * item.quantity);
        total.textContent = subtotal();
        persist();
      }

      quantity.addEventListener('change', () => {
        const entered = quantity.value.trim();
        const value = Number(entered);
        const valid = /^\d+$/.test(entered) && Number.isSafeInteger(value) && value >= item.step && value % item.step === 0;
        updateQuantity(valid ? value : item.quantity);
      });
      quantity.addEventListener('keydown', event => {
        if (event.key === 'Enter') quantity.blur();
      });

      const stepButtons = [-1, 1].map(direction => {
        const button = document.createElement('button');
        button.type = 'button';
        button.textContent = direction < 0 ? '−' : '+';
        button.setAttribute('aria-label', direction < 0 ? 'Decrease quantity' : 'Increase quantity');
        button.addEventListener('click', () => {
          const value = item.quantity + direction * item.step;
          if (value >= item.step && Number.isSafeInteger(value)) updateQuantity(value);
        });
        return button;
      });
      stepper.append(stepButtons[0], quantity, stepButtons[1]);

      remove.type = 'button';
      remove.className = 'bo-cart-remove';
      const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
      const path = document.createElementNS(svg.namespaceURI, 'path');
      svg.setAttribute('viewBox', '0 0 24 24');
      svg.setAttribute('aria-hidden', 'true');
      svg.setAttribute('fill', 'none');
      svg.setAttribute('stroke', 'currentColor');
      svg.setAttribute('stroke-width', '1.7');
      svg.setAttribute('stroke-linecap', 'round');
      svg.setAttribute('stroke-linejoin', 'round');
      path.setAttribute('d', 'M4 7h16M9 7V4h6v3m3 0-1 13H7L6 7m4 4v5m4-5v5');
      svg.append(path);
      remove.append(svg);
      remove.title = 'Remove ' + item.name;
      remove.setAttribute('aria-label', remove.title);
      remove.addEventListener('click', () => {
        delete lists.cart[item.id];
        save();
        (lines.querySelector('input') || close).focus();
      });

      actions.append(stepper, lineTotal, remove);
      row.append(heading, actions);
      lines.append(row);
    }
    total.textContent = subtotal();
    if (checkoutButton && checkoutForm) checkoutButton.disabled = !Object.keys(lists.cart).length;
  }

  function subtotal() {
    return money.format(Object.values(lists.cart).reduce((sum, item) => sum + item.price * item.quantity, 0));
  }

  cart.querySelector('.bo-cart-launch').addEventListener('click', () => {
    render();
    if (!drawer.open) {
      drawer.classList.remove('is-closing');
      drawer.showModal();
    }
  });
  drawer.addEventListener('click', event => {
    if (event.target === drawer) bakery_ordering_close_cart();
  });
  close.addEventListener('click', event => {
    event.preventDefault();
    bakery_ordering_close_cart();
  });
  function bakery_ordering_close_cart() {
    if (!drawer.open || drawer.classList.contains('is-closing')) return;
    drawer.classList.add('is-closing');
    drawer.addEventListener('animationend', () => {
      if (drawer.open) drawer.close();
      drawer.classList.remove('is-closing');
    }, { once: true });
  }
  clear.addEventListener('click', () => {
    if (!Object.keys(lists.cart).length || !window.confirm(clear.dataset.confirm)) return;
    lists.cart = {};
    save();
    close.focus();
  });
  let notificationTimer;

  document.querySelectorAll('.bo-shop-purchase[data-product]').forEach(picker => {
    const product = JSON.parse(picker.dataset.product);
    if (lists.cart[product.id]) lists.cart[product.id].price = product.price;
    const image = bakery_ordering_cart_image_url(picker.dataset.boCartImage);
    const output = picker.querySelector('[data-quantity-value]');
    let quantity = product.step;
    picker.querySelectorAll('[data-quantity-change]').forEach(button => {
      button.addEventListener('click', () => {
        quantity = Math.max(product.step, quantity + Number(button.dataset.quantityChange) * product.step);
        output.value = quantity;
        output.textContent = quantity;
      });
    });
    picker.querySelectorAll('[data-bo-add-to]').forEach(button => button.addEventListener('click', () => {
      const destination = button.dataset.boAddTo;
      if (destination !== 'cart' && destination !== 'standing') return;
      const previous = lists[destination][product.id];
      lists[destination][product.id] = { ...product, quantity: (previous?.quantity || 0) + quantity };
      if (destination === 'cart' && image) lists.cart[product.id].image = image;
      status.textContent = product.name + ' added to ' + (destination === 'cart' ? 'cart.' : 'standing order draft.');
      status.classList.add('is-visible');
      clearTimeout(notificationTimer);
      notificationTimer = setTimeout(() => status.classList.remove('is-visible'), 3500);
      quantity = product.step;
      output.value = quantity;
      output.textContent = quantity;
      persist();
      if (destination === 'cart') render();
    }));
  });
  let sending = false;
  if (checkoutForm) {
    checkoutForm.addEventListener('submit', event => {
      const items = Object.values(lists.cart).map(item => ({ id: item.id, quantity: item.quantity }));
      if (!items.length || sending) {
        event.preventDefault();
        if (!items.length && checkoutNote) {
          checkoutNote.textContent = 'Your cart is empty.';
          checkoutNote.hidden = false;
        }
        return;
      }
      sending = true;
      checkoutItems.value = JSON.stringify(items);
      if (checkoutButton) checkoutButton.disabled = true;
    });
  }
  window.addEventListener('pageshow', () => {
    sending = false;
    if (checkoutButton && checkoutForm) checkoutButton.disabled = !Object.keys(lists.cart).length;
  });
  render();
  if (checkoutNote?.hasAttribute('data-bo-cart-checkout-error') && !drawer.open) drawer.showModal();
})();
