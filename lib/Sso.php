<?php
declare(strict_types=1);

/**
 * 외부 시스템 → 이 포털로 넘어오는 SSO 토큰 처리
 *
 * 토큰 = Crypto::seal({ user_id, ts, nonce })  (발급 측과 키를 공유)
 *  1) 서명 검증 + 복호화   : 위변조 차단
 *  2) 발급 시각(ts) 검증   : 유효시간(SSO_TTL_SECONDS)이 지난 토큰 거부, 서버 간 시계 오차 허용
 *  3) nonce 1회 사용 처리  : 같은 토큰을 다시 보내는 재전송(replay) 공격 차단
 */
final class Sso
{
    private const CLOCK_SKEW = 30; // 서버 간 시계 오차 허용(초)

    /** 데모/테스트용 발급 (실서비스에서는 외부 시스템이 발급) */
    public static function issue(string $userId): string
    {
        $payload = ['user_id' => $userId, 'ts' => time(), 'nonce' => bin2hex(random_bytes(16))];

        return Crypto::seal(json_encode($payload), Config::get('sso_enc_key'), Config::get('sso_mac_key'));
    }

    /** 검증에 성공하면 user_id, 실패하면 null */
    public static function verify(string $token): ?string
    {
        $json = Crypto::open($token, Config::get('sso_enc_key'), Config::get('sso_mac_key'));
        if ($json === null) {
            Logger::warn('sso', '토큰 서명 검증 실패');
            return null;
        }

        $p = json_decode($json, true);
        if (!is_array($p) || !is_string($p['user_id'] ?? null) || !is_int($p['ts'] ?? null) || !is_string($p['nonce'] ?? null)) {
            Logger::warn('sso', '토큰 형식 오류');
            return null;
        }

        $age = time() - $p['ts'];
        if ($age < -self::CLOCK_SKEW || $age > Config::get('sso_ttl')) {
            Logger::warn('sso', '토큰 유효시간 초과', ['user_id' => $p['user_id'], 'age' => $age]);
            return null;
        }

        if (!self::consumeNonce($p['nonce'])) {
            Logger::warn('sso', '이미 사용된 토큰 (재전송 의심)', ['user_id' => $p['user_id']]);
            return null;
        }

        return $p['user_id'];
    }

    /**
     * nonce 를 파일로 기록. fopen 'x' 모드는 파일이 이미 있으면 실패하므로
     * 동시에 같은 토큰이 들어와도 딱 한 번만 성공한다. (운영에서는 Redis SETNX 등으로 대체)
     */
    private static function consumeNonce(string $nonce): bool
    {
        $dir = Config::get('log_path') . '/sso-nonce';
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('nonce 저장 경로를 만들 수 없습니다.');
        }

        self::collectGarbage($dir);

        $fh = @fopen($dir . '/' . hash('sha256', $nonce), 'x');
        if ($fh === false) {
            return false;
        }
        fclose($fh);

        return true;
    }

    /** 유효시간이 지난 nonce 는 어차피 TTL 검사에서 걸리므로 가끔 정리 */
    private static function collectGarbage(string $dir): void
    {
        if (random_int(1, 50) !== 1) {
            return;
        }

        $limit = time() - (Config::get('sso_ttl') + self::CLOCK_SKEW) * 2;
        foreach (glob($dir . '/*') ?: [] as $file) {
            if (filemtime($file) < $limit) {
                @unlink($file);
            }
        }
    }
}
