<?php

declare(strict_types=1);

namespace Mitisk\Yii2AdminContent;

use Mitisk\Yii2Admin\components\ContentBlockService;
use Mitisk\Yii2Admin\components\AdminBarComponent;
use Mitisk\Yii2Admin\components\AdminBarState;
use Mitisk\Yii2Admin\components\AuditService;
use Mitisk\Yii2Admin\components\PageService;
use Mitisk\Yii2Admin\components\PageUrlRule;
use Mitisk\Yii2Admin\controllers\ContentBlockController;
use Mitisk\Yii2Admin\controllers\front\PageController as PublicPageController;
use Mitisk\Yii2Admin\controllers\PageController;
use Mitisk\Yii2Admin\enums\BlockType;
use Mitisk\Yii2Admin\enums\PageStatus;
use Mitisk\Yii2Admin\models\ContentBlock;
use Mitisk\Yii2Admin\models\Page;
use Mitisk\Yii2Admin\Module as AdminModule;
use Yii;
use yii\base\Application;
use yii\db\ActiveRecord;
use yii\helpers\Inflector;
use yii\helpers\Url;
use yii\web\NotFoundHttpException;
use yii\web\UrlRule;

final class Module extends \yii\base\Module
{
    public function init(): void
    {
        parent::init();
        $this->setViewPath(dirname(__DIR__) . '/views');
        foreach (['page', 'content-block', 'front/page'] as $directory) {
            Yii::setAlias('@Mitisk/Yii2Admin/views/' . $directory, $this->getViewPath() . '/' . $directory);
        }
    }

    public function getMigrationPath(): string
    {
        return dirname(__DIR__) . '/migrations';
    }

    public function registerComponents(Application $app): void
    {
        if (!$app->has('blocks')) {
            $app->set('blocks', ContentBlockService::class);
        }
        if (!$app->has('pages')) {
            $app->set('pages', PageService::class);
        }
    }

    public function registerAdminControllers(AdminModule $admin): void
    {
        // Контроллеры остаются доступны по прежним адресам админки.
        $admin->controllerMap += [
            'content-block' => ContentBlockController::class,
            'page' => PageController::class,
        ];
    }

    /**
     * Сохраняет контроллер страниц проекта и его sitemap.xml, если они настроены.
     */
    public function registerPublicRoutes(\yii\web\Application $app): void
    {
        $pages = $app->get('pages');
        $controllerId = $pages instanceof PageService ? $pages->controllerId : 'page';
        if (!isset($app->controllerMap[$controllerId])) {
            $siteController = rtrim($app->controllerNamespace, '\\') . '\\' . Inflector::id2camel($controllerId) . 'Controller';
            if ($pages instanceof PageService && class_exists($siteController)) {
                $controllerId = $pages->controllerId = 'content-page';
            }
            $app->controllerMap[$controllerId] = PublicPageController::class;
        }

        $manager = $app->getUrlManager();
        $rules = [['class' => PageUrlRule::class]];
        foreach ($manager->rules as $rule) {
            if ($rule instanceof UrlRule && trim((string)$rule->name, '/') === 'sitemap.xml') {
                $manager->addRules($rules, false);
                return;
            }
        }
        $rules['sitemap.xml'] = $controllerId . '/sitemap';
        $manager->addRules($rules, false);
    }

    public function registerBarModels(AdminBarComponent $bar): void
    {
        $bar->models += [Page::class => [
            'alias' => 'page',
            'name' => 'Страницы',
            'label' => 'title',
            'attributes' => ['title'],
            'permissions' => ['view' => 'viewContent', 'update' => 'editContent', 'create' => 'manageContent'],
            'routes' => ['index' => '/admin/page/index', 'update' => '/admin/page/update', 'create' => '/admin/page/create'],
        ]];
    }

    /** @param array<string, mixed> $modelInfo */
    public function describeBarModel(ActiveRecord $model, array $modelInfo): array
    {
        if (!$model instanceof Page) {
            return $modelInfo;
        }

        $status = $model->getStatus();
        $live = $model->isLive();
        $modelInfo['status'] = [
            'label' => $status === PageStatus::Published && !$live
                ? 'Публикация ' . date('d.m H:i', (int)$model->published_at)
                : $status->label(),
            'kind' => $live ? 'live' : $status->value,
        ];
        if ($modelInfo['canUpdate']) {
            $modelInfo['actions'] = $status === PageStatus::Published
                ? [[
                    'id' => 'page-unpublish', 'label' => 'Снять с публикации', 'icon' => 'eye',
                    'url' => Url::to(['/admin/page/unpublish', 'id' => $model->id]), 'post' => true, 'reload' => true,
                    'confirm' => 'Снять страницу с публикации?',
                ]]
                : [[
                    'id' => 'page-publish', 'label' => 'Опубликовать', 'icon' => 'check',
                    'url' => Url::to(['/admin/page/publish', 'id' => $model->id]), 'post' => true, 'reload' => true,
                ]];
        }
        return $modelInfo;
    }

    public function registerBarLinks(AdminBarState $state): void
    {
        $state->urls['blocks'] = Url::to(['/admin/content-block/index']);
        // key дописывает JS — параметр должен идти последним.
        $state->urls['blockEdit'] = Url::to(['/admin/content-block/update', 'modal' => 1]) . '&key=';
        $state->endpoints['block'] = Url::to(['/admin/bar/block']);
    }

    public function buildBarState(AdminBarComponent $bar, AdminBarState $state): void
    {
        $state->features['blocks'] = $bar->can('editContent');
        $state->features['pages'] = Yii::$app->pages->getEnabled() && $bar->can('viewContent');
        if (!$state->features['pages']) {
            return;
        }

        try {
            foreach (Page::find()->light()->ordered()->all() as $page) {
                $state->pages[] = [
                    'title' => (string)$page->title,
                    'path' => '/' . $page->path,
                    'status' => $page->getStatus()->label(),
                    'url' => Yii::$app->pages->url($page),
                ];
            }
        } catch (\Throwable $e) {
            Yii::warning('AdminBar pages: ' . $e->getMessage(), __METHOD__);
        }

        $exception = Yii::$app->errorHandler->exception ?? null;
        if ($exception instanceof NotFoundHttpException && $bar->can('manageContent')) {
            $path = trim((string)Yii::$app->request->getPathInfo(), '/');
            if ($path !== '' && preg_match('~^[a-z0-9][a-z0-9/\-]*$~i', $path)) {
                $state->actions[] = [
                    'id' => 'create-page', 'label' => 'Создать страницу /' . $path, 'icon' => 'plus',
                    'url' => Url::to(['/admin/page/create', 'path' => $path]),
                ];
            }
        }
    }

    /** Inline-правка блоков типа «Текст» из панели на сайте. */
    public function updateBarBlock(AdminBarComponent $bar): array
    {
        if (!$bar->can('editContent')) {
            Yii::$app->response->statusCode = 403;
            return ['ok' => false, 'message' => 'Нет права на правку контента'];
        }
        $request = Yii::$app->request;
        $key = (string)$request->post('key', '');
        $value = $request->post('value');
        if ($key === '' || !is_string($value)) {
            return ['ok' => false, 'message' => 'Неполные данные'];
        }
        $block = ContentBlock::find()->byKey($key)->one();
        if ($block === null) {
            Yii::$app->response->statusCode = 404;
            return ['ok' => false, 'message' => 'Блок не найден'];
        }
        if ($block->getBlockType() !== BlockType::Text) {
            return ['ok' => false, 'message' => 'Этот блок правится в окне редактирования'];
        }
        $old = $block->value;
        $block->value = trim($value);
        if (!$block->validate(['value'])) {
            return ['ok' => false, 'message' => implode(' ', $block->getErrors('value')), 'value' => (string)$old];
        }
        $block->save(false, ['value', 'updated_at', 'updated_by']);
        if ((string)$old !== (string)$block->value) {
            AuditService::log('update', $block, ['value' => $old]);
        }
        return ['ok' => true, 'message' => 'Сохранено', 'value' => (string)$block->value];
    }
}
