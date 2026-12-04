<?php
declare(strict_types=1);

/**
 * JSON Lines 로거
 *  - 채널별·일자별 파일: logs/{channel}-{Ymd}.log
 *  - 한 줄 = JSON 하나 → grep / jq / 로그 수집기로 바로 분석 가능
 *  - 비밀번호·카드번호·토큰 등 민감 필드는 키 이름 기준으로 재귀 마스킹
 */
final class Logger
{
    private const MASK_KEYS = [
        'password', 'login_pw', 'current_password', 'new_password',
        'card_no', 'card_pw2', 'cvc', 'expiry', 'owner_id',
        'account_no', 'token', 'sso_token', 'api_key', 'x-api-key',
        'content_base64', // 첨부파일 본문: 민감정보가 담겨 있을 수 있고 로그가 비대해진다
    ];

    private const MAX_RESPONSE_LEN = 2000;

    public static function info(string $channel, string $message, array $context = []): void
    {
        self::write('INFO', $channel, $message, $context);
    }

    public static function warn(string $channel, string $message, array $context = []): void
    {
        self::write('WARN', $channel, $message, $context);
    }

    public static function error(string $channel, string $message, array $context = []): void
    {
        self::write('ERROR', $channel, $message, $context);
    }

    /** 백엔드 API 호출 1건 = 로그 1줄 (요청 ID로 백엔드 로그와 연결) */
    public static function api(
        string $path,
        array $request,
        mixed $response,
        int $status,
        bool $ok,
        int $elapsedMs,
        string $requestId,
    ): void {
        self::write($ok ? 'INFO' : 'WARN', 'api', $path, [
            'request_id' => $requestId,
            'status'     => $status,
            'elapsed_ms' => $elapsedMs,
            'request'    => $request,
            'response'   => self::truncate(self::mask($response)), // 자르기 전에 마스킹 (잘린 문자열은 키로 마스킹할 수 없다)
        ]);
    }

    public static function mask(mixed $data): mixed
    {
        if (!is_array($data)) {
            return $data;
        }

        foreach ($data as $key => $value) {
            if (is_string($key) && in_array(strtolower($key), self::MASK_KEYS, true)) {
                $data[$key] = '****';
            } elseif (is_array($value)) {
                $data[$key] = self::mask($value);
            }
        }

        return $data;
    }

    private static function truncate(mixed $response): mixed
    {
        $text = is_string($response) ? $response : (string) json_encode($response, JSON_UNESCAPED_UNICODE);
        if (mb_strlen($text) <= self::MAX_RESPONSE_LEN) {
            return $response;
        }

        return ['_truncated' => true, 'preview' => mb_substr($text, 0, self::MAX_RESPONSE_LEN)];
    }

    private static function write(string $level, string $channel, string $message, array $context): void
    {
        $dir = Config::get('log_path');
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $line = json_encode([
            'time'    => date('c'),
            'level'   => $level,
            'channel' => $channel,
            'message' => $message,
            'context' => self::mask($context),
            'ip'      => $_SERVER['REMOTE_ADDR'] ?? 'cli',
            'uri'     => $_SERVER['REQUEST_URI'] ?? null,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);

        $channel = preg_replace('/[^a-z0-9_-]/i', '', $channel) ?: 'app';
        @file_put_contents(sprintf('%s/%s-%s.log', $dir, $channel, date('Ymd')), $line . PHP_EOL, FILE_APPEND | LOCK_EX);
    }
}
