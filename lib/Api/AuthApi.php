<?php
declare(strict_types=1);

final class AuthApi
{
    public static function login(string $loginId, string $password): ApiResult
    {
        return ApiClient::post('/v1/auth/login', [
            'login_id'  => $loginId,
            'password'  => $password,
            'client_ip' => client_ip(),
        ]);
    }

    /** SSO 토큰 검증을 통과한 user_id 로 사용자 정보 조회 */
    public static function ssoUser(string $userId): ApiResult
    {
        return ApiClient::post('/v1/auth/sso-user', ['user_id' => $userId]);
    }
}
