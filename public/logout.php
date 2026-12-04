<?php
declare(strict_types=1);

require __DIR__ . '/../bootstrap.php';

// 로그아웃도 상태를 바꾸는 요청이므로 POST + CSRF 검증
require_post();
csrf_verify();

AuthCookie::clear();
set_cart_count(0);

redirect('/login.php');
