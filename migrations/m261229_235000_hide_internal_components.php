<?php

declare(strict_types=1);

use yii\db\Migration;
use yii\db\Query;

/** Убирает из автосписка служебные таблицы планировщика, журнала, списков и медиабиблиотеки. */
class m261229_235000_hide_internal_components extends Migration
{
    private const TABLES = [
        'admin_cron_log', 'admin_cron_task', 'admin_log_issue_status',
        'admin_list_preference', 'admin_list_state', 'admin_list_view',
        'admin_media_folder', 'admin_media_usage', 'admin_media_purge',
    ];

    private const REGISTRY = '{{%admin_model}}';
    private const BACKUP = ['model_name' => 'HIDDEN', 'attribute' => 'm261229_235000_components'];

    public function safeUp(): void
    {
        $changes = [];
        foreach (self::TABLES as $name) {
            $table = $this->db->schema->getRawTableName('{{%' . $name . '}}');
            $row = (new Query())->from(self::REGISTRY)->where(['table_name' => $table])->one($this->db);
            if (!$row) {
                // На новой установке резервируем имя до первого открытия списка компонентов.
                $this->insert(self::REGISTRY, ['name' => $table, 'table_name' => $table, 'view' => 0]);
                $changes[$table] = ['id' => $this->db->getLastInsertID(), 'created' => true];
            } elseif ((int)$row['view'] === 1 && $this->isAutomatic($row)) {
                $this->update(self::REGISTRY, ['view' => 0], ['id' => $row['id']]);
                $changes[$table] = ['id' => $row['id'], 'created' => false];
            }
        }
        // При откате не показываем ранее скрытые записи.
        if ($changes) {
            $this->insert('{{%settings}}', self::BACKUP + [
                'type' => 'json', 'value' => json_encode($changes, JSON_THROW_ON_ERROR), 'updated_at' => time(),
            ]);
        }
    }

    private function isAutomatic(array $row): bool
    {
        return $row['name'] === $row['table_name'] && !$row['alias'] && !$row['model_class']
            && !$row['in_menu'] && !$row['admin_label'] && !$row['list'] && !$row['data'] && !$row['links'];
    }

    public function safeDown(): void
    {
        $backup = (new Query())->from('{{%settings}}')->select('value')->where(self::BACKUP)->scalar($this->db);
        if (!$backup) return;
        $changes = json_decode($backup, true, 512, JSON_THROW_ON_ERROR);
        foreach (self::TABLES as $name) {
            $table = $this->db->schema->getRawTableName('{{%' . $name . '}}');
            if (!isset($changes[$table])) continue;
            $where = ['id' => $changes[$table]['id'], 'table_name' => $table, 'view' => 0];
            $row = (new Query())->from(self::REGISTRY)->where($where)->one($this->db);
            if (!$row || !$this->isAutomatic($row)) continue;
            if ($changes[$table]['created']) {
                $this->delete(self::REGISTRY, $where);
            } else {
                $this->update(self::REGISTRY, ['view' => 1], $where);
            }
        }
        $this->delete('{{%settings}}', self::BACKUP);
    }
}
