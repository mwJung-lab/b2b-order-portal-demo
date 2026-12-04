<?php
declare(strict_types=1);

final class OrderApi
{
    public const PAGE_SIZE = 10;

    /** 다운로드는 백엔드 부하를 줄이려고 큰 페이지 단위로 나눠 받는다 */
    public const EXPORT_PAGE_SIZE = 500;
    public const EXPORT_MAX_ROWS  = 5000;

    /** 한 번에 조회할 수 있는 최대 기간 */
    public const MAX_RANGE_DAYS = 365;

    public const STATUSES = [
        ''         => '전체 상태',
        'PAID'     => '결제완료',
        'CANCELED' => '결제취소',
    ];

    /** 빠른 기간 선택 버튼 (일 수 => 라벨) */
    public const RANGES = [
        7   => '1주일',
        30  => '1개월',
        90  => '3개월',
        180 => '6개월',
    ];

    /**
     * 조회 조건 정규화
     *  - 날짜는 Y-m-d 만 허용, 잘못되면 기본값(최근 1개월)
     *  - 시작일 > 종료일이면 서로 바꾸고, 종료일은 오늘을 넘지 않게
     *  - 최대 조회 기간(MAX_RANGE_DAYS)을 넘으면 시작일을 당긴다 → notice 로 사용자에게 알림
     */
    public static function filters(array $src, ?DateTimeImmutable $today = null): array
    {
        $today ??= new DateTimeImmutable('today');
        $notice  = '';

        $to   = self::parseDate($src['to'] ?? null) ?? $today;
        $from = self::parseDate($src['from'] ?? null) ?? $to->modify('-1 month');

        if ($to > $today) {
            $to = $today;
        }
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        if ($from->diff($to)->days > self::MAX_RANGE_DAYS) {
            $from   = $to->modify('-' . self::MAX_RANGE_DAYS . ' days');
            $notice = '조회 기간은 최대 1년까지 가능해 시작일을 조정했습니다.';
        }

        $status = (string) ($src['status'] ?? '');

        return [
            'from'    => $from->format('Y-m-d'),
            'to'      => $to->format('Y-m-d'),
            'status'  => array_key_exists($status, self::STATUSES) ? $status : '',
            'keyword' => mb_substr(trim((string) ($src['keyword'] ?? '')), 0, 30),
            'page'    => max(1, (int) ($src['page'] ?? 1)),
            'notice'  => $notice,
        ];
    }

    private static function parseDate(mixed $value): ?DateTimeImmutable
    {
        if (!is_string($value)) {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        // 2026-02-31 처럼 PHP 가 알아서 넘겨 버리는 날짜도 거부
        return $date !== false && $date->format('Y-m-d') === $value ? $date : null;
    }

    public static function isOrderNo(string $orderNo): bool
    {
        return (bool) preg_match('/^ORD\d{17}$/', $orderNo);
    }

    public static function search(string $userId, array $filters, int $pageSize = self::PAGE_SIZE, bool $withItems = false): ApiResult
    {
        return ApiClient::post('/v1/orders/search', [
            'user_id'    => $userId,
            'from'       => $filters['from'],
            'to'         => $filters['to'],
            'status'     => $filters['status'],
            'keyword'    => $filters['keyword'],
            'page'       => $filters['page'],
            'page_size'  => $pageSize,
            'with_items' => $withItems,
        ]);
    }

    public static function detail(string $userId, string $orderNo): ApiResult
    {
        return ApiClient::post('/v1/orders/detail', ['user_id' => $userId, 'order_no' => $orderNo]);
    }

    /** 목록 응답 정규화 (실패해도 같은 모양) */
    public static function page(ApiResult $result): array
    {
        $data = is_array($result->data) ? $result->data : [];

        return [
            'items'       => $result->ok ? ($data['items'] ?? []) : [],
            'total'       => (int) ($data['total'] ?? 0),
            'page'        => max(1, (int) ($data['page'] ?? 1)),
            'total_page'  => max(1, (int) ($data['total_page'] ?? 1)),
            'paid_count'  => (int) ($data['summary']['paid_count'] ?? 0),
            'paid_amount' => (int) ($data['summary']['paid_amount'] ?? 0),
            'error'       => $result->ok ? '' : ($result->message !== '' ? $result->message : '주문내역을 불러오지 못했습니다.'),
        ];
    }

    /** 상세 화면용: 공급처별 소계까지 계산해서 돌려준다 */
    public static function detailView(array $order): array
    {
        $vendors = [];
        foreach ($order['items'] ?? [] as $item) {
            $name = (string) ($item['vendor_name'] ?? '');
            $vendors[$name] ??= ['vendor_name' => $name, 'qty' => 0, 'amount' => 0];
            $vendors[$name]['qty']    += (int) $item['qty'];
            $vendors[$name]['amount'] += (int) $item['amount'];
        }

        return $order + [
            'vendors'   => array_values($vendors),
            'total_qty' => array_sum(array_column($order['items'] ?? [], 'qty')),
        ];
    }

    public static function statusLabel(string $status): string
    {
        return self::STATUSES[$status] ?? $status;
    }

    public static function installmentLabel(int $months): string
    {
        return $months === 0 ? '일시불' : "{$months}개월";
    }

    /** 결제 방식 표시: 분할결제면 "N회 분할", 아니면 할부 표시 */
    public static function payLabel(array $order): string
    {
        if (($order['pay_mode'] ?? '') === 'SPLIT') {
            $count = (int) ($order['split_count'] ?? count($order['splits'] ?? []));

            return "{$count}회 분할";
        }

        return self::installmentLabel((int) ($order['installment'] ?? 0));
    }
}
