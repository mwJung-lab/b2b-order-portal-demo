<?php
declare(strict_types=1);

/**
 * 백엔드 API 응답을 화면 코드가 다루기 쉬운 한 가지 형태로 정규화한 결과
 * (네트워크 오류 / JSON 파싱 오류 / 비즈니스 오류 모두 같은 형태)
 */
final class ApiResult
{
    public function __construct(
        public readonly bool $ok,
        public readonly int $status,
        public readonly string $code,
        public readonly string $message,
        public readonly mixed $data,
    ) {
    }
}
