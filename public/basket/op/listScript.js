/**
 * 장바구니 화면
 *  - 수량 변경: 입력이 멈춘 뒤 400ms 후 한 번만 서버 반영 (디바운스)
 *  - 삭제: 확인 후 행 제거
 *  - 결제: PaymentModal 호출
 */
(() => {
  const body = document.getElementById('basket-body');
  if (!body) return; // 빈 장바구니

  const payBtn = document.getElementById('pay-btn');
  const payData = JSON.parse(document.getElementById('pay-data').textContent);
  const timers = new Map();
  const DEBOUNCE_MS = 400;

  function applySummary(d) {
    document.getElementById('item-count').textContent = App.money(d.cart_count);
    document.getElementById('total-qty').textContent = App.money(d.total_qty);
    document.getElementById('total-amount').textContent = App.money(d.total_amount);
    payBtn.dataset.amount = d.total_amount;
    App.setCartCount(d.cart_count);
    if (d.cart_count === 0) location.reload();
  }

  async function update(row, qty) {
    row.classList.add('is-loading');
    try {
      const d = await App.post('/basket/op/basketExec.php', {
        action: 'update',
        product_id: row.dataset.productId,
        qty,
      });
      row.dataset.qty = d.product_qty;
      row.querySelector('.line-amount').textContent = App.money(d.line_amount);
      applySummary(d);
    } catch (err) {
      App.toast(err.message, 'error');
      row.querySelector('.qty-input').value = row.dataset.qty; // 서버 값으로 되돌림
    } finally {
      delete row.dataset.dirty;
      row.classList.remove('is-loading');
    }
  }

  function schedule(row) {
    const input = row.querySelector('.qty-input');
    const qty = App.clampQty(input.value);
    clearTimeout(timers.get(row));

    if (!qty) {
      App.toast(`수량은 1~${App.MAX_QTY.toLocaleString()} 사이로 입력해 주세요.`, 'error');
      input.value = row.dataset.qty;
      delete row.dataset.dirty;
      return;
    }
    if (qty === Number(row.dataset.qty)) {
      delete row.dataset.dirty;
      return;
    }

    row.dataset.dirty = '1';
    timers.set(row, setTimeout(() => update(row, qty), DEBOUNCE_MS));
  }

  async function remove(row, button) {
    if (!confirm('이 상품을 장바구니에서 삭제할까요?')) return;
    button.disabled = true;
    try {
      const d = await App.post('/basket/op/basketExec.php', {
        action: 'remove',
        product_id: row.dataset.productId,
      });
      clearTimeout(timers.get(row));
      row.remove();
      applySummary(d);
    } catch (err) {
      App.toast(err.message, 'error');
      button.disabled = false;
    }
  }

  body.addEventListener('click', (e) => {
    const button = e.target.closest('button[data-action]');
    if (!button) return;
    const row = button.closest('tr');
    const input = row.querySelector('.qty-input');

    switch (button.dataset.action) {
      case 'minus':
        input.value = Math.max(1, (Number(input.value) || 1) - 1);
        schedule(row);
        break;
      case 'plus':
        input.value = Math.min(App.MAX_QTY, (Number(input.value) || 0) + 1);
        schedule(row);
        break;
      case 'remove':
        remove(row, button);
        break;
    }
  });

  body.addEventListener('change', (e) => {
    if (e.target.matches('.qty-input')) schedule(e.target.closest('tr'));
  });

  payBtn.addEventListener('click', () => {
    // 수량 변경이 아직 서버에 반영되지 않았다면 결제를 막는다
    if (body.querySelector('tr[data-dirty], tr.is-loading')) {
      App.toast('수량 변경을 반영하는 중입니다. 잠시 후 다시 눌러 주세요.', 'error');
      return;
    }

    const amount = Number(payBtn.dataset.amount);
    PaymentModal.open({
      amount,
      cards: payData.cards,
      installments: payData.installments,
      installmentMinAmount: payData.installment_min_amount,
      split: payData.split,
      onPay: (selection) => App.post('/basket/op/payExec.php', { ...selection, amount }),
      onDone: () => App.setCartCount(0),
    });
  });
})();
