<?php
declare(strict_types=1);

/**
 * AJAX: 장바구니 담기 / 수량 변경 / 삭제  (주문 화면과 장바구니 화면이 공유)
 * 요청: { action: add|update|remove, product_id, qty? }
 * 응답: { cart_count, product_qty, line_amount, total_qty, total_amount }
 */

require __DIR__ . '/../../../bootstrap.php';

require_post();
$user = require_login();
csrf_verify();

$req       = request_json();
$action    = (string) ($req['action'] ?? '');
$productId = (string) ($req['product_id'] ?? '');
$qty       = filter_var($req['qty'] ?? null, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1, 'max_range' => BasketApi::MAX_QTY],
]);

if (!preg_match('/^P\d{3,10}$/', $productId)) {
    json_error('상품 정보가 올바르지 않습니다.');
}
if (in_array($action, ['add', 'update'], true) && $qty === false) {
    json_error('수량은 1~' . number_format(BasketApi::MAX_QTY) . ' 사이로 입력해 주세요.');
}

$result = match ($action) {
    'add'    => BasketApi::add($user['user_id'], $productId, $qty),
    'update' => BasketApi::update($user['user_id'], $productId, $qty),
    'remove' => BasketApi::remove($user['user_id'], $productId),
    default  => json_error('지원하지 않는 요청입니다.'),
};

api_data($result, '장바구니를 변경하지 못했습니다.');

$basket = BasketApi::view($result);
$line   = BasketApi::findItem($basket, $productId);
set_cart_count($basket['item_count']);

json_ok([
    'cart_count'   => $basket['item_count'],
    'product_qty'  => (int) ($line['qty'] ?? 0),
    'line_amount'  => (int) ($line['amount'] ?? 0),
    'total_qty'    => $basket['total_qty'],
    'total_amount' => $basket['total_amount'],
]);
