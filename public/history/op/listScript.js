/**
 * 주문내역 화면
 *  - 조회/페이지 이동 → listExec.php (HTML 조각 교체 + URL 동기화)
 *  - 상세 → detailExec.php (모달)
 *  - CSV 다운로드 링크는 현재 조회 조건으로 계속 갱신
 */
(() => {
  const form = document.getElementById('search-form');
  const area = document.getElementById('order-area');
  const exportBtn = document.getElementById('export-btn');
  const notice = document.getElementById('filter-notice');
  const today = form.elements.to.max; // 서버 기준 오늘 (PC 시계가 틀려도 영향 없음)
  let loading = false;

  const query = () => {
    const { from, to, status, keyword } = Object.fromEntries(new FormData(form));
    return { from, to, status, keyword };
  };

  function syncExportLink() {
    exportBtn.href = '/history/op/exportExec.php?' + new URLSearchParams(query());
  }

  /** 서버가 보정한 조건(기간 최대 1년 등)을 입력창에 다시 반영 */
  function applyFilters(f) {
    form.elements.from.value = f.from;
    form.elements.to.value = f.to;
    notice.hidden = !f.notice;
    notice.textContent = f.notice || '';
    syncExportLink();
  }

  async function load(page = 1) {
    if (loading) return;
    if (!form.reportValidity()) return;
    loading = true;
    area.classList.add('is-loading');

    try {
      const data = await App.post('/history/op/listExec.php', { ...query(), page });
      area.innerHTML = data.html;
      applyFilters(data.filters);
      const { notice: _n, ...params } = data.filters;
      history.pushState(null, '', '?' + new URLSearchParams(params));
    } catch (err) {
      App.toast(err.message, 'error');
    } finally {
      loading = false;
      area.classList.remove('is-loading');
    }
  }

  function setRange(days) {
    const end = new Date(today + 'T00:00:00');
    const start = new Date(end);
    start.setDate(start.getDate() - Number(days));
    const fmt = (d) =>
      `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
    form.elements.from.value = fmt(start);
    form.elements.to.value = today;
    load(1);
  }

  /* ───────── 상세 모달 ───────── */

  let modal = null;

  function closeModal() {
    if (!modal) return;
    modal.remove();
    modal = null;
    document.removeEventListener('keydown', onKeydown);
  }

  function onKeydown(e) {
    if (e.key === 'Escape') closeModal();
  }

  async function openDetail(orderNo, button) {
    if (button) button.disabled = true;
    try {
      const data = await App.post('/history/op/detailExec.php', { order_no: orderNo });
      closeModal();
      modal = document.createElement('div');
      modal.className = 'modal-backdrop';
      modal.innerHTML = `
        <div class="modal modal-lg" role="dialog" aria-modal="true" aria-labelledby="detail-title">
          <header class="modal-head">
            <h2 id="detail-title">주문 상세</h2>
            <button type="button" class="icon-btn" data-close aria-label="닫기">×</button>
          </header>
          <div class="modal-body"></div>
          <footer class="modal-foot">
            <button type="button" class="btn" data-close>닫기</button>
          </footer>
        </div>`;
      // 서버 템플릿(_orderDetail.php)이 e() 로 이스케이프한 HTML
      modal.querySelector('.modal-body').innerHTML = data.html;
      modal.addEventListener('click', (e) => {
        if (e.target === modal || e.target.closest('[data-close]')) closeModal();
      });
      document.addEventListener('keydown', onKeydown);
      document.body.appendChild(modal);
      modal.querySelector('[data-close]').focus();
    } catch (err) {
      App.toast(err.message, 'error');
    } finally {
      if (button) button.disabled = false;
    }
  }

  /* ───────── 이벤트 ───────── */

  form.addEventListener('submit', (e) => {
    e.preventDefault();
    load(1);
  });
  form.elements.status.addEventListener('change', () => load(1));
  form.addEventListener('input', syncExportLink);
  form.addEventListener('click', (e) => {
    const chip = e.target.closest('[data-days]');
    if (chip) setRange(chip.dataset.days);
  });
  window.addEventListener('popstate', () => location.reload());

  // 이벤트 위임: 목록이 AJAX 로 교체되어도 다시 바인딩할 필요가 없다
  area.addEventListener('click', (e) => {
    const button = e.target.closest('button');
    if (!button || button.disabled) return;
    if (button.dataset.page) load(Number(button.dataset.page));
    else if (button.dataset.orderNo) openDetail(button.dataset.orderNo, button);
  });

  // 결제 완료 모달의 "주문내역 보기" → ?open=주문번호 로 들어오면 상세를 바로 연다
  const openNo = new URLSearchParams(location.search).get('open');
  if (openNo) openDetail(openNo);
})();
