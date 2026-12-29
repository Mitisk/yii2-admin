<?php

declare(strict_types=1);

use yii\db\Migration;

class m261229_230000_add_media_trash extends Migration
{
    private const MODEL = 'Mitisk\Yii2Admin\models\File';
    private const TASK = 'Очистка корзины медиабиблиотеки';

    public function safeUp(): void
    {
        $this->addColumn('{{%file}}', 'media_trashed_at', $this->bigInteger()->null());
        $this->addColumn('{{%file}}', 'media_trash_storage', $this->string(64)->null());
        $this->createIndex('idx_file_media_trash', '{{%file}}', ['media_trashed_at', 'id']);
        $this->createTable('{{%admin_media_purge}}', [
            'file_id' => $this->bigInteger()->notNull(),
            'storage_type' => $this->string(20)->notNull(),
            'storage_key' => $this->string(64)->notNull(),
            'path' => $this->string(1000)->notNull(),
            'PRIMARY KEY ([[file_id]])',
        ]);
        $this->insert('{{%settings}}', [
            'model_name' => self::MODEL, 'attribute' => 'trash_days', 'type' => 'integer',
            'value' => '30', 'label' => 'Срок хранения, дней', 'updated_at' => time(),
        ]);
        $this->insert('{{%admin_cron_task}}', [
            'name' => self::TASK, 'command' => 'admin/media/purge', 'schedule' => '17 3 * * *',
            'enabled' => 1, 'log_mode' => 'failures', 'created_at' => time(), 'updated_at' => time(),
        ]);
    }

    public function safeDown(): void
    {
        if ((new \yii\db\Query())->from('{{%admin_media_purge}}')->exists()) {
            throw new \RuntimeException('Завершите удаление файлов командой php yii admin/media/purge перед откатом.');
        }
        $this->delete('{{%admin_cron_task}}', ['name' => self::TASK, 'command' => 'admin/media/purge']);
        $this->delete('{{%settings}}', ['model_name' => self::MODEL, 'attribute' => 'trash_days']);
        $this->dropTable('{{%admin_media_purge}}');
        $this->dropIndex('idx_file_media_trash', '{{%file}}');
        $this->dropColumn('{{%file}}', 'media_trash_storage');
        $this->dropColumn('{{%file}}', 'media_trashed_at');
    }
}
