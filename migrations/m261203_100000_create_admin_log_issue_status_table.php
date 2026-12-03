<?php

declare(strict_types=1);

use yii\db\Migration;

class m261203_100000_create_admin_log_issue_status_table extends Migration
{
    public function safeUp(): void
    {
        $this->createTable('{{%admin_log_issue_status}}', [
            'id' => $this->char(64)->notNull(),
            'status' => $this->string(16)->notNull(),
            'last_at' => $this->integer()->notNull(),
            'last_count' => $this->integer()->notNull(),
            'PRIMARY KEY ([[id]])',
        ]);
    }

    public function safeDown(): void
    {
        $this->dropTable('{{%admin_log_issue_status}}');
    }
}
