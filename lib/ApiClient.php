<?php
declare(strict_types=1);

/**
 * 백엔드 API 공통 클라이언트 (BFF → Backend)
 *
 *  - 모든 호출이 이 한 곳을 지나가므로 인증 헤더, 타임아웃, 로깅, 오류 처리 규칙이 통일된다.
 *  - 응답 규격: { "code": "0000", "message": "...", "data": ... }
 *    HTTP 2xx 이면서 code 가 SUCCESS_CODE 일 때만 성공으로 본다.
 *  - 요청마다 X-Request-Id 를 붙여서 프론트 로그 ↔ 백엔드 로그를 추적할 수 있게 한다.
 *  - 운영(prod)이 아닐 때만 마지막 호출의 디버그 정보를 AJAX 응답에 실어 보낸다.
 */
final class ApiClient
{
    public const SUCCESS_CODE = '0000';

    private static ?array $lastDebug = null;

    public static function post(string $path, array $body = []): ApiResult
    {
        $url       = Config::get('api_base_url') . '/' . ltrim($path, '/');
        $requestId = bin2hex(random_bytes(8));
        $started   = hrtime(true);

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($body, JSON_UNESCAPED_UNICODE),
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => Config::get('api_timeout'),
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json; charset=utf-8',
                'Accept: application/json',
                'X-API-KEY: ' . Config::get('api_key'),
                'X-Request-Id: ' . $requestId,
            ],
        ]);

        $raw       = curl_exec($ch);
        $status    = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $curlError = curl_error($ch);
        unset($ch); // PHP 8 부터 핸들은 객체라 스코프를 벗어나면 자동 해제 (curl_close 는 8.5 에서 deprecated)

        $elapsedMs = (int) ((hrtime(true) - $started) / 1_000_000);

        if ($raw === false) {
            $result = new ApiResult(false, 0, 'NETWORK', '서버와 통신하지 못했습니다. 잠시 후 다시 시도해 주세요.', null);
            self::finish($path, $body, $result, $elapsedMs, $requestId, 'cURL: ' . $curlError);
            return $result;
        }

        $json = json_decode((string) $raw, true);
        if (!is_array($json)) {
            $result = new ApiResult(false, $status, 'PARSE', '서버 응답을 해석하지 못했습니다.', null);
            self::finish($path, $body, $result, $elapsedMs, $requestId, 'Invalid JSON: ' . mb_substr((string) $raw, 0, 200));
            return $result;
        }

        $code   = (string) ($json['code'] ?? '');
        $ok     = $status >= 200 && $status < 300 && $code === self::SUCCESS_CODE;
        $result = new ApiResult($ok, $status, $code, (string) ($json['message'] ?? ''), $json['data'] ?? null);

        self::finish($path, $body, $result, $elapsedMs, $requestId, $json);

        return $result;
    }

    public static function lastDebug(): ?array
    {
        return self::$lastDebug;
    }

    private static function finish(
        string $path,
        array $body,
        ApiResult $result,
        int $elapsedMs,
        string $requestId,
        mixed $response,
    ): void {
        Logger::api($path, $body, $response, $result->status, $result->ok, $elapsedMs, $requestId);

        self::$lastDebug = Config::isProd() ? null : [
            'path'       => $path,
            'request_id' => $requestId,
            'status'     => $result->status,
            'code'       => $result->code,
            'message'    => $result->message,
            'elapsed_ms' => $elapsedMs,
        ];
    }
}
