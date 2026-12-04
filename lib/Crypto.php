<?php
declare(strict_types=1);

/**
 * Encrypt-then-MAC 유틸
 *  - AES-256-CBC 로 암호화한 뒤 (IV + 암호문) 전체에 HMAC-SHA256 서명을 붙인다.
 *  - 복호화 전에 서명을 먼저 검증(hash_equals)하므로 위변조된 값은 복호화조차 시도하지 않는다.
 *  - 결과는 쿠키·URL 에 안전한 base64url 문자열.
 */
final class Crypto
{
    private const CIPHER  = 'aes-256-cbc';
    private const IV_LEN  = 16;
    private const MAC_LEN = 32;

    public static function seal(string $plain, string $encKey, string $macKey): string
    {
        $iv = random_bytes(self::IV_LEN);
        $cipher = openssl_encrypt($plain, self::CIPHER, $encKey, OPENSSL_RAW_DATA, $iv);
        if ($cipher === false) {
            throw new RuntimeException('암호화에 실패했습니다.');
        }

        $mac = hash_hmac('sha256', $iv . $cipher, $macKey, true);

        return self::base64UrlEncode($iv . $cipher . $mac);
    }

    /** 서명이 맞지 않거나 형식이 깨졌으면 null */
    public static function open(string $token, string $encKey, string $macKey): ?string
    {
        $raw = self::base64UrlDecode($token);
        if ($raw === null || strlen($raw) < self::IV_LEN + 16 + self::MAC_LEN) {
            return null;
        }

        $iv     = substr($raw, 0, self::IV_LEN);
        $mac    = substr($raw, -self::MAC_LEN);
        $cipher = substr($raw, self::IV_LEN, -self::MAC_LEN);

        if (!hash_equals(hash_hmac('sha256', $iv . $cipher, $macKey, true), $mac)) {
            return null;
        }

        $plain = openssl_decrypt($cipher, self::CIPHER, $encKey, OPENSSL_RAW_DATA, $iv);

        return $plain === false ? null : $plain;
    }

    private static function base64UrlEncode(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }

    private static function base64UrlDecode(string $text): ?string
    {
        if ($text === '' || !preg_match('/^[A-Za-z0-9_-]+$/', $text)) {
            return null;
        }
        $bin = base64_decode(strtr($text, '-_', '+/'), true);

        return $bin === false ? null : $bin;
    }
}
