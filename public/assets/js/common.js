/**
 * 공통 유틸 (window.App)
 *  - post() / upload(): CSRF 헤더 포함 fetch 래퍼 + 오류 메시지 표준화 (필드별 오류는 error.fields)
 *  - toast(), money(), clampQty(), setCartCount()
 */
window.App = (() => {
  const MAX_QTY = 9999;
  const csrf = document.querySelector('meta[name="csrf-token"]')?.content ?? '';

  /** JSON 본문 POST */
  function post(url, body = {}) {
    return send(url, JSON.stringify(body), { 'Content-Type': 'application/json' });
  }

  /** 파일 업로드 (multipart) — Content-Type 은 브라우저가 boundary 와 함께 정한다 */
  function upload(url, formData) {
    return send(url, formData, {});
  }

  async function send(url, body, extraHeaders) {
    let res;
    try {
      res = await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          ...extraHeaders,
          Accept: 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'X-CSRF-Token': csrf,
        },
        body,
      });
    } catch {
      throw new Error('네트워크 오류가 발생했습니다. 연결 상태를 확인해 주세요.');
    }

    let json = null;
    try {
      json = await res.json();
    } catch {
      /* JSON 이 아닌 응답 (PHP 오류 페이지 등) */
    }

    if (res.status === 401) {
      location.href = '/login.php';
      throw new Error('로그인이 필요합니다.');
    }
    if (!res.ok || !json || !json.ok) {
      if (json && json._debug) console.warn('[API debug]', json._debug); // 개발 환경에서만 내려옴
      const error = new Error((json && json.error) || `요청을 처리하지 못했습니다. (${res.status})`);
      error.status = res.status;
      error.fields = (json && json.fields) || {}; // 필드별 오류 (폼 검증)
      throw error;
    }
    return json.data;
  }

  function money(n) {
    return Number(n || 0).toLocaleString('ko-KR');
  }

  /** 1~MAX_QTY 정수면 그 값, 아니면 0 */
  function clampQty(value) {
    const n = Number(value);
    return Number.isInteger(n) && n >= 1 && n <= MAX_QTY ? n : 0;
  }

  function setCartCount(count) {
    const badge = document.getElementById('cart-badge');
    if (!badge) return;
    badge.textContent = count > 99 ? '99+' : String(count);
    badge.hidden = !(count > 0);
  }

  function toast(message, type = 'info') {
    const root = document.getElementById('toast-root');
    if (!root) return alert(message);
    const el = document.createElement('div');
    el.className = `toast toast-${type}`;
    el.textContent = message; // innerHTML 금지: 서버 메시지도 텍스트로만 출력
    root.appendChild(el);
    setTimeout(() => el.classList.add('is-hiding'), 2600);
    setTimeout(() => el.remove(), 3000);
  }

  return { MAX_QTY, post, upload, money, clampQty, setCartCount, toast };
})();
