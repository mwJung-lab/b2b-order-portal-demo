<?php
declare(strict_types=1);

/**
 * 발주서 주문 (엑셀/CSV 업로드 → 행별 검증 → 장바구니 일괄 담기 → 결제)
 *  - list.php            : 화면
 *  - op/templateExec.php : 양식 내려받기 (전체 상품이 채워진 CSV)
 *  - op/uploadExec.php   : AJAX 업로드 + 검증 → 미리보기 HTML
 *  - op/_preview.php     : 검증 결과 표 조각
 *  - op/confirmExec.php  : AJAX 장바구니 일괄 담기 (서버가 다시 검증)
 *  - op/listScript.js    : 화면 스크립트
 */

require __DIR__ . '/../../bootstrap.php';

$user     = require_login();
$types    = OrderSheet::types();
$maxBytes = Upload::maxBytes(OrderSheet::APP_MAX_BYTES);
$accept   = implode(',', array_map(static fn ($e) => ".{$e}", array_keys($types)));

$pageTitle   = '발주서 주문';
$activeNav   = 'ordersheet';
$pageScripts = ['/ordersheet/op/listScript.js'];

include __DIR__ . '/../inc/head.php';
include __DIR__ . '/../inc/top.php';
?>
<main class="container">
  <div class="page-head">
    <h1>발주서 주문</h1>
    <p class="muted">여러 상품을 한 번에 주문할 때 발주서 파일을 올리면 장바구니에 일괄로 담습니다.</p>
  </div>

  <ol class="steps">
    <li>
      <strong>1. 양식 내려받기</strong>
      <p>전체 상품이 채워진 양식입니다. 주문할 상품의 <b>수량</b> 칸만 채우세요.</p>
      <a class="btn btn-sm" href="/ordersheet/op/templateExec.php">양식 내려받기 (CSV)</a>
    </li>
    <li>
      <strong>2. 발주서 올리기</strong>
      <p><?= e(strtoupper(implode(', ', array_keys($types)))) ?> · <?= e(Upload::human($maxBytes)) ?> 이하 · 최대 <?= OrderSheet::MAX_LINES ?>행. 열 순서는 자유이고 "상품코드", "수량" 머리글만 있으면 됩니다.</p>
      <form id="upload-form" class="upload-form upload-form-inline" novalidate>
        <input type="file" name="file" accept="<?= e($accept) ?>" aria-label="발주서 파일" required>
        <button type="submit" class="btn btn-primary">검증하기</button>
      </form>
    </li>
    <li>
      <strong>3. 확인 후 담기</strong>
      <p>행별 검증 결과를 확인하고 장바구니에 담은 뒤 결제합니다. 담을 때 서버가 다시 검증합니다.</p>
    </li>
  </ol>

  <section id="preview-area" aria-live="polite"></section>

  <form id="confirm-form" class="panel confirm-panel" hidden novalidate>
    <fieldset class="radio-group">
      <legend>담기 방식</legend>
      <label class="check"><input type="radio" name="mode" value="append" checked> 기존 장바구니에 <b>추가</b></label>
      <label class="check"><input type="radio" name="mode" value="replace"> 장바구니를 발주서 내용으로 <b>교체</b></label>
    </fieldset>
    <label class="check" data-skip-errors hidden>
      <input type="checkbox" name="skip_errors"> 오류 행 <b data-error-count></b>건은 빼고 담습니다.
    </label>
    <div class="form-actions">
      <button type="button" class="btn" data-action="reset">다시 올리기</button>
      <button type="submit" class="btn btn-primary">정상 <span data-ok-count></span>건 장바구니에 담기</button>
    </div>
  </form>
</main>
<?php include __DIR__ . '/../inc/bottom.php';
