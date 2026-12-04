<?php
declare(strict_types=1);

/**
 * 상품 주문 화면 최초 진입 데이터 (list.php 에서 include)
 * @var array $user
 */

defined('APP_ROOT') || exit; // include 전용 파일: URL 로 직접 호출 차단

$filters = ProductApi::filters($_GET);

$vendorResult = ProductApi::vendors();
$vendors      = $vendorResult->ok && is_array($vendorResult->data) ? $vendorResult->data : [];

$page = ProductApi::page(ProductApi::search($user['user_id'], $filters));
