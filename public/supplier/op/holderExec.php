<?php
declare(strict_types=1);

/**
 * AJAX: 예금주 조회
 * 요청: { bank_code, account_no, name, ceo_name }
 * 응답: { holder, matches }  — matches: 예금주가 공급자명 또는 대표자명과 같은지
 *
 * 화면 안내용 조회일 뿐이며, 저장(saveExec.php)할 때 서버가 다시 조회해서 판단한다.
 */

require __DIR__ . '/../../../bootstrap.php';

require_post();
$user = require_login();
csrf_verify();

$req      = request_json();
$bankCode = (string) ($req['bank_code'] ?? '');
$account  = preg_replace('/\D/', '', (string) ($req['account_no'] ?? ''));

if (!isset(SupplierApi::BANKS[$bankCode])) {
    json_error('은행을 선택해 주세요.', 422, ['bank_code' => '은행을 선택해 주세요.']);
}
if (!preg_match('/^\d{10,14}$/', $account)) {
    json_error('계좌번호는 숫자 10~14자리입니다.', 422, ['account_no' => '계좌번호는 숫자 10~14자리입니다.']);
}

$result = SupplierApi::holder($bankCode, $account);
if (!$result->ok) {
    $message = $result->status === 404 ? $result->message : '예금주를 조회하지 못했습니다. 잠시 후 다시 시도해 주세요.';
    json_error($message, $result->status === 404 ? 422 : 502, ['account_no' => $message]);
}

$holder = (string) ($result->data['holder'] ?? '');

json_ok([
    'holder'  => $holder,
    'matches' => SupplierApi::holderMatches($holder, (string) ($req['name'] ?? ''), (string) ($req['ceo_name'] ?? '')),
]);
