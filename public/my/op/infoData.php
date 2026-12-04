<?php
declare(strict_types=1);

/**
 * 내정보 화면 최초 진입 데이터 (info.php 에서 include)
 * @var array $user
 */

defined('APP_ROOT') || exit; // include 전용 파일: URL 로 직접 호출 차단

$meResult     = AccountApi::me($user['user_id']);
$accountError = $meResult->ok && is_array($meResult->data) ? '' : $meResult->message;
$account      = $accountError === '' ? $meResult->data : $user;

if ($accountError === '') {
    AuthCookie::update($account); // 쿠키 속 예치금 등도 최신 값으로 맞춘다
    $user = AuthCookie::user();
}

$cards = CardApi::view(CardApi::list($user['user_id']));
