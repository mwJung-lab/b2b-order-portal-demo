/**
 * 카드 결제 모달 (window.PaymentModal)
 *
 *  PaymentModal.open({
 *    amount, cards, installments, installmentMinAmount,
 *    split: { counts: [2, 3], min_amount } | null,   // null 이면 분할결제 탭을 보여주지 않는다 (계약 유형)
 *    onPay: (selection) => Promise<result>,   // { card_id, installment, idempotency_key, pay_mode, splits }
 *    onDone: (result) => void,
 *  })
 *
 *  설계 포인트
 *   - 멱등키(idempotency_key)는 모달을 열 때 한 번 만들고, 실패 후 재시도에도 같은 키를 쓴다.
 *     → "응답은 못 받았지만 실제로는 결제된" 경우에도 재시도가 중복 결제로 이어지지 않는다.
 *   - 결제 진행 중에는 닫기/ESC/재클릭을 막는다.
 *   - 카드명 등 서버 데이터는 textContent 로만 출력한다.
 *   - 분할결제: 마지막 회차를 뺀 금액만 입력받고 마지막 회차는 잔액으로 자동 계산한다.
 *     규칙(횟수·최소 금액·합계·회차별 금액 중복 금지·카드 1회 승인한도)은 여기서는 안내용으로만 검사하고,
 *     BFF(SplitPayment)와 백엔드가 같은 규칙으로 다시 검증한다.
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

  /** "12,000" / "12000원" → 12000, 숫자가 없으면 0 */
  function parseAmount(value) {
    const digits = String(value ?? '').replace(/[^\d]/g, '');
    return digits === '' ? 0 : Number(digits);
  }

  /**
   * 분할 금액 검사 (BFF SplitPayment::validate 와 같은 규칙)
   * @returns {{ ok: boolean, message: string, badRows: number[] }}
   */
  function checkSplits(total, splits, minAmount, cardLimit) {
    const badRows = [];
    const last = splits.length - 1;

    if (splits.slice(0, last).some((v) => v === 0)) {
      return { ok: false, message: '', badRows }; // 아직 입력 중
    }
    if (splits[last] <= 0) {
      return { ok: false, message: '입력한 금액 합계가 결제 금액 이상입니다. 마지막 회차에 남는 금액이 있어야 합니다.', badRows: [last] };
    }
    splits.forEach((v, i) => { if (v < minAmount) badRows.push(i); });
    if (badRows.length) {
      return { ok: false, message: `회차별 금액은 ${App.money(minAmount)}원 이상이어야 합니다.`, badRows };
    }
    if (new Set(splits).size !== splits.length) {
      splits.forEach((v, i) => { if (splits.indexOf(v) !== i || splits.lastIndexOf(v) !== i) badRows.push(i); });
      return { ok: false, message: '회차별 금액은 서로 달라야 합니다. (같은 금액이 연달아 승인되면 중복 승인으로 거절될 수 있음)', badRows };
    }
    splits.forEach((v, i) => { if (v > cardLimit) badRows.push(i); });
    if (badRows.length) {
      return { ok: false, message: `선택한 카드의 1회 승인한도(${App.money(cardLimit)}원)를 넘는 회차가 있습니다.`, badRows };
    }
    if (splits.reduce((a, b) => a + b, 0) !== total) {
      return { ok: false, message: '분할 금액의 합계가 결제 금액과 다릅니다.', badRows };
    }
    return { ok: true, message: `${splits.length}회 분할 · 합계 ${App.money(total)}원`, badRows };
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

  function open({ amount, cards, installments, installmentMinAmount, split = null, onPay, onDone }) {
    close();
    const idempotencyKey = uuid();
    const splitAvailable = !!split && amount >= split.min_amount * Math.min(...split.counts);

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
          <div class="pay-tabs" role="tablist" hidden>
            <button type="button" role="tab" class="pay-tab is-active" data-mode="NORMAL" aria-selected="true">일반결제</button>
            <button type="button" role="tab" class="pay-tab" data-mode="SPLIT" aria-selected="false">분할결제</button>
          </div>
          <div data-normal-box>
            <label class="field"><span>할부</span><select name="installment"></select></label>
            <p class="hint" data-installment-hint hidden></p>
          </div>
          <div class="split-box" data-split-box hidden>
            <div class="split-head">
              <label class="field split-count"><span>분할 횟수</span><select name="split_count"></select></label>
              <button type="button" class="btn btn-ghost btn-sm" data-split-auto>자동 나누기</button>
            </div>
            <div class="split-rows"></div>
            <p class="split-status" aria-live="polite"></p>
            <p class="hint">마지막 회차는 남은 금액으로 자동 계산되며, 각 회차는 일시불로 승인됩니다.</p>
          </div>
          <p class="hint" data-limit-hint hidden></p>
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
      radio.dataset.limit = String(card.approval_limit ?? 0);
      if (i === 0) radio.checked = true;
      label.append(radio, el('span', { class: 'card-name' }, card.card_name), el('span', { class: 'card-no' }, card.masked_no));
      cardList.appendChild(label);
    });
    const selectedCard = () => root.querySelector('input[name="card_id"]:checked');
    const cardLimit = () => Number(selectedCard()?.dataset.limit || 0) || Infinity;

    // 할부 (기준 금액 미만이면 일시불만)
    const select = $('select[name="installment"]');
    const allowed = amount >= installmentMinAmount ? installments : [0];
    allowed.forEach((m) => select.appendChild(el('option', { value: m }, INSTALLMENT_LABEL(m))));
    if (allowed.length === 1) {
      const hint = $('[data-installment-hint]');
      hint.hidden = false;
      hint.textContent = `${App.money(installmentMinAmount)}원 이상부터 할부 결제가 가능합니다.`;
    }

    // 결제 방식 탭 (계약 유형이 분할결제를 허용할 때만)
    let mode = 'NORMAL';
    const tabs = $('.pay-tabs');
    const normalBox = $('[data-normal-box]');
    const splitBox = $('[data-split-box]');
    const splitRows = $('.split-rows');
    const splitStatus = $('.split-status');
    const countSelect = $('select[name="split_count"]');
    let splitState = { ok: false, message: '', badRows: [] };

    function setMode(next) {
      mode = next;
      tabs.querySelectorAll('.pay-tab').forEach((t) => {
        const on = t.dataset.mode === mode;
        t.classList.toggle('is-active', on);
        t.setAttribute('aria-selected', String(on));
      });
      normalBox.hidden = mode !== 'NORMAL';
      splitBox.hidden = mode !== 'SPLIT';
      validate();
    }

    function splitInputs() {
      return Array.from(splitRows.querySelectorAll('input[data-split]'));
    }

    function currentSplits() {
      const leading = splitInputs().map((input) => parseAmount(input.value));
      return [...leading, amount - leading.reduce((a, b) => a + b, 0)];
    }

    /** 분할 횟수만큼 입력 행을 다시 만든다 (마지막 회차는 읽기 전용 잔액) */
    function renderSplitRows() {
      const count = Number(countSelect.value);
      splitRows.replaceChildren();
      for (let i = 0; i < count; i++) {
        const row = el('div', { class: 'split-row' });
        row.appendChild(el('span', { class: 'split-seq' }, `${i + 1}회차`));
        if (i < count - 1) {
          const input = el('input', { type: 'text', inputmode: 'numeric', placeholder: '금액 입력', 'data-split': String(i), 'aria-label': `${i + 1}회차 금액` });
          row.appendChild(input);
        } else {
          row.classList.add('is-last');
          row.appendChild(el('output', { class: 'split-remain', 'aria-label': '마지막 회차 금액 (잔액)' }));
        }
        row.appendChild(el('span', { class: 'split-unit' }, '원'));
        splitRows.appendChild(row);
      }
      refreshSplits();
    }

    /** 균등하게 나누되 회차별 금액이 겹치지 않도록 천 원 단위로 차이를 둔다 */
    function autoSplit() {
      const count = Number(countSelect.value);
      const base = Math.floor(amount / count / 1000) * 1000;
      splitInputs().forEach((input, i) => { input.value = App.money(base - i * 1000); });
      refreshSplits();
    }

    function refreshSplits() {
      const splits = currentSplits();
      const remain = splitRows.querySelector('.split-remain');
      if (remain) remain.textContent = App.money(Math.max(0, splits[splits.length - 1]));

      splitState = checkSplits(amount, splits, split?.min_amount ?? 0, cardLimit());
      splitRows.querySelectorAll('.split-row').forEach((row, i) => {
        row.classList.toggle('is-error', splitState.badRows.includes(i));
      });
      splitStatus.textContent = splitState.message;
      splitStatus.classList.toggle('is-error', !splitState.ok && splitState.message !== '');
      splitStatus.classList.toggle('is-ok', splitState.ok);
      validate();
    }

    const payBtn = $('[data-pay]');
    const agree = $('input[name="agree"]');
    const errorBox = $('.modal-error');
    const limitHint = $('[data-limit-hint]');

    const validate = () => {
      // 일반결제 금액이 카드 1회 승인한도를 넘으면 미리 안내 (분할결제가 가능하면 분할을 권한다)
      const overLimit = mode === 'NORMAL' && !!selectedCard() && amount > cardLimit();
      limitHint.hidden = !overLimit;
      if (overLimit) {
        limitHint.textContent = `선택한 카드의 1회 승인한도는 ${App.money(cardLimit())}원입니다.`
          + (splitAvailable ? ' 분할결제로 나눠 결제해 주세요.' : ' 다른 카드를 선택해 주세요.');
      }

      payBtn.disabled = busy || !agree.checked || !selectedCard() || overLimit || (mode === 'SPLIT' && !splitState.ok);
    };

    if (splitAvailable) {
      tabs.hidden = false;
      split.counts.forEach((n) => countSelect.appendChild(el('option', { value: n }, `${n}회`)));
      countSelect.value = String(split.counts[split.counts.length - 1]);
      renderSplitRows();
    }

    root.addEventListener('change', (e) => {
      if (e.target === countSelect) renderSplitRows();
      else if (e.target.name === 'card_id' && splitAvailable) refreshSplits();
      else validate();
    });
    root.addEventListener('input', (e) => {
      if (!e.target.matches('input[data-split]')) return;
      const n = parseAmount(e.target.value);
      e.target.value = n ? App.money(n) : '';
      refreshSplits();
    });

    root.addEventListener('click', (e) => {
      if (e.target === root || e.target.closest('[data-close]')) close();
      const tab = e.target.closest('.pay-tab');
      if (tab && !busy) setMode(tab.dataset.mode);
      if (e.target.closest('[data-split-auto]')) autoSplit();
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
          card_id: selectedCard().value,
          installment: mode === 'SPLIT' ? 0 : Number(select.value),
          pay_mode: mode,
          splits: mode === 'SPLIT' ? currentSplits() : [],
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
    (selectedCard() || payBtn).focus();
  }

  function renderDone(result) {
    const body = root.querySelector('.modal-body');
    const foot = root.querySelector('.modal-foot');
    const splits = Array.isArray(result.splits) ? result.splits : [];
    root.querySelector('#pay-title').textContent = '결제 완료';
    body.replaceChildren();
    foot.replaceChildren();

    body.appendChild(el('p', { class: 'done-icon', 'aria-hidden': 'true' }, '✓'));
    body.appendChild(el('p', { class: 'done-title' }, '결제가 완료되었습니다.'));

    const method = splits.length
      ? `${result.card_name} (${splits.length}회 분할)`
      : `${result.card_name} (${INSTALLMENT_LABEL(result.installment)})`;

    const dl = el('dl', { class: 'done-info' });
    [
      ['주문번호', result.order_no],
      ['결제금액', `${App.money(result.amount)}원`],
      ['결제수단', method],
      ['결제일시', result.paid_at],
    ].forEach(([k, v]) => dl.append(el('dt', {}, k), el('dd', {}, v)));
    splits.forEach((s) => dl.append(
      el('dt', {}, `${s.seq}회차`),
      el('dd', {}, `${App.money(s.amount)}원 · 승인 ${s.approval_no}`),
    ));
    body.appendChild(dl);

    const historyLink = el('a', { class: 'btn btn-block', href: `/history/list.php?open=${encodeURIComponent(result.order_no)}` }, '주문내역 보기');
    const go = el('a', { class: 'btn btn-primary btn-block', href: '/order/list.php' }, '주문 계속하기');
    foot.append(historyLink, go);
    go.focus();
  }

  return { open, close, checkSplits };
})();
