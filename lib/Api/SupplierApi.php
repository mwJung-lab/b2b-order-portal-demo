<?php
declare(strict_types=1);

/**
 * 공급자(구매대금을 받을 거래처) 관리
 *  - 등록 → 승인대기 → (관리자) 승인 / 반려 → 반려 시 수정 후 재신청
 *  - 계좌는 은행 실명조회로 예금주를 확인하고, 공급자명 또는 대표자명과 일치해야 등록 가능
 *  - 승인에는 사업자등록증·통장사본 첨부가 필요
 */
final class SupplierApi
{
    public const PAGE_SIZE      = 10;
    public const MAX_FILE_COUNT = 10;

    public const STATUSES = [
        ''         => '전체',
        'PENDING'  => '승인대기',
        'APPROVED' => '승인',
        'REJECTED' => '반려',
    ];

    public const CONTRACT_TYPES = [
        'DIRECT'  => '직매입',
        'CONSIGN' => '위탁판매',
    ];

    public const BANKS = [
        '004' => 'KB국민은행',
        '088' => '신한은행',
        '020' => '우리은행',
        '081' => '하나은행',
        '011' => 'NH농협은행',
        '003' => 'IBK기업은행',
    ];

    public const DOC_TYPES = [
        'BIZ_REG'  => '사업자등록증',
        'BANKBOOK' => '통장사본',
        'ETC'      => '기타',
    ];

    /* ───────── 입력 검증 ───────── */

    /**
     * 등록/수정 폼 검증
     * @return array{0: array, 1: array<string,string>}  [정리된 값, 필드별 오류]
     */
    public static function validate(array $src): array
    {
        $v = [];
        foreach (['name', 'biz_no', 'ceo_name', 'contract_type', 'bank_code', 'account_no', 'manager_name', 'manager_phone', 'manager_email'] as $k) {
            $v[$k] = trim((string) ($src[$k] ?? ''));
        }
        $v['biz_no']     = preg_replace('/\D/', '', $v['biz_no']);
        $v['account_no'] = preg_replace('/\D/', '', $v['account_no']);

        $errors = [];
        if ($v['name'] === '' || mb_strlen($v['name']) > 50) {
            $errors['name'] = '공급자명을 50자 이내로 입력해 주세요.';
        }
        if (!self::isBizNo($v['biz_no'])) {
            $errors['biz_no'] = '사업자등록번호를 확인해 주세요. (10자리, 검증번호 불일치)';
        }
        if ($v['ceo_name'] === '' || mb_strlen($v['ceo_name']) > 30) {
            $errors['ceo_name'] = '대표자명을 입력해 주세요.';
        }
        if (!isset(self::CONTRACT_TYPES[$v['contract_type']])) {
            $errors['contract_type'] = '계약구분을 선택해 주세요.';
        }
        if (!isset(self::BANKS[$v['bank_code']])) {
            $errors['bank_code'] = '은행을 선택해 주세요.';
        }
        if (!preg_match('/^\d{10,14}$/', $v['account_no'])) {
            $errors['account_no'] = '계좌번호는 숫자 10~14자리입니다.';
        }
        if ($v['manager_name'] === '' || mb_strlen($v['manager_name']) > 30) {
            $errors['manager_name'] = '담당자명을 입력해 주세요.';
        }
        if (!preg_match('/^0\d{1,2}-?\d{3,4}-?\d{4}$/', $v['manager_phone'])) {
            $errors['manager_phone'] = '연락처 형식이 올바르지 않습니다. (예: 010-1234-5678)';
        }
        if (!filter_var($v['manager_email'], FILTER_VALIDATE_EMAIL) || mb_strlen($v['manager_email']) > 100) {
            $errors['manager_email'] = '이메일 형식이 올바르지 않습니다.';
        }

        return [$v, $errors];
    }

    /** 사업자등록번호 검증번호(마지막 자리) 확인 */
    public static function isBizNo(string $no): bool
    {
        if (!preg_match('/^\d{10}$/', $no)) {
            return false;
        }
        $d   = array_map('intval', str_split($no));
        $sum = 0;
        foreach ([1, 3, 7, 1, 3, 7, 1, 3, 5] as $i => $w) {
            $sum += $d[$i] * $w;
        }
        $sum += intdiv($d[8] * 5, 10);

        return (10 - $sum % 10) % 10 === $d[9];
    }

    /** 법인 표기·공백 차이는 같은 이름으로 본다: "(주) 한빛상사" == "주식회사 한빛상사" */
    public static function normalizeName(string $name): string
    {
        return mb_strtolower(str_replace(['(주)', '㈜', '주식회사', '(유)', '유한회사', ' '], '', $name));
    }

    /** 예금주가 공급자명(법인 계좌) 또는 대표자명(개인사업자 계좌)과 같은지 */
    public static function holderMatches(string $holder, string $name, string $ceoName): bool
    {
        $h = self::normalizeName($holder);

        return $h !== '' && ($h === self::normalizeName($name) || $h === self::normalizeName($ceoName));
    }

    public static function isSupplierId(string $id): bool
    {
        return (bool) preg_match('/^S\d{4,8}$/', $id);
    }

    public static function isFileId(string $id): bool
    {
        return (bool) preg_match('/^F[0-9a-f]{5,24}$/', $id);
    }

    /* ───────── 표시 ───────── */

    public static function formatBizNo(string $no): string
    {
        return strlen($no) === 10 ? substr($no, 0, 3) . '-' . substr($no, 3, 2) . '-' . substr($no, 5) : $no;
    }

    /** 계좌번호는 뒤 4자리만 보여준다 */
    public static function maskAccount(string $no): string
    {
        return strlen($no) > 4 ? str_repeat('*', strlen($no) - 4) . substr($no, -4) : $no;
    }

    public static function label(array $map, string $key): string
    {
        return $map[$key] ?? $key;
    }

    /* ───────── 백엔드 호출 ───────── */

    public static function search(string $userId, array $filters): ApiResult
    {
        return ApiClient::post('/v1/suppliers/search', [
            'user_id'   => $userId,
            'status'    => $filters['status'],
            'keyword'   => $filters['keyword'],
            'page'      => $filters['page'],
            'page_size' => self::PAGE_SIZE,
        ]);
    }

    public static function filters(array $src): array
    {
        $status = (string) ($src['status'] ?? '');

        return [
            'status'  => array_key_exists($status, self::STATUSES) ? $status : '',
            'keyword' => mb_substr(trim((string) ($src['keyword'] ?? '')), 0, 30),
            'page'    => max(1, (int) ($src['page'] ?? 1)),
        ];
    }

    public static function detail(string $userId, string $supplierId): ApiResult
    {
        return ApiClient::post('/v1/suppliers/detail', ['user_id' => $userId, 'supplier_id' => $supplierId]);
    }

    public static function save(string $userId, string $supplierId, array $fields): ApiResult
    {
        return ApiClient::post('/v1/suppliers/save', ['user_id' => $userId, 'supplier_id' => $supplierId] + $fields);
    }

    public static function remove(string $userId, string $supplierId): ApiResult
    {
        return ApiClient::post('/v1/suppliers/remove', ['user_id' => $userId, 'supplier_id' => $supplierId]);
    }

    public static function review(string $userId, string $supplierId, string $decision, string $reason): ApiResult
    {
        return ApiClient::post('/v1/suppliers/review', ['user_id' => $userId, 'supplier_id' => $supplierId, 'decision' => $decision, 'reason' => $reason]);
    }

    public static function holder(string $bankCode, string $accountNo): ApiResult
    {
        return ApiClient::post('/v1/bank/holder', ['bank_code' => $bankCode, 'account_no' => $accountNo]);
    }

    /** 첨부 — 백엔드 API 가 JSON 만 받으므로 파일 본문은 base64 로 보낸다 (로그에는 마스킹) */
    public static function addFile(string $userId, string $supplierId, string $docType, array $file): ApiResult
    {
        return ApiClient::post('/v1/suppliers/files/add', [
            'user_id'        => $userId,
            'supplier_id'    => $supplierId,
            'doc_type'       => $docType,
            'original_name'  => $file['name'],
            'mime'           => $file['mime'],
            'content_base64' => base64_encode($file['bytes']), // Upload::validate 가 이미 읽어 둔 내용
        ]);
    }

    public static function getFile(string $userId, string $supplierId, string $fileId): ApiResult
    {
        return ApiClient::post('/v1/suppliers/files/get', ['user_id' => $userId, 'supplier_id' => $supplierId, 'file_id' => $fileId]);
    }

    public static function removeFile(string $userId, string $supplierId, string $fileId): ApiResult
    {
        return ApiClient::post('/v1/suppliers/files/remove', ['user_id' => $userId, 'supplier_id' => $supplierId, 'file_id' => $fileId]);
    }
}
