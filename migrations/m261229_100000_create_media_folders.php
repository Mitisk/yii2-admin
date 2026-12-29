<?php

declare(strict_types=1);

use yii\db\Migration;

class m261229_100000_create_media_folders extends Migration
{
    private const PERMISSIONS = [
        'viewMedia' => 'Просматривать медиабиблиотеку',
        'manageMedia' => 'Загружать файлы и управлять папками медиабиблиотеки',
    ];

    public function safeUp(): void
    {
        $this->createTable('{{%admin_media_folder}}', [
            'id' => $this->primaryKey(),
            'name' => $this->string(80)->notNull()->unique(),
        ]);
        $this->addColumn('{{%file}}', 'media_folder_id', $this->integer()->null());
        $this->createIndex('idx_file_media_folder', '{{%file}}', ['media_folder_id', 'uploaded_at']);
        $this->createIndex('idx_file_media_date', '{{%file}}', 'uploaded_at');
        $this->addForeignKey('fk_file_media_folder', '{{%file}}', 'media_folder_id',
            '{{%admin_media_folder}}', 'id', 'SET NULL');

        $auth = Yii::$app->authManager;
        foreach (self::PERMISSIONS as $name => $description) {
            if (!$auth->getPermission($name)) {
                $permission = $auth->createPermission($name);
                $permission->description = $description;
                $auth->add($permission);
            }
        }
    }

    public function safeDown(): void
    {
        $auth = Yii::$app->authManager;
        foreach (self::PERMISSIONS as $name => $description) {
            $permission = $auth->getPermission($name);
            if ($permission && $permission->description === $description) {
                $auth->remove($permission);
            }
        }
        $this->dropForeignKey('fk_file_media_folder', '{{%file}}');
        $this->dropIndex('idx_file_media_date', '{{%file}}');
        $this->dropIndex('idx_file_media_folder', '{{%file}}');
        $this->dropColumn('{{%file}}', 'media_folder_id');
        $this->dropTable('{{%admin_media_folder}}');
    }
}
