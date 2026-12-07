(function () {
    'use strict';

    var root = document.querySelector('[data-update]');
    if (!root) { return; }

    var initial = JSON.parse(root.dataset.state);
    var states = JSON.parse(root.dataset.states);
    var buttons = Array.from(root.querySelectorAll('[data-update-mode]'));
    var retryCommand = root.querySelector('[data-update-retry-command]');
    var operation = root.querySelector('[data-update-operation]');
    var message = root.querySelector('[data-update-message]');
    var logTitle = root.querySelector('[data-update-log-title]');
    var log = root.querySelector('#update-log');
    var empty = root.querySelector('[data-update-log-empty]');
    var emptyMessage = empty.querySelector('span');
    var copyLog = root.querySelector('[data-update-log-copy]');
    var logEnd = root.querySelector('[data-update-log-end]');
    var exits = root.querySelector('[data-update-exit]');
    var times = Array.from(root.querySelectorAll('[data-update-time]'));
    var cli = root.querySelector('#update-cli');
    var logPanel = root.querySelector('[data-update-log-panel]');
    var packageSearch = root.querySelector('[data-package-search]');
    var timer = null;
    var busy = false;
    var noLogText = emptyMessage.dataset.defaultText;
    var requestHeaders = {'X-Requested-With': 'XMLHttpRequest'};
    var format = new Intl.DateTimeFormat('ru-RU', {
        timeZone: root.dataset.timeZone,
        year: 'numeric', month: '2-digit', day: '2-digit',
        hour: '2-digit', minute: '2-digit', second: '2-digit'
    });

    function atLogEnd() {
        return log.scrollHeight - log.clientHeight - log.scrollTop < 24;
    }

    function updateLogControls() {
        logEnd.hidden = log.hidden || atLogEnd();
        copyLog.hidden = log.hidden;
    }

    function paint(state, output) {
        var status = states[state.status] || states.idle;
        var hasOutput = Boolean(output);
        var shouldFollow = log.hidden || atLogEnd();
        busy = status[1] === 'active';
        operation.dataset.tone = status[1];
        setText(operation, status[0]);
        setText(message, state.message || status[2]);
        buttons.forEach(function (button) {
            var retry = button.dataset.updateMode === 'retry-finish';
            button.hidden = retry && (!state.finish_pending || (logPanel && button.dataset.available !== '1'));
            button.disabled = busy || button.hidden || button.dataset.available !== '1';
        });
        if (retryCommand) { retryCommand.hidden = !state.finish_pending; }

        logTitle.textContent = state.status !== 'idle' && state.label ? state.label : 'Журнал операции';
        log.hidden = !hasOutput;
        empty.hidden = hasOutput;
        emptyMessage.textContent = busy ? 'Ожидаем вывод процесса…' : noLogText;
        if (hasOutput && log.textContent !== output) {
            log.textContent = output;
            if (shouldFollow) { log.scrollTop = log.scrollHeight; }
        } else if (!hasOutput) {
            log.textContent = '';
        }
        updateLogControls();

        times.forEach(function (item) {
            var timestamp = Number(state[item.dataset.updateTime]) || 0;
            var time = item.querySelector('time');
            item.hidden = !timestamp;
            if (timestamp) {
                var date = new Date(timestamp * 1000);
                time.dateTime = date.toISOString();
                time.textContent = format.format(date).replace(',', '');
            }
        });
        exits.hidden = state.exit_code == null;
        exits.querySelector('strong').textContent = exits.hidden ? '' : state.exit_code;
    }

    function setText(element, text) {
        if (element.textContent !== text) { element.textContent = text; }
    }

    function showGuide(mode) {
        var dialog = document.getElementById('update-guide-' + mode);
        if (!dialog || dialog.open || typeof dialog.showModal !== 'function') { return false; }
        dialog.showModal();
        return true;
    }

    function showFinishedGuide(state) {
        if (state.status !== 'finished' || !state.finished_at) { return; }
        var key = 'admin-update-guide';
        var value = [state.mode, state.started_at, state.finished_at].join(':');
        try {
            if (localStorage.getItem(key) === value) { return; }
        } catch (error) {
            showGuide(state.mode);
            return;
        }
        if (showGuide(state.mode)) {
            try { localStorage.setItem(key, value); } catch (error) { /* Руководство уже открыто. */ }
        }
    }

    function decode(response) {
        if (!response.ok) { throw new Error('HTTP ' + response.status); }
        return response.json();
    }

    function schedulePoll() {
        if (timer !== null || !busy) { return; }
        timer = setTimeout(poll, 1800);
    }

    function poll() {
        timer = null;
        fetch(root.dataset.statusUrl, {credentials: 'same-origin', headers: requestHeaders, cache: 'no-store'})
            .then(decode)
            .then(function (data) {
                var state = data.state;
                lastState = state;
                paint(state, data.log || '');
                if (state.status === 'finished' && state.mode !== 'preview') {
                    message.textContent = (state.message || 'Обновление завершено.') + ' Страница обновится.';
                    buttons.forEach(function (button) { button.disabled = true; });
                    setTimeout(function () { location.reload(); }, 2500);
                } else {
                    schedulePoll();
                }
            }).catch(function () {
                message.textContent = 'Связь с сервером прервалась. Продолжаем проверять статус.';
                schedulePoll();
            });
    }

    var lastState = initial;
    function start(button) {
        if (busy) { return; }
        var mode = button.dataset.updateMode;
        var confirmations = {
            update: 'Запустить обновление админки? Во время установки пакетов админка может быть недоступна несколько секунд.',
            'install-content': 'Установить пакет контента и применить миграции?',
            'install-waf': 'Установить пакет WAF?',
            'install-s3': 'Установить AWS SDK для S3?',
            'install-xlsx': 'Установить библиотеку для экспорта в XLSX?',
            'update-all': 'Обновить все зависимости в пределах ограничений composer.json?'
        };
        var confirmation = mode.startsWith('update-package:')
            ? 'Обновить ' + mode.slice('update-package:'.length) + ' и его зависимости?'
            : confirmations[mode];
        if (confirmation && !window.confirm(confirmation)) { return; }
        if (logPanel) {
            logPanel.open = true;
            logPanel.scrollIntoView({block: 'nearest'});
        }
        var before = log.textContent;
        var form = new FormData();
        form.append(yii.getCsrfParam(), yii.getCsrfToken());
        form.append('mode', mode);
        paint({
            status: 'starting', mode: mode, label: button.getAttribute('aria-label') || button.textContent.trim(),
            finish_pending: lastState.finish_pending
        }, '');

        fetch(root.dataset.startUrl, {
            method: 'POST', body: form, credentials: 'same-origin', headers: requestHeaders
        }).then(decode).then(function (data) {
            if (!data.success) {
                paint(lastState, before);
                message.textContent = data.message || 'Запуск завершился ошибкой.';
                return;
            }
            lastState = data.state;
            schedulePoll();
        }).catch(function () {
            message.textContent = 'Сервер не подтвердил запуск. Проверяем состояние операции.';
            schedulePoll();
        });
    }

    function copyWithSelection(text, button) {
        var field = document.createElement('textarea');
        field.value = text;
        field.className = 'upd-copy-buffer';
        field.readOnly = true;
        (button.closest('dialog') || root).appendChild(field);
        field.select();
        try {
            if (!document.execCommand('copy')) { throw new Error('Copy unavailable'); }
        } finally {
            field.remove();
            button.focus({preventScroll: true});
        }
    }

    function copy(button) {
        var target = document.getElementById(button.dataset.updateCopy);
        var label = button.querySelector('span');
        var text = target.textContent.trimEnd();
        if (button.dataset.copyBusy === '1') { return; }
        button.dataset.copyBusy = '1';
        var task = navigator.clipboard && navigator.clipboard.writeText
            ? navigator.clipboard.writeText(text).catch(function () { copyWithSelection(text, button); })
            : Promise.resolve().then(function () { copyWithSelection(text, button); });
        task.then(function () {
            label.textContent = 'Скопировано';
        }, function () {
            var range = document.createRange();
            range.selectNodeContents(target);
            var selection = window.getSelection();
            selection.removeAllRanges();
            selection.addRange(range);
            label.textContent = 'Текст выделен';
        }).then(function () {
            setTimeout(function () {
                label.textContent = 'Копировать';
                button.dataset.copyBusy = '0';
            }, 1600);
        });
    }

    root.addEventListener('click', function (event) {
        var button = event.target.closest('button[data-update-mode]');
        var copyButton = event.target.closest('[data-update-copy]');
        var guideButton = event.target.closest('[data-update-guide]');
        if (button) { start(button); }
        if (copyButton) { copy(copyButton); }
        if (guideButton) { showGuide(guideButton.dataset.updateGuide); }
        if (cli && event.target.closest('[data-update-cli]')) { cli.open = true; }
    });
    log.addEventListener('scroll', updateLogControls, {passive: true});
    window.addEventListener('resize', updateLogControls);
    logEnd.addEventListener('click', function () { log.scrollTop = log.scrollHeight; log.focus({preventScroll: true}); });

    if (cli && (location.hash === '#update-cli' || location.hash.startsWith('#dependency-command-'))) { cli.open = true; }
    if (packageSearch) {
        var packageRows = Array.from(root.querySelectorAll('[data-package-row]'));
        var packageEmpty = root.querySelector('[data-package-empty]');
        packageSearch.addEventListener('input', function () {
            var query = packageSearch.value.trim().toLowerCase();
            var count = 0;
            packageRows.forEach(function (row) {
                row.hidden = !row.dataset.packageRow.toLowerCase().includes(query);
                if (!row.hidden) { count += 1; }
            });
            packageEmpty.hidden = count > 0;
        });
    }
    paint(initial, log.textContent);
    showFinishedGuide(initial);
    if (busy) {
        log.scrollTop = log.scrollHeight;
        schedulePoll();
    }
})();
