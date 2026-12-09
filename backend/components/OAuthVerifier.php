<?php

namespace backend\components;

use Yii;
use yii\web\BadRequestHttpException;
use yii\web\ServerErrorHttpException;
use yii\web\UnauthorizedHttpException;

/**
 * Authorization-code exchange with Google / Facebook, done server-side so the
 * client secret never leaves the backend. Returns the provider's user identity.
 */
class OAuthVerifier
{
    /** @return array{provider:string,uid:string,email:?string} */
    public static function identify(string $provider, string $code, string $redirectUri, ?string $codeVerifier): array
    {
        $cfg = self::config($provider);
        if (!$cfg) {
            throw new BadRequestHttpException('ไม่รองรับหรือยังไม่ได้ตั้งค่าผู้ให้บริการนี้');
        }
        if ($redirectUri !== $cfg['redirect']) {
            throw new BadRequestHttpException('redirect_uri ไม่ตรงกับที่ตั้งค่าไว้');
        }
        if ($code === '' || strlen($code) > 2048) {
            throw new BadRequestHttpException('code ไม่ถูกต้อง');
        }

        return $provider === 'google'
            ? self::google($cfg, $code, $redirectUri, $codeVerifier)
            : self::facebook($cfg, $code, $redirectUri);
    }

    /** @return array{clientId:string,clientSecret:string,redirect:string}|null null when missing or still a placeholder */
    public static function config(string $provider): ?array
    {
        $c = Yii::$app->params['socialproviders'][$provider] ?? null;
        $id = (string)($c['client_id'] ?? '');
        $secret = (string)($c['client_secret'] ?? '');
        $redirect = (string)($c['redirect'] ?? '');
        if ($id === '' || $secret === '' || $redirect === '' || strpos($id, 'your-') === 0 || strpos($secret, 'your-') === 0) {
            return null;
        }
        return ['clientId' => $id, 'clientSecret' => $secret, 'redirect' => $redirect];
    }

    private static function google(array $cfg, string $code, string $redirectUri, ?string $verifier): array
    {
        $token = self::http('POST', 'https://oauth2.googleapis.com/token', [
            'code' => $code,
            'client_id' => $cfg['clientId'],
            'client_secret' => $cfg['clientSecret'],
            'redirect_uri' => $redirectUri,
            'grant_type' => 'authorization_code',
            'code_verifier' => (string)$verifier,
        ]);
        $info = self::http('GET', 'https://openidconnect.googleapis.com/v1/userinfo', null, $token['access_token'] ?? '');
        if (empty($info['sub'])) {
            throw new UnauthorizedHttpException('ไม่สามารถยืนยันตัวตนกับ Google ได้');
        }
        return [
            'provider' => 'google',
            'uid' => (string)$info['sub'],
            'email' => !empty($info['email_verified']) ? ($info['email'] ?? null) : null,
        ];
    }

    private static function facebook(array $cfg, string $code, string $redirectUri): array
    {
        $token = self::http('GET', 'https://graph.facebook.com/v19.0/oauth/access_token?' . http_build_query([
            'client_id' => $cfg['clientId'],
            'client_secret' => $cfg['clientSecret'],
            'redirect_uri' => $redirectUri,
            'code' => $code,
        ]));
        $info = self::http('GET', 'https://graph.facebook.com/me?' . http_build_query([
            'fields' => 'id,email',
            'access_token' => $token['access_token'] ?? '',
        ]));
        if (empty($info['id'])) {
            throw new UnauthorizedHttpException('ไม่สามารถยืนยันตัวตนกับ Facebook ได้');
        }
        return ['provider' => 'facebook', 'uid' => (string)$info['id'], 'email' => $info['email'] ?? null];
    }

    private static function http(string $method, string $url, ?array $form = null, string $bearer = ''): array
    {
        $headers = "Accept: application/json\r\n";
        if ($bearer !== '') {
            $headers .= "Authorization: Bearer $bearer\r\n";
        }
        $opts = ['method' => $method, 'timeout' => 8, 'ignore_errors' => true, 'header' => $headers];
        if ($form !== null) {
            $opts['header'] .= "Content-Type: application/x-www-form-urlencoded\r\n";
            $opts['content'] = http_build_query($form);
        }
        $body = @file_get_contents($url, false, stream_context_create(['http' => $opts]));
        if ($body === false) {
            throw new ServerErrorHttpException('ไม่สามารถติดต่อผู้ให้บริการได้');
        }
        $data = json_decode($body, true);
        if (!is_array($data) || isset($data['error'])) {
            throw new UnauthorizedHttpException('การยืนยันตัวตนกับผู้ให้บริการไม่สำเร็จ');
        }
        return $data;
    }
}
