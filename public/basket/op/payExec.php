<?php
declare(strict_types=1);

/**
 * AJAX: 장바구니 카드 결제 (일반결제 / 분할결제)
 * 요청: { card_id, installment, amount, idempotency_key, pay_mode, splits }
 *
 * 1) 입력 검증 (카드·할부·금액·멱등키·결제 방식)
 * 2) 분할결제면 계정의 결제 계약 유형을 백엔드에서 다시 확인하고 회차 금액 규칙을 검증
 *    → 화면에서 분할 탭을 강제로 열거나 금액을 조작해도 여기서 막힌다 (백엔드도 한 번 더 검증)
 * 3) 화면에 보였던 금액(amount)을 함께 보내고, 백엔드가 실제 장바구니 금액과 대조
 *    → 화면 조작이나 다른 탭에서의 수량 변경으로 "보이는 금액 ≠ 실제 결제 금액"이 되는 것을 막는다 (409)
 * 4) 멱등키와 함께 결제 요청 → 타임아웃 후 재시도해도 중복 결제되지 않음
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
$mode        = (string) ($req['pay_mode'] ?? PaymentApi::MODE_NORMAL);
$splits      = $req['splits'] ?? [];

if (!preg_match('/^C\d{3,10}$/', $cardId)) {
    json_error('결제 카드를 선택해 주세요.');
}
if ($amount === false) {
    json_error('결제 금액이 올바르지 않습니다.');
}
if (!in_array($mode, [PaymentApi::MODE_NORMAL, PaymentApi::MODE_SPLIT], true)) {
    json_error('결제 방식이 올바르지 않습니다.');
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

if ($mode === PaymentApi::MODE_SPLIT) {
    if (!PaymentApi::splitAllowed(PaymentApi::options($user['user_id']))) {
        json_error('분할결제를 사용할 수 없는 계약입니다.', 403);
    }
    if ($installment !== 0) {
        json_error('분할결제는 회차별 일시불로만 결제됩니다.');
    }
    $error = SplitPayment::validate($amount, $splits);
    if ($error !== '') {
        json_error($error);
    }
    $splits = array_map('intval', $splits);
} else {
    $splits = [];
}

$result = PaymentApi::payBasket($user['user_id'], $cardId, $installment, $amount, $key, $mode, $splits);

if ($result->status === 409) {
    json_error('장바구니 금액이 변경되었습니다. 새로고침 후 다시 확인해 주세요.', 409);
}
$data = api_data($result, '결제에 실패했습니다.');

set_cart_count(0);
Logger::info('payment', $mode === PaymentApi::MODE_SPLIT ? '장바구니 분할결제 완료' : '장바구니 결제 완료', [
    'user_id'  => $user['user_id'],
    'order_no' => $data['order_no'] ?? null,
    'amount'   => $amount,
    'splits'   => $splits,
]);

json_ok([
    'order_no'    => (string) ($data['order_no'] ?? ''),
    'amount'      => $amount,
    'installment' => $installment,
    'pay_mode'    => $mode,
    'splits'      => array_map(static fn ($s) => [
        'seq'         => (int) ($s['seq'] ?? 0),
        'amount'      => (int) ($s['amount'] ?? 0),
        'approval_no' => (string) ($s['approval_no'] ?? ''),
    ], is_array($data['splits'] ?? null) ? $data['splits'] : []),
    'card_name'   => (string) ($data['card_name'] ?? ''),
    'paid_at'     => (string) ($data['paid_at'] ?? ''),
]);
