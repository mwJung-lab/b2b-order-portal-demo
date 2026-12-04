/**
 * 공급자 등록 / 수정
 *  - 예금주 조회 → holderExec.php
 *  - 저장 → saveExec.php (필드별 오류를 입력칸 아래에 표시)
 */
(() => {
  const form = document.getElementById('supplier-form');
  const holderBox = document.getElementById('holder-result');
  const formError = form.querySelector('.form-error');
  const f = form.elements;

  function setFieldErrors(fields = {}) {
    form.querySelectorAll('[data-error-for]').forEach((el) => {
      const message = fields[el.dataset.errorFor] || '';
      el.textContent = message;
      const input = f[el.dataset.errorFor];
      if (input && input.setAttribute) input.setAttribute('aria-invalid', message ? 'true' : 'false');
    });
    const first = Object.keys(fields)[0];
    if (first && f[first] && f[first].focus) f[first].focus();
  }

  function showHolder(text, ok) {
    holderBox.hidden = false;
    holderBox.className = `holder-result ${ok ? 'is-ok' : 'is-warn'}`;
    holderBox.replaceChildren();
    holderBox.append('예금주: ');
    const strong = document.createElement('strong');
    strong.textContent = text; // 외부(은행) 응답도 textContent 로만
    holderBox.append(strong, ok ? ' ✓ 일치' : ' — 공급자명/대표자명과 다릅니다');
  }

  // 입력 보조: 사업자번호 000-00-00000, 계좌번호 숫자만
  form.addEventListener('input', (e) => {
    const el = e.target;
    if (el.name === 'biz_no') {
      const d = el.value.replace(/\D/g, '').slice(0, 10);
      el.value = [d.slice(0, 3), d.slice(3, 5), d.slice(5)].filter(Boolean).join('-');
    } else if (el.name === 'account_no') {
      el.value = el.value.replace(/\D/g, '');
    }
    // 계좌·이름이 바뀌면 이전 조회 결과는 의미가 없다
    if (['bank_code', 'account_no', 'name', 'ceo_name'].includes(el.name)) holderBox.hidden = true;
  });

  form.querySelector('[data-action="holder"]').addEventListener('click', async (e) => {
    const button = e.currentTarget;
    button.disabled = true;
    setFieldErrors({});
    try {
      const data = await App.post('/supplier/op/holderExec.php', {
        bank_code: f.bank_code.value,
        account_no: f.account_no.value,
        name: f.name.value,
        ceo_name: f.ceo_name.value,
      });
      showHolder(data.holder, data.matches);
    } catch (err) {
      holderBox.hidden = true;
      setFieldErrors(err.fields);
      if (!Object.keys(err.fields || {}).length) App.toast(err.message, 'error');
    } finally {
      button.disabled = false;
    }
  });

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    formError.hidden = true;
    setFieldErrors({});

    const button = form.querySelector('[type="submit"]');
    button.disabled = true; // 중복 등록 방지
    try {
      const data = await App.post('/supplier/op/saveExec.php', Object.fromEntries(new FormData(form)));
      location.href = data.redirect;
    } catch (err) {
      setFieldErrors(err.fields);
      formError.hidden = false;
      formError.textContent = err.message;
      button.disabled = false;
    }
  });
})();
