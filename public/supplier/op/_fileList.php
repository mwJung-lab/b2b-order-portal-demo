<?php
/**
 * 첨부파일 목록 조각
 * @var array $s      공급자 (supplier_id, status)
 * @var array $files  첨부파일 메타 목록
 */
defined('APP_ROOT') || exit; // include 전용 파일: URL 로 직접 호출 차단

$canEdit = $s['status'] !== 'APPROVED';
?>
<?php if ($files === []): ?>
  <p class="empty-inline">첨부된 서류가 없습니다.</p>
<?php else: ?>
  <ul class="file-list">
    <?php foreach ($files as $f):
        $q = http_build_query(['id' => $s['supplier_id'], 'file' => $f['file_id']]);
    ?>
      <li>
        <span class="doc-type"><?= e(SupplierApi::label(SupplierApi::DOC_TYPES, $f['doc_type'])) ?></span>
        <!-- 새 탭으로 여는 링크: rel=noopener 로 열린 페이지가 이 창(window.opener)을 조작하지 못하게 -->
        <a class="file-name" href="/supplier/op/fileView.php?<?= e($q) ?>&amp;inline=1" target="_blank" rel="noopener"><?= e($f['original_name']) ?></a>
        <span class="muted nowrap"><?= e(Upload::human((int) $f['size'])) ?> · <?= e(substr($f['uploaded_at'], 0, 10)) ?></span>
        <span class="file-actions">
          <a class="btn btn-sm" href="/supplier/op/fileView.php?<?= e($q) ?>">다운로드</a>
          <?php if ($canEdit): ?>
            <button type="button" class="btn btn-sm btn-ghost" data-action="remove-file" data-file-id="<?= e($f['file_id']) ?>" data-file-name="<?= e($f['original_name']) ?>">삭제</button>
          <?php endif; ?>
        </span>
      </li>
    <?php endforeach; ?>
  </ul>
<?php endif; ?>
