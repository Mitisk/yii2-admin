<?php

declare(strict_types=1);

namespace Mitisk\Yii2Admin\controllers;

use Mitisk\Yii2Admin\components\BaseController;
use Mitisk\Yii2Admin\components\FileStorage;
use Mitisk\Yii2Admin\components\MediaLibrary;
use Mitisk\Yii2Admin\components\MediaOperations;
use Mitisk\Yii2Admin\components\MediaThumbnail;
use Mitisk\Yii2Admin\components\MediaUsage;
use Mitisk\Yii2Admin\models\File;
use Mitisk\Yii2Admin\components\UploadPolicy;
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
                'index' => ['GET'], 'browse' => ['GET'], 'usage' => ['GET'], 'source' => ['GET'],
                'thumbnail' => ['GET'], 'stats' => ['GET'], '*' => ['POST'],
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
        $read = in_array($action->id, ['index', 'browse', 'usage', 'thumbnail'], true);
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

    private function findFile(mixed $id, bool $trash = false): File
    {
        $id = filter_var($id, FILTER_VALIDATE_INT);
        $file = $id ? (new MediaLibrary())->files($trash)->andWhere(['id' => $id])->one() : null;
        if (!$file) {
            throw new NotFoundHttpException('Файл недоступен.');
        }
        return $file;
    }

    public function actionUsage($id, $trash = 0): array
    {
        $file = $this->findFile($id, (bool)$trash);
        $items = MediaUsage::describe($file);
        $manage = MediaLibrary::canManage();
        return [
            'items' => $items,
            'canDelete' => !$items && $manage,
            'canReplace' => !$trash && $manage && MediaOperations::canReplace($file),
        ];
    }

    public function actionScan(): array
    {
        return (new MediaOperations())->scan(Yii::$app->request->post('cursor', 0), Yii::createObject(FileStorage::class));
    }

    public function actionBatch(): array
    {
        $request = Yii::$app->request;
        return (new MediaOperations())->batch($request->post('operation'), $request->post('ids'), $request->post('folder'));
    }

    public function actionReplace(): array
    {
        $file = $this->findFile(Yii::$app->request->post('id'));
        $upload = UploadedFile::getInstanceByName('file');
        if (!$upload) throw new BadRequestHttpException('Выберите файл для замены.');
        $version = Yii::$app->request->post('version');
        if (!is_string($version)) throw new BadRequestHttpException('Откройте карточку файла заново.');
        $updated = (new MediaOperations())->replace($file, $upload, Yii::createObject(FileStorage::class), $version);
        return (new MediaLibrary())->describe($updated);
    }

    public function actionDelete(): array
    {
        $id = Yii::$app->request->post('id');
        $result = (new MediaOperations())->batch('delete', [$id], null);
        if (!$result['done']) {
            throw new \yii\web\ConflictHttpException('Файл используется. Удалите привязки и повторите попытку.');
        }
        return ['id' => $id];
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
        $file = $this->findFile(Yii::$app->request->post('id'));
        $folder = $library->folderId(Yii::$app->request->post('folder'));
        $file->updateAttributes(['media_folder_id' => $folder]);
        return ['id' => $file->id];
    }

    public function actionStats(): array
    {
        return (new MediaLibrary())->stats();
    }

    public function actionThumbnail($id, $trash = 0): Response
    {
        $file = $this->findFile($id, (bool)$trash);
        Yii::$app->session->close();
        if (!MediaThumbnail::enabledFor($file)) throw new NotFoundHttpException('Миниатюра недоступна.');
        $bytes = MediaThumbnail::get($file, Yii::createObject(FileStorage::class));
        $response = Yii::$app->response;
        if ($bytes) {
            $response->sendContentAsFile($bytes, 'preview.webp', [
                'mimeType' => 'image/webp', 'inline' => true,
            ]);
        } else {
            // Сбой генерации у доступного файла не должен давать серию 404 в листинге.
            $response->format = Response::FORMAT_RAW;
            $response->setStatusCode(204);
            $response->content = '';
        }
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        return $response;
    }

    public function actionSource($id): Response
    {
        $file = $this->findFile($id);
        $stream = Yii::createObject(FileStorage::class)->openImage($file);
        $response = Yii::$app->response->sendStreamAsFile($stream, 'image', ['mimeType' => $file->mime_type]);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        return $response;
    }

    public function actionImageCopy(): array
    {
        $file = $this->findFile(Yii::$app->request->post('id'));
        $upload = UploadedFile::getInstanceByName('file');
        if (!$upload) {
            throw new BadRequestHttpException('Не удалось получить изображение. Проверьте размер файла.');
        }
        $library = new MediaLibrary();
        $copy = $library->upload($upload, null, Yii::createObject(FileStorage::class), $file);
        $copy->refresh();
        return $library->describe($copy);
    }

    public function actionUpload(): array
    {
        // Очередь передаёт по одному файлу, чтобы сбой не прерывал остальные загрузки.
        UploadPolicy::checkCount((int)filter_var(Yii::$app->request->post('batchSize', 1), FILTER_VALIDATE_INT));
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
