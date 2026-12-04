/**
 * 공급자 상세
 *  - 첨부 업로드·삭제 → fileExec.php (목록 HTML 조각 교체)
 *  - 공급자 삭제 → deleteExec.php
 *  - (개발 환경) 승인·반려 → reviewExec.php
 */
(() => {
  const root = document.getElementById('supplier-detail');
  const supplierId = root.dataset.supplierId;
  const maxBytes = Number(root.dataset.maxBytes);
  const fileArea = document.getElementById('file-area');
  const missing = document.getElementById('missing-docs');
  const uploadForm = document.getElementById('upload-form');

  const ALLOWED = ['pdf', 'jpg', 'jpeg', 'png'];
  const human = (b) => (b >= 1048576 ? `${(b / 1048576).toFixed(1)}MB` : `${Math.max(1, Math.round(b / 1024))}KB`);

  function renderFiles(data) {
    fileArea.innerHTML = data.html; // 서버 템플릿(_fileList.php)이 e() 로 이스케이프한 HTML
    missing.hidden = data.missing_docs.length === 0;
    missing.querySelector('b').textContent = data.missing_docs.join(', ');
  }

  async function fileAction(fields) {
    const fd = fields instanceof FormData ? fields : new FormData();
    if (!(fields instanceof FormData)) Object.entries(fields).forEach(([k, v]) => fd.append(k, v));
    fd.append('supplier_id', supplierId);
    return App.upload('/supplier/op/fileExec.php', fd);
  }

  if (uploadForm) {
    uploadForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      const file = uploadForm.elements.file.files[0];

      // 브라우저에서 먼저 걸러 불필요한 전송을 줄인다 (최종 판단은 서버)
      if (!file) return App.toast('파일을 선택해 주세요.', 'error');
      if (!ALLOWED.includes(file.name.split('.').pop().toLowerCase())) return App.toast('PDF, JPG, PNG 파일만 올릴 수 있습니다.', 'error');
      if (file.size > maxBytes) return App.toast(`파일은 ${human(maxBytes)} 이하만 올릴 수 있습니다.`, 'error');

      const button = uploadForm.querySelector('[type="submit"]');
      button.disabled = true;
      button.textContent = '올리는 중...';
      try {
        const fd = new FormData(uploadForm);
        fd.append('action', 'upload');
        renderFiles(await fileAction(fd));
        uploadForm.reset();
        App.toast('업로드했습니다.');
      } catch (err) {
        App.toast(err.message, 'error');
      } finally {
        button.disabled = false;
        button.textContent = '업로드';
      }
    });
  }

  fileArea.addEventListener('click', async (e) => {
    const button = e.target.closest('[data-action="remove-file"]');
    if (!button || button.disabled) return;
    if (!confirm(`'${button.dataset.fileName}' 파일을 삭제할까요?`)) return;

    button.disabled = true;
    try {
      renderFiles(await fileAction({ action: 'remove', file_id: button.dataset.fileId }));
      App.toast('삭제했습니다.');
    } catch (err) {
      App.toast(err.message, 'error');
      button.disabled = false;
    }
  });

  root.addEventListener('click', async (e) => {
    const button = e.target.closest('[data-action="delete"], [data-action="approve"], [data-action="reject"]');
    if (!button || button.disabled) return;
    const action = button.dataset.action;

    try {
      if (action === 'delete') {
        if (!confirm('이 공급자를 삭제할까요? 첨부 서류도 함께 삭제됩니다.')) return;
        button.disabled = true;
        location.href = (await App.post('/supplier/op/deleteExec.php', { supplier_id: supplierId })).redirect;
      } else {
        button.disabled = true;
        const reason = root.querySelector('[name="reject_reason"]').value;
        await App.post('/supplier/op/reviewExec.php', {
          supplier_id: supplierId,
          decision: action === 'approve' ? 'APPROVE' : 'REJECT',
          reason,
        });
        location.reload();
      }
    } catch (err) {
      App.toast(err.message, 'error');
      button.disabled = false;
    }
  });
})();
