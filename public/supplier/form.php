<?php
declare(strict_types=1);

/**
 * 공급자 등록 / 수정
 *  - form.php            : 화면 (?id= 가 있으면 수정)
 *  - op/holderExec.php   : AJAX 예금주 조회
 *  - op/saveExec.php     : AJAX 저장 (필드별 오류를 돌려줌)
 *  - op/formScript.js    : 화면 스크립트
 */

require __DIR__ . '/../../bootstrap.php';

$user = require_login();

$id       = (string) ($_GET['id'] ?? '');
$supplier = null;

if ($id !== '') {
    if (!SupplierApi::isSupplierId($id)) {
        redirect('/supplier/list.php');
    }
    $result = SupplierApi::detail($user['user_id'], $id);
    if (!$result->ok || !is_array($result->data)) {
        http_response_code(404);
        exit('공급자를 찾을 수 없습니다.');
    }
    $supplier = $result->data;
    if ($supplier['status'] === 'APPROVED') {
        redirect('/supplier/detail.php?id=' . urlencode($id)); // 승인된 건은 수정 불가
    }
}

$v = static fn (string $key): string => (string) ($supplier[$key] ?? '');

$pageTitle   = $supplier ? '공급자 수정' : '공급자 등록';
$activeNav   = 'supplier';
$pageScripts = ['/supplier/op/formScript.js'];

include __DIR__ . '/../inc/head.php';
include __DIR__ . '/../inc/top.php';
?>
<main class="container container-narrow">
  <div class="page-head">
    <p><a class="back-link" href="<?= $supplier ? '/supplier/detail.php?id=' . e(urlencode($id)) : '/supplier/list.php' ?>">← 돌아가기</a></p>
    <h1><?= e($pageTitle) ?></h1>
    <?php if ($supplier && $supplier['status'] === 'REJECTED'): ?>
      <div class="alert alert-error" role="alert"><strong>반려 사유</strong> · <?= e($supplier['reject_reason']) ?><br>수정해서 저장하면 다시 승인대기 상태가 됩니다.</div>
    <?php endif; ?>
  </div>

  <form id="supplier-form" class="panel form-panel" novalidate>
    <input type="hidden" name="supplier_id" value="<?= e($id) ?>">

    <h2 class="panel-title">사업자 정보</h2>
    <div class="form-grid">
      <label class="field">
        <span>공급자명 <b class="req">*</b></span>
        <input name="name" value="<?= e($v('name')) ?>" maxlength="50" required>
        <small class="field-error" data-error-for="name"></small>
      </label>
      <label class="field">
        <span>사업자등록번호 <b class="req">*</b></span>
        <input name="biz_no" value="<?= e(SupplierApi::formatBizNo($v('biz_no'))) ?>" inputmode="numeric" maxlength="12" placeholder="000-00-00000" required>
        <small class="field-error" data-error-for="biz_no"></small>
      </label>
      <label class="field">
        <span>대표자명 <b class="req">*</b></span>
        <input name="ceo_name" value="<?= e($v('ceo_name')) ?>" maxlength="30" required>
        <small class="field-error" data-error-for="ceo_name"></small>
      </label>
      <fieldset class="field radio-group">
        <legend>계약구분 <b class="req">*</b></legend>
        <?php foreach (SupplierApi::CONTRACT_TYPES as $code => $label): ?>
          <label class="check"><input type="radio" name="contract_type" value="<?= e($code) ?>"<?= ($v('contract_type') ?: 'DIRECT') === $code ? ' checked' : '' ?>> <?= e($label) ?></label>
        <?php endforeach; ?>
        <small class="field-error" data-error-for="contract_type"></small>
      </fieldset>
    </div>

    <h2 class="panel-title">정산 계좌</h2>
    <div class="form-grid">
      <label class="field">
        <span>은행 <b class="req">*</b></span>
        <select name="bank_code" required>
          <option value="">선택</option>
          <?php foreach (SupplierApi::BANKS as $code => $label): ?>
            <option value="<?= e($code) ?>"<?= $v('bank_code') === $code ? ' selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
        <small class="field-error" data-error-for="bank_code"></small>
      </label>
      <div class="field">
        <span>계좌번호 <b class="req">*</b></span>
        <div class="input-with-btn">
          <input name="account_no" value="<?= e($v('account_no')) ?>" inputmode="numeric" maxlength="20" placeholder="숫자만" required aria-label="계좌번호">
          <button type="button" class="btn" data-action="holder">예금주 조회</button>
        </div>
        <small class="field-error" data-error-for="account_no"></small>
        <p id="holder-result" class="holder-result" aria-live="polite"<?= $v('account_holder') === '' ? ' hidden' : '' ?>>
          <?php if ($v('account_holder') !== ''): ?>예금주: <strong><?= e($v('account_holder')) ?></strong><?php endif; ?>
        </p>
      </div>
    </div>
    <p class="hint">예금주가 <b>공급자명</b>(법인 계좌) 또는 <b>대표자명</b>(개인사업자 계좌)과 같아야 등록할 수 있습니다. 저장할 때 서버가 다시 조회합니다.</p>

    <h2 class="panel-title">담당자</h2>
    <div class="form-grid form-grid-3">
      <label class="field">
        <span>담당자명 <b class="req">*</b></span>
        <input name="manager_name" value="<?= e($v('manager_name')) ?>" maxlength="30" required>
        <small class="field-error" data-error-for="manager_name"></small>
      </label>
      <label class="field">
        <span>연락처 <b class="req">*</b></span>
        <input name="manager_phone" value="<?= e($v('manager_phone')) ?>" inputmode="tel" maxlength="13" placeholder="010-1234-5678" required>
        <small class="field-error" data-error-for="manager_phone"></small>
      </label>
      <label class="field">
        <span>이메일 <b class="req">*</b></span>
        <input type="email" name="manager_email" value="<?= e($v('manager_email')) ?>" maxlength="100" required>
        <small class="field-error" data-error-for="manager_email"></small>
      </label>
    </div>

    <p class="form-error" role="alert" hidden></p>
    <div class="form-actions">
      <a class="btn" href="<?= $supplier ? '/supplier/detail.php?id=' . e(urlencode($id)) : '/supplier/list.php' ?>">취소</a>
      <button type="submit" class="btn btn-primary"><?= $supplier ? '수정 후 승인 요청' : '등록 (승인 요청)' ?></button>
    </div>
  </form>
</main>
<?php include __DIR__ . '/../inc/bottom.php';
