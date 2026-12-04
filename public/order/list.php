<?php
declare(strict_types=1);

/**
 * 상품 주문 화면
 *  - list.php            : 화면(View)
 *  - op/listData.php     : 최초 진입 시 데이터 준비
 *  - op/listExec.php     : AJAX 조회 (검색·정렬·페이지 이동)
 *  - op/_productCards.php: 상품 카드 조각 — 최초 렌더링과 AJAX 응답이 같은 템플릿을 공유
 *  - op/listScript.js    : 화면 스크립트
 */

require __DIR__ . '/../../bootstrap.php';

$user = require_login();
require __DIR__ . '/op/listData.php';

$pageTitle   = '상품 주문';
$activeNav   = 'order';
$pageScripts = ['/order/op/listScript.js'];

include __DIR__ . '/../inc/head.php';
include __DIR__ . '/../inc/top.php';
?>
<main class="container">
  <div class="page-head">
    <h1>상품 주문</h1>
    <p class="muted">공급처와 상품을 검색해 장바구니에 담으세요.</p>
  </div>

  <!-- JS 없이도 GET 검색으로 동작하고, JS 가 있으면 AJAX 로 전환된다 -->
  <form id="search-form" class="search-bar" method="get" role="search">
    <select name="vendor_id" aria-label="공급처">
      <option value="">전체 공급처</option>
      <?php foreach ($vendors as $v): ?>
        <option value="<?= e($v['vendor_id']) ?>"<?= $filters['vendor_id'] === $v['vendor_id'] ? ' selected' : '' ?>><?= e($v['name']) ?></option>
      <?php endforeach; ?>
    </select>
    <input type="search" name="keyword" value="<?= e($filters['keyword']) ?>" placeholder="상품명 검색" maxlength="50" aria-label="검색어">
    <select name="sort" aria-label="정렬">
      <?php foreach (ProductApi::SORTS as $value => $label): ?>
        <option value="<?= e($value) ?>"<?= $filters['sort'] === $value ? ' selected' : '' ?>><?= e($label) ?></option>
      <?php endforeach; ?>
    </select>
    <button class="btn" type="submit">검색</button>
  </form>

  <section id="product-area" aria-live="polite">
    <?php include __DIR__ . '/op/_productCards.php'; ?>
  </section>
</main>
<?php include __DIR__ . '/../inc/bottom.php';
