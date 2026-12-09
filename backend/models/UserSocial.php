<?php

namespace backend\models;

use yii\db\ActiveRecord;

/**
 * @property int $id
 * @property int $userid
 * @property string $provider
 * @property string $provider_uid
 * @property string|null $email
 * @property int $created_at
 */
class UserSocial extends ActiveRecord
{
    public static function tableName()
    {
        return '{{%user_social}}';
    }
}
