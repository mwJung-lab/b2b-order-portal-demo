<?php
declare(strict_types=1);

/**
 * .env 로더 (외부 라이브러리 없이 KEY=VALUE 형식만 지원)
 * - 서버 환경변수가 설정되어 있으면 그 값을 우선 사용한다.
 */
final class Env
{
    /** @var array<string, string> */
    private static array $values = [];

    public static function load(string $file): void
    {
        if (!is_file($file)) {
            throw new RuntimeException('.env 파일이 없습니다. .env.example 을 복사해 .env 를 만들어 주세요.');
        }

        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
                continue;
            }
            [$key, $value] = array_map('trim', explode('=', $line, 2));
            self::$values[$key] = trim($value, "\"'");
        }
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        $value = getenv($key);
        if ($value === false || $value === '') {
            $value = self::$values[$key] ?? null;
        }

        return ($value === null || $value === '') ? $default : $value;
    }

    public static function required(string $key): string
    {
        $value = self::get($key);
        if ($value === null) {
            throw new RuntimeException("환경변수 {$key} 가 설정되지 않았습니다.");
        }

        return $value;
    }
}
