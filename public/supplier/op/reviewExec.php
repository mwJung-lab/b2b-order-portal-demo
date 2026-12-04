<?php
declare(strict_types=1);

/**
 * AJAX: 공급자 승인 / 반려 — 개발 환경 전용 데모 기능
 * 실서비스에서는 관리자 시스템의 기능이므로 운영(prod)에서는 존재하지 않는 것처럼 404 를 돌려준다.
 * 요청: { supplier_id, decision: APPROVE|REJECT, reason }
 */

require __DIR__ . '/../../../bootstrap.php';

if (Config::isProd()) {
    http_response_code(404);
    exit;
}

require_post();
$user = require_login();
csrf_verify();

$req        = request_json();
$supplierId = (string) ($req['supplier_id'] ?? '');
$decision   = (string) ($req['decision'] ?? '');
$reason     = trim((string) ($req['reason'] ?? ''));

if (!SupplierApi::isSupplierId($supplierId) || !in_array($decision, ['APPROVE', 'REJECT'], true)) {
    json_error('잘못된 요청입니다.', 400);
}
if ($decision === 'REJECT' && $reason === '') {
    json_error('반려 사유를 입력해 주세요.', 422);
}

api_data(SupplierApi::review($user['user_id'], $supplierId, $decision, $reason), '처리하지 못했습니다.');
Logger::info('audit', '공급자 검토(데모)', ['user_id' => $user['user_id'], 'supplier_id' => $supplierId, 'decision' => $decision]);

json_ok(['reload' => true]);
