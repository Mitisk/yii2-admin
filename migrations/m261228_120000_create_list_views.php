<?php

declare(strict_types=1);

use yii\db\Migration;

class m261228_120000_create_list_views extends Migration
{
    public function safeUp(): void
    {
        $this->createTable('{{%admin_list_view}}', [
            'id' => $this->primaryKey(),
            'component_id' => $this->integer()->notNull(),
            'owner_id' => $this->integer()->notNull(),
            'name' => $this->string(80)->notNull(),
            'shared' => $this->boolean()->notNull()->defaultValue(false),
            'filters' => $this->text()->notNull(),
            'layout' => $this->text()->notNull(),
        ]);
        $this->createIndex('idx_list_view_component', '{{%admin_list_view}}', ['component_id', 'owner_id', 'shared']);
        $this->createTable('{{%admin_list_state}}', [
            'user_id' => $this->integer()->notNull(),
            'component_id' => $this->integer()->notNull(),
            'preset_id' => $this->integer()->notNull()->defaultValue(0),
            'default_id' => $this->integer()->notNull()->defaultValue(0),
            'layout' => $this->text(),
            'PRIMARY KEY ([[user_id]], [[component_id]], [[preset_id]])',
        ]);
        $this->addColumn('{{%admin_widget_component}}', 'preset_id', $this->integer()->null());
    }

    public function safeDown(): void
    {
        $this->dropColumn('{{%admin_widget_component}}', 'preset_id');
        $this->dropTable('{{%admin_list_state}}');
        $this->dropTable('{{%admin_list_view}}');
    }
}
