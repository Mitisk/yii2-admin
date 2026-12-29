(() => {
    const root = document.getElementById('media-library');
    if (!root) return;
    const $ = selector => root.querySelector(selector);
    const urls = JSON.parse(root.dataset.urls);
    const chooser = root.closest('#media-picker');
    const file = $('#ml-file'), search = $('#ml-search'), type = $('#ml-type');
    const from = $('#ml-from'), to = $('#ml-to'), items = $('#ml-items'), empty = $('#ml-empty');
    const detail = $('#ml-detail'), folderDialog = $('#ml-folder-dialog');
    const alertBox = $('#ml-alert');
    let folder = '', page = 1, folders = [], version = 0, timer, uploading = false, current;
    const node = (tag, cls, text) => {
        const el = document.createElement(tag);
        el.className = cls;
        if (text !== undefined) el.textContent = text;
        return el;
    };
    const icon = name => node('i', 'icon-' + name);
    const size = value => {
        let n = Number(value), i = 0;
        while (n >= 1024 && i < 3) { n /= 1024; i++; }
        return n.toLocaleString('ru', {maximumFractionDigits: 1}) + ' ' + ['Б', 'КБ', 'МБ', 'ГБ'][i];
    };
    function date(value) {
        const parts = value?.split(' ');
        return parts ? parts[0].split('-').reverse().join('.') + ' ' + (parts[1] || '').slice(0, 5) : '—';
    }
    function publicUrl(value) {
        if (!value) return null;
        try {
            const url = new URL(value, location.href);
            if (['http:', 'https:'].includes(url.protocol)) return url.href;
        } catch {}
        return null;
    }
    function message(text) {
        alertBox.hidden = !text;
        alertBox.textContent = text;
    }
    async function request(action, params) {
        const url = new URL(urls[action], location.href);
        const headers = {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'};
        const options = {headers};
        if (action === 'browse' || action === 'usage') {
            for (const [key, value] of Object.entries(params)) if (value !== '') url.searchParams.set(key, value);
        } else {
            headers['X-CSRF-Token'] = yii.getCsrfToken();
            options.method = 'POST';
            options.body = new FormData();
            for (const [key, value] of Object.entries(params)) options.body.append(key, value);
        }
        let response;
        try { response = await fetch(url, options); }
        catch { throw new Error('Нет связи с сервером. Повторите попытку.'); }
        const data = await response.json().catch(() => null);
        if (!response.ok || !data) {
            if (response.status === 413) throw new Error('Сервер отклонил слишком большой файл.');
            throw new Error(response.status < 500 && data?.message || 'Не удалось выполнить запрос. Обновите страницу.');
        }
        return data;
    }

    function preview(item, large = false) {
        const url = publicUrl(item.url);
        const kind = item.mime.split('/')[0];
        const box = node('span', 'ml-thumb');
        box.dataset.kind = kind;
        const fallback = () => box.replaceChildren(icon(({image: 'image', video: 'video', audio: 'music'})[kind] || 'file-text'));
        if (url && /^image\/(jpeg|png|gif|webp|avif)$/i.test(item.mime)) {
            const img = new Image();
            img.alt = '';
            img.loading = 'lazy';
            img.referrerPolicy = 'no-referrer';
            img.onerror = fallback;
            img.src = url;
            box.append(img);
        } else if (large && url && ['audio', 'video'].includes(kind)) {
            const player = node(kind, '');
            player.controls = true;
            player.preload = 'metadata';
            player.src = url;
            player.onerror = fallback;
            box.append(player);
        } else {
            fallback();
        }
        return box;
    }
    function tile(item) {
        const button = node('button', 'ml-item');
        button.title = item.name;
        const ext = item.name.includes('.') ? item.name.split('.').pop() : item.mime.split('/').pop();
        button.append(preview(item), node('span', 'ml-item-name', item.name),
            node('span', 'ml-ext', ext.toUpperCase()), node('span', 'ml-size', size(item.size)),
            node('span', 'ml-date', date(item.date)));
        if (chooser) {
            button.dataset.id = item.id;
            button.disabled = chooser.dataset.mode !== 'field' && !publicUrl(item.url);
            button.addEventListener('click', () => chooser.dispatchEvent(new CustomEvent('pick', {detail: item})));
        } else {
            button.addEventListener('click', () => showFile(item));
        }
        return button;
    }
    function renderFolders(data) {
        const nav = $('#ml-folders');
        nav.replaceChildren();
        const all = [{id: '', name: 'Все файлы', count: data.all}, {id: 0, name: 'Без папки', count: data.unfiled}, ...folders];
        for (const entry of all) {
            const id = String(entry.id);
            const button = node('button', 'ml-folder');
            button.dataset.folder = id;
            button.title = entry.name;
            button.append(icon(id === '' ? 'grid' : 'folder'), node('span', '', entry.name), node('small', '', entry.count));
            if (folder === id) {
                button.setAttribute('aria-current', 'true');
                $('#ml-title').textContent = entry.name;
            }
            button.onclick = () => { folder = id; load(); };
            nav.append(button);
        }
        if (file) $('#ml-edit').hidden = !(Number(folder) > 0);
    }
    function reset() {
        search.value = from.value = to.value = '';
        type.tomselect.setValue('', true);
        load();
    }
    function render(data) {
        page = data.page;
        folders = data.folders;
        renderFolders(data);
        $('#ml-count').textContent = data.total;
        items.replaceChildren(...data.items.map(tile));
        chooser?.dispatchEvent(new Event('rendered'));
        $('#ml-pager').hidden = data.pages < 2;
        $('#ml-pager span').textContent = page + ' из ' + data.pages;
        $('#ml-prev').disabled = page === 1;
        $('#ml-next').disabled = page === data.pages;
        empty.hidden = !!data.total;
        const filtered = search.value.trim() || type.value || from.value || to.value;
        $('#ml-empty i').className = 'icon-' + (filtered ? 'search' : file ? 'upload-cloud' : 'folder');
        $('#ml-empty strong').textContent = filtered ? 'Ничего не найдено' : folder ? 'В этой папке пока нет файлов' : 'Здесь появятся ваши файлы';
        $('#ml-empty span').textContent = filtered ? 'Попробуйте другое название или измените фильтры.'
            : file ? 'Перетащите файлы сюда или выберите их на устройстве.' : '';
        $('#ml-empty button').hidden = !filtered && !file;
        $('#ml-empty button').textContent = filtered ? 'Сбросить поиск и фильтры' : 'Выбрать файлы';
        $('#ml-empty button').onclick = filtered ? reset : () => file.click();
    }
    async function load(target = 1) {
        clearTimeout(timer);
        const id = ++version;
        message('');
        const count = [type.value, from.value || to.value].filter(Boolean).length;
        $('#ml-filter-count').hidden = !count;
        $('#ml-filter-count').textContent = count;
        items.setAttribute('aria-busy', 'true');
        try {
            if (from.value && to.value && from.value > to.value) throw new Error('Начало периода должно быть раньше окончания.');
            const data = await request('browse', {folder, q: search.value.trim(), type: type.value, from: from.value, to: to.value, page: target, picker: chooser?.dataset.mode || ''});
            if (id === version) render(data);
        } catch (error) {
            if (id === version) {
                message(error.message);
                items.replaceChildren();
                $('#ml-count').textContent = '';
                $('#ml-pager').hidden = empty.hidden = true;
            }
        } finally {
            if (id === version) items.removeAttribute('aria-busy');
        }
    }

    const picker = select => new TomSelect(select, {controlInput: null, allowEmptyOption: true, onDelete: () => false});
    picker(type);
    $('#ml-toggle').onclick = event => {
        const filters = $('#ml-filters');
        filters.hidden = !filters.hidden;
        event.currentTarget.setAttribute('aria-expanded', String(!filters.hidden));
    };
    for (const control of [type, from, to]) control.addEventListener('change', () => load());
    search.oninput = () => {
        clearTimeout(timer);
        ++version;
        timer = setTimeout(load, 240);
    };
    $('#ml-reset').onclick = reset;
    $('#ml-prev').onclick = () => load(page - 1);
    $('#ml-next').onclick = () => load(page + 1);
    const modes = root.querySelectorAll('[data-mode]');
    function view(mode) {
        root.dataset.view = mode;
        modes.forEach(b => b.setAttribute('aria-pressed', String(mode === b.dataset.mode)));
    }
    view('grid');
    try { if (localStorage.getItem('admin.media.view') === 'list') view('list'); } catch {}
    modes.forEach(b => b.onclick = () => {
        view(b.dataset.mode);
        try { localStorage.setItem('admin.media.view', b.dataset.mode); } catch {}
    });
    for (const close of root.querySelectorAll('[data-close]')) close.onclick = () => close.closest('dialog').close();
    for (const dialog of root.querySelectorAll('dialog')) dialog.addEventListener('click', e => {
        const b = dialog.getBoundingClientRect();
        if (e.target === dialog && (e.clientX < b.left || e.clientX > b.right || e.clientY < b.top || e.clientY > b.bottom)) dialog.close();
    });

    const move = file ? picker($('#ml-move')) : null;
    const info = $('#ml-detail [role=status]');
    const usage = $('#ml-usage'), deleteButton = $('#ml-delete');
    async function showUsage(item) {
        if (deleteButton) deleteButton.hidden = true;
        usage.textContent = 'Проверяем использование…';
        try {
            const data = await request('usage', {id: item.id});
            if (current !== item) return;
            usage.replaceChildren(node('strong', '', 'Где используется'));
            if (!data.items.length) usage.append(node('span', '', 'Привязок не найдено'));
            for (const ref of data.items) {
                const link = node(ref.url ? 'a' : 'span', '', ref.name);
                if (ref.url) link.href = ref.url;
                usage.append(link);
            }
            if (deleteButton) deleteButton.hidden = !data.canDelete;
        } catch (error) {
            if (current === item) usage.textContent = error.message;
        }
    }
    if (deleteButton) deleteButton.onclick = async () => {
        const item = current;
        if (!confirm('Удалить «' + item.name + '» из хранилища? Внешние ссылки перестанут работать.')) return;
        deleteButton.disabled = true;
        try {
            await request('delete', {id: item.id});
            if (current === item) detail.close();
            await load(page);
        } catch (error) {
            if (current === item) {
                info.textContent = error.message;
                showUsage(item);
            }
        } finally { deleteButton.disabled = false; }
    };
    function showFile(item) {
        current = item;
        showUsage(item);
        info.textContent = '';
        $('#ml-preview').replaceChildren(preview(item, true));
        $('#ml-filename').textContent = item.name;
        const dl = $('#ml-detail dl');
        dl.replaceChildren();
        const storage = {local: 'Локальное', s3: 'S3', ftp: 'FTP'};
        for (const [label, value] of Object.entries({
            'Размер': size(item.size), 'Формат': item.mime, 'Загружен': date(item.date),
            'Хранилище': storage[item.storage] || item.storage, 'ID': item.id
        })) dl.append(node('dt', '', label), node('dd', '', value));
        if (move) {
            move.clear(true);
            move.clearOptions();
            move.addOption({value: '0', text: 'Без папки'});
            for (const entry of folders) move.addOption({value: String(entry.id), text: entry.name});
            move.setValue(String(item.folder || 0), true);
        }
        const url = publicUrl(item.url);
        $('#ml-copy').lastChild.textContent = item.private ? 'Временная ссылка' : 'Скопировать ссылку';
        if (item.private) info.textContent = 'Приватный S3. Ссылка действует до 15 минут с момента загрузки списка.';
        $('#ml-open').hidden = $('#ml-copy').hidden = !url;
        if (url) $('#ml-open').href = url;
        else info.textContent = 'Для файла нет публичной ссылки.';
        detail.showModal();
    }
    detail.onclose = () => $('#ml-preview').replaceChildren();
    detail.addEventListener('keydown', event => {
        if (event.key === 'Escape' && !move?.isOpen) {
            event.preventDefault();
            detail.close();
        }
    }, true);
    $('#ml-copy').onclick = async () => {
        const url = $('#ml-open').href;
        try {
            await navigator.clipboard.writeText(url);
            info.textContent = 'Ссылка скопирована';
        } catch {
            const field = node('input', '');
            field.readOnly = true;
            field.value = url;
            info.replaceChildren(field);
            field.select();
            if (document.execCommand('copy')) info.textContent = 'Ссылка скопирована';
            else info.prepend('Скопируйте выделенную ссылку');
        }
    };
    if (chooser) {
        chooser.addEventListener('browse', () => {
            folder = '';
            type.closest('label').hidden = chooser.dataset.mode === 'image';
            items.replaceChildren();
            reset();
        });
        return;
    }
    load();
    if (!file) return;
    move.on('change', async value => {
        const item = current;
        move.disable();
        try {
            await request('move', {id: item.id, folder: value});
            item.folder = value;
            if (item === current) info.textContent = 'Папка изменена';
            await load(page);
        } catch (error) {
            if (item === current) {
                info.textContent = error.message;
                move.setValue(String(item.folder || 0), true);
            }
        } finally { move.enable(); }
    });

    const name = $('#ml-name'), remove = $('#ml-remove'), form = $('#ml-folder-dialog form');
    const submit = form.querySelector('[type=submit]');
    let editing, deleting;
    function openFolder(edit) {
        editing = edit ? folder : '';
        deleting = false;
        $('#ml-folder-title').textContent = edit ? 'Изменить папку' : 'Новая папка';
        name.value = edit ? $('#ml-title').textContent : '';
        name.disabled = false;
        remove.hidden = !edit;
        submit.textContent = edit ? 'Сохранить' : 'Создать';
        form.querySelector('p').hidden = true;
        form.querySelector('[role=alert]').textContent = '';
        folderDialog.showModal();
        name.select();
    }
    $('#ml-add').onclick = () => openFolder(false);
    $('#ml-edit').onclick = () => openFolder(true);
    remove.onclick = () => {
        deleting = true;
        name.disabled = remove.hidden = true;
        form.querySelector('p').hidden = false;
        $('#ml-folder-title').textContent = 'Удалить папку?';
        submit.textContent = 'Подтвердить удаление';
    };
    form.onsubmit = async event => {
        event.preventDefault();
        submit.disabled = remove.disabled = true;
        try {
            const result = await request(deleting ? 'remove-folder' : 'folder', {id: editing, name: name.value});
            folder = deleting ? '0' : String(result.id);
            folderDialog.close();
            reset();
        } catch (error) {
            form.querySelector('[role=alert]').textContent = error.message;
        } finally { submit.disabled = remove.disabled = false; }
    };
    const progress = $('#ml-progress'), uploadButton = $('#ml-upload');
    async function upload(files) {
        if (!files.length || uploading) return;
        if (files.length > Number(root.dataset.maxCount)) {
            message('За один раз можно загрузить до ' + root.dataset.maxCount + ' файлов. Выберите меньше файлов.');
            return;
        }
        message('');
        const target = folder;
        const errors = [];
        uploading = uploadButton.disabled = file.disabled = true;
        progress.hidden = false;
        progress.replaceChildren();
        const status = node('span', '');
        progress.append(status);
        for (const [index, entry] of files.entries()) {
            status.textContent = 'Загрузка ' + (index + 1) + ' из ' + files.length + ' · ' + entry.name;
            try {
                if (entry.size > Number(root.dataset.limit)) throw new Error('Файл слишком большой.');
                await request('upload', {file: entry, folder: target, batchSize: files.length});
            } catch (error) {
                errors.push(node('div', 'ml-error', entry.name + ' · ' + error.message));
            }
        }
        status.textContent = 'Загружено ' + (files.length - errors.length) + ' из ' + files.length;
        const close = node('button', 'ml-icon');
        close.append(icon('x'));
        close.setAttribute('aria-label', 'Скрыть результат загрузки');
        close.onclick = () => { progress.hidden = true; };
        progress.append(close, ...errors);
        uploading = uploadButton.disabled = file.disabled = false;
        if (files.length > errors.length) {
            if (folder === target) reset();
            else load(page);
        }
    }
    uploadButton.onclick = () => file.click();
    file.onchange = () => {
        const files = Array.from(file.files);
        file.value = '';
        upload(files);
    };
    const overlay = $('#ml-drop');
    document.addEventListener('dragover', event => {
        if (!event.dataTransfer.types.includes('Files')) return;
        event.preventDefault();
        if (!uploading && !root.querySelector('dialog[open]')) overlay.hidden = false;
    });
    document.addEventListener('dragleave', event => {
        if (!event.relatedTarget) overlay.hidden = true;
    });
    document.addEventListener('drop', event => {
        if (!event.dataTransfer.types.includes('Files')) return;
        event.preventDefault();
        overlay.hidden = true;
        if (!root.querySelector('dialog[open]')) upload(Array.from(event.dataTransfer.files));
    });
})();
