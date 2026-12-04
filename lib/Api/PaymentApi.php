<?php
declare(strict_types=1);

final class PaymentApi
{
    /** 0 = 일시불 */
    public const INSTALLMENTS = [0, 2, 3, 4, 5, 6];

    /** 이 금액 미만은 일시불만 가능 */
    public const INSTALLMENT_MIN_AMOUNT = 50000;

    /** 등록된 결제 카드 (카드번호는 백엔드에서 마스킹된 값만 내려온다) */
    public static function cards(string $userId): ApiResult
    {
        return ApiClient::post('/v1/cards', ['user_id' => $userId]);
    }

    /**
     * 장바구니 전체 결제
     * idempotency_key: 같은 결제 요청을 재시도해도 한 번만 처리되도록 하는 키 (중복 결제 방지)
     */
    public static function payBasket(string $userId, string $cardId, int $installment, int $amount, string $idempotencyKey): ApiResult
    {
        return ApiClient::post('/v1/payments/basket', [
            'user_id'         => $userId,
            'card_id'         => $cardId,
            'installment'     => $installment,
            'amount'          => $amount,
            'idempotency_key' => $idempotencyKey,
        ]);
    }
}
