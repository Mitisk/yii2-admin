<?php

declare(strict_types=1);

namespace Mitisk\Yii2Admin\controllers;

use Mitisk\Yii2Admin\components\BaseController;
use Mitisk\Yii2Admin\components\FileStorage;
use Mitisk\Yii2Admin\components\MediaLibrary;
use Yii;
use yii\db\IntegrityException;
use yii\filters\VerbFilter;
use yii\web\BadRequestHttpException;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;
use yii\web\Response;
use yii\web\UploadedFile;

final class MediaController extends BaseController
{
    public function behaviors(): array
    {
        return [
            'verbs' => ['class' => VerbFilter::class, 'actions' => [
                'index' => ['GET'], 'browse' => ['GET'], '*' => ['POST'],
            ]],
        ];
    }

    public function beforeAction($action)
    {
        if ($action->id !== 'index') {
            Yii::$app->response->format = Response::FORMAT_JSON;
            Yii::$app->response->headers->set('Cache-Control', 'no-store');
        }
        if (!parent::beforeAction($action)) {
            return false;
        }
        $read = in_array($action->id, ['index', 'browse'], true);
        if (!($read ? MediaLibrary::canView() : MediaLibrary::canManage())) {
            throw new ForbiddenHttpException('Недостаточно прав для работы с медиабиблиотекой.');
        }
        return true;
    }

    public function actionIndex(): string
    {
        return $this->render('index', ['manage' => MediaLibrary::canManage()]);
    }

    public function actionBrowse(): array
    {
        return (new MediaLibrary())->browse(Yii::$app->request->queryParams);
    }

    public function actionFolder(): array
    {
        $request = Yii::$app->request;
        $id = (new MediaLibrary())->folderId($request->post('id'));
        $name = $request->post('name');
        if (!is_string($name) || trim($name) === '' || mb_strlen(trim($name)) > 80) {
            throw new BadRequestHttpException('Укажите название папки до 80 символов.');
        }
        $data = ['name' => trim($name)];
        $db = Yii::$app->db;
        try {
            if ($id === null) {
                $db->createCommand()->insert(MediaLibrary::FOLDERS, $data)->execute();
                $id = (int)$db->getLastInsertID();
            } else {
                $db->createCommand()->update(MediaLibrary::FOLDERS, $data, ['id' => $id])->execute();
            }
        } catch (IntegrityException) {
            throw new BadRequestHttpException('Папка с таким названием уже есть.');
        }
        return ['id' => $id];
    }

    public function actionRemoveFolder(): array
    {
        $id = (new MediaLibrary())->folderId(Yii::$app->request->post('id'));
        if (!$id) {
            throw new BadRequestHttpException('Выберите папку.');
        }
        Yii::$app->db->createCommand()->delete(MediaLibrary::FOLDERS, ['id' => $id])->execute();
        return ['id' => $id];
    }

    public function actionMove(): array
    {
        $library = new MediaLibrary();
        $id = filter_var(Yii::$app->request->post('id'), FILTER_VALIDATE_INT);
        $file = $id ? $library->files()->andWhere(['id' => $id])->one() : null;
        if (!$file) {
            throw new NotFoundHttpException('Файл недоступен.');
        }
        $folder = $library->folderId(Yii::$app->request->post('folder'));
        $file->updateAttributes(['media_folder_id' => $folder]);
        return ['id' => $id];
    }

    public function actionUpload(): array
    {
        $upload = UploadedFile::getInstanceByName('file');
        if (!$upload) {
            throw new BadRequestHttpException('Выберите файл.');
        }
        $library = new MediaLibrary();
        $folder = $library->folderId(Yii::$app->request->post('folder'));
        $file = $library->upload($upload, $folder, Yii::createObject(FileStorage::class));
        return ['id' => $file->id];
    }
}
