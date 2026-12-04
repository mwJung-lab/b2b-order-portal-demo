<?php
/**
 * 주문 상세 조각 (모달 본문)
 * @var array $order  OrderApi::detailView() 결과
 */
defined('APP_ROOT') || exit; // include 전용 파일: URL 로 직접 호출 차단
?>
<dl class="detail-info">
  <dt>주문번호</dt><dd class="mono"><?= e($order['order_no']) ?></dd>
  <dt>주문일시</dt><dd><?= e($order['ordered_at']) ?></dd>
  <dt>상태</dt><dd><span class="status status-<?= e(strtolower((string) $order['status'])) ?>"><?= e(OrderApi::statusLabel((string) $order['status'])) ?></span></dd>
  <dt>결제수단</dt><dd><?= e($order['card_name']) ?> · <?= e(OrderApi::payLabel($order)) ?></dd>
</dl>

<?php if (!empty($order['splits'])): ?>
  <h3 class="detail-title">분할결제 승인 내역</h3>
  <div class="table-wrap">
    <table class="data-table data-table-sm">
      <thead>
        <tr>
          <th scope="col">회차</th>
          <th scope="col">승인번호</th>
          <th scope="col" class="num">승인금액</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($order['splits'] as $s): ?>
          <tr>
            <td><?= (int) $s['seq'] ?>회차</td>
            <td class="mono"><?= e((string) $s['approval_no']) ?></td>
            <td class="num"><?= money((int) $s['amount']) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>

<h3 class="detail-title">주문 상품</h3>
<div class="table-wrap">
  <table class="data-table data-table-sm">
    <thead>
      <tr>
        <th scope="col">공급처</th>
        <th scope="col">상품명</th>
        <th scope="col" class="num">단가</th>
        <th scope="col" class="num">수량</th>
        <th scope="col" class="num">금액</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($order['items'] as $item): ?>
        <tr>
          <td class="nowrap"><?= e($item['vendor_name']) ?></td>
          <td><?= e($item['name']) ?></td>
          <td class="num"><?= money($item['unit_price']) ?></td>
          <td class="num"><?= money($item['qty']) ?></td>
          <td class="num"><?= money($item['amount']) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<?php if (count($order['vendors']) > 1): ?>
  <h3 class="detail-title">공급처별 소계</h3>
  <ul class="vendor-sum">
    <?php foreach ($order['vendors'] as $v): ?>
      <li><span><?= e($v['vendor_name']) ?> <span class="muted">(<?= money($v['qty']) ?>개)</span></span><strong><?= money($v['amount']) ?>원</strong></li>
    <?php endforeach; ?>
  </ul>
<?php endif; ?>

<div class="pay-amount detail-total">
  <span>총 <?= money($order['total_qty']) ?>개 · 결제금액</span>
  <strong><?= money($order['amount']) ?>원</strong>
</div>
