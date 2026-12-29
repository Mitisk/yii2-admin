<?php

declare(strict_types=1);

namespace Mitisk\Yii2Admin\core\components;

use Mitisk\Yii2Admin\components\AuditService;
use Mitisk\Yii2Admin\components\MediaUsage;
use Mitisk\Yii2Admin\core\models\AdminModel;
use Yii;

/** Одна запись вместе с полями формы, связями и журналом. */
final class RecordWriter
{
    public static function save(AdminModel $model, array $post): bool
    {
        $record = $model->getModel();
        // Идентификатор файла устанавливает FileField после проверки доступа к выбранному файлу.
        $form = $record->formName();
        foreach (json_decode($model->component->data ?? '[]', true) ?: [] as $input) {
            if (($input['type'] ?? null) === 'file' && isset($input['name'])) {
                if ($form === '') {
                    unset($post[$input['name']]);
                } else {
                    if (isset($post['MediaSelection'][$input['name']])) {
                        $post[$form] ??= [];
                    }
                    if (is_array($post[$form] ?? null)) {
                        unset($post[$form][$input['name']]);
                    }
                }
            }
        }
        if (!$record->load($post)) {
            return false;
        }

        $new = $record->isNewRecord;
        $old = $record->getOldAttributes();
        $submitted = $record->getAttributes();
        $ok = self::write($model, static function () use ($model, $record, $new, $old, $post): bool {
            if (!$new && array_key_exists('_recordVersion', $post)
                && !RecordEditor::isCurrent($record, $post['_recordVersion'])) {
                $record->addError('', 'Запись уже изменена. Откройте актуальную версию и проверьте свои правки.');
                return false;
            }
            if (!$record->save() || !$model->afterSave() || $record->hasErrors()) {
                return false;
            }
            if ($new) {
                AuditService::log('create', $record);
            } else {
                $changed = [];
                foreach ($record->getAttributes() as $key => $value) {
                    if (!AuditService::sameValue($old[$key] ?? null, $value)) {
                        $changed[$key] = $old[$key] ?? null;
                    }
                }
                if ($changed) {
                    AuditService::log('update', $record, $changed);
                }
            }
            return true;
        });
        if (!$ok) {
            // После отката INSERT полученный id уже не существует.
            $record->setOldAttributes($new ? null : $old);
            $record->setAttributes($submitted, false);
        }
        return $ok;
    }

    public static function delete(AdminModel $model): bool
    {
        return self::write($model, static function () use ($model): bool {
            $record = $model->getModel();
            MediaUsage::forget($record);
            if (!$model->beforeDelete() || !$record->delete()) {
                return false;
            }
            AuditService::log('delete', $record);
            return true;
        });
    }

    private static function write(AdminModel $model, callable $operation): bool
    {
        $record = $model->getModel();
        $db = $record::getDb();
        $transaction = $db->beginTransaction();
        $files = $model->fileChanges = new FileChanges();
        $success = false;
        try {
            if (!$operation()) {
                return false;
            }
            $transaction->commit();
            $success = true;
        } catch (\Throwable $e) {
            Yii::error($e, __METHOD__);
            $record->addError('', 'Операцию не удалось завершить. Подробности в журнале ошибок.');
            return false;
        } finally {
            $model->fileChanges = null;
            if (!$success) {
                $transaction->rollBack();
                $files->discard();
            }
        }
        $files->finish($db);
        return true;
    }
}
