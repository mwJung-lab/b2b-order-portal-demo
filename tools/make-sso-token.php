<?php
declare(strict_types=1);

/**
 * SSO 진입 테스트용 URL 생성 (외부 시스템이 토큰을 발급했다고 가정)
 *   php tools/make-sso-token.php U0001
 */

if (PHP_SAPI !== 'cli') {
    exit;
}

require __DIR__ . '/../bootstrap.php';

$userId = $argv[1] ?? 'U0001';
$token  = Sso::issue($userId);

echo 'http://127.0.0.1:8080/sso.php?token=' . $token . PHP_EOL;
echo '(유효시간 ' . Config::get('sso_ttl') . '초, 1회만 사용 가능)' . PHP_EOL;
