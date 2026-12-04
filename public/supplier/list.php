<?php
declare(strict_types=1);

/**
 * 공급자 목록
 *  - list.php          : 화면 (GET 검색 — 상태 탭·검색어·페이지가 모두 URL 에 남는다)
 *  - form.php          : 등록 / 수정
 *  - detail.php        : 상세 + 첨부파일 + (개발 환경) 승인 처리
 */

require __DIR__ . '/../../bootstrap.php';

$user    = require_login();
$filters = SupplierApi::filters($_GET);
$result  = SupplierApi::search($user['user_id'], $filters);
$data    = $result->ok && is_array($result->data) ? $result->data : [];
$items   = $data['items'] ?? [];
$counts  = $data['counts'] ?? [];
$page    = max(1, (int) ($data['page'] ?? 1));
$total   = (int) ($data['total'] ?? 0);
$lastPg  = max(1, (int) ($data['total_page'] ?? 1));

/** 현재 조건을 유지한 채 일부만 바꾼 URL */
$url = static fn (array $change): string => '?' . http_build_query(array_merge($filters, $change));

$pageTitle = '공급자관리';
$activeNav = 'supplier';

include __DIR__ . '/../inc/head.php';
include __DIR__ . '/../inc/top.php';
?>
<main class="container">
  <div class="page-head page-head-row">
    <div>
      <h1>공급자관리</h1>
      <p class="muted">구매대금을 받을 공급자(거래처)와 정산 계좌를 등록하고 승인 상태를 확인합니다.</p>
    </div>
    <a class="btn btn-primary" href="/supplier/form.php">+ 공급자 등록</a>
  </div>

  <nav class="tabs" aria-label="승인 상태">
    <?php foreach (SupplierApi::STATUSES as $value => $label):
        $count = $value === '' ? array_sum($counts) : (int) ($counts[$value] ?? 0);
    ?>
      <a class="tab<?= $filters['status'] === $value ? ' is-active' : '' ?>" href="<?= e($url(['status' => $value, 'page' => 1])) ?>"<?= $filters['status'] === $value ? ' aria-current="page"' : '' ?>>
        <?= e($label) ?> <em><?= $count ?></em>
      </a>
    <?php endforeach; ?>
  </nav>

  <form class="search-bar" method="get" role="search">
    <input type="hidden" name="status" value="<?= e($filters['status']) ?>">
    <input type="search" name="keyword" value="<?= e($filters['keyword']) ?>" placeholder="공급자명 또는 사업자번호" maxlength="30" aria-label="검색어">
    <button class="btn" type="submit">검색</button>
  </form>

  <?php if (!$result->ok): ?>
    <div class="empty"><p><?= e($result->message !== '' ? $result->message : '공급자 목록을 불러오지 못했습니다.') ?></p></div>
  <?php elseif ($items === []): ?>
    <div class="empty">
      <p>조건에 맞는 공급자가 없습니다.</p>
      <a class="btn btn-primary" href="/supplier/form.php">공급자 등록하기</a>
    </div>
  <?php else: ?>
    <div class="panel table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th scope="col">공급자명</th>
            <th scope="col">사업자번호</th>
            <th scope="col">대표자</th>
            <th scope="col">계약구분</th>
            <th scope="col">정산 은행</th>
            <th scope="col">필수 서류</th>
            <th scope="col">등록일</th>
            <th scope="col">상태</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($items as $s): ?>
            <tr>
              <td><a class="link-strong" href="/supplier/detail.php?id=<?= e(urlencode($s['supplier_id'])) ?>"><?= e($s['name']) ?></a></td>
              <td class="mono"><?= e(SupplierApi::formatBizNo($s['biz_no'])) ?></td>
              <td><?= e($s['ceo_name']) ?></td>
              <td><?= e(SupplierApi::label(SupplierApi::CONTRACT_TYPES, $s['contract_type'])) ?></td>
              <td class="nowrap"><?= e(SupplierApi::label(SupplierApi::BANKS, $s['bank_code'])) ?></td>
              <td class="nowrap">
                <?php if ($s['missing_docs'] === []): ?>
                  <span class="muted">완료</span>
                <?php else: ?>
                  <span class="text-danger"><?= e(implode(', ', array_map(static fn ($d) => SupplierApi::label(SupplierApi::DOC_TYPES, $d), $s['missing_docs']))) ?> 없음</span>
                <?php endif; ?>
              </td>
              <td class="nowrap"><?= e(substr($s['created_at'], 0, 10)) ?></td>
              <td><span class="status status-<?= e(strtolower($s['status'])) ?>"><?= e(SupplierApi::label(SupplierApi::STATUSES, $s['status'])) ?></span></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <p class="result-count list-foot">총 <strong><?= money($total) ?></strong>곳</p>
    <?php if ($lastPg > 1): ?>
      <nav class="pagination" aria-label="페이지">
        <?php for ($i = 1; $i <= $lastPg; $i++): ?>
          <a class="page-btn<?= $i === $page ? ' is-active' : '' ?>" href="<?= e($url(['page' => $i])) ?>"<?= $i === $page ? ' aria-current="page"' : '' ?>><?= $i ?></a>
        <?php endfor; ?>
      </nav>
    <?php endif; ?>
  <?php endif; ?>
</main>
<?php include __DIR__ . '/../inc/bottom.php';
