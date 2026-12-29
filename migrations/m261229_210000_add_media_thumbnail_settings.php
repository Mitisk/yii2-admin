<?php

declare(strict_types=1);

use yii\db\Migration;
use yii\db\Query;

class m261229_210000_add_media_thumbnail_settings extends Migration
{
    private const MODEL = 'Mitisk\Yii2Admin\models\File';
    private const ROWS = [
        'thumbnail_mode' => ['string', 'off', 'Создание миниатюр'],
        'thumbnail_size' => ['integer', '384', 'Длинная сторона, пикс.'],
        'thumbnail_quality' => ['integer', '80', 'Качество WebP, %'],
    ];

    public function safeUp(): void
    {
        foreach (self::ROWS as $attribute => [$type, $value, $label]) {
            $key = ['model_name' => self::MODEL, 'attribute' => $attribute];
            if (!(new Query())->from('{{%settings}}')->where($key)->exists()) {
                $this->insert('{{%settings}}', $key + compact('type', 'value', 'label') + ['updated_at' => time()]);
            }
        }
    }

    public function safeDown(): void
    {
        foreach (self::ROWS as $attribute => [, , $label]) {
            $this->delete('{{%settings}}', ['model_name' => self::MODEL, 'attribute' => $attribute, 'label' => $label]);
        }
    }
}
