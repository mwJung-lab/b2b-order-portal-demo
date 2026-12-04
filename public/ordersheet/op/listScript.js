/**
 * 발주서 주문
 *  - 업로드·검증 → uploadExec.php (미리보기 HTML + 정상 행 목록)
 *  - 장바구니 담기 → confirmExec.php (서버가 다시 검증) → 장바구니로 이동
 */
(() => {
  const uploadForm = document.getElementById('upload-form');
  const confirmForm = document.getElementById('confirm-form');
  const preview = document.getElementById('preview-area');
  const skipBox = confirmForm.querySelector('[data-skip-errors]');
  const submitBtn = confirmForm.querySelector('[type="submit"]');

  let lines = []; // 검증을 통과한 행 — 담을 때 서버가 다시 검증하므로 화면 상태일 뿐이다

  function reset() {
    lines = [];
    preview.replaceChildren();
    confirmForm.hidden = true;
    uploadForm.reset();
    uploadForm.elements.file.focus();
  }

  function syncSubmit() {
    const needSkip = !skipBox.hidden;
    submitBtn.disabled = lines.length === 0 || (needSkip && !confirmForm.elements.skip_errors.checked);
  }

  uploadForm.addEventListener('submit', async (e) => {
    e.preventDefault();
    const file = uploadForm.elements.file.files[0];
    if (!file) return App.toast('발주서 파일을 선택해 주세요.', 'error');

    const button = uploadForm.querySelector('[type="submit"]');
    button.disabled = true;
    button.textContent = '검증 중...';
    try {
      const data = await App.upload('/ordersheet/op/uploadExec.php', new FormData(uploadForm));
      preview.innerHTML = data.html; // 서버 템플릿(_preview.php)이 e() 로 이스케이프한 HTML
      lines = data.lines;

      confirmForm.hidden = false;
      confirmForm.querySelector('[data-ok-count]').textContent = App.money(data.ok_count);
      confirmForm.querySelector('[data-error-count]').textContent = App.money(data.error_count);
      skipBox.hidden = data.error_count === 0;
      confirmForm.elements.skip_errors.checked = false;
      syncSubmit();

      if (data.ok_count === 0) App.toast('담을 수 있는 행이 없습니다. 오류를 고쳐 다시 올려 주세요.', 'error');
      preview.scrollIntoView({ behavior: 'smooth', block: 'start' });
    } catch (err) {
      App.toast(err.message, 'error');
    } finally {
      button.disabled = false;
      button.textContent = '검증하기';
    }
  });

  confirmForm.addEventListener('change', syncSubmit);
  confirmForm.querySelector('[data-action="reset"]').addEventListener('click', reset);

  confirmForm.addEventListener('submit', async (e) => {
    e.preventDefault();
    const mode = confirmForm.elements.mode.value;
    if (mode === 'replace' && !confirm('현재 장바구니를 비우고 발주서 내용으로 교체할까요?')) return;

    submitBtn.disabled = true; // 중복 담기 방지
    try {
      const data = await App.post('/ordersheet/op/confirmExec.php', { lines, mode });
      location.href = data.redirect;
    } catch (err) {
      App.toast(err.message, 'error');
      syncSubmit();
    }
  });
})();
