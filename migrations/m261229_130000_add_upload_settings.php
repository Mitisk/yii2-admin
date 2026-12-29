<?php

declare(strict_types=1);

use yii\db\Migration;
use yii\db\Query;

class m261229_130000_add_upload_settings extends Migration
{
    private const MODEL = 'Mitisk\Yii2Admin\models\File';
    private const ROWS = [
        'upload_extensions' => ['string', 'jpg,jpeg,png,webp,gif,pdf,mp3,mp4,webm,txt', 'Разрешённые расширения'],
        'upload_max_mb' => ['integer', '25', 'Размер файла, МиБ'],
        'upload_max_count' => ['integer', '20', 'Файлов за одну загрузку'],
        's3_access' => ['string', 'public', 'Доступ к новым файлам'],
        'ftp_public_url' => ['string', '', 'Публичный адрес файлов'],
    ];

    public function safeUp(): void
    {
        $this->addColumn('{{%file}}', 's3_private', $this->boolean()->notNull()->defaultValue(false));
        foreach (self::ROWS as $attribute => [$type, $value, $label]) {
            $key = ['model_name' => self::MODEL, 'attribute' => $attribute];
            if (!(new Query())->from('{{%settings}}')->where($key)->exists()) {
                $this->insert('{{%settings}}', $key + compact('type', 'value', 'label') + ['updated_at' => time()]);
            }
        }
    }

    public function safeDown(): void
    {
        $this->dropColumn('{{%file}}', 's3_private');
        foreach (self::ROWS as $attribute => [, , $label]) {
            $this->delete('{{%settings}}', ['model_name' => self::MODEL, 'attribute' => $attribute, 'label' => $label]);
        }
    }
}
