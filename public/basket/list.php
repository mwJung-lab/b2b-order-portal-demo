<?php
declare(strict_types=1);

/**
 * 장바구니 화면
 *  - 수량 변경(디바운스)·삭제 → op/basketExec.php
 *  - 카드 결제 → 결제 모달(assets/js/paymentModal.js) → op/payExec.php
 */

require __DIR__ . '/../../bootstrap.php';

$user = require_login();
require __DIR__ . '/op/listData.php';

$pageTitle   = '장바구니';
$activeNav   = 'basket';
$pageScripts = ['/assets/js/paymentModal.js', '/basket/op/listScript.js'];

include __DIR__ . '/../inc/head.php';
include __DIR__ . '/../inc/top.php';
?>
<main class="container">
  <div class="page-head">
    <h1>장바구니</h1>
  </div>

  <?php if ($basket['error'] !== ''): ?>
    <div class="alert alert-error" role="alert"><?= e($basket['error']) ?></div>

  <?php elseif ($basket['items'] === []): ?>
    <div class="empty">
      <p>장바구니가 비어 있습니다.</p>
      <a class="btn btn-primary" href="/order/list.php">상품 주문하러 가기</a>
    </div>

  <?php else: ?>
    <div class="basket-layout">
      <div class="panel">
        <table class="basket-table">
          <thead>
            <tr>
              <th scope="col">상품</th>
              <th scope="col" class="num">단가</th>
              <th scope="col">수량</th>
              <th scope="col" class="num">금액</th>
              <th scope="col"><span class="sr-only">삭제</span></th>
            </tr>
          </thead>
          <tbody id="basket-body">
            <?php foreach ($basket['items'] as $item): ?>
              <tr data-product-id="<?= e($item['product_id']) ?>" data-qty="<?= (int) $item['qty'] ?>">
                <td>
                  <p class="product-meta"><?= e($item['vendor_name']) ?></p>
                  <strong><?= e($item['name']) ?></strong>
                </td>
                <td class="num"><?= money($item['unit_price']) ?>원</td>
                <td>
                  <div class="stepper">
                    <button type="button" data-action="minus" aria-label="수량 감소">−</button>
                    <input class="qty-input" type="number" min="1" max="<?= BasketApi::MAX_QTY ?>" value="<?= (int) $item['qty'] ?>" aria-label="수량">
                    <button type="button" data-action="plus" aria-label="수량 증가">+</button>
                  </div>
                </td>
                <td class="num"><strong class="line-amount"><?= money($item['amount']) ?></strong>원</td>
                <td><button type="button" class="btn btn-ghost btn-sm" data-action="remove">삭제</button></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <aside class="panel summary">
        <h2>결제 요약</h2>
        <dl>
          <dt>상품 종류</dt><dd><span id="item-count"><?= money($basket['item_count']) ?></span>종</dd>
          <dt>총 수량</dt><dd><span id="total-qty"><?= money($basket['total_qty']) ?></span>개</dd>
          <dt>결제 금액</dt><dd class="total"><span id="total-amount"><?= money($basket['total_amount']) ?></span>원</dd>
        </dl>
        <button id="pay-btn" type="button" class="btn btn-primary btn-block" data-amount="<?= (int) $basket['total_amount'] ?>">카드 결제하기</button>
        <p class="hint">결제 직전에 서버가 장바구니 금액을 다시 검증합니다.</p>
      </aside>
    </div>

    <!-- 결제 모달에 필요한 데이터 (JSON_HEX_* 로 </script> 삽입 방지) -->
    <script id="pay-data" type="application/json"><?= json_encode($payData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
  <?php endif; ?>
</main>
<?php include __DIR__ . '/../inc/bottom.php';
