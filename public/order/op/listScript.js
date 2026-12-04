/**
 * 상품 주문 화면
 *  - 검색/정렬/페이지 이동 → listExec.php (HTML 조각 교체 + URL 동기화)
 *  - 담기 → basket/op/basketExec.php
 */
(() => {
  const form = document.getElementById('search-form');
  const area = document.getElementById('product-area');
  let loading = false;

  async function load(page = 1) {
    if (loading) return;
    loading = true;
    area.classList.add('is-loading');

    const params = { ...Object.fromEntries(new FormData(form)), page };

    try {
      const data = await App.post('/order/op/listExec.php', params);
      area.innerHTML = data.html;
      // 새로고침·뒤로가기·링크 공유 시에도 같은 검색 결과가 보이도록 URL 을 맞춘다
      history.pushState(null, '', '?' + new URLSearchParams(params));
      area.scrollIntoView({ block: 'start', behavior: 'smooth' });
    } catch (err) {
      App.toast(err.message, 'error');
    } finally {
      loading = false;
      area.classList.remove('is-loading');
    }
  }

  async function addToCart(card, button) {
    const input = card.querySelector('.qty-input');
    const qty = App.clampQty(input.value);
    if (!qty) {
      App.toast(`수량은 1~${App.MAX_QTY.toLocaleString()} 사이로 입력해 주세요.`, 'error');
      input.focus();
      return;
    }

    button.disabled = true; // 연타로 인한 중복 담기 방지
    try {
      const data = await App.post('/basket/op/basketExec.php', {
        action: 'add',
        product_id: card.dataset.productId,
        qty,
      });
      App.setCartCount(data.cart_count);

      const badge = card.querySelector('.in-basket');
      badge.hidden = false;
      badge.querySelector('b').textContent = App.money(data.product_qty);
      input.value = 1;
      App.toast(`장바구니에 ${qty}개 담았습니다.`);
    } catch (err) {
      App.toast(err.message, 'error');
    } finally {
      button.disabled = false;
    }
  }

  form.addEventListener('submit', (e) => {
    e.preventDefault();
    load(1);
  });
  form.querySelectorAll('select').forEach((el) => el.addEventListener('change', () => load(1)));
  window.addEventListener('popstate', () => location.reload());

  // 이벤트 위임: 카드가 AJAX 로 교체되어도 다시 바인딩할 필요가 없다
  area.addEventListener('click', (e) => {
    const button = e.target.closest('button');
    if (!button || button.disabled) return;

    if (button.dataset.page) {
      load(Number(button.dataset.page));
      return;
    }

    const card = button.closest('.product-card');
    if (!card) return;

    if (button.dataset.action === 'preset') {
      card.querySelector('.qty-input').value = button.dataset.qty;
    } else if (button.dataset.action === 'add') {
      addToCart(card, button);
    }
  });
})();
