<?php

declare(strict_types=1);

namespace Mitisk\Yii2Admin\tests\unit\components;

use Mitisk\Yii2Admin\models\AdminModel;
use Mitisk\Yii2Admin\tests\TestCase;
use Yii;

final class InternalComponentsTest extends TestCase
{
    public function testInternalTablesStayHiddenAfterDiscovery(): void
    {
        $this->loginAs(self::ADMIN_ID);
        $tables = [
            'admin_cron_log', 'admin_cron_task', 'admin_log_issue_status',
            'admin_list_preference', 'admin_list_state', 'admin_list_view',
            'admin_media_folder', 'admin_media_usage', 'admin_media_purge',
        ];
        for ($i = 0; $i < 2; ++$i) {
            $html = $this->runAction('admin/components/index');
            foreach ($tables as $table) {
                self::assertStringNotContainsString('>' . $table . '</div>', $html);
            }
            self::assertSame(count($tables), (int)AdminModel::find()->where(['table_name' => $tables, 'view' => 0])->count());
            self::assertStringContainsString('>user</div>', $html);
        }
    }

    public function testMigrationLeavesConfiguredAndPreviouslyHiddenModelsAlone(): void
    {
        require_once Yii::getAlias('@Mitisk/Yii2Admin/migrations/m261229_235000_hide_internal_components.php');
        $migration = new \m261229_235000_hide_internal_components(['compact' => true]);
        $migration->safeDown();
        AdminModel::deleteAll(['table_name' => ['admin_cron_log', 'admin_cron_task', 'admin_list_view', 'admin_media_usage']]);
        foreach (['admin_cron_log', 'admin_cron_task', 'admin_list_view'] as $name) {
            $model = new AdminModel(['name' => $name, 'table_name' => $name, 'view' => (int)($name !== 'admin_list_view')]);
            if ($name === 'admin_cron_task') $model->alias = 'project-tasks';
            $model->save(false);
        }
        $migration->safeUp();
        $visible = static fn(string $table) => AdminModel::find()->where(['table_name' => $table, 'view' => 1])->exists();
        self::assertFalse($visible('admin_cron_log'));
        self::assertTrue($visible('admin_cron_task'));
        self::assertFalse($visible('admin_list_view'));
        self::assertNotNull(AdminModel::findOne(['table_name' => 'admin_media_usage', 'view' => 0]));

        $migration->safeDown();
        self::assertTrue($visible('admin_cron_log'));
        self::assertTrue($visible('admin_cron_task'));
        self::assertNotNull(AdminModel::findOne(['table_name' => 'admin_list_view', 'view' => 0]));
        self::assertNull(AdminModel::findOne(['table_name' => 'admin_media_usage']));
    }
}
