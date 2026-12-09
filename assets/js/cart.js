(() => {
  const cart = document.querySelector('[data-bo-cart]');
  if (!cart) return;

  const key = 'bakery-ordering:' + cart.dataset.boCart;
  const drawer = cart.querySelector('.bo-cart-drawer');
  const lines = cart.querySelector('[data-bo-cart-lines]');
  const count = cart.querySelector('[data-bo-cart-count]');
  const status = cart.querySelector('[data-bo-cart-status]');
  const money = new Intl.NumberFormat(undefined, { style: 'currency', currency: 'USD' });
  let lists = { cart: {}, standing: {} };
  let current = 'cart';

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

  function save() {
    persist();
    render();
  }

  function render() {
    const entries = Object.values(lists[current]);
    count.textContent = Object.keys(lists.cart).length;
    count.hidden = !Number(count.textContent);
    drawer.querySelector('h2').textContent = current === 'cart' ? 'Your cart' : 'Standing order draft';
    cart.querySelectorAll('[data-bo-list]').forEach(tab => {
      tab.setAttribute('aria-pressed', String(tab.dataset.boList === current));
    });
    lines.replaceChildren();
    for (const item of entries) {
      const row = document.createElement('li');
      const label = document.createElement('label');
      const price = document.createElement('small');
      const quantity = document.createElement('input');
      const remove = document.createElement('button');
      label.textContent = item.name;
      price.textContent = money.format(item.price) + ' / ' + item.unit;
      quantity.type = 'number';
      quantity.min = quantity.step = item.step;
      quantity.value = item.quantity;
      quantity.setAttribute('aria-label', 'Quantity for ' + item.name);
      quantity.addEventListener('change', () => {
        if (!quantity.checkValidity() || !quantity.value) {
          quantity.value = item.quantity;
          return;
        }
        item.quantity = Number(quantity.value);
        cart.querySelector('[data-bo-cart-total]').textContent = subtotal();
        persist();
      });
      remove.type = 'button';
      remove.textContent = 'Remove';
      remove.setAttribute('aria-label', 'Remove ' + item.name);
      remove.addEventListener('click', () => {
        delete lists[current][item.id];
        save();
        (lines.querySelector('input') || cart.querySelector('[aria-pressed="true"]')).focus();
      });
      label.append(price, quantity);
      row.append(label, remove);
      lines.append(row);
    }
    cart.querySelector('[data-bo-cart-total]').textContent = entries.length ? subtotal() : 'This list is empty.';
  }

  function subtotal() {
    return 'Subtotal ' + money.format(Object.values(lists[current]).reduce((sum, item) => sum + item.price * item.quantity, 0));
  }

  cart.querySelector('.bo-cart-launch').addEventListener('click', () => {
    render();
    if (!drawer.open) drawer.showModal();
  });
  cart.querySelectorAll('[data-bo-list]').forEach(tab => tab.addEventListener('click', () => {
    current = tab.dataset.boList;
    render();
  }));
  let notificationTimer;

  document.querySelectorAll('.bo-shop-purchase[data-product]').forEach(picker => {
    const product = JSON.parse(picker.dataset.product);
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
      current = button.dataset.boAddTo;
      const previous = lists[current][product.id];
      lists[current][product.id] = { ...product, quantity: (previous?.quantity || 0) + quantity };
      status.textContent = product.name + ' added to ' + (current === 'cart' ? 'cart.' : 'standing order draft.');
      status.classList.add('is-visible');
      clearTimeout(notificationTimer);
      notificationTimer = setTimeout(() => status.classList.remove('is-visible'), 3500);
      quantity = product.step;
      output.value = quantity;
      output.textContent = quantity;
      save();
    }));
  });
  render();
})();
