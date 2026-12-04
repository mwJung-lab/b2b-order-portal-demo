<?php
declare(strict_types=1);

/**
 * AJAX: 공급자 등록 / 수정
 * 요청: { supplier_id?, name, biz_no, ceo_name, contract_type, bank_code, account_no, manager_* }
 * 응답: { supplier_id, redirect }
 * 오류: 422 + fields { 필드명: 메시지 }  → 화면이 해당 입력칸 아래에 표시
 *
 * 1) 형식 검증 (사업자번호 검증번호, 계좌·연락처·이메일 형식)
 * 2) 예금주 재조회 — 화면에서 조회한 결과는 믿지 않는다
 * 3) 저장 — 백엔드가 사업자번호 중복(409)·승인 건 수정 불가(409)를 다시 확인
 */

require __DIR__ . '/../../../bootstrap.php';

require_post();
$user = require_login();
csrf_verify();

$req = request_json();
$id  = (string) ($req['supplier_id'] ?? '');
if ($id !== '' && !SupplierApi::isSupplierId($id)) {
    json_error('잘못된 요청입니다.', 400);
}

[$fields, $errors] = SupplierApi::validate($req);
if ($errors !== []) {
    json_error('입력 내용을 확인해 주세요.', 422, $errors);
}

$holderResult = SupplierApi::holder($fields['bank_code'], $fields['account_no']);
if (!$holderResult->ok) {
    $message = $holderResult->status === 404 ? $holderResult->message : '예금주를 확인하지 못했습니다. 잠시 후 다시 시도해 주세요.';
    json_error($message, $holderResult->status === 404 ? 422 : 502, ['account_no' => $message]);
}
$holder = (string) ($holderResult->data['holder'] ?? '');
if (!SupplierApi::holderMatches($holder, $fields['name'], $fields['ceo_name'])) {
    $message = "예금주({$holder})가 공급자명 또는 대표자명과 다릅니다.";
    json_error($message, 422, ['account_no' => $message]);
}

$result = SupplierApi::save($user['user_id'], $id, $fields);
if (!$result->ok) {
    if ($result->code === 'E409' && str_contains($result->message, '사업자등록번호')) {
        json_error($result->message, 422, ['biz_no' => $result->message]);
    }
    api_data($result, '공급자를 저장하지 못했습니다.');
}

$saved = $result->data;
Logger::info('audit', $id === '' ? '공급자 등록' : '공급자 수정', [
    'user_id'     => $user['user_id'],
    'supplier_id' => $saved['supplier_id'] ?? null,
]);

json_ok([
    'supplier_id' => $saved['supplier_id'],
    'redirect'    => '/supplier/detail.php?id=' . urlencode((string) $saved['supplier_id']) . ($id === '' ? '&created=1' : ''),
]);
