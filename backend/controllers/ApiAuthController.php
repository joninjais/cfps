<?php

namespace backend\controllers;

use Yii;
use backend\models\ApiToken;
use frontend\models\LoginHistory;
use frontend\models\User;
use yii\filters\Cors;
use backend\components\ApiTokenAuth;
use backend\components\OAuthVerifier;
use backend\models\UserSocial;
use yii\rest\Controller;
use yii\web\ForbiddenHttpException;
use yii\web\UnauthorizedHttpException;
use yii\web\TooManyRequestsHttpException;

/**
 * JSON login API usable by Next.js. Shares the `user` table, password rules,
 * approval checks and login history with the legacy session login.
 *
 * POST /api/auth/login   {username, password}  -> {token, expires_at, user}
 * POST /api/auth/me     (Authorization: Bearer <token>)
 * POST /api/auth/logout  (Authorization: Bearer <token>)
 * POST /api/auth/social/login {provider, code, redirect_uri, code_verifier}
 * POST /api/auth/social/links, /api/auth/social/unlink {provider}  (Authorization: Bearer <token>)
 * POST /api/auth/social/link  {provider, code, redirect_uri, code_verifier}  (Authorization: Bearer <token>)
 */
class ApiAuthController extends Controller
{
    /** @var ApiToken|null */
    private $token;

    public function behaviors()
    {
        $behaviors = parent::behaviors();
        unset($behaviors['authenticator']);

        $behaviors['corsFilter'] = [
            'class' => Cors::class,
            'cors' => [
                'Origin' => Yii::$app->params['apiCorsOrigins'] ?? [],
                'Access-Control-Request-Method' => ['POST', 'OPTIONS'],
                'Access-Control-Request-Headers' => ['Authorization', 'Content-Type'],
                'Access-Control-Max-Age' => 86400,
            ],
        ];
        $behaviors['authenticator'] = [
            'class' => ApiTokenAuth::class,
            'except' => ['login', 'social-login', 'options'],
        ];
        // CORS must run before auth so preflight requests succeed
        $behaviors = ['corsFilter' => $behaviors['corsFilter']] + $behaviors;

        return $behaviors;
    }

    public function beforeAction($action)
    {
        Yii::$app->errorHandler->errorAction = null; // JSON errors instead of the HTML error page
        Yii::$app->user->enableSession = false;
        Yii::$app->user->identityClass = User::class;
        Yii::$app->request->enableCsrfValidation = false;
        Yii::$app->response->headers->set('Cache-Control', 'no-store, private');
        return parent::beforeAction($action);
    }

    protected function verbs()
    {
        return [
            'login' => ['POST', 'OPTIONS'],
            'me' => ['POST', 'OPTIONS'],
            'logout' => ['POST', 'OPTIONS'],
            'social-login' => ['POST', 'OPTIONS'],
            'social-link' => ['POST', 'OPTIONS'],
            'social-links' => ['POST', 'OPTIONS'],
            'social-unlink' => ['POST', 'OPTIONS'],
        ];
    }

    public function actionOptions()
    {
        return null;
    }

    public function actionLogin()
    {
        $username = trim((string)Yii::$app->request->post('username', ''));
        $password = (string)Yii::$app->request->post('password', '');
        if ($username === '' || $password === '') {
            Yii::$app->response->statusCode = 422;
            return ['message' => 'กรุณากรอกชื่อผู้ใช้และรหัสผ่าน'];
        }

        // 5 failures in 5 minutes per IP = lockout (same rule as web login)
        $cacheKey = 'login_fail:' . Yii::$app->request->userIP;
        $fails = Yii::$app->cache->get($cacheKey) ?: 0;
        if ($fails >= 5) {
            throw new TooManyRequestsHttpException('พยายามเข้าสู่ระบบผิดเกินกำหนด กรุณารอ 5 นาทีแล้วลองใหม่');
        }

        $user = User::findByUsername($username);
        if (!$user || !$user->validatePassword($password)) {
            Yii::$app->cache->set($cacheKey, $fails + 1, 300);
            LoginHistory::record($username, null, 'failed', 'invalid_credentials');
            throw new UnauthorizedHttpException('ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง');
        }
        Yii::$app->cache->delete($cacheKey);

        return $this->issueLogin($user);
    }

    /**
     * Login with an OAuth authorization code (Google/Facebook). The social identity must be
     * linked first with social-link, so a matching e-mail alone never grants access.
     */
    public function actionSocialLogin()
    {
        $this->assertNotLockedOut();
        $identity = $this->socialIdentity();
        $provider = $identity['provider'];

        $link = UserSocial::findOne(['provider' => $provider, 'provider_uid' => $identity['uid']]);
        $user = $link ? User::findOne(['userid' => $link->userid, 'is_deleted' => User::NOT_DELETED]) : null;
        if (!$user) {
            $this->recordFailure();
            LoginHistory::record((string)($identity['email'] ?? $provider), null, 'failed', 'social_not_linked');
            throw new ForbiddenHttpException('บัญชีโซเชียลนี้ยังไม่ได้เชื่อมกับผู้ใช้ในระบบ กรุณาเข้าสู่ระบบด้วยรหัสผ่านแล้วเชื่อมบัญชีก่อน');
        }

        return $this->issueLogin($user);
    }

    /** Links the verified social identity to the user of the Bearer token. */
    public function actionSocialLink()
    {
        $identity = $this->socialIdentity();
        $provider = $identity['provider'];

        $userid = (int)Yii::$app->user->id;
        $existing = UserSocial::findOne(['provider' => $provider, 'provider_uid' => $identity['uid']]);
        if ($existing && (int)$existing->userid !== $userid) {
            throw new \yii\web\ConflictHttpException('บัญชีโซเชียลนี้ถูกเชื่อมกับผู้ใช้อื่นแล้ว');
        }
        $link = $existing ?: UserSocial::findOne(['userid' => $userid, 'provider' => $provider]) ?: new UserSocial();
        $link->userid = $userid;
        $link->provider = $provider;
        $link->provider_uid = $identity['uid'];
        $link->email = $identity['email'];
        $link->created_at = $link->created_at ?: time();
        $link->save(false);

        return ['success' => true, 'provider' => $provider];
    }

    /** Social accounts linked to the current user, and which providers are configured. */
    public function actionSocialLinks()
    {
        $linked = [];
        foreach (UserSocial::findAll(['userid' => Yii::$app->user->id]) as $l) {
            $linked[$l->provider] = $l->email;
        }
        $providers = [];
        foreach (['google', 'facebook'] as $p) {
            $providers[$p] = [
                'enabled' => OAuthVerifier::config($p) !== null,
                'linked' => array_key_exists($p, $linked),
                'email' => $linked[$p] ?? null,
            ];
        }
        return ['providers' => $providers];
    }

    public function actionSocialUnlink()
    {
        $provider = (string)Yii::$app->request->post('provider', '');
        UserSocial::deleteAll(['userid' => Yii::$app->user->id, 'provider' => $provider]);
        return ['success' => true];
    }

    private function socialIdentity(): array
    {
        $r = Yii::$app->request;
        return OAuthVerifier::identify(
            (string)$r->post('provider', ''),
            (string)$r->post('code', ''),
            (string)$r->post('redirect_uri', ''),
            $r->post('code_verifier')
        );
    }

    private function assertNotLockedOut(): void
    {
        // 5 failures in 5 minutes per IP = lockout (same rule as web login)
        if ((Yii::$app->cache->get('login_fail:' . Yii::$app->request->userIP) ?: 0) >= 5) {
            throw new TooManyRequestsHttpException('พยายามเข้าสู่ระบบผิดเกินกำหนด กรุณารอ 5 นาทีแล้วลองใหม่');
        }
    }

    private function recordFailure(): void
    {
        $key = 'login_fail:' . Yii::$app->request->userIP;
        Yii::$app->cache->set($key, (Yii::$app->cache->get($key) ?: 0) + 1, 300);
    }

    /** Approval + RBAC gate, then issues the token. Shared by password and social login. */
    private function issueLogin(User $user): array
    {
        if ($user->approval_status !== User::APPROVAL_APPROVED) {
            $pending = $user->approval_status === User::APPROVAL_PENDING;
            LoginHistory::record($user->user, $user->hoscode, 'failed', $pending ? 'approval_pending' : 'account_not_approved');
            throw new ForbiddenHttpException($pending
                ? 'บัญชีของท่านอยู่ระหว่างรออนุมัติจาก สสจ.'
                : 'บัญชีนี้ยังไม่ได้รับอนุมัติ กรุณาติดต่อผู้ดูแลระบบ');
        }

        // Same RBAC gate as the web login
        Yii::$app->user->setIdentity($user);
        try {
            Yii::$app->facilityAccess->requireAnyRole(['provincialAdmin', 'userManager', 'hospitalStaff', 'pcuStaff']);
            Yii::$app->facilityAccess->requirePermission('accessApplication');
            Yii::$app->facilityAccess->requireFacilityRoleMatches();
        } catch (ForbiddenHttpException $e) {
            throw new ForbiddenHttpException('บัญชีนี้ยังไม่ได้รับการกำหนดสิทธิ์ กรุณาติดต่อผู้ดูแลระบบ');
        }

        [$plain, $expiresAt] = ApiToken::issue($user);
        LoginHistory::record($user->user, $user->hoscode, 'success');

        return [
            'token' => $plain,
            'token_type' => 'Bearer',
            'expires_at' => $expiresAt,
            'user' => $this->userData($user),
        ];
    }

    public function actionMe()
    {
        return ['user' => $this->userData(Yii::$app->user->identity)];
    }

    public function actionLogout()
    {
        $token = ApiToken::findValid($this->bearer());
        if ($token) {
            $token->delete();
        }
        return ['success' => true];
    }

    private function bearer(): string
    {
        $h = Yii::$app->request->getHeaders()->get('Authorization', '');
        return preg_match('/^Bearer\s+(.*?)$/', (string)$h, $m) ? $m[1] : '';
    }

    private function userData(User $u): array
    {
        $hosname = (new \yii\db\Query())->select('hosname')->from('chospital2')
            ->where(['hospcode' => $u->hoscode])->scalar();
        return [
            'id' => (int)$u->userid,
            'username' => $u->user,
            'fname' => $u->fname,
            'lname' => $u->lname,
            'fullname' => trim($u->fname . ' ' . $u->lname) ?: (string)$hosname,
            'hoscode' => $u->hoscode,
            'orgname' => $hosname ?: $u->orgname,
            'must_change_password' => (bool)$u->must_change_password,
        ];
    }
}
