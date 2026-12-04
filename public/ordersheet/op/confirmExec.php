<?php
declare(strict_types=1);

/**
 * AJAX: 발주서 → 장바구니 일괄 담기
 * 요청: { lines: [{row, product_id, qty}], mode: append|replace }
 * 응답: { redirect }
 *
 * 미리보기 결과는 브라우저가 들고 있던 값이라 믿지 않는다.
 * → 형식을 다시 검사하고, 백엔드가 상품·품절·수량을 다시 검증한 뒤 전부 담거나 전부 실패시킨다.
 */

require __DIR__ . '/../../../bootstrap.php';

require_post();
$user = require_login();
csrf_verify();

$req   = request_json();
$mode  = (string) ($req['mode'] ?? 'append');
$input = $req['lines'] ?? null;

if (!in_array($mode, ['append', 'replace'], true)) {
    json_error('담기 방식이 올바르지 않습니다.', 422);
}
if (!is_array($input) || $input === [] || count($input) > OrderSheet::MAX_LINES) {
    json_error('담을 상품이 없습니다. 발주서를 다시 올려 주세요.', 422);
}

$lines = [];
foreach ($input as $l) {
    $productId = strtoupper((string) ($l['product_id'] ?? ''));
    $qty       = filter_var($l['qty'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => BasketApi::MAX_QTY]]);
    if (!preg_match('/^P\d{3,6}$/', $productId) || $qty === false) {
        json_error('발주서 내용이 올바르지 않습니다. 다시 올려 주세요.', 422);
    }
    $lines[] = ['row' => (int) ($l['row'] ?? 0), 'product_id' => $productId, 'qty' => $qty];
}

$basket = BasketApi::view(BasketApi::bulkAdd($user['user_id'], $lines, $mode));
if ($basket['error'] !== '') {
    json_error($basket['error'], 422);
}

set_cart_count($basket['item_count']);
Logger::info('audit', '발주서 장바구니 담기', [
    'user_id' => $user['user_id'],
    'mode'    => $mode,
    'lines'   => count($lines),
    'amount'  => $basket['total_amount'],
]);

json_ok(['redirect' => '/basket/list.php']);
