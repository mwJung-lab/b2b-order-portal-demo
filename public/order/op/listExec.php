<?php
declare(strict_types=1);

/**
 * AJAX: 상품 목록 조회
 * 요청: { vendor_id, keyword, sort, page }
 * 응답: { html, page, total, total_page }  — html 은 _productCards.php 렌더링 결과
 */

require __DIR__ . '/../../../bootstrap.php';

require_post();
$user = require_login();
csrf_verify();

$filters = ProductApi::filters(request_json());
$page    = ProductApi::page(ProductApi::search($user['user_id'], $filters));

if ($page['error'] !== '') {
    json_error($page['error'], 502);
}

ob_start();
include __DIR__ . '/_productCards.php';

json_ok([
    'html'       => ob_get_clean(),
    'page'       => $page['page'],
    'total'      => $page['total'],
    'total_page' => $page['total_page'],
]);
