<?php
declare(strict_types=1);

/**
 * 주문내역 화면 최초 진입 데이터 (list.php 에서 include)
 * @var array $user
 */

defined('APP_ROOT') || exit; // include 전용 파일: URL 로 직접 호출 차단

$today   = date('Y-m-d');
$filters = OrderApi::filters($_GET);
$page    = OrderApi::page(OrderApi::search($user['user_id'], $filters));
