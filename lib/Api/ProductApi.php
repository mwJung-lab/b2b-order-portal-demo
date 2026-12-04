<?php
declare(strict_types=1);

final class ProductApi
{
    public const PAGE_SIZE = 12;

    public const SORTS = [
        'default'    => '기본순',
        'price_asc'  => '낮은 가격순',
        'price_desc' => '높은 가격순',
        'name'       => '이름순',
    ];

    /** 화면/AJAX 입력을 허용된 값으로만 정리 (화이트리스트) */
    public static function filters(array $src): array
    {
        $vendorId = (string) ($src['vendor_id'] ?? '');
        $sort     = (string) ($src['sort'] ?? 'default');

        return [
            'vendor_id' => preg_match('/^V\d{2,5}$/', $vendorId) ? $vendorId : '',
            'keyword'   => mb_substr(trim((string) ($src['keyword'] ?? '')), 0, 50),
            'sort'      => array_key_exists($sort, self::SORTS) ? $sort : 'default',
            'page'      => max(1, (int) ($src['page'] ?? 1)),
        ];
    }

    public static function vendors(): ApiResult
    {
        return ApiClient::post('/v1/vendors');
    }

    public static function search(string $userId, array $filters, int $pageSize = self::PAGE_SIZE): ApiResult
    {
        return ApiClient::post('/v1/products/search', $filters + [
            'user_id'   => $userId,
            'page_size' => $pageSize,
        ]);
    }

    /** 화면에서 쓰기 좋은 형태로 정규화 (실패해도 같은 모양) */
    public static function page(ApiResult $result): array
    {
        $data = is_array($result->data) ? $result->data : [];

        return [
            'items'      => $result->ok ? ($data['items'] ?? []) : [],
            'total'      => (int) ($data['total'] ?? 0),
            'page'       => max(1, (int) ($data['page'] ?? 1)),
            'total_page' => max(1, (int) ($data['total_page'] ?? 1)),
            'error'      => $result->ok ? '' : ($result->message !== '' ? $result->message : '상품을 불러오지 못했습니다.'),
        ];
    }
}
