<?php
declare(strict_types=1);

/**
 * 발주서 양식 내려받기 (GET)
 * 전체 상품 목록을 채운 CSV — 사용자는 수량 칸만 채우면 된다.
 * 상품명·단가 열은 참고용이며 업로드 때는 "상품코드", "수량" 열만 읽는다.
 */

require __DIR__ . '/../../../bootstrap.php';

$user   = require_login();
$result = ProductApi::search($user['user_id'], ProductApi::filters(['sort' => 'default']), 100);
if (!$result->ok) {
    http_response_code(502);
    header('Content-Type: text/plain; charset=utf-8');
    exit('상품 목록을 불러오지 못해 양식을 만들 수 없습니다.');
}

$filename = '발주서_양식_' . date('Ymd') . '.csv';
header('Content-Type: text/csv; charset=utf-8');
header("Content-Disposition: attachment; filename=\"ordersheet_template.csv\"; filename*=UTF-8''" . rawurlencode($filename));
header('Cache-Control: no-store');

$out = fopen('php://output', 'wb');
fwrite($out, "\xEF\xBB\xBF"); // 엑셀에서 한글이 깨지지 않도록 UTF-8 BOM
fputcsv($out, ['상품코드', '공급처(참고)', '상품명(참고)', '단가(참고)', '재고(참고)', '수량'], ',', '"', '');
foreach ($result->data['items'] ?? [] as $p) {
    fputcsv($out, array_map('csv_safe', [
        $p['product_id'],
        $p['vendor_name'],
        $p['name'],
        (int) $p['unit_price'],
        $p['in_stock'] ? '판매중' : '품절',
        '',
    ]), ',', '"', '');
}
fclose($out);
