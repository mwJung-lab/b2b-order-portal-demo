<?php
declare(strict_types=1);

/**
 * 외부 시스템에서 넘어오는 SSO 진입점
 *   /sso.php?token=...   (POST 로 받는 것을 권장 — URL 은 접근 로그·Referer 에 남는다)
 * 검증 성공 → 사용자 정보 조회 → 인증 쿠키 발급 → 토큰이 없는 URL 로 이동
 */

require __DIR__ . '/../bootstrap.php';

$token  = (string) ($_POST['token'] ?? $_GET['token'] ?? '');
$userId = $token !== '' ? Sso::verify($token) : null;
$result = $userId !== null ? AuthApi::ssoUser($userId) : null;

if ($result !== null && $result->ok && is_array($result->data)) {
    AuthCookie::login($result->data, false);
    sync_cart_count($userId);
    Logger::info('sso', 'SSO 로그인 성공', ['user_id' => $userId]);
    redirect('/order/list.php');
}

http_response_code(401);
$pageTitle = 'SSO 로그인 실패';
include __DIR__ . '/inc/head.php';
?>
<main class="login-wrap">
  <div class="login-card">
    <h1>SSO 로그인 실패</h1>
    <p class="muted">인증 정보가 올바르지 않거나 유효시간이 지났습니다. 처음 화면에서 다시 시도해 주세요.</p>
    <a class="btn btn-primary btn-block" href="/login.php">로그인 화면으로</a>
  </div>
</main>
<?php include __DIR__ . '/inc/bottom.php';
