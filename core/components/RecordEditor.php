<?php

declare(strict_types=1);

namespace Mitisk\Yii2Admin\core\components;

use Mitisk\Yii2Admin\core\models\AdminModel;
use Mitisk\Yii2Admin\fields\Field;
use Yii;
use yii\db\ActiveRecord;
use yii\db\BaseActiveRecord;
use yii\web\BadRequestHttpException;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;

/** Временное состояние стандартной формы. Черновики не вызывают load(), save() и обработчики полей. */
final class RecordEditor
{
    private const DRAFTS = 'admin.record.drafts';
    private const SECRET = 'admin.record.secret';
    private string $key;

    public function __construct(private AdminModel $model)
    {
        $record = $model->getModel();
        $copy = $record->isNewRecord ? Yii::$app->request->get('copy') : null;
        $this->key = serialize([Yii::$app->user->id, $record::class, $record->getOldPrimaryKey(true),
            is_scalar($copy) ? (string)$copy : null]);
    }

    public static function version(BaseActiveRecord $record): string
    {
        $session = Yii::$app->session;
        if (!$session->has(self::SECRET)) {
            $session->set(self::SECRET, Yii::$app->security->generateRandomString());
        }
        $attributes = $record->getOldAttributes();
        ksort($attributes);
        return hash_hmac('sha256', serialize([$record::class, $attributes]), $session->get(self::SECRET));
    }

    /** Проверяем исходную строку внутри транзакции RecordWriter, включая правки в ту же секунду. */
    public static function isCurrent(BaseActiveRecord $record, mixed $version): bool
    {
        if (!is_string($version) || !hash_equals(self::version($record), $version)) {
            return false;
        }
        $query = $record::find()->andWhere($record->getOldPrimaryKey(true));
        if ($record instanceof ActiveRecord && in_array($record::getDb()->driverName, ['mysql', 'pgsql'], true)) {
            $command = $query->createCommand();
            $query = $record::findBySql($command->getSql() . ' FOR UPDATE', $command->params);
        }
        $current = $query->one();
        return $current && hash_equals(self::version($current), $version);
    }

    /** Повторно проверяем видимость полей и сценарий модели даже при чтении старого черновика. */
    public function fields(): array
    {
        $record = $this->model->getModel();
        $safe = array_diff($record->safeAttributes(), $record::primaryKey());
        $names = [];
        foreach (json_decode($this->model->component->data ?? '[]', true) ?: [] as $input) {
            $name = $input['name'] ?? '';
            if (!$name || !in_array($name, $safe, true) || !$record->hasAttribute($name)
                || preg_match('/password|passwd|secret|token|api_?key|auth_?key/i', $name)) {
                continue;
            }
            if ((new Field(['input' => $input, 'model' => $this->model]))->canReuseValue()) {
                $names[] = $name;
            }
        }
        return $names;
    }

    public function copyFrom(mixed $id): void
    {
        if (!$this->model->canView() || !$this->model->canUpdate() || !$this->model->canCreate()) {
            throw new ForbiddenHttpException('Недостаточно прав для дублирования.');
        }
        $record = $this->model->getModel();
        $original = is_string($id) || is_int($id) ? $record::findOne(['id' => $id]) : null;
        if (!$original) {
            throw new NotFoundHttpException('Запись не найдена.');
        }
        foreach ($this->fields() as $name) {
            if (is_scalar($original->$name)) {
                $record->$name = $original->$name;
            }
        }
    }

    public function readDraft(): array
    {
        $drafts = Yii::$app->session->get(self::DRAFTS, []);
        $values = $drafts[$this->key]['values'] ?? [];
        return $values ? array_intersect_key($values, array_flip($this->fields())) : [];
    }

    public function draftOutdated(?string $version): bool
    {
        $drafts = Yii::$app->session->get(self::DRAFTS, []);
        return $version !== null && ($drafts[$this->key]['version'] ?? null) !== $version;
    }

    public function storeDraft(mixed $json): void
    {
        if (!is_string($json) || strlen($json) > 65536 || !is_array($values = json_decode($json, true, 4))) {
            throw new BadRequestHttpException('Некорректный черновик или превышен лимит 64 КБ.');
        }
        $values = array_intersect_key(array_filter($values, 'is_string'), array_flip($this->fields()));
        $drafts = Yii::$app->session->get(self::DRAFTS, []);
        unset($drafts[$this->key]);
        if ($values) {
            $version = Yii::$app->request->post('_recordVersion');
            $drafts[$this->key] = [
                'values' => $values,
                'version' => is_string($version) && strlen($version) === 64 ? $version : null,
            ];
        }
        Yii::$app->session->set(self::DRAFTS, array_slice($drafts, -10, null, true));
    }

    public function clearDraft(): void
    {
        $drafts = Yii::$app->session->get(self::DRAFTS, []);
        if (isset($drafts[$this->key])) {
            unset($drafts[$this->key]);
            Yii::$app->session->set(self::DRAFTS, $drafts);
        }
    }
}
