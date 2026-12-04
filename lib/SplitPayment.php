<?php
declare(strict_types=1);

/**
 * 분할결제 규칙 (BFF 검증용)
 *
 *  한 주문 금액을 같은 카드로 2~3회 나눠 각각 승인받는다.
 *  카드 1회 승인한도보다 큰 발주를 결제하거나, 회차별 금액을 정해 결제할 때 사용한다.
 *
 *  규칙
 *   - 분할 횟수는 SPLIT_COUNTS 중 하나
 *   - 사용자는 마지막 회차를 뺀 금액을 입력하고, 마지막 회차는 남은 금액(자동 계산)
 *   - 모든 회차는 SPLIT_MIN_AMOUNT 이상의 정수
 *   - 회차 금액은 서로 달라야 한다
 *     (같은 카드·같은 금액 승인이 연달아 들어오면 카드사·PG 가 중복 승인으로 판단해 거절할 수 있음)
 *   - 회차 합계 = 주문 금액
 *   - 분할결제의 각 회차는 일시불
 *
 *  화면(JS)·BFF·백엔드가 각각 같은 규칙으로 다시 검증한다. 화면 검증은 안내용일 뿐 믿지 않는다.
 */
final class SplitPayment
{
    public const SPLIT_COUNTS     = [2, 3];
    public const SPLIT_MIN_AMOUNT = 10000;

    /**
     * 입력한 앞 회차 금액들로 전체 회차 금액을 만든다 (마지막 = 잔액).
     * @param int[] $leading 마지막 회차를 뺀 금액
     * @return int[]
     */
    public static function withRemainder(int $total, array $leading): array
    {
        $leading = array_map('intval', array_values($leading));

        return [...$leading, $total - array_sum($leading)];
    }

    /**
     * 전체 회차 금액 검증
     * @param mixed $splits 요청으로 들어온 값 (배열이 아닐 수도 있으므로 mixed)
     * @return string 오류 메시지 ('' 이면 통과)
     */
    public static function validate(int $total, mixed $splits): string
    {
        if (!is_array($splits) || !array_is_list($splits)) {
            return '분할 금액 형식이 올바르지 않습니다.';
        }
        if (!in_array(count($splits), self::SPLIT_COUNTS, true)) {
            return sprintf('분할 횟수는 %s회만 가능합니다.', implode('·', self::SPLIT_COUNTS));
        }
        if ($total < self::SPLIT_MIN_AMOUNT * min(self::SPLIT_COUNTS)) {
            return sprintf('%s원 이상부터 분할결제가 가능합니다.', number_format(self::SPLIT_MIN_AMOUNT * min(self::SPLIT_COUNTS)));
        }

        $amounts = [];
        foreach ($splits as $i => $value) {
            $amount = filter_var($value, FILTER_VALIDATE_INT);
            if ($amount === false) {
                return sprintf('%d회차 금액이 올바르지 않습니다.', $i + 1);
            }
            if ($amount < self::SPLIT_MIN_AMOUNT) {
                return sprintf('%d회차 금액은 %s원 이상이어야 합니다.', $i + 1, number_format(self::SPLIT_MIN_AMOUNT));
            }
            $amounts[] = $amount;
        }

        if (array_sum($amounts) !== $total) {
            return '분할 금액의 합계가 결제 금액과 다릅니다.';
        }
        if (count(array_unique($amounts)) !== count($amounts)) {
            return '회차별 금액은 서로 달라야 합니다.';
        }

        return '';
    }
}
