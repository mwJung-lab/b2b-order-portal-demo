<?php
declare(strict_types=1);

/**
 * AJAX: 주문내역 조회
 * 요청: { from, to, status, keyword, page }
 * 응답: { html, filters }  — html 은 _orderRows.php 렌더링 결과,
 *                           filters 는 서버가 보정한 조회 조건 (화면 입력값을 맞추는 데 사용)
 */

require __DIR__ . '/../../../bootstrap.php';

require_post();
$user = require_login();
csrf_verify();

$filters = OrderApi::filters(request_json());
$page    = OrderApi::page(OrderApi::search($user['user_id'], $filters));

if ($page['error'] !== '') {
    json_error($page['error'], 502);
}

ob_start();
include __DIR__ . '/_orderRows.php';

json_ok([
    'html'    => ob_get_clean(),
    'filters' => $filters,
]);
