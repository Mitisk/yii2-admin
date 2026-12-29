(() => {
    const dialog = document.getElementById('media-picker');
    const apply = dialog?.querySelector('#mp-apply');
    let selection, multiple, accept, excluded;

    function linkFor(item) {
        if (!item.url) return null;
        try {
            const url = new URL(item.url, location.href);
            if (['http:', 'https:'].includes(url.protocol)) return url;
        } catch {}
        return null;
    }
    function image(item) {
        return /^image\/(jpeg|gif|png|webp|avif)$/i.test(item.mime);
    }
    function refresh() {
        for (const tile of dialog.querySelectorAll('.ml-item')) {
            if (excluded.has(tile.dataset.id)) {
                tile.disabled = true;
                tile.title = 'Файл уже загружен в это поле';
            }
            tile.setAttribute('aria-pressed', String(selection.has(tile.dataset.id)));
        }
        const editor = dialog.dataset.mode !== 'field';
        dialog.querySelector('#mp-count').textContent = selection.size ? 'Выбрано ' + selection.size
            : editor ? 'Только постоянные ссылки' : multiple ? 'Можно выбрать несколько файлов' : 'Выберите один файл';
        apply.disabled = !selection.size && editor;
        apply.textContent = editor ? 'Выбрать' : 'Применить';
    }
    function open(mode, many, selected, omit, callback) {
        multiple = many;
        excluded = omit;
        selection = new Map(selected.map(item => [item.id, item]));
        accept = callback;
        dialog.dataset.mode = mode;
        dialog.querySelector('#mp-heading').textContent = mode === 'image' ? 'Выберите изображение' : 'Медиабиблиотека';
        dialog.showModal();
        dialog.dispatchEvent(new Event('browse'));
        refresh();
        dialog.querySelector('#ml-search').focus();
    }
    if (dialog) {
        dialog.addEventListener('rendered', refresh);
        dialog.addEventListener('pick', ({detail: item}) => {
            if (selection.has(item.id)) selection.delete(item.id);
            else {
                if (!multiple) selection.clear();
                selection.set(item.id, item);
            }
            refresh();
        });
        for (const button of dialog.querySelectorAll('.mp-close')) button.onclick = () => dialog.close();
        dialog.addEventListener('click', event => {
            if (event.target !== dialog) return;
            const rect = dialog.getBoundingClientRect();
            if (event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom) dialog.close();
        });
        dialog.addEventListener('keydown', event => {
            // Trumbowyg слушает Escape на body. Сначала закрываем только библиотеку.
            if (event.key === 'Escape') event.stopPropagation();
            if ((event.ctrlKey || event.metaKey) && event.code === 'KeyS') event.preventDefault();
        });
        apply.onclick = () => {
            dialog.close();
            accept(Array.from(selection.values()));
        };
    }

    function fieldPicker(field) {
        const marker = field.querySelector('.mp-marker');
        const openButton = field.querySelector('.mp-open');
        const list = field.querySelector('.mp-attached');
        const container = field.closest('fieldset');
        const many = field.dataset.multiple === '1';
        let linked = JSON.parse(field.dataset.linked);
        function render(changed) {
            list.replaceChildren();
            for (const item of linked) {
                const row = document.createElement('span');
                row.className = 'mp-chip';
                const url = linkFor(item);
                if (url && image(item)) {
                    const thumb = new Image();
                    thumb.loading = 'lazy';
                    const remove = () => thumb.remove();
                    thumb.onerror = item.thumbnail ? () => {
                        thumb.onerror = remove;
                        thumb.src = url.href;
                    } : remove;
                    thumb.src = item.thumbnail || url.href;
                    thumb.alt = '';
                    row.append(thumb);
                }
                const label = document.createElement(url ? 'a' : 'span');
                label.textContent = item.name;
                label.title = item.name;
                if (url) {
                    label.href = url.href;
                    label.target = '_blank';
                    label.rel = 'noopener noreferrer';
                }
                row.append(label);
                if (marker) {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = marker.name;
                    input.value = item.id;
                    const remove = document.createElement('button');
                    remove.type = 'button';
                    remove.textContent = '×';
                    remove.title = 'Отвязать файл';
                    remove.setAttribute('aria-label', 'Отвязать ' + item.name);
                    remove.onclick = () => {
                        linked = linked.filter(entry => entry !== item);
                        render(true);
                    };
                    row.append(input, remove);
                }
                list.append(row);
            }
            if (marker) {
                marker.disabled = false;
                if (changed) marker.dispatchEvent(new Event('change', {bubbles: true}));
            }
        }
        render(false);
        if (!many && marker) {
            container.addEventListener('change', event => {
                if (event.target.type === 'file' && event.target.files?.length) {
                    linked = [];
                    render(true);
                }
            }, true);
        }
        if (!dialog || !openButton) return;
        openButton.onclick = () => {
            const omit = new Set(Array.from(container.querySelectorAll('.fileuploader-item input[type=hidden]:not(.js-temp-name)'), el => el.value));
            open('field', many, linked, omit, chosen => {
                if (!many && chosen.length) {
                    for (const button of container.querySelectorAll('.fileuploader-action-remove')) button.click();
                }
                linked = chosen;
                render(true);
            });
        };
    }

    function addModalPicker() {
        // Trumbowyg создаёт окно в конце body и вызывает tbwmodalopen на своём textarea.
        const modal = jQuery('.trumbowyg-modal').last()[0];
        const form = modal?.querySelector('form');
        const url = form?.querySelector('input[name=url]');
        const alt = form?.querySelector('input[name=alt]');
        const text = form?.querySelector('input[name=text]');
        if (!url || (!alt && !text) || form.querySelector('.mp-open')) return;

        modal.classList.add('mp-modal');
        if (!dialog || this.readOnly || this.disabled) return;
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'mp-open mp-editor';
        button.setAttribute('aria-haspopup', 'dialog');
        button.setAttribute('aria-controls', dialog.id);
        const icon = document.createElement('i');
        icon.className = 'icon-folder';
        button.append(icon, 'Медиабиблиотека');
        button.onclick = () => open(alt ? 'image' : 'editor', false, [], new Set(), ([item]) => {
            if (!item || item.private || !form.isConnected) return;
            const source = linkFor(item);
            if (!source) return;
            // Почтовый клиент не может разрешить относительную ссылку на сайт.
            url.value = source.origin === location.origin && !this.matches('[data-et-body]')
                ? source.pathname + source.search : source.href;
            url.dispatchEvent(new Event('input', {bubbles: true}));
            if (alt && !alt.value) alt.value = item.alt || '';
            // Trumbowyg принимает текст ссылки как HTML.
            if (text && !text.value) text.value = jQuery('<span>').text(item.name).html();
            (alt || text).focus();
        });
        form.querySelector('button[type=submit]').before(button);
    }
    function prepareEditor() {
        const editor = jQuery(this).data('trumbowyg');
        if (!editor || this.readOnly || this.disabled) return;
        if (editor.o.lang === 'ru') {
            Object.assign(editor.lang, {width: 'Ширина', target: 'Открыть', _self: 'В этой вкладке', _blank: 'В новой вкладке'});
        }
        // Панель HTML-блока из модуля контента по умолчанию содержит только вставку ссылки.
        if (!this.matches('[data-cb-editor="html"]') || editor.$btnPane.find('.trumbowyg-insertImage-button').length) return;
        editor.$btnPane.find('.trumbowyg-link-button').first().after(editor.buildBtn('insertImage'));
    }

    jQuery(document).on('tbwmodalopen', 'textarea', addModalPicker)
        .on('tbwinit', 'textarea', prepareEditor);
    jQuery(() => {
        document.querySelectorAll('.mp-field').forEach(fieldPicker);
        jQuery('.trumbowyg-box textarea').each(prepareEditor);
    });
})();
