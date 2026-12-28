<?php

declare(strict_types=1);

namespace Mitisk\Yii2Admin\core\components;

use Generator;
use Mitisk\Yii2Admin\core\models\AdminModel;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;
use RuntimeException;
use Throwable;
use Yii;
use yii\data\ActiveDataProvider;
use yii\db\BaseActiveRecord;
use yii\grid\DataColumn;
use yii\grid\GridView;
use yii\helpers\FileHelper;
use yii\helpers\Json;
use yii\web\BadRequestHttpException;
use yii\web\Response;

final class XlsxExporter
{
    private const MAX_DATA_ROWS_PER_SHEET = 1_048_575;
    private const MAX_CELL_LENGTH = 32_767;

    public static function isAvailable(): bool
    {
        return class_exists(Writer::class) && class_exists(StringCell::class) && extension_loaded('zip');
    }

    public static function download(AdminModel $model, ActiveDataProvider $provider): Response
    {
        $directory = Yii::getAlias('@runtime/admin-exports');
        if (!FileHelper::createDirectory($directory, 0700) || !is_writable($directory)) {
            throw new RuntimeException('Каталог для подготовки XLSX недоступен.');
        }
        $path = tempnam($directory, 'xlsx-');
        if ($path === false) {
            throw new RuntimeException('Не удалось создать временный файл XLSX.');
        }

        $stream = null;
        try {
            self::write($path, $directory, self::rows($model, $provider));
            $stream = fopen($path, 'rb');
            if ($stream === false) {
                throw new RuntimeException('Не удалось открыть подготовленный файл XLSX.');
            }
            $response = Yii::$app->getResponse();
            $response->getHeaders()->set('Cache-Control', 'private, no-store')->set('Pragma', 'no-cache');
            $response->sendStreamAsFile($stream, $model->component->alias . '-' . date('Y-m-d') . '.xlsx', [
                'mimeType' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        } catch (Throwable $e) {
            if (is_resource($stream)) {
                fclose($stream);
            }
            unlink($path);
            throw $e;
        }

        register_shutdown_function(static function () use ($path, $stream): void {
            if (is_resource($stream)) {
                fclose($stream);
            }
            unlink($path);
        });

        return $response;
    }

    /** @return Generator<int, array<int, string|int|float|bool|null>> Заголовки и строки в порядке списка. */
    public static function rows(AdminModel $model, ActiveDataProvider $provider): Generator
    {
        // GridView применяет те же условия видимости колонок, что и на странице списка.
        $grid = new GridView([
            'dataProvider' => $provider,
            'columns' => $model->getExportColumns(),
            'filterModel' => $model->getModel(),
        ]);
        $columns = array_filter($grid->columns, static fn ($column): bool => $column instanceof DataColumn && $column->attribute !== null);
        if ($columns === []) {
            if ($grid->columns === [] && $provider->getTotalCount() === 0) {
                return;
            }
            throw new BadRequestHttpException('В списке нет видимых колонок с данными для экспорта.');
        }

        yield array_values(array_map(
            static fn (DataColumn $column): string => $column->label ?? $model->getModel()->getAttributeLabel($column->attribute),
            $columns
        ));

        $query = clone $provider->query;
        $query->limit(null)->offset(null)->addOrderBy($provider->getSort()->getOrders());
        $index = 0;
        foreach (self::records($query, $provider, $model) as $record) {
            $key = $record instanceof BaseActiveRecord ? $record->getPrimaryKey() : $index;
            $values = [];
            foreach ($columns as $column) {
                $value = $column->getDataCellValue($record, $key, $index);
                if ($value !== null && $column->format !== 'text') {
                    $value = $grid->formatter->format($value, $column->format);
                    if (is_string($value)) {
                        $value = self::plainText($value);
                    }
                }
                $values[] = $value === null || is_scalar($value) ? $value : Json::encode($value);
            }
            yield $values;
            ++$index;
        }
    }

    private static function records($query, ActiveDataProvider $provider, AdminModel $model): Generator
    {
        foreach ($query->batch(250, $provider->db) as $rows) {
            $model->preloadRows($rows);
            yield from $rows;
        }
    }

    private static function plainText(string $html): string
    {
        $html = preg_replace('~<br\b[^>]*>~i', "\n", $html);
        $html = preg_replace('~(</(?:a|span|div|p|li)>)(?=<(?:a|span|div|p|li)\b)~i', '$1 ', $html);
        return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    private static function write(string $path, string $directory, Generator $rows): void
    {
        if (method_exists(Options::class, 'setTempFolder')) {
            $options = new Options();
            $options->setTempFolder($directory);
            $headerStyle = (new Style())->setFontBold();
        } else {
            $options = new Options(tempFolder: $directory);
            $headerStyle = new Style(fontBold: true);
        }
        $writer = new Writer($options);
        try {
            $writer->openToFile($path);
            $header = null;
            foreach ($rows as $index => $values) {
                if ($index === 0) {
                    $header = new Row(array_map(static fn (string $title): Cell => self::cell($title, $headerStyle), $values));
                    $writer->addRow($header);
                    continue;
                }
                if (($index - 1) % self::MAX_DATA_ROWS_PER_SHEET === 0 && $index > 1) {
                    $writer->addNewSheetAndMakeItCurrent();
                    $writer->addRow($header);
                }
                $writer->addRow(new Row(array_map(self::cell(...), $values)));
            }
        } finally {
            $writer->close();
        }
    }

    private static function cell(string|int|float|bool|null $value, ?Style $style = null): Cell
    {
        if (is_int($value) && abs($value) > 999_999_999_999_999) {
            $value = (string) $value;
        }
        if (is_float($value) && !is_finite($value)) {
            $value = (string) $value;
        }
        if (is_string($value) && $value !== '') {
            $value = mb_scrub($value, 'UTF-8');
            if (mb_strlen($value, 'UTF-8') > self::MAX_CELL_LENGTH) {
                $value = mb_substr($value, 0, self::MAX_CELL_LENGTH - 1, 'UTF-8') . '…';
            }
            // Данные сущности, включая строки с «=», записываются как текстовые ячейки.
            return new StringCell($value, $style);
        }
        return Cell::fromValue($value, $style);
    }
}
