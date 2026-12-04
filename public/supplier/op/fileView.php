<?php
declare(strict_types=1);

/**
 * 첨부파일 보기 / 다운로드 (GET ?id=S0001&file=F...&inline=1)
 *
 *  - 웹 루트에 파일을 두지 않고, 로그인·소유권을 확인한 뒤 이 스크립트가 내려준다.
 *    (백엔드는 로그인 사용자의 공급자 안에서만 파일을 찾으므로 ID 를 바꿔도 남의 파일은 받을 수 없다)
 *  - Content-Type 은 업로드 때 검증해 둔 화이트리스트 MIME 만, 그 외는 강제로 다운로드
 *  - X-Content-Type-Options: nosniff → 브라우저가 내용을 보고 HTML 등으로 "추측"해 실행하지 않게
 *  - 한글 파일명은 RFC 5987 (filename*=UTF-8'') 로 전달
 */

require __DIR__ . '/../../../bootstrap.php';

$user       = require_login();
$supplierId = (string) ($_GET['id'] ?? '');
$fileId     = (string) ($_GET['file'] ?? '');

if (!SupplierApi::isSupplierId($supplierId) || !SupplierApi::isFileId($fileId)) {
    http_response_code(400);
    exit('잘못된 요청입니다.');
}

$result = SupplierApi::getFile($user['user_id'], $supplierId, $fileId);
if (!$result->ok || !is_array($result->data)) {
    http_response_code($result->status === 404 ? 404 : 502);
    exit($result->status === 404 ? '파일을 찾을 수 없습니다.' : '파일을 불러오지 못했습니다.');
}

$meta    = $result->data;
$content = base64_decode((string) ($meta['content_base64'] ?? ''), true);
if ($content === false) {
    http_response_code(502);
    exit('파일을 불러오지 못했습니다.');
}

$mime   = in_array($meta['mime'] ?? '', Upload::docMimes(), true) ? $meta['mime'] : 'application/octet-stream';
$inline = isset($_GET['inline']) && $mime !== 'application/octet-stream';
$name   = Upload::cleanName((string) ($meta['original_name'] ?? 'file'));
$ascii  = preg_replace('/[^A-Za-z0-9._-]/u', '_', $name); // 구형 브라우저용 대체 이름 (한글은 글자당 _ 하나)

header('Content-Type: ' . $mime);
header('Content-Length: ' . strlen($content));
header(sprintf('Content-Disposition: %s; filename="%s"; filename*=UTF-8\'\'%s', $inline ? 'inline' : 'attachment', $ascii, rawurlencode($name)));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
if (str_starts_with($mime, 'image/')) {
    // 이미지 보기 화면에서는 스크립트 등 다른 리소스를 전혀 허용하지 않는다
    header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'");
}

Logger::info('audit', $inline ? '공급자 서류 열람' : '공급자 서류 다운로드', ['user_id' => $user['user_id'], 'supplier_id' => $supplierId, 'file_id' => $fileId]);

echo $content;
