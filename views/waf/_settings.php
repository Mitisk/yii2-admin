<?php

use yii\helpers\Html;

/** @var \Mitisk\Waf\Config $config */
/** @var string $policy */
/** @var bool $bulk */
/** @var array<string, mixed> $saved */
/** @var string $checkUri */
/** @var string|null $checkPattern */
/** @var string $myIp */
/** @var bool $allowed */
/** @var string $storageDir */

$units = static fn (int $seconds, int $unit): string => rtrim(rtrim(number_format($seconds / $unit, 6, '.', ''), '0'), '.');
$disabled = array_map('strtolower', $config->disabledPatterns);
$baseEnabled = count(array_diff(array_map('strtolower', $config->basePatterns), $disabled));
$modes = [
    'enabled' => ['Блокировка', 'Подозрительные запросы блокируются.'],
    'observe' => ['Наблюдение', 'Срабатывания пишутся в журнал.'],
    'disabled' => ['Выключено', 'Проверка запросов отключена.'],
];
?>

<div class="waf-settings-grid">
    <?= Html::beginForm(['save'], 'post', ['id' => 'waf-settings-form', 'data-waf-settings-form' => true]) ?>
        <section class="waf-surface waf-card">
            <h2>Режим защиты</h2>
            <fieldset>
                <legend class="waf-sr-only">Режим защиты</legend>
                <div class="waf-modes">
                    <?php foreach ($modes as $value => [$label, $description]) : ?>
                        <label class="waf-mode">
                            <?= Html::radio('Waf[mode]', $policy === $value, ['value' => $value]) ?>
                            <span><strong><?= $label ?></strong><small><?= $description ?></small></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </fieldset>
            <div class="waf-fields">
                <label class="waf-field" for="waf-block-hours">
                    <span>Срок блокировки, ч</span>
                    <input type="number" id="waf-block-hours" name="Waf[blockHours]" min="0.016666" step="any"
                           value="<?= $units($config->blockDuration, 3600) ?>">
                </label>
                <?php if ($bulk) : ?>
                    <label class="waf-field" for="waf-max-blocks">
                        <span>Максимум блокировок</span>
                        <input type="number" id="waf-max-blocks" name="Waf[maxBlocks]" min="0" max="100000" step="1"
                               value="<?= (int)$config->maxBlocks ?>" aria-describedby="waf-max-blocks-hint">
                        <small id="waf-max-blocks-hint">От 100 до 100 000. 0 — без ограничения.</small>
                    </label>
                <?php endif; ?>
            </div>
            <label class="waf-check">
                <?= Html::checkbox('Waf[permanentBlock]', $config->permanentBlock, ['value' => '1', 'uncheck' => '0']) ?>
                <span>Блокировать бессрочно</span>
            </label>
        </section>

        <?php if (isset($config->notFoundThreshold)) : ?>
            <section class="waf-surface waf-card">
                <h2>Повторные 404</h2>
                <p class="waf-muted">Срабатывает, когда с одного адреса набирается заданное число разных путей с ответом 404.</p>
                <div class="waf-fields">
                    <label class="waf-field" for="waf-not-found-threshold">
                        <span>Порог блокировки</span>
                        <input type="number" id="waf-not-found-threshold" name="Waf[notFoundThreshold]" min="0"
                               max="<?= $config::MAX_NOT_FOUND_THRESHOLD ?>" value="<?= $config->notFoundThreshold ?>"
                               aria-describedby="waf-not-found-hint">
                        <small id="waf-not-found-hint">0 — правило выключено.</small>
                    </label>
                    <label class="waf-field" for="waf-not-found-window">
                        <span>Окно учёта, сек.</span>
                        <input type="number" id="waf-not-found-window" name="Waf[notFoundWindow]" min="1"
                               max="<?= $config::MAX_NOT_FOUND_WINDOW ?>" value="<?= $config->notFoundWindow ?>">
                    </label>
                </div>
            </section>
        <?php endif; ?>

        <section class="waf-surface waf-card">
            <h2>Шаблоны путей</h2>
            <p class="waf-muted"><?= $config->matchQuery
                ? 'WAF ищет шаблоны в пути и параметрах запроса без учёта регистра.'
                : 'WAF ищет шаблоны в пути без учёта регистра и параметров запроса.' ?></p>
            <details class="waf-disclosure">
                <summary>Встроенные шаблоны <span class="waf-chip waf-chip--neutral" data-waf-pattern-count><?= $baseEnabled ?> из <?= count($config->basePatterns) ?></span></summary>
                <div class="waf-disclosure-body">
                    <label class="waf-field" for="waf-pattern-search">
                        <span class="waf-sr-only">Поиск по встроенным шаблонам</span>
                        <input type="search" id="waf-pattern-search" data-waf-pattern-search placeholder="Найти шаблон">
                    </label>
                    <div class="waf-patterns">
                        <?php foreach ($config->basePatterns as $pattern) :
                            $pattern = strtolower($pattern); ?>
                            <label class="waf-pattern" data-waf-pattern>
                                <?= Html::hiddenInput('Waf[basePatterns][]', $pattern) ?>
                                <?= Html::checkbox('Waf[enabledPatterns][]', !in_array($pattern, $disabled, true), ['value' => $pattern]) ?>
                                <code><?= Html::encode($pattern) ?></code>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <p class="waf-muted" data-waf-pattern-empty hidden>Шаблоны по запросу не найдены.</p>
                </div>
            </details>
            <label class="waf-field" for="waf-extra-patterns">
                <span>Свои шаблоны</span>
                <textarea id="waf-extra-patterns" name="Waf[extraPatterns]" rows="3" placeholder="/old-cms/&#10;/backup.sql"
                          aria-describedby="waf-extra-patterns-hint"><?= Html::encode(implode("\n", $config->extraPatterns)) ?></textarea>
                <small id="waf-extra-patterns-hint">По одному на строку, от трёх символов. Главная и вход в админку должны оставаться доступными.</small>
            </label>
        </section>

        <section class="waf-surface waf-card">
            <div class="waf-card-heading">
                <h2>Исключения</h2>
                <?php if (!$allowed) : ?>
                    <button class="waf-button" type="button" id="waf-add-my-ip" data-waf-add-ip="<?= Html::encode($myIp) ?>" hidden>
                        <i class="fas fa-plus" aria-hidden="true"></i> Добавить мой IP
                    </button>
                <?php endif; ?>
            </div>
            <label class="waf-field" for="waf-allow-ips">
                <span>Белый список IP и сетей</span>
                <textarea id="waf-allow-ips" name="Waf[allowIps]" rows="3" placeholder="203.0.113.5&#10;10.0.0.0/8"
                          aria-describedby="waf-allow-hint"><?= Html::encode(implode("\n", $config->allowIps)) ?></textarea>
                <small id="waf-allow-hint">Один IP или сеть в формате CIDR на строку. WAF пропускает эти адреса без проверки.</small>
            </label>
            <?php foreach ([
                'skipCrossSite' => 'Пропускать запросы со сторонних сайтов без блокировки IP',
                'verifyBots' => 'Не блокировать подтверждённых поисковых роботов',
            ] as $key => $label) : ?>
                <label class="waf-check">
                    <?= Html::checkbox('Waf[' . $key . ']', $config->{$key}, ['value' => '1', 'uncheck' => '0']) ?>
                    <span><?= $label ?></span>
                </label>
            <?php endforeach; ?>
        </section>

        <details class="waf-surface waf-card waf-disclosure" data-waf-captcha>
            <summary><span>Каптча</span><span class="waf-chip waf-chip--neutral"><?= $config->captchaConfigured() ? 'Настроена' : 'Не настроена' ?></span></summary>
            <div class="waf-disclosure-body">
                <p class="waf-muted">С ключами Google reCAPTCHA v2 посетитель может самостоятельно снять блокировку.</p>
                <label class="waf-field" for="waf-captcha-site-key">
                    <span>Ключ сайта</span>
                    <?= Html::textInput('Waf[recaptchaSiteKey]', (string)$config->recaptchaSiteKey, ['id' => 'waf-captcha-site-key', 'autocomplete' => 'off']) ?>
                </label>
                <div class="waf-field">
                    <label for="waf-captcha-secret">Секретный ключ</label>
                    <div class="waf-input-action">
                        <?= Html::passwordInput('Waf[recaptchaSecret]', (string)$config->recaptchaSecret, ['id' => 'waf-captcha-secret', 'autocomplete' => 'off']) ?>
                        <button class="waf-button" type="button" data-waf-secret-toggle aria-controls="waf-captcha-secret" hidden>Показать</button>
                    </div>
                </div>
                <div class="waf-fields">
                    <label class="waf-field" for="waf-captcha-attempts">
                        <span>Попыток каптчи</span>
                        <input type="number" id="waf-captcha-attempts" name="Waf[captchaMaxAttempts]" min="1" max="100"
                               value="<?= (int)$config->captchaMaxAttempts ?>">
                    </label>
                    <label class="waf-field" for="waf-captcha-window">
                        <span>Окно попыток, мин.</span>
                        <input type="number" id="waf-captcha-window" name="Waf[captchaWindowMinutes]" min="1" max="1440"
                               step="any" value="<?= $units($config->captchaWindow, 60) ?>">
                    </label>
                </div>
            </div>
        </details>

        <div class="waf-save waf-surface">
            <div class="waf-button-group">
                <button type="submit" class="waf-button waf-button--primary">Сохранить настройки</button>
                <?php if ($saved !== []) : ?>
                    <button type="submit" name="wafReset" value="1" class="waf-button"
                            formaction="<?= Html::encode(\yii\helpers\Url::to(['reset'])) ?>"
                            formnovalidate data-waf-confirm="Вернуть настройки WAF из web/index.php?">Вернуть настройки из кода</button>
                <?php endif; ?>
            </div>
            <span class="waf-muted" data-waf-dirty role="status" hidden>Есть несохранённые изменения</span>
        </div>
    <?= Html::endForm() ?>

    <aside class="waf-side">
        <section class="waf-surface waf-card" id="waf-check">
            <h2><i class="fas fa-search" aria-hidden="true"></i> Проверка пути</h2>
            <p class="waf-muted">Покажет совпадение с действующим шаблоном.</p>
            <?= Html::beginForm(['index', '#' => 'waf-check'], 'post', ['class' => 'waf-check-path']) ?>
                <?= Html::hiddenInput('tab', 'settings') ?>
                <?= Html::textInput('check', $checkUri, ['maxlength' => 2048, 'placeholder' => '/catalog/item', 'aria-label' => 'Путь запроса', 'required' => true]) ?>
                <button type="submit" class="waf-button">Проверить</button>
            <?= Html::endForm() ?>
            <?php if ($checkUri !== '') : ?>
                <div class="waf-check-result waf-chip--<?= $checkPattern === null ? 'success' : 'notice' ?>" role="status">
                    <?= $checkPattern === null ? 'Совпадений с шаблонами нет.' : 'Совпадение: <code>' . Html::encode($checkPattern) . '</code>' ?>
                </div>
            <?php endif; ?>
        </section>

        <details class="waf-surface waf-card waf-disclosure">
            <summary>Параметры подключения</summary>
            <div class="waf-disclosure-body">
                <dl class="waf-facts">
                    <dt>Доверенные прокси</dt>
                    <dd><?= Html::encode($config->trustedProxies ? implode(', ', $config->trustedProxies) : 'Не заданы') ?></dd>
                    <dt>Заголовки с адресом</dt>
                    <dd><?= Html::encode($config->trustedHeaders ? implode(', ', $config->trustedHeaders) : 'Не заданы') ?></dd>
                    <dt>Хранилище</dt>
                    <dd><code><?= Html::encode($storageDir) ?></code></dd>
                </dl>
                <p class="waf-muted">Меняются в <code>web/index.php</code>.</p>
            </div>
        </details>
    </aside>
</div>
