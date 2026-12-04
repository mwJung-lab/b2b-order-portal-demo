<?php
/**
 * 발주서 검증 결과 조각
 * @var array $rows     행별 결과
 * @var array $summary  요약
 */
defined('APP_ROOT') || exit; // include 전용 파일: URL 로 직접 호출 차단

// 오류 행을 위로 모아서 먼저 보이게 한다
usort($rows, static fn ($a, $b) => [($a['error'] === '' ? 1 : 0), $a['row']] <=> [($b['error'] === '' ? 1 : 0), $b['row']]);
?>
<div class="stat-row stat-row-4">
  <div class="stat"><span>파일</span><strong class="ellipsis" title="<?= e($summary['file_name']) ?>"><?= e($summary['file_name']) ?></strong></div>
  <div class="stat"><span>정상 / 전체 행</span><strong><?= money($summary['ok_count']) ?> / <?= money($summary['total']) ?></strong></div>
  <div class="stat"><span>오류 행</span><strong class="<?= $summary['error_count'] > 0 ? 'text-danger' : '' ?>"><?= money($summary['error_count']) ?></strong></div>
  <div class="stat"><span>정상 행 합계 (<?= money($summary['kinds']) ?>종 · <?= money($summary['total_qty']) ?>개)</span><strong class="text-primary"><?= money($summary['total_amount']) ?>원</strong></div>
</div>

<div class="panel table-wrap">
  <table class="data-table">
    <thead>
      <tr>
        <th scope="col" class="num">행</th>
        <th scope="col">결과</th>
        <th scope="col">상품코드</th>
        <th scope="col">상품명</th>
        <th scope="col" class="num">단가</th>
        <th scope="col" class="num">수량</th>
        <th scope="col" class="num">금액</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($rows as $r): $ok = $r['error'] === ''; ?>
        <tr class="<?= $ok ? '' : 'row-error' ?>">
          <td class="num mono"><?= (int) $r['row'] ?></td>
          <td class="nowrap">
            <?php if ($ok): ?>
              <span class="status status-paid">정상</span>
            <?php else: ?>
              <span class="status status-rejected"><?= e($r['error']) ?></span>
            <?php endif; ?>
          </td>
          <td class="mono"><?= e($r['product_id'] !== '' ? $r['product_id'] : '-') ?></td>
          <td>
            <?= e($r['name']) ?>
            <?php if ($r['vendor_name'] !== ''): ?><span class="muted"> · <?= e($r['vendor_name']) ?></span><?php endif; ?>
            <?php if ($r['dupe_rows'] !== []): ?>
              <br><small class="text-warn">같은 상품이 <?= e(implode(', ', $r['dupe_rows'])) ?>행에도 있어 수량이 합산됩니다.</small>
            <?php endif; ?>
            <?php if ($ok && $r['basket_qty'] > 0): ?>
              <br><small class="muted">장바구니에 이미 <?= money($r['basket_qty']) ?>개 있음</small>
            <?php endif; ?>
          </td>
          <td class="num"><?= $ok ? money($r['unit_price']) : '' ?></td>
          <td class="num"><?= $r['qty'] !== null ? money($r['qty']) : e($r['raw_qty']) ?></td>
          <td class="num"><?= $ok ? '<strong>' . money($r['amount']) . '</strong>' : '' ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
