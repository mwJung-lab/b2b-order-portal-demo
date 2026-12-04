<?php
declare(strict_types=1);

/**
 * AJAX: 비밀번호 변경
 * 요청: { current_password, new_password, new_password_confirm }
 * 응답: { relogin: true }  — 변경 후에는 로그인 쿠키를 지우고 새 비밀번호로 다시 로그인하게 한다
 *
 * - 정책 검사는 BFF(AccountApi::passwordPolicyError)와 백엔드 양쪽에서 한다.
 * - 현재 비밀번호 연속 오류는 백엔드가 잠근다 (429).
 * - 비밀번호 값은 로그에 남지 않는다 (Logger 마스킹: current_password, new_password).
 */

require __DIR__ . '/../../../bootstrap.php';

require_post();
$user = require_login();
csrf_verify();

$req     = request_json();
$current = (string) ($req['current_password'] ?? '');
$new     = (string) ($req['new_password'] ?? '');
$confirm = (string) ($req['new_password_confirm'] ?? '');

if ($current === '' || $new === '') {
    json_error('비밀번호를 모두 입력해 주세요.', 422);
}
if (!hash_equals($new, $confirm)) {
    json_error('새 비밀번호와 확인 값이 다릅니다.', 422);
}
if (($policy = AccountApi::passwordPolicyError($new, (string) $user['login_id'], $current)) !== '') {
    json_error($policy, 422);
}

$result = AccountApi::changePassword($user['user_id'], $current, $new);

if (!$result->ok) {
    Logger::warn('audit', '비밀번호 변경 실패', ['user_id' => $user['user_id'], 'code' => $result->code, 'ip' => client_ip()]);

    // 백엔드의 401(현재 비밀번호 불일치)을 그대로 넘기면 프론트가 "로그인 만료"로 오해하므로 422 로 바꾼다
    $status = match ($result->status) {
        401, 422 => 422,
        429      => 429,
        default  => 502,
    };
    json_error($result->message !== '' ? $result->message : '비밀번호를 변경하지 못했습니다.', $status);
}

Logger::info('audit', '비밀번호 변경', ['user_id' => $user['user_id'], 'ip' => client_ip()]);
AuthCookie::clear();

json_ok(['relogin' => true]);
