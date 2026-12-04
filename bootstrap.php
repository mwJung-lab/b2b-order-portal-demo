<?php
declare(strict_types=1);

/**
 * 모든 페이지가 가장 먼저 불러오는 부트스트랩
 *  1) 클래스 오토로드
 *  2) .env 로드 + 설정 검증 (비밀값은 소스에 두지 않는다)
 *  3) 공통 예외 처리 / CSRF 시드 준비
 */

define('APP_ROOT', __DIR__);

// 필수 확장 확인 — 없으면 "undefined function" 대신 원인을 바로 알려준다
$missingExt = array_filter(['curl', 'openssl', 'mbstring', 'fileinfo'], static fn (string $ext): bool => !extension_loaded($ext));
if ($missingExt !== []) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    exit(sprintf(
        "PHP 확장이 꺼져 있습니다: %s\n실행 중인 PHP: %s\n불러온 php.ini: %s\nREADME 의 '실행 방법 > Windows' 를 참고하세요.",
        implode(', ', $missingExt),
        PHP_BINARY,
        php_ini_loaded_file() ?: '(없음)',
    ));
}
unset($missingExt);

spl_autoload_register(static function (string $class): void {
    foreach (['/lib/', '/lib/Api/'] as $dir) {
        $file = APP_ROOT . $dir . $class . '.php';
        if (is_file($file)) {
            require $file;
            return;
        }
    }
});

require APP_ROOT . '/lib/helpers.php';

try {
    Env::load(APP_ROOT . '/.env');
    date_default_timezone_set((string) Env::get('APP_TIMEZONE', 'Asia/Seoul'));
    Config::init();
} catch (Throwable $e) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    exit('설정 오류: ' . $e->getMessage());
}

set_exception_handler(static function (Throwable $e): void {
    Logger::error('app', $e->getMessage(), ['file' => $e->getFile(), 'line' => $e->getLine()]);

    if (is_ajax()) {
        json_error('처리 중 오류가 발생했습니다.', 500);
    }

    http_response_code(500);
    echo Config::isProd() ? '처리 중 오류가 발생했습니다.' : e($e->getMessage());
});

if (PHP_SAPI !== 'cli') {
    csrf_ensure_seed();
}
