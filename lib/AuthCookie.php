<?php
declare(strict_types=1);

/**
 * 세션 서버 없이 로그인 상태를 유지하는 "서명된 암호화 쿠키"
 *
 *  - 다중 웹서버(로드밸런서) 환경에서도 세션 공유 저장소가 필요 없다.
 *  - Crypto::seal 로 암호화 + HMAC 서명 → 사용자가 값을 읽거나 바꿀 수 없다.
 *  - 만료(exp)를 쿠키 내부에도 저장해서, 브라우저 쿠키 만료와 별개로 서버가 직접 만료를 판단한다.
 *  - HttpOnly / SameSite=Lax / (HTTPS 일 때) Secure.
 */
final class AuthCookie
{
    public const NAME = 'demo_auth';

    private const TTL_REMEMBER = 60 * 60 * 24 * 30; // 로그인 유지: 30일
    private const TTL_SESSION  = 60 * 60 * 8;       // 일반 로그인: 8시간 (브라우저 종료 시에도 삭제)

    /** 쿠키에 저장할 사용자 필드 (4KB 제한, 노출 최소화) */
    private const USER_FIELDS = ['user_id', 'login_id', 'name', 'company_name', 'biz_no', 'balance'];

    private static ?array $payload = null;
    private static bool $loaded = false;

    public static function login(array $user, bool $remember): void
    {
        $ttl = $remember ? self::TTL_REMEMBER : self::TTL_SESSION;

        self::write([
            'user'     => self::pick($user),
            'remember' => $remember,
            'iat'      => time(),
            'exp'      => time() + $ttl,
        ]);
    }

    public static function user(): ?array
    {
        if (!self::$loaded) {
            self::$loaded = true;
            self::$payload = self::decode((string) ($_COOKIE[self::NAME] ?? ''));
        }

        return self::$payload['user'] ?? null;
    }

    /** 잔액 변경 등 사용자 정보 일부 갱신 (만료 시각은 유지) */
    public static function update(array $fields): void
    {
        if (self::user() === null) {
            return;
        }

        $payload = self::$payload;
        $payload['user'] = self::pick(array_merge($payload['user'], $fields));
        self::write($payload);
    }

    public static function clear(): void
    {
        setcookie(self::NAME, '', self::options(time() - 3600));
        unset($_COOKIE[self::NAME]);
        self::$payload = null;
        self::$loaded = true;
    }

    private static function write(array $payload): void
    {
        $token = Crypto::seal(
            json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            Config::get('cookie_enc_key'),
            Config::get('cookie_mac_key'),
        );

        setcookie(self::NAME, $token, self::options($payload['remember'] ? $payload['exp'] : 0));
        $_COOKIE[self::NAME] = $token;
        self::$payload = $payload;
        self::$loaded = true;
    }

    private static function decode(string $token): ?array
    {
        if ($token === '') {
            return null;
        }

        $json = Crypto::open($token, Config::get('cookie_enc_key'), Config::get('cookie_mac_key'));
        if ($json === null) {
            Logger::warn('auth', '인증 쿠키 검증 실패 (위변조 또는 키 변경)');
            return null;
        }

        $payload = json_decode($json, true);
        if (!is_array($payload) || !isset($payload['user']['user_id'], $payload['exp'])) {
            return null;
        }

        return $payload['exp'] >= time() ? $payload : null;
    }

    private static function pick(array $user): array
    {
        return array_intersect_key($user, array_flip(self::USER_FIELDS));
    }

    private static function options(int $expires): array
    {
        return [
            'expires'  => $expires,
            'path'     => '/',
            'secure'   => is_https(),
            'httponly' => true,
            'samesite' => 'Lax',
        ];
    }
}
