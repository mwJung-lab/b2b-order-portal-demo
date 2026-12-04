<?php
declare(strict_types=1);

/**
 * AJAX: 주문 상세 (모달)
 * 요청: { order_no }
 * 응답: { html }  — _orderDetail.php 렌더링 결과
 *
 * 주문번호 형식을 먼저 검사하고, 백엔드는 로그인 사용자의 주문 안에서만 찾는다.
 * → 주문번호를 바꿔 넣어 다른 회사 주문을 보는 것(IDOR)을 막는다.
 */

require __DIR__ . '/../../../bootstrap.php';

require_post();
$user = require_login();
csrf_verify();

$orderNo = (string) (request_json()['order_no'] ?? '');
if (!OrderApi::isOrderNo($orderNo)) {
    json_error('주문번호가 올바르지 않습니다.', 422);
}

$order = OrderApi::detailView((array) api_data(OrderApi::detail($user['user_id'], $orderNo), '주문 정보를 불러오지 못했습니다.'));

ob_start();
include __DIR__ . '/_orderDetail.php';

json_ok(['html' => ob_get_clean()]);
