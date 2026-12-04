<?php
/**
 * 등록 카드 목록 조각
 * @var array $cards  CardApi::view() 결과
 */
defined('APP_ROOT') || exit; // include 전용 파일: URL 로 직접 호출 차단
?>
<?php if ($cards['error'] !== ''): ?>
  <div class="alert alert-error" role="alert"><?= e($cards['error']) ?></div>
<?php elseif ($cards['cards'] === []): ?>
  <p class="empty-inline">등록된 카드가 없습니다. 카드를 등록해야 결제할 수 있습니다.</p>
<?php else: ?>
  <p class="result-count">등록 <strong data-card-count="<?= count($cards['cards']) ?>"><?= count($cards['cards']) ?></strong> / <?= CardApi::MAX_CARDS ?>장</p>
  <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr>
          <th scope="col">카드 별칭</th>
          <th scope="col">카드번호</th>
          <th scope="col">유효기간</th>
          <th scope="col">등록일</th>
          <th scope="col"><span class="sr-only">삭제</span></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($cards['cards'] as $c): ?>
          <tr>
            <td><strong><?= e($c['card_name']) ?></strong></td>
            <td class="mono"><?= e($c['masked_no']) ?></td>
            <td class="mono"><?= e($c['expiry'] !== '' ? $c['expiry'] : '-') ?></td>
            <td class="nowrap"><?= e($c['registered_at'] !== '' ? substr($c['registered_at'], 0, 10) : '-') ?></td>
            <td class="num">
              <button type="button" class="btn btn-sm btn-ghost" data-action="remove" data-card-id="<?= e($c['card_id']) ?>" data-card-name="<?= e($c['card_name']) ?>">삭제</button>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>
