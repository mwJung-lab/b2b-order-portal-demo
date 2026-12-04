<?php
declare(strict_types=1);

/**
 * AJAX: 첨부파일 업로드 / 삭제
 *  업로드: multipart/form-data { action=upload, supplier_id, doc_type, file }
 *  삭제  : multipart/form-data { action=remove, supplier_id, file_id }
 * 응답: { html, missing_docs }
 *
 *  - 파일 검증은 Upload::validate (크기·확장자·실제 내용 MIME·이미지 여부)
 *  - 저장 위치·파일명은 백엔드가 정한다. 원본 파일명은 표시용 메타데이터일 뿐 경로에 쓰이지 않는다.
 *  - 업로드한 임시 파일은 요청이 끝나면 PHP 가 지운다.
 */

require __DIR__ . '/../../../bootstrap.php';

require_post();
$user = require_login();

// post_max_size 를 넘으면 PHP 가 $_POST·$_FILES 를 모두 비운다 → 원인을 정확히 알려준다
if ($_POST === [] && $_FILES === [] && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    json_error('파일은 ' . Upload::human(Upload::maxBytes()) . ' 이하만 올릴 수 있습니다.', 413);
}

csrf_verify();

$action     = (string) ($_POST['action'] ?? '');
$supplierId = (string) ($_POST['supplier_id'] ?? '');
if (!SupplierApi::isSupplierId($supplierId)) {
    json_error('잘못된 요청입니다.', 400);
}

if ($action === 'upload') {
    $docType = (string) ($_POST['doc_type'] ?? '');
    if (!isset(SupplierApi::DOC_TYPES[$docType])) {
        json_error('서류 종류를 선택해 주세요.', 422);
    }

    [$file, $error] = Upload::validate($_FILES['file'] ?? []);
    if ($file === null) {
        Logger::warn('upload', '업로드 거부', ['user_id' => $user['user_id'], 'reason' => $error, 'name' => (string) ($_FILES['file']['name'] ?? '')]);
        json_error($error, 422);
    }

    $data = api_data(SupplierApi::addFile($user['user_id'], $supplierId, $docType, $file), '파일을 올리지 못했습니다.');
    Logger::info('audit', '공급자 서류 업로드', [
        'user_id' => $user['user_id'], 'supplier_id' => $supplierId, 'doc_type' => $docType,
        'name'    => $file['name'], 'mime' => $file['mime'], 'size' => $file['size'],
    ]);
} elseif ($action === 'remove') {
    $fileId = (string) ($_POST['file_id'] ?? '');
    if (!SupplierApi::isFileId($fileId)) {
        json_error('잘못된 요청입니다.', 400);
    }
    $data = api_data(SupplierApi::removeFile($user['user_id'], $supplierId, $fileId), '파일을 삭제하지 못했습니다.');
    Logger::info('audit', '공급자 서류 삭제', ['user_id' => $user['user_id'], 'supplier_id' => $supplierId, 'file_id' => $fileId]);
} else {
    json_error('잘못된 요청입니다.', 400);
}

$s     = $data;
$files = $s['files'] ?? [];

ob_start();
include __DIR__ . '/_fileList.php';

json_ok([
    'html'         => ob_get_clean(),
    'file_count'   => count($files),
    'missing_docs' => array_map(static fn ($d) => SupplierApi::label(SupplierApi::DOC_TYPES, $d), $s['missing_docs'] ?? []),
]);
