<?php

declare(strict_types=1);

namespace Mitisk\Yii2Admin\controllers;

use Mitisk\Waf\Firewall;
use Mitisk\Waf\IpTools;
use Mitisk\Waf\SettingsException;
use Mitisk\Waf\WafControl;
use Mitisk\Yii2Admin\components\BaseController;
use Mitisk\Yii2Admin\components\WafBridge;
use Yii;
use yii\filters\AccessControl;
use yii\filters\VerbFilter;
use yii\helpers\Url;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/**
 * Раздел «Защита»: управление пакетом mitisk/yii2-lightweight-waf. Без пакета — 404.
 */
class WafController extends BaseController
{
    private const LIST_LIMIT = 300;
    /** Блокировок на странице списка (WAF 2.2+; раньше показывались первые LIST_LIMIT) */
    private const BLOCKS_PER_PAGE = 50;
    private const BLOCK_REASONS = [
        'pattern' => 'Совпадение с шаблоном',
        'not_found' => 'Повторные 404',
        'manual' => 'Вручную',
        'legacy' => 'Из прежнего списка',
    ];
    private const EVENT_ACTIONS = [
        'ban' => ['Заблокирован', 'danger'],
        'manual_ban' => ['Заблокирован вручную', 'danger'],
        'observe' => ['Замечен в режиме наблюдения', 'notice'],
        'skip' => ['Пропущен без блокировки', 'neutral'],
        'captcha_ok' => ['Прошёл каптчу', 'success'],
        'captcha_fail' => ['Не прошёл каптчу', 'notice'],
        'unban' => ['Разблокирован', 'success'],
        'unban_all' => ['Сняты блокировки', 'success'],
        'trim' => ['Удалены старые блокировки', 'neutral'],
    ];

    /**
     * {@inheritdoc}
     */
    public function behaviors(): array
    {
        return [
            'access' => [
                'class' => AccessControl::class,
                'rules' => [
                    ['allow' => true, 'roles' => ['admin']],
                ],
            ],
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => [
                    'save' => ['POST'],
                    'reset' => ['POST'],
                    'block' => ['POST'],
                    'unblock' => ['POST'],
                    'unblock-all' => ['POST'],
                    'allow-ip' => ['POST'],
                ],
            ],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function beforeAction($action)
    {
        if (!parent::beforeAction($action)) {
            return false;
        }
        if (!WafBridge::isInstalled()) {
            throw new NotFoundHttpException('Страница не найдена.');
        }

        return true;
    }

    /**
     * Обзор, настройки, заблокированные адреса и журнал.
     */
    public function actionIndex(): string
    {
        $request = Yii::$app->request;
        $postTab = $request->isPost ? $request->post('tab') : null;
        $postTab = in_array($postTab, ['settings', 'events'], true) ? $postTab : null;
        $this->view->title = 'Защита от сканеров';
        $this->view->params['breadcrumbs'][] = 'Защита';

        if (!WafBridge::isSupported()) {
            return $this->render('outdated');
        }

        $control = WafBridge::control();
        $config = WafBridge::config();
        $checkUri = $this->readText('check', 2048, $postTab === 'settings');

        // WAF 2.2+: счётчик без чтения файлов и список по страницам; старее — первые LIST_LIMIT записей
        $bulk = WafControl::API >= 2;
        $filter = $this->blockFilter();
        $ip = $filter['blockIp'];
        $reason = $filter['blockReason'];
        $filterActive = $ip !== '' || $reason !== '';
        $requestedPage = $this->requestedBlocksPage();

        $blocksPage = 1;
        $blocksPages = 1;
        if ($filterActive) {
            $all = $control->blocks(PHP_INT_MAX);
            $blocksTotal = count($all);
            $matches = $this->filterBlocks($all, $ip, $reason);
            $blocksMatched = count($matches);
            $blocksPages = max(1, (int)ceil($blocksMatched / self::BLOCKS_PER_PAGE));
            $blocksPage = min($blocksPages, $requestedPage);
            $blocks = array_slice($matches, ($blocksPage - 1) * self::BLOCKS_PER_PAGE, self::BLOCKS_PER_PAGE);
        } elseif ($bulk) {
            $blocksTotal = $control->blocksCount();
            $blocksMatched = $blocksTotal;
            $blocksPages = max(1, (int)ceil($blocksTotal / self::BLOCKS_PER_PAGE));
            $blocksPage = min($blocksPages, $requestedPage);
            $blocks = $control->blocksPage(self::BLOCKS_PER_PAGE, ($blocksPage - 1) * self::BLOCKS_PER_PAGE);
        } else {
            $all = $control->blocks();
            $blocksTotal = count($all);
            $blocksMatched = $blocksTotal;
            $blocks = array_slice($all, 0, self::LIST_LIMIT);
        }

        $eventQuery = $this->readText('eventQuery', 300, $postTab === 'events');
        $eventAction = $this->readText('eventAction', 24, $postTab === 'events');
        $eventAction = isset(self::EVENT_ACTIONS[$eventAction]) ? $eventAction : '';
        $allEvents = $control->events(self::LIST_LIMIT);
        $events = $this->filterEvents($allEvents, $eventQuery, $eventAction);

        $tab = $postTab ?? $this->readText('tab', 10);
        if (!in_array($tab, ['settings', 'blocks', 'events'], true)) {
            $tab = match (true) {
                $checkUri !== '' => 'settings',
                $eventQuery !== '' || $eventAction !== '' => 'events',
                $filterActive || $requestedPage > 1 => 'blocks',
                default => 'settings',
            };
        }

        return $this->render('index', [
            'tab' => $tab,
            'bulk' => $bulk,
            'blocksPage' => $blocksPage,
            'blocksPages' => $blocksPages,
            'config' => $config,
            'saved' => $control->settings(),
            'running' => WafBridge::isRunning(),
            'storageDir' => $control->storageDir(),
            'blocks' => $blocks,
            'blocksTotal' => $blocksTotal,
            'blocksMatched' => $blocksMatched,
            'blockReasons' => self::BLOCK_REASONS,
            'blockFilter' => $filter,
            'blockFilterActive' => $filterActive,
            'events' => $events,
            'eventsTotal' => count($allEvents),
            'eventActions' => self::EVENT_ACTIONS,
            'eventFilter' => ['eventQuery' => $eventQuery, 'eventAction' => $eventAction],
            'stats' => $control->stats(7),
            'myIp' => WafBridge::clientIp(),
            'untrustedProxy' => WafBridge::untrustedProxy(),
            'checkUri' => $checkUri,
            'checkPattern' => $checkUri === '' ? null : (new Firewall($config))->matchPattern($checkUri),
        ]);
    }

    private function readText(string $key, int $length, bool $post = false): string
    {
        $request = Yii::$app->request;
        $value = $post ? $request->post($key, '') : $request->get($key, '');
        return is_string($value) ? mb_substr(trim($value), 0, $length) : '';
    }

    /** @return array{blockIp: string, blockReason: string} */
    private function blockFilter(): array
    {
        $reason = $this->readText('blockReason', 24);
        return [
            'blockIp' => $this->readText('blockIp', 64),
            'blockReason' => isset(self::BLOCK_REASONS[$reason]) ? $reason : '',
        ];
    }

    private function backToBlocks(): Response
    {
        $query = array_filter($this->blockFilter(), static fn (string $value): bool => $value !== '');
        $page = $this->requestedBlocksPage();
        if ($page > 1) {
            $query['blocksPage'] = $page;
        }
        return $this->redirect(['index', 'tab' => 'blocks', '#' => 'waf-tabs'] + $query);
    }

    private function requestedBlocksPage(): int
    {
        $page = Yii::$app->request->get('blocksPage', 1);
        return is_string($page) || is_int($page) ? max(1, (int)$page) : 1;
    }

    /**
     * @param array<int, array<string, mixed>> $events
     * @return array<int, array<string, mixed>>
     */
    private function filterEvents(array $events, string $query, string $action): array
    {
        return array_filter($events, static function (array $event) use ($query, $action): bool {
            if ($action !== '' && ($event['action'] ?? '') !== $action) {
                return false;
            }
            if ($query === '') {
                return true;
            }
            foreach (['ip', 'uri', 'pattern', 'note'] as $field) {
                if (mb_stripos((string)($event[$field] ?? ''), $query) !== false) {
                    return true;
                }
            }
            return false;
        });
    }

    /**
     * @param array<int, array<string, mixed>> $blocks
     * @return array<int, array<string, mixed>>
     */
    private function filterBlocks(array $blocks, string $ip, string $reason): array
    {
        $normalized = IpTools::normalize($ip);
        $banKey = $normalized === null ? null : IpTools::banKey($normalized);
        $matches = array_filter($blocks, static function (array $block) use ($ip, $reason, $banKey): bool {
            if ($reason !== '' && ($block['reason'] ?? '') !== $reason) {
                return false;
            }
            if ($ip === '') {
                return true;
            }
            if ($banKey !== null) {
                return ($block['key'] ?? '') === $banKey;
            }
            return stripos((string)($block['ip'] ?? ''), $ip) !== false
                || stripos((string)($block['key'] ?? ''), $ip) !== false;
        });
        usort($matches, static fn (array $a, array $b) =>
            [($b['until'] ?? 0) ?: PHP_INT_MAX, $b['at'] ?? 0] <=> [($a['until'] ?? 0) ?: PHP_INT_MAX, $a['at'] ?? 0]
        );
        return $matches;
    }

    /**
     * Сохранение настроек из формы.
     */
    public function actionSave(): Response
    {
        $form = (array)Yii::$app->request->post('Waf', []);

        try {
            WafBridge::save($this->settingsFromForm($form), $this->safePaths());
            Yii::$app->session->setFlash('success', 'Настройки защиты сохранены. Они действуют со следующего запроса.');
        } catch (SettingsException $e) {
            Yii::$app->session->setFlash('error', 'Настройки не сохранены. ' . implode(' ', $e->errors));
        } catch (\Throwable $e) {
            Yii::error('WAF: настройки не сохранены: ' . $e->getMessage(), __METHOD__);
            Yii::$app->session->setFlash('error', 'Настройки не сохранены: папка хранилища WAF недоступна для записи.');
        }

        return $this->redirect(['index']);
    }

    /**
     * Вернуться к конфигу из web/index.php.
     */
    public function actionReset(): Response
    {
        WafBridge::reset();
        Yii::$app->session->setFlash('success', 'Настройки из админки убраны: действует конфиг из web/index.php.');

        return $this->redirect(['index']);
    }

    /**
     * Блокировка адреса вручную. 0 часов — бессрочно.
     */
    public function actionBlock(): Response
    {
        $request = Yii::$app->request;
        $ip = trim((string)$request->post('ip', ''));
        $hours = (float)str_replace(',', '.', (string)$request->post('hours', '24'));

        try {
            if ($ip === WafBridge::clientIp()) {
                throw new \InvalidArgumentException('Это ваш собственный адрес.');
            }
            WafBridge::control()->block($ip, $hours <= 0 ? null : (int)round($hours * 3600), trim((string)$request->post('note', '')));
            Yii::$app->session->setFlash('success', 'Адрес ' . $ip . ' заблокирован.');
        } catch (\InvalidArgumentException $e) {
            Yii::$app->session->setFlash('error', 'Адрес не заблокирован. ' . $e->getMessage());
        } catch (\Throwable $e) {
            Yii::error('WAF: блокировка не записана: ' . $e->getMessage(), __METHOD__);
            Yii::$app->session->setFlash('error', 'Адрес не заблокирован: папка хранилища WAF недоступна для записи.');
        }

        return $this->backToBlocks();
    }

    /**
     * Снятие блокировки по адресу или ключу сети.
     */
    public function actionUnblock(): Response
    {
        $key = trim((string)Yii::$app->request->post('key', ''));
        if ($key !== '' && WafBridge::control()->unblock($key)) {
            Yii::$app->session->setFlash('success', 'Блокировка ' . $key . ' снята.');
        } else {
            Yii::$app->session->setFlash('error', 'Такой блокировки уже нет.');
        }

        return $this->backToBlocks();
    }

    /**
     * Добавляет адрес в белый список и снимает с него блокировку.
     */
    public function actionAllowIp(): Response
    {
        $ip = trim((string)Yii::$app->request->post('ip', ''));
        $control = WafBridge::control();
        $settings = $control->settings();
        $allowIps = $settings['allowIps'] ?? WafBridge::config()->allowIps;
        $settings['allowIps'] = array_values(array_unique(array_merge($allowIps, [$ip])));

        try {
            WafBridge::save($settings, $this->safePaths());
            $control->unblock($ip);
            Yii::$app->session->setFlash('success', 'Адрес ' . $ip . ' добавлен в белый список.');
        } catch (SettingsException $e) {
            Yii::$app->session->setFlash('error', 'Адрес не добавлен. ' . implode(' ', $e->errors));
        } catch (\Throwable $e) {
            Yii::error('WAF: белый список не записан: ' . $e->getMessage(), __METHOD__);
            Yii::$app->session->setFlash('error', 'Адрес не добавлен: папка хранилища WAF недоступна для записи.');
        }

        return $this->backToBlocks();
    }

    /**
     * Снять все блокировки разом (WAF 2.2+). Поставленные вручную остаются, если не отмечено «и ручные».
     */
    public function actionUnblockAll(): Response
    {
        if (!WafBridge::isSupported() || WafControl::API < 2) {
            Yii::$app->session->setFlash('error', 'Обновите mitisk/yii2-lightweight-waf до версии 2.2: в установленной снять все блокировки разом нельзя.');
            return $this->backToBlocks();
        }

        $withManual = filter_var(Yii::$app->request->post('manual'), FILTER_VALIDATE_BOOLEAN);
        $removed = WafBridge::control()->unblockAll(!$withManual);
        Yii::$app->session->setFlash('success', 'Снято блокировок: ' . $removed . ($withManual ? '.' : '. Поставленные вручную оставлены.'));

        return $this->backToBlocks();
    }

    /**
     * Поля формы → настройки WAF: часы и минуты в секунды, отмеченные шаблоны — в список выключенных.
     *
     * @param array<string, mixed> $form
     * @return array<string, mixed>
     */
    private function settingsFromForm(array $form): array
    {
        $settings = [];
        foreach (['enabled', 'observeOnly', 'permanentBlock', 'skipCrossSite', 'verifyBots'] as $key) {
            if (array_key_exists($key, $form)) {
                $settings[$key] = $form[$key];
            }
        }
        $mode = $form['mode'] ?? null;
        if (in_array($mode, ['enabled', 'observe', 'disabled'], true)) {
            $settings['enabled'] = $mode !== 'disabled';
            $settings['observeOnly'] = $mode === 'observe';
        }
        foreach (['extraPatterns', 'allowIps', 'recaptchaSiteKey', 'recaptchaSecret', 'captchaMaxAttempts'] as $key) {
            if (array_key_exists($key, $form)) {
                $settings[$key] = is_string($form[$key]) ? $form[$key] : '';
            }
        }
        foreach (['maxBlocks', 'notFoundThreshold', 'notFoundWindow'] as $key) {
            if (array_key_exists($key, $form)) {
                $settings[$key] = is_scalar($form[$key]) ? trim((string)$form[$key]) : '';
            }
        }
        if (array_key_exists('blockHours', $form)) {
            $settings['blockDuration'] = (int)round((float)str_replace(',', '.', (string)$form['blockHours']) * 3600);
        }
        if (array_key_exists('captchaWindowMinutes', $form)) {
            $settings['captchaWindow'] = (int)round((float)str_replace(',', '.', (string)$form['captchaWindowMinutes']) * 60);
        }
        if (array_key_exists('basePatterns', $form)) {
            $base = array_filter((array)$form['basePatterns'], 'is_string');
            $enabled = array_filter((array)($form['enabledPatterns'] ?? []), 'is_string');
            $settings['disabledPatterns'] = array_values(array_diff($base, $enabled));
        }

        return $settings;
    }

    /**
     * Пути, которые свой шаблон не должен блокировать: главная и сама админка.
     *
     * @return string[]
     */
    private function safePaths(): array
    {
        return ['/', Url::to(['/admin/default/index']), Url::to(['/admin/default/login']), Url::to(['/admin/waf/index'])];
    }
}
