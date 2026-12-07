<?php

use Mitisk\Yii2Admin\components\SelfUpdateService;

return [
    SelfUpdateService::STATUS_IDLE => ['Ожидание запуска', 'neutral', ''],
    SelfUpdateService::STATUS_STARTING => ['Запуск', 'active', 'Подключаюсь к фоновому процессу.'],
    SelfUpdateService::STATUS_RUNNING => ['Выполняется', 'active', 'Ход операции виден в журнале.'],
    SelfUpdateService::STATUS_FINISHED => ['Завершено', 'success', 'Операция завершена.'],
    SelfUpdateService::STATUS_FAILED => ['Ошибка', 'danger', 'Подробности в журнале операции.'],
];
