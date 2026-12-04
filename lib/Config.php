<?php
declare(strict_types=1);

/**
 * 애플리케이션 설정
 * - 환경(local / dev / prod) 별 값은 전부 .env 로 분리
 * - 키 형식을 시작 시점에 검증해서, 잘못된 설정으로 "조용히" 동작하는 일을 막는다.
 */
final class Config
{
    private const ENVS = ['local', 'dev', 'prod'];

    /** @var array<string, mixed> */
    private static array $items = [];

    public static function init(): void
    {
        $env = Env::get('APP_ENV', 'local');
        if (!in_array($env, self::ENVS, true)) {
            throw new RuntimeException('APP_ENV 는 local / dev / prod 중 하나여야 합니다.');
        }

        self::$items = [
            'env'            => $env,
            'api_base_url'   => rtrim(Env::required('API_BASE_URL'), '/'),
            'api_key'        => Env::required('API_KEY'),
            'api_timeout'    => max(1, (int) Env::get('API_TIMEOUT', '15')),
            'cookie_enc_key' => self::key('COOKIE_ENC_KEY'),
            'cookie_mac_key' => self::key('COOKIE_MAC_KEY'),
            'sso_enc_key'    => self::key('SSO_ENC_KEY'),
            'sso_mac_key'    => self::key('SSO_MAC_KEY'),
            'sso_ttl'        => max(10, (int) Env::get('SSO_TTL_SECONDS', '60')),
            'log_path'       => APP_ROOT . '/' . trim((string) Env::get('LOG_PATH', 'logs'), '/\\'),
        ];

        if ($env === 'prod') {
            self::assertNotDemoKeys();
        }
    }

    public static function get(string $key): mixed
    {
        if (!array_key_exists($key, self::$items)) {
            throw new InvalidArgumentException("알 수 없는 설정 키: {$key}");
        }

        return self::$items[$key];
    }

    public static function isProd(): bool
    {
        return (self::$items['env'] ?? 'prod') === 'prod';
    }

    /** 64자리 hex 문자열 → 32바이트 바이너리 키 */
    private static function key(string $name): string
    {
        $hex = Env::required($name);
        if (!preg_match('/^[0-9a-f]{64}$/i', $hex)) {
            throw new RuntimeException("{$name} 는 64자리 16진수(32바이트)여야 합니다. php tools/generate-keys.php 로 생성하세요.");
        }

        return (string) hex2bin($hex);
    }

    /** 운영 환경에서 .env.example 의 데모 키를 그대로 쓰는 실수를 막는다 */
    private static function assertNotDemoKeys(): void
    {
        $example = (string) @file_get_contents(APP_ROOT . '/.env.example');

        foreach (['API_KEY', 'COOKIE_ENC_KEY', 'COOKIE_MAC_KEY', 'SSO_ENC_KEY', 'SSO_MAC_KEY'] as $name) {
            if (str_contains($example, $name . '=' . Env::get($name))) {
                throw new RuntimeException("운영 환경에서 데모용 {$name} 를 사용할 수 없습니다.");
            }
        }
    }
}
