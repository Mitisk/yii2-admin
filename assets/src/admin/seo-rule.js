(function () {
    'use strict';

    var rules = document.querySelector('[data-seo-rules]');
    if (rules) {
        var feedback = rules.querySelector('[data-seo-feedback]');
        rules.addEventListener('click', async function (event) {
            var button = event.target.closest('[data-seo-toggle]');
            if (!button || button.disabled) { return; }
            button.disabled = true;
            feedback.hidden = true;
            try {
                var params = new URLSearchParams();
                params.set('id', button.dataset.seoToggle);
                params.set(yii.getCsrfParam(), yii.getCsrfToken());
                var response = await fetch(rules.dataset.toggleUrl, {
                    method: 'POST',
                    headers: {'X-Requested-With': 'XMLHttpRequest'},
                    credentials: 'same-origin',
                    body: params
                });
                if (!response.ok) { throw new Error('HTTP ' + response.status); }
                var result = await response.json();
                if (!result.success) { throw new Error('Status was not saved'); }
                button.textContent = result.is_active ? 'Активно' : 'Выключено';
                button.setAttribute('aria-pressed', String(result.is_active));
                if (rules.hasAttribute('data-checked-url') || new URLSearchParams(location.search).get('SeoRule[is_active]')) {
                    window.location.reload();
                    return;
                }
            } catch (error) {
                feedback.textContent = 'Не удалось изменить статус правила. Обновите список перед повтором.';
                feedback.hidden = false;
            }
            button.disabled = false;
        });
    }

    var editor = document.querySelector('[data-seo-editor]');
    if (!editor) { return; }
    var fields = {};
    editor.querySelectorAll('[data-seo-field]').forEach(function (field) {
        fields[field.dataset.seoField] = field;
    });
    var outputs = {};
    editor.querySelectorAll('[data-seo-text]').forEach(function (output) {
        outputs[output.dataset.seoText] = output;
    });
    var image = editor.querySelector('[data-seo-image]');
    var noindex = editor.querySelector('[data-seo-noindex]');
    var titleCount = editor.querySelector('[data-seo-count="title"]');
    var descriptionCount = editor.querySelector('[data-seo-count="description"]');

    function preview() {
        var title = fields.title.value;
        var description = fields.description.value;
        var imageUrl = fields['og-image'].value.trim();
        outputs.title.textContent = title || 'Заголовок страницы';
        outputs.description.textContent = description || 'Здесь появится описание.';
        outputs['og-title'].textContent = fields['og-title'].value || title || 'Заголовок ссылки';
        outputs['og-description'].textContent = fields['og-description'].value || description || 'Здесь появится описание ссылки.';
        titleCount.textContent = Array.from(title).length;
        descriptionCount.textContent = Array.from(description).length;
        image.querySelector('code').textContent = imageUrl;
        image.hidden = imageUrl === '';
        noindex.hidden = !/\bnoindex\b/i.test(fields.robots.value);
    }

    editor.addEventListener('input', preview);
    editor.addEventListener('click', function (event) {
        var option = event.target.closest('[data-seo-robots]');
        if (option) {
            fields.robots.value = option.dataset.seoRobots;
            fields.robots.dispatchEvent(new Event('input', {bubbles: true}));
        }
    });
    preview();
})();
