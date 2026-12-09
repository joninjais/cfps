<?php

namespace backend\components;

use backend\models\ApiToken;
use frontend\models\User;
use yii\filters\auth\AuthMethod;

/** Bearer authentication against the api_token table. */
class ApiTokenAuth extends AuthMethod
{
    public function authenticate($user, $request, $response)
    {
        if (!preg_match('/^Bearer\s+(.+)$/', (string)$request->getHeaders()->get('Authorization'), $m)) {
            return null;
        }
        $token = ApiToken::findValid($m[1]);
        $identity = $token ? User::findIdentity($token->userid) : null;
        if ($identity === null) {
            $this->handleFailure($response);
        }
        $user->setIdentity($identity);
        return $identity;
    }
}
