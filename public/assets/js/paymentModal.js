/**
 * 카드 결제 모달 (window.PaymentModal)
 *
 *  PaymentModal.open({
 *    amount, cards, installments, installmentMinAmount,
 *    onPay: (selection) => Promise<result>,   // { card_id, installment, idempotency_key }
 *    onDone: (result) => void,
 *  })
 *
 *  설계 포인트
 *   - 멱등키(idempotency_key)는 모달을 열 때 한 번 만들고, 실패 후 재시도에도 같은 키를 쓴다.
 *     → "응답은 못 받았지만 실제로는 결제된" 경우에도 재시도가 중복 결제로 이어지지 않는다.
 *   - 결제 진행 중에는 닫기/ESC/재클릭을 막는다.
 *   - 카드명 등 서버 데이터는 textContent 로만 출력한다.
 */
window.PaymentModal = (() => {
  let root = null;
  let busy = false;
  let completed = false; // 결제 완료 후 닫으면 화면(장바구니)을 새로 고친다

  const INSTALLMENT_LABEL = (m) => (m === 0 ? '일시불' : `${m}개월`);

  function uuid() {
    if (crypto.randomUUID) return crypto.randomUUID();
    const b = crypto.getRandomValues(new Uint8Array(16));
    return Array.from(b, (x) => x.toString(16).padStart(2, '0')).join('');
  }

  function el(tag, attrs = {}, text) {
    const node = document.createElement(tag);
    Object.entries(attrs).forEach(([k, v]) => node.setAttribute(k, v));
    if (text !== undefined) node.textContent = text;
    return node;
  }

  function close() {
    if (busy || !root) return;
    root.remove();
    root = null;
    document.removeEventListener('keydown', onKeydown);
    if (completed) location.reload();
  }

  function onKeydown(e) {
    if (e.key === 'Escape') close();
  }

  function open({ amount, cards, installments, installmentMinAmount, onPay, onDone }) {
    close();
    const idempotencyKey = uuid();

    root = el('div', { class: 'modal-backdrop' });
    root.innerHTML = `
      <div class="modal" role="dialog" aria-modal="true" aria-labelledby="pay-title">
        <header class="modal-head">
          <h2 id="pay-title">카드 결제</h2>
          <button type="button" class="icon-btn" data-close aria-label="닫기">×</button>
        </header>
        <div class="modal-body">
          <div class="pay-amount"><span>결제 금액</span><strong data-amount></strong></div>
          <fieldset class="card-list"><legend>결제 카드</legend></fieldset>
          <label class="field"><span>할부</span><select name="installment"></select></label>
          <p class="hint" data-installment-hint hidden></p>
          <label class="check"><input type="checkbox" name="agree"> 결제 내용을 확인했으며 결제에 동의합니다.</label>
          <p class="modal-error" role="alert" hidden></p>
        </div>
        <footer class="modal-foot">
          <button type="button" class="btn" data-close>취소</button>
          <button type="button" class="btn btn-primary" data-pay disabled>결제하기</button>
        </footer>
      </div>`;

    const $ = (sel) => root.querySelector(sel);
    $('[data-amount]').textContent = `${App.money(amount)}원`;

    // 카드 목록
    const cardList = $('.card-list');
    if (!cards.length) {
      cardList.appendChild(el('p', { class: 'hint' }, '등록된 결제 카드가 없습니다.'));
    }
    cards.forEach((card, i) => {
      const label = el('label', { class: 'card-option' });
      const radio = el('input', { type: 'radio', name: 'card_id', value: card.card_id });
      if (i === 0) radio.checked = true;
      label.append(radio, el('span', { class: 'card-name' }, card.card_name), el('span', { class: 'card-no' }, card.masked_no));
      cardList.appendChild(label);
    });

    // 할부 (기준 금액 미만이면 일시불만)
    const select = $('select[name="installment"]');
    const allowed = amount >= installmentMinAmount ? installments : [0];
    allowed.forEach((m) => select.appendChild(el('option', { value: m }, INSTALLMENT_LABEL(m))));
    if (allowed.length === 1) {
      const hint = $('[data-installment-hint]');
      hint.hidden = false;
      hint.textContent = `${App.money(installmentMinAmount)}원 이상부터 할부 결제가 가능합니다.`;
    }

    const payBtn = $('[data-pay]');
    const agree = $('input[name="agree"]');
    const errorBox = $('.modal-error');
    const validate = () => {
      payBtn.disabled = busy || !agree.checked || !root.querySelector('input[name="card_id"]:checked');
    };
    root.addEventListener('change', validate);

    root.addEventListener('click', (e) => {
      if (e.target === root || e.target.closest('[data-close]')) close();
    });
    document.addEventListener('keydown', onKeydown);

    payBtn.addEventListener('click', async () => {
      if (busy) return;
      busy = true;
      validate();
      errorBox.hidden = true;
      root.classList.add('is-busy');
      payBtn.textContent = '결제 중...';

      try {
        const result = await onPay({
          card_id: root.querySelector('input[name="card_id"]:checked').value,
          installment: Number(select.value),
          idempotency_key: idempotencyKey,
        });
        busy = false;
        completed = true;
        renderDone(result);
        onDone && onDone(result);
      } catch (err) {
        busy = false;
        errorBox.hidden = false;
        errorBox.textContent = err.message;
        payBtn.textContent = '다시 시도';
        root.classList.remove('is-busy');
        validate();
      }
    });

    document.body.appendChild(root);
    validate();
    (root.querySelector('input[name="card_id"]') || payBtn).focus();
  }

  function renderDone(result) {
    const body = root.querySelector('.modal-body');
    const foot = root.querySelector('.modal-foot');
    root.querySelector('#pay-title').textContent = '결제 완료';
    body.replaceChildren();
    foot.replaceChildren();

    body.appendChild(el('p', { class: 'done-icon', 'aria-hidden': 'true' }, '✓'));
    body.appendChild(el('p', { class: 'done-title' }, '결제가 완료되었습니다.'));

    const dl = el('dl', { class: 'done-info' });
    [
      ['주문번호', result.order_no],
      ['결제금액', `${App.money(result.amount)}원`],
      ['결제수단', `${result.card_name} (${INSTALLMENT_LABEL(result.installment)})`],
      ['결제일시', result.paid_at],
    ].forEach(([k, v]) => dl.append(el('dt', {}, k), el('dd', {}, v)));
    body.appendChild(dl);

    const historyLink = el('a', { class: 'btn btn-block', href: `/history/list.php?open=${encodeURIComponent(result.order_no)}` }, '주문내역 보기');
    const go = el('a', { class: 'btn btn-primary btn-block', href: '/order/list.php' }, '주문 계속하기');
    foot.append(historyLink, go);
    go.focus();
  }

  return { open, close };
})();
