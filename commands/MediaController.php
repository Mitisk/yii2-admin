<?php

declare(strict_types=1);

namespace Mitisk\Yii2Admin\commands;

use Mitisk\Yii2Admin\components\MediaTrash;
use yii\console\Controller;
use yii\console\ExitCode;

final class MediaController extends Controller
{
    public bool $dryRun = false;

    public function options($actionID): array
    {
        return array_merge(parent::options($actionID), ['dryRun']);
    }

    /** Очистить просроченные файлы корзины. С --dryRun=1 только показывает количество. */
    public function actionPurge(): int
    {
        $result = MediaTrash::expire($this->dryRun);
        $this->stdout(($this->dryRun ? 'К удалению — ' : 'Удалено из корзины — ') . $result['done']
            . ', пропущено — ' . $result['skipped'] . ', ошибок хранилища — ' . $result['failed'] . "\n");
        return $result['failed'] ? ExitCode::UNSPECIFIED_ERROR : ExitCode::OK;
    }
}
