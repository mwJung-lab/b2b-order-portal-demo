<?php
declare(strict_types=1);

/**
 * 주문내역 화면
 *  - list.php           : 화면(View)
 *  - op/listData.php    : 최초 진입 시 데이터 준비
 *  - op/listExec.php    : AJAX 조회 (기간·상태·검색어·페이지)
 *  - op/_orderRows.php  : 요약 + 목록 + 페이지네이션 조각 (최초 렌더링·AJAX 공용)
 *  - op/detailExec.php  : AJAX 주문 상세 (모달)
 *  - op/exportExec.php  : CSV 다운로드
 *  - op/listScript.js   : 화면 스크립트
 */

require __DIR__ . '/../../bootstrap.php';

$user = require_login();
require __DIR__ . '/op/listData.php';

$pageTitle   = '주문내역';
$activeNav   = 'history';
$pageScripts = ['/history/op/listScript.js'];

include __DIR__ . '/../inc/head.php';
include __DIR__ . '/../inc/top.php';
?>
<main class="container">
  <div class="page-head">
    <h1>주문내역</h1>
    <p class="muted">기간별 주문·결제 내역을 조회하고 CSV(엑셀)로 내려받을 수 있습니다.</p>
  </div>

  <!-- JS 없이도 GET 검색으로 동작하고, JS 가 있으면 AJAX 로 전환된다 -->
  <form id="search-form" class="panel filter-panel" method="get" role="search">
    <div class="range-btns" role="group" aria-label="빠른 기간 선택">
      <?php foreach (OrderApi::RANGES as $days => $label): ?>
        <button type="button" class="chip" data-days="<?= $days ?>"><?= e($label) ?></button>
      <?php endforeach; ?>
    </div>

    <div class="filter-row">
      <label class="date-range">
        <span class="sr-only">시작일</span>
        <input type="date" name="from" value="<?= e($filters['from']) ?>" max="<?= e($today) ?>" required>
      </label>
      <span class="muted" aria-hidden="true">~</span>
      <label class="date-range">
        <span class="sr-only">종료일</span>
        <input type="date" name="to" value="<?= e($filters['to']) ?>" max="<?= e($today) ?>" required>
      </label>

      <select name="status" aria-label="주문 상태">
        <?php foreach (OrderApi::STATUSES as $value => $label): ?>
          <option value="<?= e($value) ?>"<?= $filters['status'] === $value ? ' selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>

      <input type="search" name="keyword" value="<?= e($filters['keyword']) ?>" placeholder="주문번호 또는 상품명" maxlength="30" aria-label="검색어">

      <button class="btn btn-primary" type="submit">조회</button>
      <a id="export-btn" class="btn" href="/history/op/exportExec.php?<?= e(http_build_query(array_diff_key($filters, ['page' => 0, 'notice' => 0]))) ?>">CSV 다운로드</a>
    </div>

    <p id="filter-notice" class="hint"<?= $filters['notice'] === '' ? ' hidden' : '' ?>><?= e($filters['notice']) ?></p>
  </form>

  <section id="order-area" aria-live="polite">
    <?php include __DIR__ . '/op/_orderRows.php'; ?>
  </section>
</main>
<?php include __DIR__ . '/../inc/bottom.php';
