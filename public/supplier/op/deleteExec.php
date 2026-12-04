<?php
declare(strict_types=1);

/**
 * AJAX: 공급자 삭제 (승인 전 건만 — 백엔드가 승인 건은 409 로 거부)
 * 요청: { supplier_id }
 */

require __DIR__ . '/../../../bootstrap.php';

require_post();
$user = require_login();
csrf_verify();

$supplierId = (string) (request_json()['supplier_id'] ?? '');
if (!SupplierApi::isSupplierId($supplierId)) {
    json_error('잘못된 요청입니다.', 400);
}

api_data(SupplierApi::remove($user['user_id'], $supplierId), '공급자를 삭제하지 못했습니다.');
Logger::info('audit', '공급자 삭제', ['user_id' => $user['user_id'], 'supplier_id' => $supplierId]);

json_ok(['redirect' => '/supplier/list.php']);
