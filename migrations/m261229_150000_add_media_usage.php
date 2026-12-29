<?php

declare(strict_types=1);

use yii\db\Migration;

class m261229_150000_add_media_usage extends Migration
{
    public function safeUp(): void
    {
        $this->addColumn('{{%file}}', 'media_restricted', $this->boolean()->notNull()->defaultValue(false));
        $this->createTable('{{%admin_media_usage}}', [
            'file_id' => $this->bigInteger()->unsigned()->notNull(),
            'class_name' => $this->string(255)->notNull(),
            'item_id' => $this->bigInteger()->notNull(),
            'field_name' => $this->string(255)->notNull(),
            'position' => $this->integer()->notNull(),
            'PRIMARY KEY ([[class_name]], [[item_id]], [[field_name]], [[file_id]])',
        ]);
        $this->createIndex('idx_media_usage_file', '{{%admin_media_usage}}', 'file_id');
        $this->addForeignKey('fk_media_usage_file', '{{%admin_media_usage}}', 'file_id', '{{%file}}', 'id', 'RESTRICT');
    }

    public function safeDown(): void
    {
        $this->dropTable('{{%admin_media_usage}}');
        $this->dropColumn('{{%file}}', 'media_restricted');
    }
}
