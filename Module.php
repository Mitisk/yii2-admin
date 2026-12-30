<?php
declare(strict_types=1);

namespace Mitisk\Yii2Admin;

use Yii;
use yii\base\BootstrapInterface;
use Mitisk\Yii2Admin\models\AdminControllerMap;
use Mitisk\Yii2Admin\components\ExtAdminController;
use Mitisk\Yii2AdminContent\Module as ContentModule;
use yii\console\controllers\MigrateController;

final class Module extends \yii\base\Module implements BootstrapInterface
{
    public const VERSION = '1.11.0';

    /**
     * Карта «неймспейс => путь/алиас» директорий с моделями приложения.
     * Используется для автоподстановки класса модели по таблице при
     * создании компонента. Расширяется в конфигурации модуля (web.php).
     *
     * @var array<string, string>
     */
    public array $modelNamespaces = ['app\models' => '@app/models'];

    /**
     * Задачи планировщика из кода проекта (раздел «Планировщик», §9f инструкции): список описаний
     * или callable, который его возвращает. Описание — ['key' => 'account-purge', 'command' => 'account/purge',
     * 'schedule' => '30 1 * * *', 'name' => '…', 'timeout' => 0, 'log' => 'all' | 'failures'].
     * Задаётся одинаково в web- и консольном конфиге: консоль их запускает, веб показывает.
     *
     * @var array<int, array<string, mixed>>|callable
     */
    public $cronTasks = [];

    /**
     * Названия действий проекта в журнале действий (/admin/log/): код, с которым проект зовёт
     * `AuditService::log()`, => «что сделал» в прошедшем времени или ['label' => …, 'tone' => green|blue|red|orange|gray].
     * Действие без названия показывается кодом. Пример: ['block' => ['label' => 'заблокировал', 'tone' => 'red']].
     *
     * @var array<string, string|array<string, string>>
     */
    public array $auditActions = [];

    /** Действия над выбранными записями, сгруппированные по FQCN модели. */
    public array $batchActions = [];

    /** Встроенные редакторы страниц и текстовых блоков. */
    public bool $enableContent = true;

    /** Подключать публичный контроллер страниц и правила сайта. */
    public bool $enablePublicPages = true;

    /**
     * Письма-события проекта для раздела «Шаблоны писем» (§6 инструкции): классы enum с MailEventInterface,
     * объекты событий или callable, который их возвращает. Зная событие, админка показывает его переменные
     * с описаниями, умеет вернуть исходный текст письма и заводит шаблон до первой отправки.
     *
     * @var array<int, mixed>|callable
     */
    public $mailEvents = [];

    public $controllerNamespace = 'Mitisk\Yii2Admin\controllers';
    public $checkAccessPermissionAdministrateRbac = true;

    // Базовая статическая карта НЕ теряется
    public $controllerMap = [
        'core' => 'Mitisk\Yii2Admin\core\controllers\AdminController',
    ];

    public $layout = '@Mitisk/Yii2Admin/views/layouts/main.php';

    public function init()
    {
        parent::init();

        // Регистрируем компонент как 'adminUser', чтобы не конфликтовать с основным 'user'.
        // Сессия у них одна, поэтому все ключи сессии свои: общий __authKey перетирался входом
        // на сайте и в админке по очереди («Invalid session auth key attempted», tests/unit/auth/SessionKeysTest).
        \Yii::$app->set('adminUser', [
            'class' => 'yii\web\User',
            'identityClass' => 'Mitisk\Yii2Admin\models\AdminUser',
            'enableAutoLogin' => true,
            'idParam' => '__admin_id',
            'authKeyParam' => '__admin_authKey',
            'authTimeoutParam' => '__admin_expire',
            'absoluteAuthTimeoutParam' => '__admin_absoluteExpire',
            'returnUrlParam' => '__admin_returnUrl',
            'identityCookie' => ['name' => '_admin_identity', 'httpOnly' => true],
            'loginUrl' => ['/admin/default/login'],
        ]);

        // Панель администратора на сайте
        if (!\Yii::$app->has('adminBar')) {
            \Yii::$app->set('adminBar', ['class' => 'Mitisk\\Yii2Admin\\components\\AdminBarComponent']);
        }

        // Настройка authManager (RBAC)
        if (!\Yii::$app->has('authManager')) {
            \Yii::$app->set('authManager', [
                'class' => 'yii\rbac\DbManager',
                'defaultRoles' => ['guest', 'user'],
                'cache' => 'cache',
                'cacheKey' => 'rbac',
            ]);
        }

        // Добавляем парсер JSON
        $request = \Yii::$app->request;
        if ($request instanceof \yii\web\Request) {
            $parsers = $request->parsers;
            if (!isset($parsers['application/json'])) {
                $parsers['application/json'] = 'yii\web\JsonParser';
                $request->parsers = $parsers;
            }
        }

        \Yii::setAlias('@Mitisk/Yii2Admin', __DIR__);

        if ($this->enableContent && !$this->hasModule('content') && class_exists(ContentModule::class)) {
            $this->setModule('content', ['class' => ContentModule::class]);
        }
        $content = $this->getContentModule();
        $content?->registerComponents(Yii::$app);
        if ($request instanceof \yii\web\Request) {
            $content?->registerAdminControllers($this);
        }
    }

    public function getContentModule(): ?ContentModule
    {
        $module = $this->enableContent ? $this->getModule('content') : null;
        return $module instanceof ContentModule ? $module : null;
    }

    /** @return list<string> Директории миграций админки и подключённого контента. */
    public function getMigrationPaths(): array
    {
        $paths = [__DIR__ . '/migrations'];
        $content = $this->getContentModule();
        if ($content !== null) {
            $paths[] = $content->getMigrationPath();
        }
        return $paths;
    }

    // Все динамические вещи и правила — здесь
    public function bootstrap($app)
    {
        // Консольное приложение: только команды модуля (php yii admin/update)
        if ($app instanceof \yii\console\Application) {
            $this->controllerNamespace = 'Mitisk\\Yii2Admin\\commands';
            $content = $this->getContentModule();
            if ($content !== null) {
                $this->registerContentMigrations($app, $content);
            }
            return;
        }

        // 1) Правила URL
        $app->getUrlManager()->addRules([
            // Явные маршруты логина/логаута
            'admin/login'  => 'admin/default/login',
            'admin/logout' => 'admin/default/logout',
            'admin' => 'admin/default/index',

            [
                'class' => \Mitisk\Yii2Admin\components\UrlRule::class,
                'pattern' => 'admin/<controller:\w+>/<action:\w+>', // Шаблон URL
                'route' => 'admin/<controller>/<action>',          // Маршрут для обработки
            ],

            // Общие шаблоны админки
            'admin/<controller:\w+>' => 'admin/<controller>/index',
            'admin/<controller:\w+>/<action:\w+>' => 'admin/<controller>/<action>',
        ], false);

        if ($this->enablePublicPages) {
            $this->getContentModule()?->registerPublicRoutes($app);
        }

        // 2) Динамическая карта контроллеров из БД
        try {
            $dbMap = $this->buildControllerMapFromDb();
            // ВАЖНО: слить, а не перезаписать, чтобы не потерять 'core'
            $this->controllerMap = array_merge($this->controllerMap, $dbMap);
        } catch (\Throwable $e) {
            Yii::warning('admin controllerMap load failed: ' . $e->getMessage(), __METHOD__);
        }
    }

    public function createControllerByID($id)
    {
        // Совместимые имена классов также находятся по соглашению Yii;
        // встроенные контроллеры доступны только после явной регистрации.
        if (in_array($id, ['page', 'content-block', 'front/page'], true)) {
            return null;
        }

        return parent::createControllerByID($id);
    }

    public function beforeAction($action)
    {
        if (Yii::$app->request->isConsoleRequest) {
            return parent::beforeAction($action);
        }

        if (Yii::$app->has('adminUser')) {
            Yii::$app->set('user', Yii::$app->get('adminUser'));
        }
        Yii::$app->errorHandler->errorAction = 'admin/default/error';

        if (Yii::$app->request->isConsoleRequest === false) {
            $route = $action->uniqueId;
            $this->ensureAssetsPublished($route);
            $skipRoutes = [
                'admin/default/login',
                'admin/default/check-user',
                'admin/default/upgrade',
                'admin/default/run-migrations',
                // Самообновление: между composer update и финальным шагом
                // версия в коде уже новая, а в БД ещё старая — не редиректим
                'admin/default/update',
                'admin/default/update-start',
                'admin/default/update-status',
                // Панель на сайте: сама отвечает 401 вместо редиректа на логин
                'admin/bar/state',
                'admin/bar/action',
                'admin/bar/attribute',
                'admin/bar/block',
            ];

            if (Yii::$app->user->isGuest && !in_array($route, $skipRoutes, true)) {
                Yii::$app->response->redirect(['/admin/default/login'])->send();
                return false;
            }

            // Проверка версии — редирект на страницу обновления
            if (!Yii::$app->user->isGuest && !in_array($route, $skipRoutes, true)) {
                if ($this->needsUpgrade()) {
                    Yii::$app->response->redirect(['/admin/default/upgrade'])->send();
                    return false;
                }
                // Настройки WAF живут в его файле в runtime; если папку очистили при выкладке —
                // возвращаем файл из копии в базе (без пакета WAF ничего не делает)
                \Mitisk\Yii2Admin\components\WafBridge::heal();
            }
        }
        return parent::beforeAction($action);
    }

    /**
     * Стили и скрипты админки: общая папка пакета копируется в web/assets целиком и без лимита
     * времени, а оборванная копия (страница без стилей после обновления) восстанавливается.
     * Только для страниц: AJAX и запросы панели на сайте не ждут копирования.
     */
    private function ensureAssetsPublished(string $route): void
    {
        $request = Yii::$app->request;
        if (!$request instanceof \yii\web\Request || $request->isAjax || str_starts_with($route, 'admin/bar/')) {
            return;
        }
        try {
            \Mitisk\Yii2Admin\components\AssetPublisher::ensure(
                Yii::$app->getAssetManager(),
                (string)Yii::getAlias('@Mitisk/Yii2Admin/assets'),
                \Mitisk\Yii2Admin\assets\PackageAsset::PUBLISH_OPTIONS
            );
        } catch (\Throwable $e) {
            Yii::warning('Ассеты админки не опубликованы: ' . $e->getMessage(), __METHOD__);
        }
    }

    /**
     * Проверяет, отличается ли текущая версия модуля от сохранённой.
     */
    public function needsUpgrade(): bool
    {
        try {
            $saved = Yii::$app->settings->get('GENERAL', 'version');
            return $saved !== self::VERSION;
        } catch (\Throwable $e) {
            return true;
        }
    }

    private const GITHUB_REPO = 'Mitisk/yii2-admin';
    private const GITHUB_CACHE_KEY = 'admin_latest_release';
    private const GITHUB_CACHE_TTL = 3600;

    /**
     * Возвращает последнюю версию с GitHub или null.
     * Кеширует результат на 1 час.
     */
    public static function getLatestRelease(): ?string
    {
        $cache = Yii::$app->cache;
        $cached = $cache->get(self::GITHUB_CACHE_KEY);
        if ($cached !== false) {
            return $cached ?: null;
        }

        $version = null;
        try {
            $url = 'https://api.github.com/repos/'
                . self::GITHUB_REPO
                . '/releases/latest';
            $ctx = stream_context_create([
                'http' => [
                    'header' => "User-Agent: Yii2Admin\r\n"
                        . "Accept: application/vnd.github.v3+json\r\n",
                    'timeout' => 5,
                ],
            ]);
            $json = @file_get_contents($url, false, $ctx);
            if ($json) {
                $data = json_decode($json, true);
                $tag = $data['tag_name'] ?? '';
                $version = ltrim($tag, 'vV');
            }
        } catch (\Throwable $e) {
            // Не блокируем работу при ошибке сети
        }

        $cache->set(
            self::GITHUB_CACHE_KEY,
            $version ?: '',
            self::GITHUB_CACHE_TTL
        );

        return $version ?: null;
    }

    private function registerContentMigrations(\yii\console\Application $app, ContentModule $content): void
    {
        $config = $app->controllerMap['migrate'] ?? MigrateController::class;
        if (is_string($config)) {
            $config = ['class' => $config];
        }
        if (!is_a($config['class'] ?? '', MigrateController::class, true)) {
            return;
        }

        // При явном списке путей сохраняем порядок и миграции приложения.
        $defaultPaths = [__DIR__ . '/migrations'];
        if (is_dir(Yii::getAlias('@app/migrations'))) {
            $defaultPaths[] = '@app/migrations';
        }
        $paths = array_key_exists('migrationPath', $config) ? (array)$config['migrationPath'] : $defaultPaths;
        $path = $content->getMigrationPath();
        $canonical = static function (string $dir): string {
            $resolved = Yii::getAlias($dir, false) ?: $dir;
            return realpath($resolved) ?: $resolved;
        };
        if (!in_array($canonical($path), array_map($canonical, $paths), true)) {
            $paths[] = $path;
        }
        $config['migrationPath'] = $paths;
        $app->controllerMap['migrate'] = $config;
    }

    private function buildControllerMapFromDb(): array
    {
        $map = [];
        $rows = AdminControllerMap::find()->where(['enabled' => 1])->all();

        foreach ($rows as $row) {
            $id = $row->controller_id;
            $class = $row->class;
            $cfg = is_array($row->config) ? $row->config : (json_decode((string)$row->config, true) ?: []);

            if (!class_exists($class)) {
                Yii::warning("Controller class not found: {$class}");
                continue;
            }
            if (!is_subclass_of($class, ExtAdminController::class)) {
                Yii::warning("Controller {$class} must extend ExtAdminController");
                continue;
            }
            $map[$id] = array_merge(['class' => $class], $cfg);
        }
        return $map;
    }
}
