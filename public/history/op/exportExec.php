<?php
declare(strict_types=1);

/**
 * 주문내역 CSV 다운로드 (GET — 조회 전용이라 상태를 바꾸지 않는다)
 *
 *  - 화면과 같은 조회 조건(OrderApi::filters)을 그대로 사용
 *  - 백엔드에서 EXPORT_PAGE_SIZE 단위로 나눠 받아 바로 출력(스트리밍) → 메모리를 적게 씀
 *  - 엑셀에서 한글이 깨지지 않도록 UTF-8 BOM, 수식 주입(CSV Injection) 방지
 *  - 누가 어떤 조건으로 몇 건을 받았는지 감사 로그를 남긴다
 */

require __DIR__ . '/../../../bootstrap.php';

$user    = require_login();
$filters = OrderApi::filters($_GET);

// 첫 페이지를 먼저 받아 본다 — 실패하면 다운로드를 시작하기 전에 오류 화면을 보여줄 수 있다
$filters['page'] = 1;
$first = OrderApi::search($user['user_id'], $filters, OrderApi::EXPORT_PAGE_SIZE, true);
if (!$first->ok) {
    http_response_code(502);
    header('Content-Type: text/plain; charset=utf-8');
    exit('주문내역을 내려받지 못했습니다: ' . $first->message);
}

$filename = sprintf('orders_%s_%s.csv', str_replace('-', '', $filters['from']), str_replace('-', '', $filters['to']));
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-store');

$out = fopen('php://output', 'wb');
fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM (엑셀 한글 깨짐 방지)
fputcsv($out, ['주문번호', '주문일시', '상태', '결제카드', '할부', '공급처', '상품명', '단가', '수량', '금액', '주문 결제금액'], ',', '"', '');

$rows   = 0;
$result = $first;
while (true) {
    $page = OrderApi::page($result);
    foreach ($page['items'] as $o) {
        foreach ($o['items'] ?? [] as $item) {
            // 주문 1건에 상품이 여러 개면 상품마다 한 줄 (엑셀에서 피벗·합계하기 좋은 형태)
            fputcsv($out, array_map('csv_safe', [
                $o['order_no'],
                $o['ordered_at'],
                OrderApi::statusLabel((string) $o['status']),
                $o['card_name'],
                OrderApi::installmentLabel((int) $o['installment']),
                $item['vendor_name'],
                $item['name'],
                (int) $item['unit_price'],
                (int) $item['qty'],
                (int) $item['amount'],
                (int) $o['amount'],
            ]), ',', '"', '');
            $rows++;
        }
    }

    if ($page['page'] >= $page['total_page'] || $rows >= OrderApi::EXPORT_MAX_ROWS) {
        break;
    }

    $filters['page'] = $page['page'] + 1;
    $result = OrderApi::search($user['user_id'], $filters, OrderApi::EXPORT_PAGE_SIZE, true);
    if (!$result->ok) {
        // 이미 일부를 출력했으므로 상태 코드를 바꿀 수 없다 → 파일 끝에 표시하고 로그로 남긴다
        fputcsv($out, ['※ 일부 데이터를 불러오지 못했습니다. 다시 시도해 주세요.'], ',', '"', '');
        Logger::error('export', '주문내역 다운로드 중단', ['user_id' => $user['user_id'], 'page' => $filters['page']]);
        break;
    }
}
fclose($out);

Logger::info('audit', '주문내역 다운로드', [
    'user_id' => $user['user_id'],
    'from'    => $filters['from'],
    'to'      => $filters['to'],
    'status'  => $filters['status'],
    'rows'    => $rows,
    'ip'      => client_ip(),
]);
