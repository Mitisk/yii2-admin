<?php

declare(strict_types=1);

use yii\db\Migration;

class m261229_170000_add_media_original extends Migration
{
    public function safeUp(): void
    {
        $this->addColumn('{{%file}}', 'media_original_id', $this->bigInteger()->unsigned());
        $this->createIndex('idx_media_original', '{{%file}}', 'media_original_id');
        $this->addForeignKey('fk_media_original', '{{%file}}', 'media_original_id', '{{%file}}', 'id', 'RESTRICT');
    }

    public function safeDown(): void
    {
        $this->dropForeignKey('fk_media_original', '{{%file}}');
        $this->dropIndex('idx_media_original', '{{%file}}');
        $this->dropColumn('{{%file}}', 'media_original_id');
    }
}
