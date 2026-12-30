<?php

namespace Mitisk\Yii2Admin\controllers;

use Mitisk\Yii2Admin\components\BaseController;
use Mitisk\Yii2Admin\components\SelfUpdateService;
use Mitisk\Yii2Admin\components\WafBridge;
use Mitisk\Yii2Admin\Module;
use Yii;
use Mitisk\Yii2Admin\models\LoginForm;
use yii\filters\AccessControl;
use yii\filters\VerbFilter;
use yii\web\ErrorAction;
use yii\web\Response;

/**
 * Default controller for the `admin` module
 */
class DefaultController extends BaseController
{
    /**
     * {@inheritdoc}
     */
    public function behaviors()
    {
        return [
            'access' => [
                'class' => AccessControl::class,
                'only' => ['logout', 'update', 'update-start', 'update-status'],
                'rules' => [
                    [
                        'actions' => ['logout'],
                        'allow' => true,
                        'roles' => ['@'],
                    ],
                    [
                        'actions' => ['update', 'update-start', 'update-status'],
                        'allow' => true,
                        'roles' => ['superAdminRole'],
                    ],
                ],
            ],
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => [
                    'logout' => ['post'],
                    'update-start' => ['post'],
                ],
            ],
        ];
    }

    public function actions()
    {
        return [
            'error' => [
                'class' => ErrorAction::class,
                'view' => 'error'
            ],
        ];
    }

    /**
     * Clears the application cache
     * @return Response
     */
    public function actionClearCache()
    {
        if (Yii::$app->request->isPost) {
            Yii::$app->cache->flush();
            return $this->asJson(['success' => true]);
        }
        return $this->asJson(['success' => false]);
    }

    /**
     * Renders the index view for the module
     * @return string
     */
    public function actionIndex()
    {
        $catalog = (new \Mitisk\Yii2Admin\core\components\GlobalSearch())->find('', []);
        return $this->render('index', [
            'commands' => array_filter($catalog, static fn(array $item) => $item['kind'] === 'action'),
        ]);
    }

    /**
     * Шаг после логина: спрашивать пароль или сразу код из приложения.
     *
     * Ответ одинаков для несуществующего, заблокированного и обычного аккаунта: «password».
     * О втором шаге при типе «пароль и код» и о блокировке сообщается только после верного пароля.
     *
     * @return array
     */
    public function actionCheckUser()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $username = Yii::$app->request->post('username');

        if (!is_string($username) || trim($username) === '') {
            return ['success' => false, 'message' => 'Введите логин'];
        }

        $loginForm = new LoginForm();
        $user = $loginForm->findUser($username);

        return [
            'success' => true,
            'type' => $loginForm->stepFor($user),
            'username' => $user !== null && $loginForm->stepFor($user) === LoginForm::STEP_CODE
                ? $user->username
                : trim($username),
        ];
    }

    /**
     * Вход: логин → пароль → (если включён) код из приложения отдельным шагом.
     *
     * @return Response|string
     */
    public function actionLogin()
    {
        if (!Yii::$app->user->isGuest) {
            return $this->redirect(['/admin/default/index']);
        }

        $this->layout = false;

        $loginForm = new LoginForm();
        $request = Yii::$app->request;

        if ($request->isPost) {
            if ($request->post('restart')) {
                $loginForm->forgetCodeStep();
                return $this->redirect(['/admin/default/login']);
            }

            $loginForm->load($request->post());
            switch ($loginForm->attempt()) {
                case LoginForm::RESULT_DONE:
                    return $this->redirect(['/admin/default/index']);
                case LoginForm::RESULT_CODE_STEP:
                    // Переход, а не вывод: обновление страницы не отправит пароль повторно
                    return $this->redirect(['/admin/default/login']);
            }
        } else {
            $loginForm->restoreStep();
        }

        return $this->render('login', [
            'model' => $loginForm,
        ]);
    }

    /**
     * Страница обновления — проверка и запуск миграций.
     *
     * @return string
     */
    public function actionUpgrade(): string
    {
        $this->layout = false;

        $pending = $this->getPendingMigrations();
        $savedVersion = Yii::$app->settings->get(
            'GENERAL', 'version'
        ) ?: '0.0.0';

        return $this->render('upgrade', [
            'currentVersion' => Module::VERSION,
            'savedVersion' => $savedVersion,
            'pendingCount' => count($pending),
            'pendingList' => array_keys($pending),
        ]);
    }

    /**
     * AJAX: запуск миграций.
     *
     * @return array
     */
    public function actionRunMigrations(): Response
    {
        $pending = $this->getPendingMigrations();

        if (empty($pending)) {
            Yii::$app->settings->set(
                'GENERAL', 'version',
                Module::VERSION, 'string'
            );
            return $this->asJson([
                'success' => true,
                'message' => 'Нет миграций для применения.',
                'applied' => [],
            ]);
        }

        $applied = [];
        $errors = [];

        foreach ($pending as $migrationName => $file) {
            if (!is_file($file)) {
                $errors[] = $migrationName
                    . ': файл не найден';
                continue;
            }

            ob_start();
            try {
                include_once $file;
                $migration = new $migrationName();
                if ($migration->up() === false) {
                    $output = ob_get_clean();
                    $errors[] = $migrationName
                        . ': ' . ($output ?: 'failed');
                    break;
                }
                ob_end_clean();

                Yii::$app->db->createCommand()->insert(
                    '{{%migration}}',
                    [
                        'version' => $migrationName,
                        'apply_time' => time(),
                    ]
                )->execute();

                $applied[] = $migrationName;
            } catch (\Throwable $e) {
                ob_end_clean();
                $errors[] = $migrationName
                    . ': ' . $e->getMessage();
                break;
            }
        }

        if (empty($errors)) {
            Yii::$app->settings->set(
                'GENERAL', 'version',
                Module::VERSION, 'string'
            );
        }

        return $this->asJson([
            'success' => empty($errors),
            'applied' => $applied,
            'errors' => $errors,
        ]);
    }

    /**
     * Страница самообновления модуля через composer.
     *
     * @return string
     */
    public function actionUpdate(): string
    {
        /** @var SelfUpdateService $service */
        $service = Yii::createObject(SelfUpdateService::class);
        $latest = Module::getLatestRelease();
        $constraint = $service->getConstraint();
        $packageVersions = $service->getInstalledVersions();

        return $this->render('update', [
            'packages' => $service->getUpdatePackages(),
            'packageVersions' => $packageVersions,
            'currentVersion' => Module::VERSION,
            'latestVersion' => $latest,
            'hasNewVersion' => $latest && version_compare($latest, Module::VERSION, '>'),
            'constraint' => $constraint,
            'constraintAllows' => $service->constraintAllows($constraint, $latest),
            'checks' => $service->checkBackground(),
            'canRun' => $service->canRunInBackground(),
            'canPreview' => $service->canRunInBackground(SelfUpdateService::MODE_PREVIEW),
            'canRetryFinish' => $service->canRunInBackground(SelfUpdateService::MODE_RETRY_FINISH),
            'contentEnabled' => $this->module->enableContent,
            'installAvailable' => $service->getInstallAvailability($packageVersions),
            'wafSupported' => WafBridge::isSupported(),
            'wafRunning' => WafBridge::isRunning(),
            'state' => $service->getState(),
            'log' => $service->readLog(),
            'yiiScript' => $service->getYiiScript() ?? ($service->getProjectRoot() . '/yii'),
            'phpPath' => $service->findPhp() ?? 'php',
        ]);
    }

    /**
     * AJAX: запуск обновления в фоне.
     *
     * @return array{success: bool, message?: string, state?: array}
     */
    public function actionUpdateStart(): array
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        /** @var SelfUpdateService $service */
        $service = Yii::createObject(SelfUpdateService::class);
        try {
            $mode = Yii::$app->request->post('mode', SelfUpdateService::MODE_UPDATE);
            if (!is_string($mode)) {
                throw new \InvalidArgumentException('Неизвестный режим обновления.');
            }
            $state = $service->startBackground($mode);
            return ['success' => true, 'state' => $state];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * AJAX: состояние обновления и хвост лога.
     *
     * @return array{state: array, log: string, version: string}
     */
    public function actionUpdateStatus(): array
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        /** @var SelfUpdateService $service */
        $service = Yii::createObject(SelfUpdateService::class);
        $state = $service->getState();

        // После замены файлов сбрасываем opcache, чтобы FPM увидел новый код
        if ($state['status'] === SelfUpdateService::STATUS_FINISHED
            && $state['mode'] !== SelfUpdateService::MODE_PREVIEW
            && function_exists('opcache_reset')
            && empty($state['opcache_reset'])
        ) {
            @opcache_reset();
            $state = $service->updateState(['opcache_reset' => true]);
        }

        return [
            'state' => $state + ['label' => SelfUpdateService::getOperationLabel($state['mode'])],
            'log' => $service->readLog(),
            'version' => Module::VERSION,
        ];
    }

    /**
     * Logout action.
     *
     * @return Response
     */
    public function actionLogout()
    {
        Yii::$app->user->logout();

        return $this->goHome();
    }

    /**
     * Возвращает список непримененных миграций модуля.
     *
     * @return array<string, string> Имена классов и пути к файлам миграций
     */
    private function getPendingMigrations(): array
    {
        // Получаем уже применённые миграции
        try {
            $appliedRaw = Yii::$app->db
                ->createCommand(
                    'SELECT version FROM {{%migration}}'
                )
                ->queryColumn();
        } catch (\Throwable $e) {
            $appliedRaw = [];
        }
        $applied = array_flip($appliedRaw);

        $pending = [];
        foreach ($this->module->getMigrationPaths() as $path) {
            foreach (glob($path . '/m*.php') ?: [] as $file) {
                $name = pathinfo($file, PATHINFO_FILENAME);
                if (!isset($applied[$name])) {
                    $pending[$name] ??= $file;
                }
            }
        }

        ksort($pending);
        return $pending;
    }
}
