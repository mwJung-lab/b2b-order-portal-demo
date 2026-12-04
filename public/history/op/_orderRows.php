<?php
/**
 * 주문내역 요약 + 목록 + 페이지네이션 조각
 * @var array $page     OrderApi::page() 결과
 * @var array $filters  OrderApi::filters() 결과
 */
defined('APP_ROOT') || exit; // include 전용 파일: URL 로 직접 호출 차단
?>
<?php if ($page['error'] !== ''): ?>
  <div class="empty"><p><?= e($page['error']) ?></p></div>
<?php else: ?>
  <div class="stat-row">
    <div class="stat"><span>조회 기간</span><strong><?= e($filters['from']) ?> ~ <?= e($filters['to']) ?></strong></div>
    <div class="stat"><span>조회 건수</span><strong><?= money($page['total']) ?>건</strong></div>
    <div class="stat"><span>결제완료 금액 (<?= money($page['paid_count']) ?>건)</span><strong class="text-primary"><?= money($page['paid_amount']) ?>원</strong></div>
  </div>

  <?php if ($page['items'] === []): ?>
    <div class="empty"><p>조회 조건에 맞는 주문이 없습니다.</p></div>
  <?php else: ?>
    <div class="panel table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th scope="col">주문일시</th>
            <th scope="col">주문번호</th>
            <th scope="col">상품</th>
            <th scope="col" class="num">수량</th>
            <th scope="col" class="num">결제금액</th>
            <th scope="col">결제수단</th>
            <th scope="col">상태</th>
            <th scope="col"><span class="sr-only">상세</span></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($page['items'] as $o):
              $canceled = $o['status'] === 'CANCELED';
              $more     = (int) $o['item_count'] - 1;
          ?>
            <tr class="<?= $canceled ? 'is-canceled' : '' ?>">
              <td class="nowrap"><?= e(substr((string) $o['ordered_at'], 0, 16)) ?></td>
              <td class="mono"><?= e($o['order_no']) ?></td>
              <td class="item-name">
                <?= e($o['first_item_name']) ?>
                <?php if ($more > 0): ?><span class="muted"> 외 <?= $more ?>건</span><?php endif; ?>
              </td>
              <td class="num"><?= money($o['total_qty']) ?></td>
              <td class="num"><strong class="amount"><?= money($o['amount']) ?></strong>원</td>
              <td class="nowrap"><?= e($o['card_name']) ?> <span class="muted">· <?= e(OrderApi::installmentLabel((int) $o['installment'])) ?></span></td>
              <td><span class="status status-<?= e(strtolower((string) $o['status'])) ?>"><?= e(OrderApi::statusLabel((string) $o['status'])) ?></span></td>
              <td><button type="button" class="btn btn-sm" data-order-no="<?= e($o['order_no']) ?>">상세</button></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php if ($page['total_page'] > 1): ?>
      <nav class="pagination" aria-label="페이지">
        <?php for ($i = max(1, $page['page'] - 4), $last = min($page['total_page'], $page['page'] + 4); $i <= $last; $i++): ?>
          <button type="button" class="page-btn<?= $i === $page['page'] ? ' is-active' : '' ?>" data-page="<?= $i ?>"<?= $i === $page['page'] ? ' aria-current="page"' : '' ?>><?= $i ?></button>
        <?php endfor; ?>
      </nav>
    <?php endif; ?>
  <?php endif; ?>
<?php endif; ?>
