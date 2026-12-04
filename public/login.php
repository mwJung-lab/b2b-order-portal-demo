<?php
declare(strict_types=1);

require __DIR__ . '/../bootstrap.php';

if (current_user() !== null) {
    redirect('/order/list.php');
}

$error   = '';
$loginId = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_verify();

    $loginId  = trim((string) ($_POST['login_id'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $remember = isset($_POST['remember']);

    if ($loginId === '' || $password === '') {
        $error = '아이디와 비밀번호를 입력해 주세요.';
    } else {
        $result = AuthApi::login($loginId, $password);

        if ($result->ok && is_array($result->data)) {
            AuthCookie::login($result->data, $remember);
            sync_cart_count((string) $result->data['user_id']);
            Logger::info('auth', '로그인 성공', ['login_id' => $loginId]);
            redirect('/order/list.php'); // PRG: 새로고침 시 재전송 방지
        }

        $error = $result->message !== '' ? $result->message : '로그인에 실패했습니다.';
        Logger::warn('auth', '로그인 실패', ['login_id' => $loginId, 'code' => $result->code]);
    }
}

$pageTitle = '로그인';
include __DIR__ . '/inc/head.php';
?>
<main class="login-wrap">
  <form class="login-card" method="post" autocomplete="on" novalidate>
    <h1 class="brand brand-lg">B2B<span>Order</span></h1>
    <p class="muted">기업 고객 전용 상품 주문·결제 포털 (데모)</p>

    <?php if ($error !== ''): ?>
      <div class="alert alert-error" role="alert"><?= e($error) ?></div>
    <?php endif; ?>

    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">

    <label class="field">
      <span>아이디</span>
      <input name="login_id" value="<?= e($loginId) ?>" autocomplete="username" required autofocus>
    </label>
    <label class="field">
      <span>비밀번호</span>
      <input type="password" name="password" autocomplete="current-password" required>
    </label>
    <label class="check">
      <input type="checkbox" name="remember"> 로그인 상태 유지 (30일)
    </label>

    <button class="btn btn-primary btn-block" type="submit">로그인</button>

    <?php if (!Config::isProd()): ?>
      <p class="hint">데모 계정: <code>demo</code> / <code>demo1234</code></p>
    <?php endif; ?>
  </form>
</main>
<?php include __DIR__ . '/inc/bottom.php';
