<?php
declare(strict_types=1);

/**
 * .env 에 넣을 새 키 생성
 *   php tools/generate-keys.php
 */

if (PHP_SAPI !== 'cli') {
    exit;
}

echo 'API_KEY=' . bin2hex(random_bytes(16)) . PHP_EOL;
foreach (['COOKIE_ENC_KEY', 'COOKIE_MAC_KEY', 'SSO_ENC_KEY', 'SSO_MAC_KEY'] as $name) {
    echo $name . '=' . bin2hex(random_bytes(32)) . PHP_EOL;
}
