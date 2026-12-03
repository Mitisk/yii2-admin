<?php
declare(strict_types=1);

namespace Mitisk\Yii2Admin\controllers;

use Mitisk\Yii2Admin\components\BaseController;
use Mitisk\Yii2Admin\components\SeoManager;
use Mitisk\Yii2Admin\models\SeoRule;
use Yii;
use yii\filters\AccessControl;
use yii\filters\VerbFilter;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/**
 * Контроллер управления SEO-правилами.
 */
class SeoRuleController extends BaseController
{
    /**
     * {@inheritdoc}
     */
    public function behaviors(): array
    {
        return [
            'access' => [
                'class' => AccessControl::class,
                'rules' => [
                    [
                        'allow' => true,
                        'roles' => ['superAdminRole', 'admin'],
                    ],
                ],
            ],
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => [
                    'delete' => ['post'],
                    'toggle' => ['post'],
                ],
            ],
        ];
    }

    /**
     * Список SEO-правил.
     */
    public function actionIndex(): string
    {
        $request = Yii::$app->request;
        $searchModel = new SeoRule();
        $dataProvider = $searchModel->search($request->queryParams);
        $inspect = $request->get('inspect', '');
        $inspectInput = is_string($inspect) ? trim($inspect) : '';
        $url = $inspectInput === '' ? null : $this->inspectionUrl($inspectInput);
        $hasInspection = !is_string($inspect) || $inspectInput !== '';
        $matches = $url === null ? [] : (new SeoManager())->matchingRules($url, 7);

        return $this->render('index', [
            'searchModel' => $searchModel,
            'dataProvider' => $dataProvider,
            'inspectInput' => $inspectInput,
            'inspectUrl' => $url,
            'hasInspection' => $hasInspection,
            'matches' => array_slice($matches, 0, 6),
            'hasMoreMatches' => count($matches) > 6,
        ]);
    }

    /** Приводит введённый адрес к path и query, как в Request::$url. */
    private function inspectionUrl(string $input): ?string
    {
        if (strlen($input) > 2048 || preg_match('/[\x00-\x20\x7f]/', $input)) {
            return null;
        }
        $parts = parse_url($input);
        if ($parts === false) {
            return null;
        }
        $scheme = strtolower($parts['scheme'] ?? '');
        if ($scheme !== '') {
            if (!in_array($scheme, ['http', 'https'], true) || empty($parts['host'])) {
                return null;
            }
        } elseif (!str_starts_with($input, '/') || str_starts_with($input, '//')) {
            return null;
        }
        $path = $parts['path'] ?? '/';
        return $path . (isset($parts['query']) ? '?' . $parts['query'] : '');
    }

    /**
     * Создание нового правила.
     *
     * GET-параметр `pattern` предзаполняет паттерн: так Admin Bar открывает
     * форму «Создать правило для этой страницы».
     */
    public function actionCreate(): string|Response
    {
        $model = new SeoRule();
        $model->loadDefaultValues();

        $pattern = Yii::$app->request->get('pattern');
        if (is_string($pattern) && !Yii::$app->request->isPost) {
            $model->pattern = mb_substr($pattern, 0, 255);
        }

        if ($model->load(Yii::$app->request->post()) && $model->save()) {
            Yii::$app->session->setFlash('success', 'SEO-правило создано');
            return $this->redirect(['index']);
        }

        return $this->render('create', [
            'model' => $model,
        ]);
    }

    /**
     * Редактирование правила.
     */
    public function actionUpdate(int $id): string|Response
    {
        $model = $this->findModel($id);

        if ($model->load(Yii::$app->request->post()) && $model->save()) {
            Yii::$app->session->setFlash('success', 'SEO-правило обновлено');
            return $this->redirect(['index']);
        }

        return $this->render('update', [
            'model' => $model,
        ]);
    }

    /**
     * Удаление правила.
     */
    public function actionDelete(int $id): Response
    {
        $this->findModel($id)->delete();
        Yii::$app->session->setFlash('success', 'SEO-правило удалено');
        return $this->redirect(['index']);
    }

    /**
     * AJAX: переключение активности правила.
     */
    public function actionToggle(): Response
    {
        $id = (int) Yii::$app->request->post('id');
        $model = $this->findModel($id);
        $model->is_active = !$model->is_active;
        $model->save(false, ['is_active']);

        return $this->asJson([
            'success' => true,
            'is_active' => (bool) $model->is_active,
        ]);
    }

    /**
     * @throws NotFoundHttpException
     */
    protected function findModel(int $id): SeoRule
    {
        if (($model = SeoRule::findOne($id)) !== null) {
            return $model;
        }
        throw new NotFoundHttpException('SEO-правило не найдено.');
    }
}
