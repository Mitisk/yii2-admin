<?php

declare(strict_types=1);

use yii\db\Migration;

class m261228_100000_add_component_search_fields extends Migration
{
    public function safeUp(): void
    {
        $this->addColumn('{{%admin_model}}', 'search_fields', $this->text()->null());
    }

    public function safeDown(): void
    {
        $this->dropColumn('{{%admin_model}}', 'search_fields');
    }
}
