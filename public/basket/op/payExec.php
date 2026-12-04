<?php
declare(strict_types=1);

/**
 * AJAX: 장바구니 카드 결제
 * 요청: { card_id, installment, amount, idempotency_key }
 *
 * 1) 입력 검증 (카드·할부·금액·멱등키)
 * 2) 화면에 보였던 금액(amount)을 함께 보내고, 백엔드가 실제 장바구니 금액과 대조
 *    → 화면 조작이나 다른 탭에서의 수량 변경으로 "보이는 금액 ≠ 실제 결제 금액"이 되는 것을 막는다 (409)
 * 3) 멱등키와 함께 결제 요청 → 타임아웃 후 재시도해도 중복 결제되지 않음
 *    (백엔드가 멱등키를 가장 먼저 확인하므로, 이미 결제되어 장바구니가 비었어도 처음 결과를 돌려받는다)
 */

require __DIR__ . '/../../../bootstrap.php';

require_post();
$user = require_login();
csrf_verify();

$req         = request_json();
$cardId      = (string) ($req['card_id'] ?? '');
$installment = (int) ($req['installment'] ?? 0);
$amount      = filter_var($req['amount'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$key         = (string) ($req['idempotency_key'] ?? '');

if (!preg_match('/^C\d{3,10}$/', $cardId)) {
    json_error('결제 카드를 선택해 주세요.');
}
if ($amount === false) {
    json_error('결제 금액이 올바르지 않습니다.');
}
if (!in_array($installment, PaymentApi::INSTALLMENTS, true)) {
    json_error('할부 개월 수가 올바르지 않습니다.');
}
if ($installment > 0 && $amount < PaymentApi::INSTALLMENT_MIN_AMOUNT) {
    json_error(number_format(PaymentApi::INSTALLMENT_MIN_AMOUNT) . '원 미만은 일시불만 가능합니다.');
}
if (!preg_match('/^[0-9a-f-]{16,64}$/i', $key)) {
    json_error('잘못된 결제 요청입니다.');
}

$result = PaymentApi::payBasket($user['user_id'], $cardId, $installment, $amount, $key);

if ($result->status === 409) {
    json_error('장바구니 금액이 변경되었습니다. 새로고침 후 다시 확인해 주세요.', 409);
}
$data = api_data($result, '결제에 실패했습니다.');

set_cart_count(0);
Logger::info('payment', '장바구니 결제 완료', [
    'user_id'  => $user['user_id'],
    'order_no' => $data['order_no'] ?? null,
    'amount'   => $amount,
]);

json_ok([
    'order_no'    => (string) ($data['order_no'] ?? ''),
    'amount'      => $amount,
    'installment' => $installment,
    'card_name'   => (string) ($data['card_name'] ?? ''),
    'paid_at'     => (string) ($data['paid_at'] ?? ''),
]);
