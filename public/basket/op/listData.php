<?php
declare(strict_types=1);

/**
 * 장바구니 화면 최초 진입 데이터 (list.php 에서 include)
 * @var array $user
 */

defined('APP_ROOT') || exit; // include 전용 파일: URL 로 직접 호출 차단

$basket = BasketApi::view(BasketApi::list($user['user_id']));
if ($basket['error'] === '') {
    set_cart_count($basket['item_count']); // 다른 탭에서 바뀐 개수도 여기서 맞춘다
}

$cardResult = PaymentApi::cards($user['user_id']);

// 분할결제 탭은 계약 유형이 허용할 때만 보여준다 (조회 실패 시에는 일반결제만)
$splitAllowed = PaymentApi::splitAllowed(PaymentApi::options($user['user_id']));

$payData = [
    'cards'                  => $cardResult->ok && is_array($cardResult->data) ? $cardResult->data : [],
    'installments'           => PaymentApi::INSTALLMENTS,
    'installment_min_amount' => PaymentApi::INSTALLMENT_MIN_AMOUNT,
    'split'                  => $splitAllowed ? [
        'counts'     => SplitPayment::SPLIT_COUNTS,
        'min_amount' => SplitPayment::SPLIT_MIN_AMOUNT,
    ] : null,
];
