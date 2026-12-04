<?php
declare(strict_types=1);

final class PaymentApi
{
    /** 0 = 일시불 */
    public const INSTALLMENTS = [0, 2, 3, 4, 5, 6];

    /** 이 금액 미만은 일시불만 가능 */
    public const INSTALLMENT_MIN_AMOUNT = 50000;

    /** 결제 방식 */
    public const MODE_NORMAL = 'NORMAL';
    public const MODE_SPLIT  = 'SPLIT';

    /**
     * 결제 계약 유형 (계정별로 백엔드가 내려준다)
     *  SPLIT : 일반결제 + 분할결제
     *  CARD  : 일반결제(할부 포함)만
     */
    public const CONTRACTS = [
        'SPLIT' => '카드결제 · 분할결제 가능',
        'CARD'  => '카드결제 (분할결제 제외)',
    ];

    /** 등록된 결제 카드 (카드번호는 백엔드에서 마스킹된 값만 내려온다) */
    public static function cards(string $userId): ApiResult
    {
        return ApiClient::post('/v1/cards', ['user_id' => $userId]);
    }

    /** 결제 옵션: 계약 유형 */
    public static function options(string $userId): ApiResult
    {
        return ApiClient::post('/v1/payments/options', ['user_id' => $userId]);
    }

    /** 계약 유형이 분할결제를 허용하는지 (조회 실패·모르는 값이면 허용하지 않는다) */
    public static function splitAllowed(ApiResult $options): bool
    {
        return $options->ok && is_array($options->data) && ($options->data['contract'] ?? '') === 'SPLIT';
    }

    /**
     * 장바구니 전체 결제
     * idempotency_key: 같은 결제 요청을 재시도해도 한 번만 처리되도록 하는 키 (중복 결제 방지)
     * splits: 분할결제일 때 회차별 금액 (마지막 회차 포함), 일반결제면 빈 배열
     */
    public static function payBasket(
        string $userId,
        string $cardId,
        int $installment,
        int $amount,
        string $idempotencyKey,
        string $mode = self::MODE_NORMAL,
        array $splits = [],
    ): ApiResult {
        return ApiClient::post('/v1/payments/basket', [
            'user_id'         => $userId,
            'card_id'         => $cardId,
            'installment'     => $installment,
            'amount'          => $amount,
            'idempotency_key' => $idempotencyKey,
            'pay_mode'        => $mode,
            'splits'          => $splits,
        ]);
    }
}
