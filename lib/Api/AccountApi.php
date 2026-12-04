<?php
declare(strict_types=1);

final class AccountApi
{
    public const PASSWORD_MIN = 8;
    public const PASSWORD_MAX = 64;

    /** 최신 사용자 정보 (쿠키에 담긴 값은 로그인 시점 기준이라 예치금 등이 오래됐을 수 있다) */
    public static function me(string $userId): ApiResult
    {
        return ApiClient::post('/v1/account/me', ['user_id' => $userId]);
    }

    public static function changePassword(string $userId, string $current, string $new): ApiResult
    {
        return ApiClient::post('/v1/account/password', [
            'user_id'          => $userId,
            'current_password' => $current,
            'new_password'     => $new,
        ]);
    }

    /**
     * 비밀번호 정책 검사 — 문제가 있으면 안내 문구, 없으면 ''
     *  - 8~64자
     *  - 영문 / 숫자 / 특수문자 중 2종류 이상 (2종류면 10자 이상, 3종류면 8자 이상)
     *  - 같은 문자 4번 연속 금지, 아이디 포함 금지, 현재 비밀번호와 같으면 안 됨
     */
    public static function passwordPolicyError(string $new, string $loginId, string $current = ''): string
    {
        $len = mb_strlen($new);
        if ($len < self::PASSWORD_MIN || $len > self::PASSWORD_MAX) {
            return sprintf('비밀번호는 %d~%d자로 입력해 주세요.', self::PASSWORD_MIN, self::PASSWORD_MAX);
        }
        if (preg_match('/\s/u', $new)) {
            return '비밀번호에 공백은 사용할 수 없습니다.';
        }

        $kinds = (int) preg_match('/[A-Za-z]/', $new)
            + (int) preg_match('/\d/', $new)
            + (int) preg_match('/[^A-Za-z\d]/', $new);

        if ($kinds < 2 || ($kinds === 2 && $len < 10)) {
            return '영문·숫자·특수문자 중 2종류 이상은 10자, 3종류는 8자 이상으로 입력해 주세요.';
        }
        if (preg_match('/(.)\1{3}/u', $new)) {
            return '같은 문자를 4번 이상 연속해서 사용할 수 없습니다.';
        }
        if ($loginId !== '' && stripos($new, $loginId) !== false) {
            return '비밀번호에 아이디를 포함할 수 없습니다.';
        }
        if ($current !== '' && hash_equals($current, $new)) {
            return '새 비밀번호가 현재 비밀번호와 같습니다.';
        }

        return '';
    }
}
