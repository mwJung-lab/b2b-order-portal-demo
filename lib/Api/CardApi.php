<?php
declare(strict_types=1);

/**
 * 결제 카드 등록·삭제
 *  - 카드번호 원문은 백엔드(실서비스라면 PG)로 한 번 전달할 뿐, BFF 는 저장하거나 로그에 남기지 않는다.
 *    (Logger 마스킹 키: card_no, card_pw2, owner_id, expiry)
 *  - 화면에서 받은 값은 여기서 먼저 정규화·검증하고, 백엔드도 한 번 더 검증한다.
 */
final class CardApi
{
    public const MAX_CARDS = 5;

    public static function list(string $userId): ApiResult
    {
        return ApiClient::post('/v1/cards', ['user_id' => $userId]);
    }

    public static function add(string $userId, array $card): ApiResult
    {
        return ApiClient::post('/v1/cards/add', ['user_id' => $userId] + $card);
    }

    public static function remove(string $userId, string $cardId): ApiResult
    {
        return ApiClient::post('/v1/cards/remove', ['user_id' => $userId, 'card_id' => $cardId]);
    }

    public static function isCardId(string $cardId): bool
    {
        return (bool) preg_match('/^C\d{3,10}$/', $cardId);
    }

    /**
     * 등록 입력값 정규화 + 검증
     * @return array{0: ?array, 1: string}  [정리된 값, 오류 문구]
     */
    public static function validate(array $src, ?DateTimeImmutable $today = null): array
    {
        $today ??= new DateTimeImmutable('today');

        $cardNo  = preg_replace('/[\s-]/', '', (string) ($src['card_no'] ?? ''));
        $expiry  = preg_replace('/\s/', '', (string) ($src['expiry'] ?? ''));
        $ownerId = preg_replace('/\D/', '', (string) ($src['owner_id'] ?? ''));
        $pw2     = (string) ($src['card_pw2'] ?? '');
        $name    = trim((string) ($src['card_name'] ?? ''));

        if (!preg_match('/^\d{15,16}$/', $cardNo) || !self::luhn($cardNo)) {
            return [null, '카드번호를 다시 확인해 주세요.'];
        }
        if (!preg_match('/^(0[1-9]|1[0-2])\/?(\d{2})$/', $expiry, $m)) {
            return [null, '유효기간은 MM/YY 형식으로 입력해 주세요.'];
        }
        if ('20' . $m[2] . $m[1] < $today->format('Ym')) {
            return [null, '유효기간이 지난 카드입니다.'];
        }
        if (!preg_match('/^(\d{6}|\d{10})$/', $ownerId)) {
            return [null, '생년월일 6자리 또는 사업자번호 10자리를 입력해 주세요.'];
        }
        if (!preg_match('/^\d{2}$/', $pw2)) {
            return [null, '카드 비밀번호 앞 2자리를 입력해 주세요.'];
        }
        if (mb_strlen($name) > 20) {
            return [null, '카드 별칭은 20자 이내로 입력해 주세요.'];
        }

        return [[
            'card_no'   => $cardNo,
            'expiry'    => "{$m[1]}/{$m[2]}",
            'owner_id'  => $ownerId,
            'card_pw2'  => $pw2,
            'card_name' => $name,
        ], ''];
    }

    /** 카드번호 체크섬 (Luhn) — 오타 대부분을 서버 호출 전에 걸러낸다 */
    public static function luhn(string $digits): bool
    {
        $sum = 0;
        foreach (array_reverse(str_split($digits)) as $i => $d) {
            $n = (int) $d * ($i % 2 === 1 ? 2 : 1);
            $sum += $n > 9 ? $n - 9 : $n;
        }

        return $sum % 10 === 0;
    }

    /** 응답 정규화 (실패해도 같은 모양) */
    public static function view(ApiResult $result): array
    {
        return [
            'cards' => $result->ok && is_array($result->data) ? $result->data : [],
            'error' => $result->ok ? '' : ($result->message !== '' ? $result->message : '카드 목록을 불러오지 못했습니다.'),
        ];
    }
}
