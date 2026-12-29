<?php

declare(strict_types=1);

use yii\db\Migration;

class m261229_190000_add_media_hash extends Migration
{
    public function safeUp(): void
    {
        $this->addColumn('{{%file}}', 'media_hash', $this->char(64));
        $this->createIndex('idx_media_hash', '{{%file}}', 'media_hash');
        $this->createIndex('idx_media_size', '{{%file}}', 'file_size');
    }

    public function safeDown(): void
    {
        $this->dropIndex('idx_media_size', '{{%file}}');
        $this->dropIndex('idx_media_hash', '{{%file}}');
        $this->dropColumn('{{%file}}', 'media_hash');
    }
}
