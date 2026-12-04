<?php

declare(strict_types=1);

use yii\db\Migration;

class m261204_120000_add_component_pagination extends Migration
{
    public function safeUp(): void
    {
        $this->addColumn('{{%admin_model}}', 'default_page_size', $this->smallInteger()->notNull()->defaultValue(20));
        $this->createTable('{{%admin_list_preference}}', [
            'user_id' => $this->integer()->notNull(),
            'component_id' => $this->integer()->notNull(),
            'page_size' => $this->smallInteger()->notNull(),
            'PRIMARY KEY ([[user_id]], [[component_id]])',
        ]);
    }

    public function safeDown(): void
    {
        $this->dropTable('{{%admin_list_preference}}');
        $this->dropColumn('{{%admin_model}}', 'default_page_size');
    }
}
