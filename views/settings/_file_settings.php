<?php
use yii\helpers\Html;
use yii\helpers\ArrayHelper;
use Mitisk\Yii2Admin\components\UploadPolicy;
use Mitisk\Yii2Admin\components\MediaThumbnail;
use Mitisk\Yii2Admin\components\MediaTrash;
use Mitisk\Yii2Admin\components\cron\CronRunner;
use yii\helpers\Url;

/** @var \Mitisk\Yii2Admin\models\Settings[] $settings */
/** @var array $settingsBlock Имена и описания блоков настроек */

// Index settings by attribute for easier access
$items = ArrayHelper::index($settings, 'attribute');

$blockKey = 'Mitisk\\Yii2Admin\\models\\File';
$title = ArrayHelper::getValue($settingsBlock ?? [], $blockKey . '.label', 'Хранилище файлов');
$description = ArrayHelper::getValue($settingsBlock ?? [], $blockKey . '.description');
if (!$description) {
    $description = '<i class="icon-edit"></i>';
}
?>
<div class="wg-box">
    <div class="left js-change-header">
        <h5 class="mb-4"><?= Html::encode($title) ?></h5>
        <input type="text" name="names[<?= $blockKey ?>]" value="<?= Html::encode($title) ?>" tabindex="2" style="display: none">
        <div class="body-text"><?= $description ?></div>
        <textarea name="description[<?= $blockKey ?>]" style="display: none"><?= $description ?></textarea>
    </div>

    <div class="right flex-grow" id="storage-settings">
        <div id="storage-connection">
            <div class="fs-choice">
                <label>Хранилище для новых файлов
                    <?= Html::dropDownList("Settings[{$items['storage_type']->id}]", $items['storage_type']->value ?: 'local', [
                        'local' => 'Локальный диск', 'ftp' => 'FTP', 's3' => 'S3 · Облако',
                    ], ['id' => 'storage-type-select', 'aria-label' => 'Хранилище для новых файлов']) ?>
                </label>
                <button type="button" id="storage-check" data-url="<?= Html::encode(Url::to(['check-storage'])) ?>">
                    <i class="icon-check"></i> Проверить подключение
                </button>
            </div>
            <div id="storage-status" role="status">Для проверки используются сохранённые настройки.</div>
            <?php
            $groups = [
                'ftp' => ['ftp_host', 'ftp_port', 'ftp_user', 'ftp_pass', 'ftp_path', 'ftp_public_url'],
                's3' => ['s3_endpoint', 's3_region', 's3_bucket', 's3_prefix', 's3_key', 's3_secret', 's3_path_style', 's3_access'],
            ];
            foreach ($groups as $type => $attributes): ?>
                <div id="settings-<?= $type ?>" class="fs-pair" hidden>
                    <?php foreach ($attributes as $attr):
                        if (!isset($items[$attr])) continue;
                        $curr = $items[$attr];
                        $name = "Settings[{$curr->id}]";
                        $label = $curr->label ?: $attr;
                        ?>
                        <label><?= Html::encode($label) ?>
                            <?php if ($attr === 's3_access' || $curr->type === 'boolean'): ?>
                                <?= Html::dropDownList($name, $curr->value, $attr === 's3_access'
                                    ? ['public' => 'Публичный', 'private' => 'Приватный']
                                    : ['0' => 'Нет', '1' => 'Да'], ['id' => $attr, 'aria-label' => $label]) ?>
                            <?php else: ?>
                                <?= Html::input(in_array($attr, ['ftp_pass', 's3_secret'], true) ? 'password' : 'text',
                                    $name, $curr->value, ['id' => $attr, 'autocomplete' => 'off', 'title' => $curr->description]) ?>
                            <?php endif ?>
                        </label>
                    <?php endforeach ?>
                    <?php if ($type === 's3'): ?>
                        <div class="fs-note">В приватном режиме ссылки действуют до 15 минут. Закройте публичный доступ в политике бакета. Режим уже загруженных файлов не изменится.</div>
                    <?php endif ?>
                </div>
            <?php endforeach ?>
        </div>

        <?php if (isset($items['upload_extensions'], $items['upload_max_mb'], $items['upload_max_count'])): ?>
            <div class="fs-limits">
                <strong>Ограничения загрузки</strong>
                <div class="fs-note">Для медиабиблиотеки и файловых полей записей</div>
                <fieldset>
                    <legend>Разрешённые расширения</legend>
                    <div class="fs-formats">
                        <?php $formats = $items['upload_extensions'];
                        $selected = explode(',', $formats->value);
                        echo Html::hiddenInput("Settings[{$formats->id}][]", '');
                        foreach (array_keys(UploadPolicy::FORMATS) as $extension): ?>
                            <label>
                                <?= Html::checkbox("Settings[{$formats->id}][]", in_array($extension, $selected, true), ['value' => $extension]) ?>
                                <span><?= strtoupper($extension) ?></span>
                            </label>
                        <?php endforeach ?>
                    </div>
                </fieldset>
                <div class="fs-pair">
                    <?php foreach (['upload_max_mb', 'upload_max_count'] as $attr):
                        $curr = $items[$attr]; ?>
                        <label><?= Html::encode($curr->label) ?>
                            <?= Html::input('number', "Settings[{$curr->id}]", $curr->value, ['id' => $attr, 'min' => 1, 'step' => 1, 'required' => true]) ?>
                        </label>
                    <?php endforeach ?>
                </div>
                <div class="fs-note">PHP допускает до <?= Html::encode(ini_get('upload_max_filesize')) ?> на файл,
                    до <?= Html::encode(ini_get('post_max_size')) ?> на запрос и до <?= (int)ini_get('max_file_uploads') ?> файлов.
                    Применяется меньший предел.</div>
            </div>
        <?php endif ?>
        <?php if (isset($items['trash_days'])): $days = $items['trash_days']; ?>
            <div class="fs-limits" id="trash-settings">
                <strong>Корзина медиабиблиотеки</strong>
                <div class="fs-pair">
                    <label><?= Html::encode($days->label) ?>
                        <?= Html::input('number', "Settings[{$days->id}]", $days->value, [
                            'id' => 'trash_days', 'min' => 0, 'max' => MediaTrash::MAX_DAYS, 'required' => true,
                        ]) ?>
                    </label>
                </div>
                <div class="fs-note">0 отключает автоочистку. Новый срок действует и для файлов, которые уже в корзине.
                    До окончательного удаления файлы занимают место, а публичные ссылки продолжают работать.
                    Очистку выполняет <?= Html::a('планировщик', ['/admin/cron/index']) ?>.</div>
                <?php if (time() - (int)CronRunner::heartbeat() > CronRunner::SILENCE_AFTER): ?>
                    <div class="fs-note fs-warning" id="trash-warning" <?= (int)$days->value ? '' : 'hidden' ?>>
                        <i class="icon-alert-circle"></i> Диспетчер не запускается. Проверьте расписание на сервере,
                        чтобы корзина очищалась автоматически.
                    </div>
                <?php endif ?>
            </div>
        <?php endif ?>
        <?php if (isset($items['thumbnail_mode'], $items['thumbnail_size'], $items['thumbnail_quality'])):
            $mode = $items['thumbnail_mode']; ?>
            <div class="fs-limits" id="thumbnail-settings">
                <strong>Миниатюры медиабиблиотеки</strong>
                <?php if (MediaThumbnail::supported()): ?>
                    <div class="fs-pair">
                        <label><?= Html::encode($mode->label) ?>
                            <?= Html::dropDownList("Settings[{$mode->id}]", $mode->value, MediaThumbnail::MODES,
                                ['id' => 'thumbnail_mode', 'aria-label' => $mode->label]) ?>
                        </label>
                    </div>
                    <div class="fs-note" id="thumbnail-hint"></div>
                    <div id="thumbnail-options" hidden>
                        <div class="fs-pair">
                            <?php foreach (MediaThumbnail::LIMITS as $attr => [$min, $max]):
                                $curr = $items[$attr]; ?>
                                <label><?= Html::encode($curr->label) ?>
                                    <?= Html::input('number', "Settings[{$curr->id}]", $curr->value,
                                        ['id' => $attr, 'min' => $min, 'max' => $max, 'required' => true]) ?>
                                </label>
                            <?php endforeach ?>
                        </div>
                        <div class="fs-note">Для JPEG, PNG и WebP. Сервер хранит миниатюры в локальном кеше 7 дней.
                            Если миниатюры в кеше нет, сервер заново читает оригинал, в том числе из S3.</div>
                    </div>
                <?php else: ?>
                    <div class="fs-note">Для создания миниатюр включите расширение PHP GD с поддержкой WebP.</div>
                <?php endif ?>
            </div>
        <?php endif ?>
    </div>
</div>
<?php
$this->registerCss(<<<'CSS'
#storage-settings { min-width: 0; width: 100%; color: var(--Heading); --fs-muted: #607087; --fs-accent: #1d5bcf; --fs-tint: #edf4ff; }
.dark-theme #storage-settings { --fs-muted: #b4c1d5; --fs-accent: #a1c6ff; --fs-tint: #293d5c; }
#storage-settings [hidden] { display: none !important; }
#storage-settings :is(.fs-pair,.fs-choice) { display: grid; grid-template-columns: repeat(auto-fit,minmax(min(205px,100%),1fr)); gap: 16px; }
#storage-settings .fs-choice { align-items: end; }
#storage-settings .fs-choice label, #storage-settings .fs-pair label, #storage-settings legend {
    display: grid; gap: 8px; margin: 0; min-width: 0; float: none; font-size: 14px; font-weight: 500; line-height: 20px;
}
#storage-settings .fs-pair { margin-top: 16px; }
#storage-settings :is(input:not([type=checkbox]),.ts-control,button) {
    display: flex; align-items: center; padding: 0 12px; height: 42px; border: 1px solid var(--Stroke);
    border-radius: 10px; background: transparent; color: var(--Heading); font-size: 14px; box-shadow: none; min-width: 0; width: 100%;
}
#storage-settings .ts-control { cursor: pointer; padding-right: 28px; }
#storage-settings .ts-wrapper.single .ts-control::after {
    content: ''; position: absolute; right: 15px; top: 15px; width: 7px; height: 7px; margin: 0;
    border: solid var(--fs-muted); border-width: 0 1.5px 1.5px 0; transform: rotate(45deg);
}
#storage-settings .ts-dropdown { background: var(--White); color: var(--Heading); font-size: 14px; border: 1px solid var(--Stroke); border-radius: 10px; padding: 5px; }
#storage-settings .ts-dropdown .option { border-radius: 7px; padding: 9px; }
#storage-settings .ts-dropdown :is(.active,.selected) { background: var(--fs-tint); color: var(--fs-accent); }
#storage-settings button { color: var(--fs-accent); justify-content: center; gap: 8px; font-weight: 600; }
#storage-settings button:hover { background: var(--fs-tint); }
#storage-settings button:disabled { opacity: .6; }
#storage-settings :is(.fs-note,#storage-status) { font-size: 13px; line-height: 20px; color: var(--fs-muted); margin-top: 7px; grid-column: 1/-1; }
#storage-settings #storage-status[data-ok=true] { color: var(--fs-accent); }
#storage-settings #storage-status[data-ok=false] { color: #ce4a48; }
#storage-settings .fs-limits { margin-top: 24px; padding-top: 22px; border-top: 1px solid var(--Stroke); }
#storage-settings .fs-warning { border-left: 3px solid #e8a345; padding: 3px 10px; color: var(--Heading); }
#storage-settings strong { font-size: 16px; font-weight: 600; }
#storage-settings fieldset { margin-top: 16px; }
#storage-settings .fs-formats { display: flex; gap: 6px; flex-wrap: wrap; margin-top: 8px; }
#storage-settings .fs-formats label { margin: 0; position: relative; cursor: pointer; }
#storage-settings .fs-formats input { position: absolute; opacity: 0; width: 1px; height: 1px; }
#storage-settings .fs-formats span { display: block; font-size: 12px; font-weight: 600; line-height: 18px; padding: 7px 10px; border-radius: 8px; border: 1px solid var(--Stroke); color: var(--fs-muted); }
#storage-settings .fs-formats input:checked + span { background: var(--fs-tint); color: var(--fs-accent); border-color: transparent; }
#storage-settings .fs-formats input:focus-visible + span { outline: 2px solid var(--fs-accent); }
CSS);
$this->registerJs(<<<'JS'
(() => {
    const form = document.getElementById('storage-connection');
    const selector = document.getElementById('storage-type-select');
    const check = document.getElementById('storage-check');
    const status = document.getElementById('storage-status');
    const inputs = Array.from(form.querySelectorAll('input,select'));
    const snapshot = () => inputs.map(field => field.value);
    const original = snapshot();
    const hint = status.textContent;
    let pending = false;
    function update() {
        for (const type of ['ftp','s3']) document.getElementById('settings-' + type).hidden = selector.value !== type;
        const changed = snapshot().some((value, i) => value !== original[i]);
        check.disabled = pending || changed;
        delete status.dataset.ok;
        status.textContent = changed ? 'Сохраните изменения перед проверкой подключения.' : hint;
        return changed;
    }
    for (const select of document.querySelectorAll('#storage-settings select')) {
        const picker = new TomSelect(select, {controlInput: null, onDelete: () => false});
        picker.focus_node.setAttribute('aria-label', select.getAttribute('aria-label'));
    }
    const warning = document.getElementById('trash-warning');
    if (warning) document.getElementById('trash_days').addEventListener('input', event => {
        warning.hidden = !(event.target.valueAsNumber > 0);
    });
    const mode = document.getElementById('thumbnail_mode');
    if (mode) {
        const options = document.getElementById('thumbnail-options');
        const updateMode = () => {
            options.hidden = mode.value === 'off';
            for (const input of options.querySelectorAll('input')) input.disabled = options.hidden;
            document.getElementById('thumbnail-hint').textContent = ({
                off: 'В списке загружаются оригиналы изображений.',
                lazy: 'Сервер создаёт миниатюру, когда изображение впервые появляется в списке.',
                upload: 'Для новых файлов используется загружаемый оригинал без повторного чтения из S3. Для старых — при первом показе.'
            })[mode.value];
        };
        mode.addEventListener('change', updateMode);
        updateMode();
    }
    form.addEventListener('change', update);
    form.addEventListener('input', update);
    update();
    check.onclick = async () => {
        pending = check.disabled = true;
        status.textContent = 'Проверяем подключение…';
        delete status.dataset.ok;
        let result;
        try {
            const response = await fetch(check.dataset.url, {method: 'POST', headers: {
                'X-CSRF-Token': yii.getCsrfToken(), 'X-Requested-With': 'XMLHttpRequest'
            }});
            if (response.ok) result = await response.json();
        } catch {}
        pending = false;
        if (!update()) {
            status.dataset.ok = String(!!result?.ok);
            status.textContent = result?.message || 'Проверка не удалась. Обновите страницу и повторите попытку.';
        }
    };
})();
JS);
