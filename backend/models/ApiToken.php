<?php

namespace backend\models;

use Yii;
use yii\db\ActiveRecord;
use frontend\models\User;

/**
 * @property int $id
 * @property int $userid
 * @property string $token_hash
 * @property int $expires_at
 */
class ApiToken extends ActiveRecord
{
    public const TTL = 14400; // same 4h lifetime as the web session

    public static function tableName()
    {
        return '{{%api_token}}';
    }

    /** Issues a token for the user; returns [plainToken, expiresAt]. */
    public static function issue(User $user): array
    {
        $plain = Yii::$app->security->generateRandomString(48);
        $now = time();
        $row = new self();
        $row->userid = $user->userid;
        $row->token_hash = hash('sha256', $plain);
        $request = Yii::$app->request;
        $web = $request instanceof \yii\web\Request;
        $row->ip_address = $web ? $request->userIP : null;
        $row->user_agent = $web ? mb_substr((string)$request->userAgent, 0, 255) : null;
        $row->created_at = $now;
        $row->expires_at = $now + self::TTL;
        if (!$row->save(false)) {
            throw new \yii\web\ServerErrorHttpException('ไม่สามารถสร้าง token ได้');
        }

        // occasional cleanup, bounded to limit lock time
        if (random_int(1, 50) === 1) {
            Yii::$app->db->createCommand(
                'DELETE FROM {{%api_token}} WHERE expires_at < :now LIMIT 1000',
                [':now' => $now]
            )->execute();
        }

        return [$plain, $row->expires_at];
    }

    public static function findValid(string $plain): ?self
    {
        if (strlen($plain) !== 48) {
            return null;
        }
        $hash = hash('sha256', $plain);
        $row = static::find()
            ->where(['token_hash' => $hash])
            ->andWhere(['>', 'expires_at', time()])
            ->one();
        return $row && hash_equals($row->token_hash, $hash) ? $row : null;
    }
}
