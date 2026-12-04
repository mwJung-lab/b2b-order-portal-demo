<?php
declare(strict_types=1);

/**
 * 공급자 상세
 *  - detail.php          : 화면
 *  - op/_fileList.php    : 첨부파일 목록 조각 (최초 렌더링·AJAX 공용)
 *  - op/fileExec.php     : AJAX 첨부 업로드 / 삭제
 *  - op/fileView.php     : 첨부 보기·다운로드 (권한 확인 후 스트리밍)
 *  - op/deleteExec.php   : AJAX 공급자 삭제
 *  - op/reviewExec.php   : AJAX 승인/반려 — 개발 환경 전용 (실제로는 관리자 시스템 기능)
 *  - op/detailScript.js  : 화면 스크립트
 */

require __DIR__ . '/../../bootstrap.php';

$user = require_login();
$id   = (string) ($_GET['id'] ?? '');
if (!SupplierApi::isSupplierId($id)) {
    redirect('/supplier/list.php');
}

$result = SupplierApi::detail($user['user_id'], $id);
if (!$result->ok || !is_array($result->data)) {
    http_response_code($result->status === 404 ? 404 : 502);
    exit($result->status === 404 ? '공급자를 찾을 수 없습니다.' : '공급자 정보를 불러오지 못했습니다.');
}

$s        = $result->data;
$editable = $s['status'] !== 'APPROVED';
$maxBytes = Upload::maxBytes();

$pageTitle   = $s['name'] . ' · 공급자';
$activeNav   = 'supplier';
$pageScripts = ['/supplier/op/detailScript.js'];

include __DIR__ . '/../inc/head.php';
include __DIR__ . '/../inc/top.php';
?>
<main class="container container-narrow" id="supplier-detail" data-supplier-id="<?= e($s['supplier_id']) ?>" data-max-bytes="<?= $maxBytes ?>">
  <div class="page-head page-head-row">
    <div>
      <p><a class="back-link" href="/supplier/list.php">← 공급자 목록</a></p>
      <h1><?= e($s['name']) ?> <span class="status status-<?= e(strtolower($s['status'])) ?>"><?= e(SupplierApi::label(SupplierApi::STATUSES, $s['status'])) ?></span></h1>
    </div>
    <?php if ($editable): ?>
      <div class="btn-row">
        <a class="btn" href="/supplier/form.php?id=<?= e(urlencode($s['supplier_id'])) ?>">수정</a>
        <button type="button" class="btn btn-ghost text-danger" data-action="delete">삭제</button>
      </div>
    <?php endif; ?>
  </div>

  <?php if (isset($_GET['created'])): ?>
    <div class="alert alert-info">공급자가 등록되었습니다. 아래에서 <b>사업자등록증</b>과 <b>통장사본</b>을 첨부하면 승인 검토가 진행됩니다.</div>
  <?php endif; ?>
  <?php if ($s['status'] === 'REJECTED'): ?>
    <div class="alert alert-error" role="alert"><strong>반려 사유</strong> · <?= e($s['reject_reason']) ?> — 내용을 고친 뒤 <b>수정</b>에서 다시 신청해 주세요.</div>
  <?php elseif ($s['status'] === 'APPROVED'): ?>
    <div class="alert alert-info">승인된 공급자는 정보와 첨부파일을 바꿀 수 없습니다. 변경이 필요하면 관리자에게 요청해 주세요.</div>
  <?php endif; ?>

  <section class="panel">
    <h2 class="panel-title">기본 정보</h2>
    <dl class="detail-info detail-info-2col">
      <dt>사업자등록번호</dt><dd class="mono"><?= e(SupplierApi::formatBizNo($s['biz_no'])) ?></dd>
      <dt>대표자</dt><dd><?= e($s['ceo_name']) ?></dd>
      <dt>계약구분</dt><dd><?= e(SupplierApi::label(SupplierApi::CONTRACT_TYPES, $s['contract_type'])) ?></dd>
      <dt>정산 계좌</dt><dd><?= e(SupplierApi::label(SupplierApi::BANKS, $s['bank_code'])) ?> <span class="mono"><?= e(SupplierApi::maskAccount($s['account_no'])) ?></span> <span class="muted">(<?= e($s['account_holder']) ?>)</span></dd>
      <dt>담당자</dt><dd><?= e($s['manager_name']) ?> · <?= e($s['manager_phone']) ?></dd>
      <dt>이메일</dt><dd><?= e($s['manager_email']) ?></dd>
      <dt>등록일</dt><dd><?= e($s['created_at']) ?></dd>
      <dt>최종 수정</dt><dd><?= e($s['updated_at']) ?></dd>
    </dl>
  </section>

  <section class="panel">
    <div class="panel-head">
      <h2 class="panel-title">첨부 서류</h2>
      <span class="muted" id="missing-docs"<?= $s['missing_docs'] === [] ? ' hidden' : '' ?>>
        필수 서류 없음: <b class="text-danger"><?= e(implode(', ', array_map(static fn ($d) => SupplierApi::label(SupplierApi::DOC_TYPES, $d), $s['missing_docs']))) ?></b>
      </span>
    </div>

    <?php if ($editable): ?>
      <form id="upload-form" class="upload-form" enctype="multipart/form-data" novalidate>
        <select name="doc_type" aria-label="서류 종류">
          <?php foreach (SupplierApi::DOC_TYPES as $code => $label): ?>
            <option value="<?= e($code) ?>"><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
        <input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" aria-label="첨부할 파일" required>
        <button type="submit" class="btn btn-primary">업로드</button>
        <p class="hint">PDF·JPG·PNG, <?= e(Upload::human($maxBytes)) ?> 이하, 최대 <?= SupplierApi::MAX_FILE_COUNT ?>개. 확장자뿐 아니라 실제 파일 내용도 검사합니다.</p>
      </form>
    <?php endif; ?>

    <div id="file-area" aria-live="polite">
      <?php $files = $s['files']; include __DIR__ . '/op/_fileList.php'; ?>
    </div>
  </section>

  <?php if (!Config::isProd() && $s['status'] === 'PENDING'): ?>
    <section class="panel dev-panel" aria-labelledby="dev-title">
      <h2 id="dev-title" class="panel-title">관리자 검토 <span class="env-badge">개발 환경 전용</span></h2>
      <p class="hint">실서비스에서는 관리자 시스템에서 처리하는 기능입니다. 데모 흐름 확인용으로만 노출됩니다.</p>
      <div class="review-row">
        <button type="button" class="btn btn-primary" data-action="approve">승인</button>
        <input name="reject_reason" maxlength="200" placeholder="반려 사유" aria-label="반려 사유">
        <button type="button" class="btn" data-action="reject">반려</button>
      </div>
    </section>
  <?php endif; ?>
</main>
<?php include __DIR__ . '/../inc/bottom.php';
