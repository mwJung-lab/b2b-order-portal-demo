<?php
declare(strict_types=1);

/**
 * AJAX: 발주서 업로드 + 검증 (장바구니에는 아직 담지 않는다)
 * 요청: multipart/form-data { file }
 * 응답: { html, lines: [{row, product_id, qty}], ok_count, error_count, total_amount }
 *
 * 1) Upload::validate — 형식(CSV/XLSX)·크기·실제 내용 MIME
 * 2) OrderSheet::parse — 인코딩(CP949/UTF-8)·머리글 위치·행별 형식 오류
 * 3) 형식이 맞는 행만 백엔드에 보내 상품 존재·품절·수량 범위를 행별로 검증
 * 4) 결과를 행 번호 기준으로 합쳐 미리보기 표로 렌더링
 */

require __DIR__ . '/../../../bootstrap.php';

require_post();
$user = require_login();

if ($_POST === [] && $_FILES === [] && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    json_error('파일은 ' . Upload::human(Upload::maxBytes(OrderSheet::APP_MAX_BYTES)) . ' 이하만 올릴 수 있습니다.', 413);
}

csrf_verify();

[$file, $error] = Upload::validate($_FILES['file'] ?? [], true, OrderSheet::types(), OrderSheet::APP_MAX_BYTES);
if ($file === null) {
    json_error($error, 422);
}

[$lines, $error] = OrderSheet::parse($file);
if ($lines === null) {
    json_error($error, 422);
}

$toCheck = array_values(array_map(
    static fn ($l) => ['row' => $l['row'], 'product_id' => $l['product_id'], 'qty' => $l['qty']],
    array_filter($lines, static fn ($l) => $l['error'] === ''),
));

$checked = [];
if ($toCheck !== []) {
    foreach ((array) api_data(BasketApi::checkLines($user['user_id'], $toCheck), '발주서를 검증하지 못했습니다.') as $r) {
        $checked[(int) $r['row']] = $r;
    }
}

$dupes = OrderSheet::duplicates($lines);
$rows  = [];
foreach ($lines as $l) {
    $r      = $checked[$l['row']] ?? null;
    $rows[] = [
        'row'         => $l['row'],
        'product_id'  => $l['product_id'],
        'qty'         => $l['qty'],
        'raw_qty'     => $l['raw_qty'],
        'name'        => $r['name'] ?? '',
        'vendor_name' => $r['vendor_name'] ?? '',
        'unit_price'  => (int) ($r['unit_price'] ?? 0),
        'amount'      => (int) ($r['amount'] ?? 0),
        'basket_qty'  => (int) ($r['basket_qty'] ?? 0),
        'error'       => $l['error'] !== '' ? $l['error'] : (string) ($r['error'] ?? '검증 결과 없음'),
        'dupe_rows'   => isset($dupes[$l['product_id']]) && $l['error'] === '' ? array_diff($dupes[$l['product_id']], [$l['row']]) : [],
    ];
}

$okRows = array_values(array_filter($rows, static fn ($r) => $r['error'] === ''));
$summary = [
    'file_name'    => $file['name'],
    'total'        => count($rows),
    'ok_count'     => count($okRows),
    'error_count'  => count($rows) - count($okRows),
    'total_qty'    => array_sum(array_column($okRows, 'qty')),
    'total_amount' => array_sum(array_column($okRows, 'amount')),
    'kinds'        => count(array_unique(array_column($okRows, 'product_id'))),
];

Logger::info('audit', '발주서 검증', ['user_id' => $user['user_id'], 'file' => $file['name'], 'rows' => $summary['total'], 'errors' => $summary['error_count']]);

ob_start();
include __DIR__ . '/_preview.php';

json_ok([
    'html'         => ob_get_clean(),
    'lines'        => array_map(static fn ($r) => ['row' => $r['row'], 'product_id' => $r['product_id'], 'qty' => $r['qty']], $okRows),
    'ok_count'     => $summary['ok_count'],
    'error_count'  => $summary['error_count'],
    'total_amount' => $summary['total_amount'],
]);
