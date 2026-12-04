<?php
declare(strict_types=1);

/* ───────────── 출력 / 요청 ───────────── */

/** HTML 이스케이프 (XSS 방지) — 화면에 찍는 모든 값은 이 함수를 거친다 */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function money(int|float|string|null $n): string
{
    return number_format((int) round((float) $n));
}

/**
 * CSV 셀 값 보호 (CSV/수식 주입 방지)
 * =, +, -, @, 탭, CR 로 시작하는 문자열은 엑셀이 수식으로 실행할 수 있으므로 앞에 ' 를 붙인다.
 * 숫자형(int/float)은 그대로 둔다.
 */
function csv_safe(mixed $value): mixed
{
    if (is_string($value) && $value !== '' && str_contains("=+-@\t\r", $value[0])) {
        return "'" . $value;
    }

    return $value;
}

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

function is_ajax(): bool
{
    return ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest'
        || str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');
}

/** 프록시 헤더(X-Forwarded-For)는 위조할 수 있으므로 신뢰 프록시 설정 없이는 쓰지 않는다 */
function client_ip(): string
{
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
}

function redirect(string $path): never
{
    header('Location: ' . $path);
    exit;
}

function require_post(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        http_response_code(405);
        header('Allow: POST');
        exit;
    }
}

/** fetch() 로 보낸 JSON 본문 */
function request_json(): array
{
    $data = json_decode(file_get_contents('php://input') ?: '', true);

    return is_array($data) ? $data : [];
}

/* ───────────── JSON 응답 ───────────── */

function json_ok(mixed $data = null): never
{
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => true, 'data' => $data], JSON_UNESCAPED_UNICODE);
    exit;
}

/** @param array<string,string> $fields 필드별 오류 (폼 입력칸 옆에 표시) */
function json_error(string $message, int $status = 400, array $fields = []): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');

    $response = ['ok' => false, 'error' => $message];
    if ($fields !== []) {
        $response['fields'] = $fields;
    }
    if (!Config::isProd() && ($debug = ApiClient::lastDebug()) !== null) {
        $response['_debug'] = $debug; // 개발 환경에서만 노출
    }

    echo json_encode($response, JSON_UNESCAPED_UNICODE);
    exit;
}

/** API 결과가 실패면 즉시 JSON 오류로 응답, 성공이면 data 반환 */
function api_data(ApiResult $result, string $fallback = '요청을 처리하지 못했습니다.'): mixed
{
    if (!$result->ok) {
        $status = ($result->status === 0 || $result->status >= 500) ? 502 : 400;
        json_error($result->message !== '' ? $result->message : $fallback, $status);
    }

    return $result->data;
}

/* ───────────── 인증 ───────────── */

function current_user(): ?array
{
    return AuthCookie::user();
}

function require_login(): array
{
    $user = current_user();
    if ($user !== null) {
        return $user;
    }

    if (is_ajax()) {
        json_error('로그인이 필요합니다.', 401);
    }
    redirect('/login.php');
}

/* ───────────── CSRF (세션 없이 동작하는 방식) ─────────────
 * 브라우저마다 랜덤 시드 쿠키(HttpOnly)를 하나 두고, 토큰 = HMAC(시드).
 * 다른 사이트는 시드를 읽을 수 없으므로 올바른 토큰을 만들 수 없다.
 */

const CSRF_SEED_COOKIE = 'demo_csrf';

function csrf_ensure_seed(): void
{
    $seed = (string) ($_COOKIE[CSRF_SEED_COOKIE] ?? '');
    if (preg_match('/^[0-9a-f]{32}$/', $seed)) {
        return;
    }

    $seed = bin2hex(random_bytes(16));
    setcookie(CSRF_SEED_COOKIE, $seed, [
        'expires'  => 0,
        'path'     => '/',
        'secure'   => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    $_COOKIE[CSRF_SEED_COOKIE] = $seed;
}

function csrf_token(): string
{
    return hash_hmac('sha256', (string) ($_COOKIE[CSRF_SEED_COOKIE] ?? ''), Config::get('cookie_mac_key'));
}

function csrf_verify(): void
{
    $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['_csrf'] ?? '');
    if (is_string($sent) && hash_equals(csrf_token(), $sent)) {
        return;
    }

    Logger::warn('security', 'CSRF 토큰 불일치');
    if (is_ajax()) {
        json_error('요청이 만료되었습니다. 새로고침 후 다시 시도해 주세요.', 419);
    }
    http_response_code(419);
    exit('요청이 만료되었습니다. 새로고침 후 다시 시도해 주세요.');
}

/* ───────────── 장바구니 배지 ───────────── */

function cart_count(): int
{
    return max(0, (int) ($_COOKIE['cart_count'] ?? 0));
}

function set_cart_count(int $count): void
{
    $count = max(0, $count);
    setcookie('cart_count', (string) $count, [
        'expires'  => 0,
        'path'     => '/',
        'secure'   => is_https(),
        'httponly' => false,
        'samesite' => 'Lax',
    ]);
    $_COOKIE['cart_count'] = (string) $count;
}

function sync_cart_count(string $userId): void
{
    $basket = BasketApi::view(BasketApi::list($userId));
    if ($basket['error'] === '') {
        set_cart_count($basket['item_count']);
    }
}
