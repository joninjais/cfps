<?php
$params = array_merge(
    require __DIR__ . '/../../common/config/params.php',
    require __DIR__ . '/../../common/config/params-local.php',
    require __DIR__ . '/params.php',
    require __DIR__ . '/params-local.php'
);

$isHttps = (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off')
    || (($_SERVER['SERVER_PORT'] ?? null) == 443)
    || strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';

return [
    'id' => 'app-backend',
    'basePath' => dirname(__DIR__),
    'controllerNamespace' => 'backend\controllers',
    'bootstrap' => ['log'],
    'modules' => [],
    'components' => [
        'request' => [
            'csrfParam' => '_csrf-backend',
            'csrfCookie' => ['httpOnly' => true, 'secure' => $isHttps],
            'parsers' => ['application/json' => 'yii\web\JsonParser'],
        ],
        'facilityAccess' => ['class' => 'frontend\components\FacilityAccess'],
        'user' => [
            'identityClass' => 'common\models\User',
            'enableAutoLogin' => true,
            'identityCookie' => ['name' => '_identity-backend', 'httpOnly' => true, 'secure' => $isHttps],
        ],
        'session' => [
            // this is the name of the session cookie used for login on the backend
            'name' => 'advanced-backend',
            'cookieParams' => ['httpOnly' => true, 'secure' => $isHttps],
        ],
        'log' => [
            'traceLevel' => YII_DEBUG ? 3 : 0,
            'targets' => [
                [
                    'class' => 'yii\log\FileTarget',
                    'levels' => ['error', 'warning'],
                ],
            ],
        ],
        'errorHandler' => [
            'errorAction' => 'site/error',
        ],
        'urlManager' => [
            'enablePrettyUrl' => true,
            'showScriptName' => false,
            'rules' => [
                'OPTIONS api/auth/<action:\w+>' => 'api-auth/options',
                'api/docs' => 'api-docs/index',
                'api/docs/openapi' => 'api-docs/spec',
                'POST api/auth/login' => 'api-auth/login',
                'POST api/auth/me' => 'api-auth/me',
                'POST api/auth/social/login' => 'api-auth/social-login',
                'POST api/auth/social/link' => 'api-auth/social-link',
                'POST api/auth/social/links' => 'api-auth/social-links',
                'POST api/auth/social/unlink' => 'api-auth/social-unlink',
                'POST api/auth/logout' => 'api-auth/logout',
            ],
        ],
    ],
    'params' => $params,
];
