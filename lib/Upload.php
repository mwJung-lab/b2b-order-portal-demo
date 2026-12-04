<?php
declare(strict_types=1);

/**
 * 첨부파일 업로드 검증
 *
 *  확장자만 보고 믿지 않는다 — 아래를 모두 통과해야 한다.
 *   1) PHP 업로드 오류 코드, is_uploaded_file (임의 경로 파일을 넘기는 공격 차단)
 *   2) 크기: 0바이트 거부, 최대 크기 (php.ini upload_max_filesize 와 앱 제한 중 작은 값)
 *   3) 확장자 화이트리스트
 *   4) 실제 내용으로 판별한 MIME(finfo) 이 화이트리스트에 있고 확장자와 맞는지
 *      → shell.php 를 shell.jpg 로 이름만 바꾼 파일, PDF 라고 우기는 HTML 등을 거부
 *   5) 이미지는 getimagesize 로 실제 이미지인지 한 번 더 확인
 *  원본 파일명은 표시용으로만 정리해서 쓰고, 저장 경로·이름에는 절대 쓰지 않는다.
 */
final class Upload
{
    public const APP_MAX_BYTES = 5 * 1024 * 1024;

    /** 확장자 => 실제 내용으로 판별했을 때 허용하는 MIME 목록 — 증빙 서류 */
    public const DOC_TYPES = [
        'pdf'  => ['application/pdf'],
        'png'  => ['image/png'],
        'jpg'  => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
    ];

    /** 발주서 — xlsx 는 zip 컨테이너라 환경에 따라 application/zip 으로 판별되기도 한다 */
    public const SHEET_TYPES = [
        'csv'  => ['text/plain', 'text/csv', 'application/csv'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
    ];

    /** 증빙 서류로 내려줄 수 있는 MIME (다운로드 시 Content-Type 화이트리스트) */
    public static function docMimes(): array
    {
        return array_values(array_unique(array_merge(...array_values(self::DOC_TYPES))));
    }

    public static function maxBytes(int $appMax = self::APP_MAX_BYTES): int
    {
        return min($appMax, self::iniBytes((string) ini_get('upload_max_filesize')));
    }

    /**
     * @param array $file    $_FILES['file'] 항목
     * @param bool  $strict  테스트에서만 false (is_uploaded_file 검사 생략)
     * @param array $types   허용 형식 (DOC_TYPES / SHEET_TYPES)
     * @return array{0: ?array, 1: string}  [{name, ext, mime, size, path, bytes}, 오류 문구]
     */
    public static function validate(array $file, bool $strict = true, array $types = self::DOC_TYPES, int $appMax = self::APP_MAX_BYTES): array
    {
        $max = self::maxBytes($appMax);

        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            return [null, '파일은 ' . self::human($max) . ' 이하만 올릴 수 있습니다.'];
        }
        if ($error === UPLOAD_ERR_NO_FILE) {
            return [null, '파일을 선택해 주세요.'];
        }
        if ($error !== UPLOAD_ERR_OK) {
            return [null, '파일 업로드에 실패했습니다. 다시 시도해 주세요.'];
        }

        $path = (string) ($file['tmp_name'] ?? '');
        if ($strict && !is_uploaded_file($path)) {
            return [null, '잘못된 업로드 요청입니다.'];
        }

        $size = (int) @filesize($path);
        if ($size <= 0) {
            return [null, '빈 파일은 올릴 수 없습니다.'];
        }
        if ($size > $max) {
            return [null, '파일은 ' . self::human($max) . ' 이하만 올릴 수 있습니다.'];
        }

        $name = self::cleanName((string) ($file['name'] ?? ''));
        $ext  = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!isset($types[$ext])) {
            return [null, strtoupper(implode(', ', array_keys($types))) . ' 파일만 올릴 수 있습니다.'];
        }

        // 경로를 libmagic 에 넘기지 않고 직접 읽어서 판별한다
        //  - Windows 에서 백신이 의심 파일을 잠그거나, 임시 폴더 경로에 한글이 있어도 경고 없이 처리
        $bytes = @file_get_contents($path);
        if ($bytes === false) {
            return [null, '파일을 읽을 수 없습니다. 다른 파일로 시도해 주세요.'];
        }

        $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if (!in_array($mime, $types[$ext], true)) {
            return [null, '파일 내용이 확장자와 다릅니다. 원본 파일을 올려 주세요.'];
        }
        if (str_starts_with($mime, 'image/') && @getimagesizefromstring($bytes) === false) {
            return [null, '손상되었거나 올바르지 않은 이미지입니다.'];
        }

        return [['name' => $name, 'ext' => $ext, 'mime' => $mime, 'size' => $size, 'path' => $path, 'bytes' => $bytes], ''];
    }

    /** 표시용 파일명 정리: 경로·제어문자·위험 문자 제거, 길이 제한 */
    public static function cleanName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));           // ../../ 경로 제거
        $name = preg_replace('/[\x00-\x1F\x7F<>:"\/\\\\|?*]/u', '', $name) ?? '';
        $name = trim($name, " .");

        if (mb_strlen($name) > 100) {
            $ext  = pathinfo($name, PATHINFO_EXTENSION);
            $name = mb_substr(pathinfo($name, PATHINFO_FILENAME), 0, 90) . ($ext !== '' ? ".{$ext}" : '');
        }

        return $name !== '' ? $name : 'file';
    }

    public static function human(int $bytes): string
    {
        return $bytes >= 1048576 ? round($bytes / 1048576, 1) . 'MB' : max(1, (int) round($bytes / 1024)) . 'KB';
    }

    private static function iniBytes(string $value): int
    {
        $value = trim($value);
        $num   = (int) $value;

        return match (strtolower(substr($value, -1))) {
            'g'     => $num * 1024 ** 3,
            'm'     => $num * 1024 ** 2,
            'k'     => $num * 1024,
            default => $num > 0 ? $num : PHP_INT_MAX,
        };
    }
}
