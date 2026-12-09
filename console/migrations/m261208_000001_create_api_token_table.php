<?php

use yii\db\Migration;

/**
 * Bearer tokens for the REST login API (backend/api-auth). Only the SHA-256 hash is stored.
 */
class m261208_000001_create_api_token_table extends Migration
{
    public function safeUp()
    {
        $this->createTable('{{%api_token}}', [
            'id'         => $this->primaryKey(),
            'userid'     => $this->integer()->notNull(),
            'token_hash' => $this->string(64)->notNull()->unique(),
            'ip_address' => $this->string(45)->defaultValue(null),
            'user_agent' => $this->string(255)->defaultValue(null),
            'created_at' => $this->integer()->unsigned()->notNull(),
            'expires_at' => $this->integer()->unsigned()->notNull(),
        ]);
        $this->createIndex('idx_api_token_userid', '{{%api_token}}', 'userid');
        $this->createIndex('idx_api_token_expires_at', '{{%api_token}}', 'expires_at');
    }

    public function safeDown()
    {
        $this->dropTable('{{%api_token}}');
    }
}
