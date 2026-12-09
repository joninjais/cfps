<?php

use yii\db\Migration;

/**
 * Links a social identity (Google/Facebook OAuth) to an existing row in `user`.
 */
class m261208_000002_create_user_social_table extends Migration
{
    public function safeUp()
    {
        $this->createTable('{{%user_social}}', [
            'id'           => $this->primaryKey(),
            'userid'       => $this->integer()->notNull(),
            'provider'     => $this->string(30)->notNull(),
            'provider_uid' => $this->string(128)->notNull(),
            'email'        => $this->string(255)->defaultValue(null),
            'created_at'   => $this->integer()->unsigned()->notNull(),
        ]);
        $this->createIndex('ux_user_social_provider_uid', '{{%user_social}}', ['provider', 'provider_uid'], true);
        $this->createIndex('ux_user_social_user_provider', '{{%user_social}}', ['userid', 'provider'], true);
    }

    public function safeDown()
    {
        $this->dropTable('{{%user_social}}');
    }
}
