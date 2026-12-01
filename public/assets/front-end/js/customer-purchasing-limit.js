(() => {
  let dialog;
  const format = value => Number(value).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
  const checkoutSelector = '#proceed-to-next-action,#proceed-to-payment-action,a[href*="checkout"],button[data-checkout],.proceed-to-checkout';
  function calculate(element, changed) {
    const items = JSON.parse(element.dataset.items || '[]');
    let amount = Number(element.dataset.cart);
    if (items.length) amount = items.reduce((sum, item) => {
      const inputs = [...document.querySelectorAll(`input[data-cart-id="${item.id}"], input[data-cart="${item.id}"]`)];
      const input = inputs.find(node => node.offsetParent !== null) || inputs[0];
      const quantity = changed?.id === item.id ? changed.quantity : (input ? Number(input.value) : item.quantity);
      return sum + item.price * Math.max(0, Number.isFinite(quantity) ? quantity : item.quantity);
    }, 0);
    const available = Number(element.dataset.available), granted = Number(element.dataset.granted), reserved = Number(element.dataset.reserved || 0), projected = Math.round((available - (Math.abs(amount - reserved) < .0005 ? 0 : amount))*1000)/1000;
    const ratio = granted > 0 ? projected / granted : 0;
    const cartAmountLabel = element.querySelector('[data-limit-cart]');
    if (cartAmountLabel) cartAmountLabel.textContent = format(amount);
    element.querySelector('[data-limit-projected]').textContent = format(projected);
    const status = element.querySelector('[data-limit-status]');
    element.dataset.tone = ratio > .5 ? 'green' : ratio > .1 ? 'orange' : 'red';
    const percent = Math.max(0,Math.min(100,ratio*100));
    element.querySelector('[data-limit-progress]').style.width = `${percent}%`;
    element.querySelector('[role="progressbar"]').setAttribute('aria-valuenow',String(Math.round(percent)));
    const labels = JSON.parse(element.dataset.labels);
    status.textContent = projected < 0 ? labels.insufficient : ratio > .5 ? labels.available_status : ratio > .1 ? labels.reduced_status : labels.low_status;
    element.dataset.insufficient = String(projected < 0);
    const help = element.querySelector('[data-limit-help]');
    if (help) help.hidden = projected >= 0;
  }
  const update = changed => {
    document.querySelectorAll('[data-purchasing-limit]').forEach(element => calculate(element, changed));
    const blocked = !!document.querySelector('[data-purchasing-limit][data-insufficient="true"]');
    document.querySelectorAll(checkoutSelector).forEach(control => {
      if (blocked) {
        if (!control.hasAttribute('data-limit-blocked')) control.dataset.limitWasDisabled = String(!!control.disabled);
        control.setAttribute('data-limit-blocked','');control.setAttribute('aria-disabled','true');
        if (control.tagName === 'BUTTON') control.disabled = true;
      } else if (control.hasAttribute('data-limit-blocked')) {
        control.removeAttribute('data-limit-blocked');control.removeAttribute('aria-disabled');
        if (control.tagName === 'BUTTON') control.disabled = control.dataset.limitWasDisabled === 'true' || control.classList.contains('custom-disabled');
        delete control.dataset.limitWasDisabled;
      }
    });
  };
  let refreshTimer;
  function refresh() {
    clearTimeout(refreshTimer);
    refreshTimer = setTimeout(async () => {
      if (!document.querySelector('[data-purchasing-limit]')) return;
      try {
        const response = await fetch('/customer/purchasing-limit', {headers: {'Accept':'application/json'}});
        if (!response.ok) return;
        const data = await response.json(); if (!data.limit) return;
        document.querySelectorAll('[data-purchasing-limit]').forEach(element => {
          if (data.limit.show_credit_indicator === false) { element.remove(); return; }
          element.dataset.available = data.limit.available_limit; element.dataset.granted = data.limit.granted_limit;
          element.dataset.cart = data.limit.cart_amount; element.dataset.items = JSON.stringify(data.cart_items || []);
          element.dataset.reserved = data.limit.cart_reserved_amount || 0;
          element.querySelector('[data-limit-available]').textContent = format(data.limit.available_limit);
        }); update();
      } catch (_) { /* Keep the last verified allowance; checkout is validated server-side. */ }
    }, 150);
  }
  document.addEventListener('DOMContentLoaded', () => update());
  document.addEventListener('input', event => { if (event.target.matches('input[data-cart-id],input[data-cart]')) update(); });
  document.addEventListener('click', event => {
    const quantity = event.target.closest('[data-cart-id][data-increment], [data-cart][data-value]');
    if (quantity && quantity.tagName !== 'INPUT') {
      const id = Number(quantity.dataset.cartId ?? quantity.dataset.cart);
      const input = document.querySelector(`input[data-cart-id="${id}"],input[data-cart="${id}"]`);
      if (input) update({id, quantity: Math.max(0, Number(input.value) + Number(quantity.dataset.increment ?? quantity.dataset.value))});
    }
    const proceed = event.target.closest(`${checkoutSelector},[data-limit-help]`);
    const strip = document.querySelector('[data-purchasing-limit][data-insufficient="true"]');
    if (proceed && strip) {
      event.preventDefault(); event.stopImmediatePropagation();
      const labels = JSON.parse(strip.dataset.labels);
      if (!dialog) {
        dialog = document.createElement('dialog');
        dialog.className = 'credit-limit-dialog';
        dialog.innerHTML = '<h2></h2><p data-available-message></p><p data-credit-advice></p><a href="/customer/subscription#renew-current-limit"></a><a class="is-secondary" href="/customer/subscription#monthly-plans"></a><button type="button"></button>';
        dialog.querySelector('button').onclick = () => dialog.close();
        document.body.append(dialog);
      }
      dialog.dir = strip.dir;
      dialog.setAttribute('aria-label', labels.insufficient);
      dialog.querySelector('h2').textContent = labels.insufficient;
      dialog.querySelector('[data-available-message]').textContent = labels.available + ' ' + format(strip.dataset.available) + ' ' + labels.currency;
      dialog.querySelector('[data-credit-advice]').textContent = labels.advice;
      dialog.querySelector('a').textContent = labels.renew_or_upgrade;
      dialog.querySelector('a.is-secondary').textContent = labels.upgrade;
      dialog.querySelector('button').textContent = labels.return_to_cart;
      dialog.showModal();
    }
  }, true);
  if (window.jQuery) window.jQuery(document).ajaxComplete(() => { update(); refresh(); });
  setInterval(refresh, 60000);
})();
