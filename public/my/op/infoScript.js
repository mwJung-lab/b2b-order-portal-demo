/**
 * 내정보 화면
 *  - 비밀번호 변경 → passwordExec.php (성공 시 다시 로그인)
 *  - 카드 등록·삭제 → cardExec.php (목록 HTML 조각 교체)
 */
(() => {
  /** 폼 안의 오류 문구 표시/숨김 */
  const showError = (form, message) => {
    const box = form.querySelector('.form-error');
    box.hidden = !message;
    box.textContent = message || ''; // 서버 메시지도 textContent 로만 출력
  };

  /* ───────── 비밀번호 변경 ───────── */

  const pwForm = document.getElementById('password-form');

  pwForm.addEventListener('submit', async (e) => {
    e.preventDefault();
    const f = pwForm.elements;
    showError(pwForm, '');

    if (!f.current_password.value || !f.new_password.value) {
      showError(pwForm, '비밀번호를 모두 입력해 주세요.');
      return;
    }
    if (f.new_password.value !== f.new_password_confirm.value) {
      showError(pwForm, '새 비밀번호와 확인 값이 다릅니다.');
      f.new_password_confirm.focus();
      return;
    }

    const button = pwForm.querySelector('[type="submit"]');
    button.disabled = true;
    try {
      await App.post('/my/op/passwordExec.php', {
        current_password: f.current_password.value,
        new_password: f.new_password.value,
        new_password_confirm: f.new_password_confirm.value,
      });
      pwForm.reset();
      App.toast('비밀번호가 변경되었습니다. 새 비밀번호로 다시 로그인해 주세요.');
      setTimeout(() => (location.href = '/login.php'), 1500);
    } catch (err) {
      showError(pwForm, err.message);
      button.disabled = false;
    }
  });

  /* ───────── 카드 등록·삭제 ───────── */

  const cardForm = document.getElementById('card-form');
  const cardArea = document.getElementById('card-area');
  const openBtn = document.getElementById('card-open');

  function toggleForm(show) {
    cardForm.hidden = !show;
    openBtn.hidden = show;
    showError(cardForm, '');
    if (show) cardForm.elements.card_no.focus();
    else cardForm.reset(); // 닫으면 카드 정보를 화면에 남기지 않는다
  }

  function renderCards(data) {
    cardArea.innerHTML = data.html; // 서버 템플릿(_cardList.php)이 e() 로 이스케이프한 HTML
    openBtn.disabled = data.count >= data.max;
  }

  // 입력 보조: 카드번호 4자리마다 띄우기, 유효기간 MM/YY, 숫자만
  cardForm.addEventListener('input', (e) => {
    const el = e.target;
    if (el.name === 'card_no') {
      el.value = el.value.replace(/\D/g, '').slice(0, 16).replace(/(\d{4})(?=\d)/g, '$1 ');
    } else if (el.name === 'expiry') {
      const d = el.value.replace(/\D/g, '').slice(0, 4);
      el.value = d.length > 2 ? `${d.slice(0, 2)}/${d.slice(2)}` : d;
    } else if (el.name === 'card_pw2' || el.name === 'owner_id') {
      el.value = el.value.replace(/\D/g, '');
    }
  });

  openBtn.addEventListener('click', () => toggleForm(true));
  cardForm.querySelector('[data-action="cancel"]').addEventListener('click', () => toggleForm(false));

  cardForm.addEventListener('submit', async (e) => {
    e.preventDefault();
    showError(cardForm, '');
    const button = cardForm.querySelector('[type="submit"]');
    button.disabled = true;
    try {
      const data = await App.post('/my/op/cardExec.php', {
        action: 'add',
        ...Object.fromEntries(new FormData(cardForm)),
      });
      renderCards(data);
      toggleForm(false);
      App.toast('카드가 등록되었습니다.');
    } catch (err) {
      showError(cardForm, err.message);
    } finally {
      button.disabled = false;
    }
  });

  // 이벤트 위임: 목록이 교체되어도 다시 바인딩할 필요가 없다
  cardArea.addEventListener('click', async (e) => {
    const button = e.target.closest('[data-action="remove"]');
    if (!button || button.disabled) return;
    if (!confirm(`'${button.dataset.cardName}' 카드를 삭제할까요?`)) return;

    button.disabled = true;
    try {
      renderCards(await App.post('/my/op/cardExec.php', { action: 'remove', card_id: button.dataset.cardId }));
      App.toast('카드를 삭제했습니다.');
    } catch (err) {
      App.toast(err.message, 'error');
      button.disabled = false;
    }
  });
})();
