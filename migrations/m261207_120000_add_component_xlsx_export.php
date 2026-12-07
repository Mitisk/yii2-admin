<?php

declare(strict_types=1);

use yii\db\Migration;

class m261207_120000_add_component_xlsx_export extends Migration
{
    public function safeUp(): void
    {
        $this->addColumn('{{%admin_model}}', 'can_export', $this->boolean()->notNull()->defaultValue(false));
    }

    public function safeDown(): void
    {
        $this->dropColumn('{{%admin_model}}', 'can_export');
    }
}
