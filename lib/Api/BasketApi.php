<?php
declare(strict_types=1);

final class BasketApi
{
    public const MAX_QTY = 9999;

    public static function list(string $userId): ApiResult
    {
        return ApiClient::post('/v1/basket/list', ['user_id' => $userId]);
    }

    public static function add(string $userId, string $productId, int $qty): ApiResult
    {
        return ApiClient::post('/v1/basket/add', ['user_id' => $userId, 'product_id' => $productId, 'qty' => $qty]);
    }

    public static function update(string $userId, string $productId, int $qty): ApiResult
    {
        return ApiClient::post('/v1/basket/update', ['user_id' => $userId, 'product_id' => $productId, 'qty' => $qty]);
    }

    public static function remove(string $userId, string $productId): ApiResult
    {
        return ApiClient::post('/v1/basket/remove', ['user_id' => $userId, 'product_id' => $productId]);
    }

    /** 발주서 행 검증 (행별 결과: 상품명·단가·금액 또는 오류 사유) */
    public static function checkLines(string $userId, array $lines): ApiResult
    {
        return ApiClient::post('/v1/ordersheet/validate', ['user_id' => $userId, 'lines' => $lines]);
    }

    /**
     * 장바구니 일괄 담기 — 백엔드가 전체를 다시 검증하고 전부 성공 / 전부 실패로 처리
     * @param string $mode append | replace
     */
    public static function bulkAdd(string $userId, array $lines, string $mode): ApiResult
    {
        return ApiClient::post('/v1/basket/bulk-add', ['user_id' => $userId, 'lines' => $lines, 'mode' => $mode]);
    }

    /** 장바구니 응답 정규화 */
    public static function view(ApiResult $result): array
    {
        $data  = is_array($result->data) ? $result->data : [];
        $items = $result->ok ? ($data['items'] ?? []) : [];

        return [
            'items'        => $items,
            'item_count'   => count($items),
            'total_qty'    => (int) ($data['total_qty'] ?? 0),
            'total_amount' => (int) ($data['total_amount'] ?? 0),
            'error'        => $result->ok ? '' : ($result->message !== '' ? $result->message : '장바구니를 불러오지 못했습니다.'),
        ];
    }

    public static function findItem(array $view, string $productId): ?array
    {
        foreach ($view['items'] as $item) {
            if (($item['product_id'] ?? '') === $productId) {
                return $item;
            }
        }

        return null;
    }
}
