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
    const review = $('#ml-review'), check = $('#ml-check'), report = $('#ml-report');
    const batch = $('#ml-batch'), choose = $('#ml-select'), selection = new Set();
    let selecting = false, batchBusy = false, scanSkipped = 0;
    let folder = '', page = 1, folders = [], version = 0, timer, uploading = false, current;
    let trashDays = 0;
    const inTrash = () => folder === 'trash';
    const trashDate = seconds => new Date(seconds * 1000).toLocaleDateString('ru');
    const node = (tag, cls, text) => {
        const el = document.createElement(tag);
        el.className = cls;
        if (text !== undefined) el.textContent = text;
        return el;
    };
    const icon = name => node('i', 'icon-' + name);
    const size = value => {
        let n = Number(value), i = 0;
        while (n >= 1024 && i < 4) { n /= 1024; i++; }
        return n.toLocaleString('ru', {maximumFractionDigits: 1}) + ' ' + ['Б', 'КБ', 'МБ', 'ГБ', 'ТБ'][i];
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
        if (['browse', 'usage', 'stats'].includes(action)) {
            for (const [key, value] of Object.entries(params)) if (value !== '') url.searchParams.set(key, value);
        } else {
            headers['X-CSRF-Token'] = yii.getCsrfToken();
            options.method = 'POST';
            options.body = new FormData();
            for (const [key, value] of Object.entries(params)) {
                if (Array.isArray(value)) value.forEach(v => options.body.append(key + '[]', v));
                else options.body.append(key, value);
            }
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

    const observer = window.IntersectionObserver && new IntersectionObserver(entries => {
        for (const {target, isIntersecting} of entries) {
            if (!isIntersecting || !target.isConnected) continue;
            observer.unobserve(target);
            target.src = target.dataset.src;
            delete target.dataset.src;
        }
    }, {rootMargin: '120px'});

    function preview(item, large = false) {
        let url = publicUrl(item.url);
        if (url && item.previewVersion && !item.private) {
            const fresh = new URL(url);
            fresh.searchParams.set('v', item.previewVersion);
            url = fresh.href;
        }
        const original = url;
        if (!large && item.thumbnail) url = publicUrl(item.thumbnail) || original;
        const kind = item.mime.split('/')[0];
        const box = node('span', 'ml-thumb');
        box.dataset.kind = kind;
        const fallback = () => box.replaceChildren(icon(({image: 'image', video: 'video', audio: 'music'})[kind] || 'file-text'));
        if (url && /^image\/(jpeg|png|gif|webp|avif)$/i.test(item.mime)) {
            const img = new Image();
            img.alt = '';
            img.loading = large ? 'eager' : 'lazy';
            img.decoding = 'async';
            img.referrerPolicy = 'no-referrer';
            img.onerror = () => {
                if (!original || url === original) return fallback();
                img.onerror = fallback;
                img.src = original;
            };
            if (observer && !large) {
                img.dataset.src = url;
                observer.observe(img);
            } else img.src = url;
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
            node('span', 'ml-date', item.trashedAt ? 'В корзине с ' + trashDate(item.trashedAt) : date(item.date)));
        if (chooser) {
            button.dataset.id = item.id;
            button.disabled = chooser.dataset.mode !== 'field' && !publicUrl(item.url);
            button.addEventListener('click', () => chooser.dispatchEvent(new CustomEvent('pick', {detail: item})));
        } else {
            button.dataset.id = item.id;
            if (item.group) {
                button.append(node('span', 'ml-group', '#' + item.group.id + ' · ' + item.group.count + ' шт.'));
            }
            button.addEventListener('click', () => {
                if (!selecting) return showFile(item);
                if (batchBusy) return;
                if (selection.has(item.id)) selection.delete(item.id);
                else if (selection.size < Number(batch.dataset.limit)) selection.add(item.id);
                else return message('За один раз можно выбрать до ' + batch.dataset.limit + ' файлов.');
                updateSelection();
            });
        }
        return button;
    }
    function renderFolders(data) {
        const nav = $('#ml-folders');
        nav.replaceChildren();
        const all = [{id: '', name: 'Все файлы', count: data.all}, {id: 0, name: 'Без папки', count: data.unfiled}, ...folders];
        if (file && !chooser) all.push({id: 'trash', name: 'Корзина', count: data.trash});
        for (const entry of all) {
            const id = String(entry.id);
            const button = node('button', 'ml-folder');
            button.dataset.folder = id;
            button.title = entry.name;
            const trash = id === 'trash';
            if (trash) button.classList.add('ml-trash');
            button.append(icon(trash ? 'trash-2' : id === '' ? 'grid' : 'folder'), node('span', '', entry.name), node('small', '', entry.count));
            if (folder === id) {
                button.setAttribute('aria-current', 'true');
                $('#ml-title').textContent = entry.name;
            }
            button.onclick = () => {
                if (batchBusy) return;
                if (trash !== inTrash()) {
                    selecting = false;
                    selection.clear();
                    updateSelection();
                    items.replaceChildren();
                    folder = id;
                    reset();
                } else {
                    folder = id;
                    load();
                }
            };
            nav.append(button);
        }
        const active = nav.querySelector('[aria-current]');
        if (active && nav.scrollWidth > nav.clientWidth) {
            nav.scrollLeft += active.getBoundingClientRect().left - nav.getBoundingClientRect().left;
        }
        if (file) $('#ml-edit').hidden = !(Number(folder) > 0);
    }
    function reset() {
        search.value = from.value = to.value = '';
        type.tomselect.setValue('', true);
        review?.tomselect.setValue('', true);
        load();
    }
    function render(data) {
        page = data.page;
        folders = data.folders;
        trashDays = data.trashDays;
        if (inTrash()) {
            check.hidden = !data.trash;
            check.textContent = (trashDays ? 'Срок хранения в корзине — ' + trashDays + ' дн.' : 'Автоочистка отключена.')
                + ' До окончательного удаления публичные ссылки продолжают работать.';
        }
        renderFolders(data);
        $('#ml-count').textContent = data.total;
        observer?.disconnect();
        items.replaceChildren(...data.items.map(tile));
        if (batch) updateSelection();
        chooser?.dispatchEvent(new Event('rendered'));
        $('#ml-pager').hidden = data.pages < 2;
        $('#ml-pager span').textContent = page + ' из ' + data.pages;
        $('#ml-prev').disabled = page === 1;
        $('#ml-next').disabled = page === data.pages;
        empty.hidden = !!data.total;
        const filtered = search.value.trim() || type.value || from.value || to.value || review?.value;
        $('#ml-empty i').className = 'icon-' + (filtered ? 'search' : inTrash() ? 'trash-2' : file ? 'upload-cloud' : 'folder');
        $('#ml-empty strong').textContent = filtered ? 'Ничего не найдено' : inTrash() ? 'Корзина пуста' : folder ? 'В этой папке пока нет файлов' : 'Здесь появятся ваши файлы';
        $('#ml-empty span').textContent = filtered ? 'Попробуйте другое название или измените фильтры.'
            : inTrash() ? 'Здесь можно восстановить удалённые файлы.'
            : file ? 'Перетащите файлы сюда или выберите их на устройстве.' : '';
        $('#ml-empty button').hidden = !filtered && (!file || inTrash());
        $('#ml-empty button').textContent = filtered ? 'Сбросить поиск и фильтры' : 'Выбрать файлы';
        $('#ml-empty button').onclick = filtered ? reset : () => file.click();
    }
    async function load(target = 1, scan = false) {
        clearTimeout(timer);
        const id = ++version;
        root.dataset.trash = String(inTrash());
        if (batch) {
            $('#ml-restore-selected').hidden = !inTrash();
            $('#ml-discard').lastChild.textContent = inTrash() ? 'Удалить навсегда' : 'В корзину';
        }
        message('');
        const mode = review?.value || '';
        const count = [type.value, from.value || to.value, mode].filter(Boolean).length;
        if (report) report.hidden = true;
        if (check) check.hidden = !mode;
        $('#ml-filter-count').hidden = !count;
        $('#ml-filter-count').textContent = count;
        items.setAttribute('aria-busy', 'true');
        try {
            if (from.value && to.value && from.value > to.value) throw new Error('Начало периода должно быть раньше окончания.');
            if (mode === 'duplicates') {
                if (scan || scanPending) {
                    scanPending = true;
                    let cursor = 0, checked = 0;
                    scanSkipped = 0;
                    do {
                        check.textContent = 'Проверяем содержимое файлов… ' + checked;
                        const progress = await request('scan', {cursor});
                        if (id !== version) return;
                        checked += progress.checked;
                        scanSkipped += progress.skipped;
                        cursor = progress.cursor;
                        if (!progress.more) break;
                    } while (true);
                    scanPending = false;
                }
                check.textContent = 'Одинаковый номер группы означает одинаковое содержимое. Сравнение по всей библиотеке.'
                    + (scanSkipped ? ' Не удалось проверить файлов: ' + scanSkipped + '.' : '');
            } else if (mode === 'unused') {
                check.textContent = 'В админке привязок не найдено. Проверьте ссылки в шаблонах сайта и внешних сервисах.';
            }
            const data = await request('browse', {folder, q: search.value.trim(), type: type.value, from: from.value, to: to.value, page: target, picker: chooser?.dataset.mode || '', review: mode});
            if (id === version) render(data);
        } catch (error) {
            if (id === version) {
                message(error.message);
                observer?.disconnect();
                items.replaceChildren();
                $('#ml-count').textContent = '';
                $('#ml-pager').hidden = empty.hidden = true;
            }
        } finally {
            if (id === version) items.removeAttribute('aria-busy');
        }
    }

    const picker = select => new TomSelect(select, {controlInput: null, allowEmptyOption: true, onDelete: () => false});
    let scanPending = false;
    if (review) {
        picker(review);
        review.addEventListener('change', () => {
            selection.clear();
            updateSelection();
            load(1, true);
        });
    }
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
        if (e.target === dialog && (e.clientX < b.left || e.clientX > b.right || e.clientY < b.top || e.clientY > b.bottom)) {
            if (dialog.id === 'me-dialog') $('#me-close').click();
            else dialog.close();
        }
    });

    const move = file ? picker($('#ml-move')) : null;
    const info = $('#ml-detail [role=status]');
    const usage = $('#ml-usage'), deleteButton = $('#ml-delete'), restore = $('#ml-restore');
    const replaceButton = $('#ml-replace'), replacement = $('#ml-replacement');
    async function showUsage(item) {
        if (deleteButton) deleteButton.hidden = true;
        if (replaceButton) replaceButton.hidden = true;
        usage.textContent = 'Проверяем использование…';
        try {
            const data = await request('usage', {id: item.id, trash: item.trashedAt ? 1 : ''});
            if (current !== item) return;
            usage.replaceChildren(node('strong', '', 'Где используется'));
            if (!data.items.length) usage.append(node('span', '', 'Привязок не найдено'));
            for (const ref of data.items) {
                const link = node(ref.url ? 'a' : 'span', '', ref.name);
                if (ref.url) link.href = ref.url;
                usage.append(link);
            }
            if (deleteButton) deleteButton.hidden = !data.canDelete;
            if (replaceButton) replaceButton.hidden = !data.canReplace;
        } catch (error) {
            if (current === item) usage.textContent = error.message;
        }
    }
    if (replaceButton) {
        replaceButton.onclick = () => {
            replacement.accept = current.mime;
            replacement.value = '';
            replacement.click();
        };
        replacement.onchange = async () => {
            const entry = replacement.files[0], item = current;
            if (!entry || !item) return;
            if (entry.size > Number(root.dataset.limit)) {
                info.textContent = 'Файл превышает лимит загрузки.';
                return;
            }
            if (!confirm('Заменить «' + item.name + '» файлом «' + entry.name + '»? Ссылка останется прежней. Содержимое изменится во всех местах использования. Отменить замену нельзя.')) return;
            replaceButton.disabled = deleteButton.disabled = true;
            info.textContent = 'Сохраняем файл…';
            try {
                const updated = await request('replace', {id: item.id, version: item.previewVersion, file: entry});
                if (current === item && detail.open) {
                    showFile(updated);
                    info.textContent = 'Файл заменён. Ссылка не изменилась.';
                }
                await load(page);
            } catch (error) {
                if (current === item) info.textContent = error.message;
            } finally {
                replaceButton.disabled = deleteButton.disabled = false;
            }
        };
    }
    function showResult(operation, result) {
        const labels = {delete: 'В корзине', restore: 'Восстановлено', purge: 'Удалено из корзины', move: 'Перемещено'};
        report.hidden = false;
        report.textContent = labels[operation] + ' — ' + result.done.length
            + (result.skipped.length ? '. Пропущено из-за привязок или смены хранилища — ' + result.skipped.length : '')
            + (result.failed ? '. Ожидают повторной попытки в хранилище — ' + result.failed : '');
        if (operation === 'delete' && result.done.length) {
            const undo = node('button', 'ml-plain', 'Отменить');
            undo.onclick = async () => {
                undo.disabled = true;
                try {
                    const restored = await request('batch', {operation: 'restore', ids: result.done});
                    await load(page);
                    showResult('restore', restored);
                } catch (error) {
                    message(error.message);
                    undo.disabled = false;
                }
            };
            report.append(undo);
        }
    }
    async function changeFile(operation) {
        const item = current;
        if (operation === 'purge' && !confirm('Удалить «' + item.name + '» из хранилища навсегда? Восстановить файл будет нельзя.')) return;
        deleteButton.disabled = restore.disabled = true;
        try {
            const result = await request('batch', {operation, ids: [item.id]});
            if (current === item) detail.close();
            await load(page);
            showResult(operation, result);
        } catch (error) {
            if (current === item) {
                info.textContent = error.message;
                showUsage(item);
            }
        } finally { deleteButton.disabled = restore.disabled = false; }
    }
    if (deleteButton) deleteButton.onclick = () => changeFile(current.trashedAt ? 'purge' : 'delete');
    if (restore) restore.onclick = () => changeFile('restore');
    function showFile(item) {
        current = item;
        const trash = !!item.trashedAt;
        if (restore) {
            restore.hidden = !trash;
            deleteButton.lastChild.textContent = trash ? 'Удалить навсегда' : 'В корзину';
            $('#ml-move').closest('label').hidden = trash;
        }
        showUsage(item);
        info.textContent = '';
        $('#ml-preview').replaceChildren(preview(item, true));
        $('#ml-filename').textContent = item.name;
        const editImage = $('#ml-edit-image');
        if (editImage) {
            editImage.hidden = trash || !/^image\/(jpeg|png|webp)$/.test(item.mime);
            editImage.onclick = () => {
                $('#me-dialog').dispatchEvent(new CustomEvent('edit', {detail: {
                    item, request, size, sourceUrl: urls.source,
                    saved(copy) {
                        showFile(copy);
                        info.textContent = 'Копия сохранена. Оригинал не изменён.';
                        load(1);
                    }
                }}));
            };
        }
        const dl = $('#ml-detail dl');
        dl.replaceChildren();
        const storage = {local: 'Локальное', s3: 'S3', ftp: 'FTP'};
        for (const [label, value] of Object.entries({
            'Размер': size(item.size), 'Формат': item.mime, 'Загружен': date(item.date),
            'Хранилище': storage[item.storage] || item.storage, 'ID': item.id
        })) dl.append(node('dt', '', label), node('dd', '', value));
        if (trash) {
            dl.append(node('dt', '', 'В корзине с'), node('dd', '', trashDate(item.trashedAt)));
            dl.append(node('dt', '', 'Автоочистка'), node('dd', '', trashDays ? 'с ' + trashDate(item.trashedAt + trashDays * 86400) : 'Отключена'));
        }
        if (move && !trash) {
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
        if (!detail.open) detail.showModal();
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
        chooser.addEventListener('close', () => observer?.disconnect());
        chooser.addEventListener('browse', () => {
            folder = '';
            type.closest('label').hidden = chooser.dataset.mode === 'image';
            observer?.disconnect();
            items.replaceChildren();
            reset();
        });
        return;
    }
    load();
    if (!file) return;
    const stats = $('#ml-stats-dialog'), summary = $('#ml-summary'), duplicates = $('#ml-duplicates');
    $('#ml-stats').onclick = async () => {
        summary.textContent = 'Считаем объём файлов…';
        duplicates.hidden = true;
        stats.showModal();
        try {
            const data = await request('stats', {});
            const total = node('div', 'ml-total', size(data.bytes));
            total.append(node('span', '', 'Файлов в библиотеке — ' + data.count));
            const bar = node('div', 'ml-bar');
            summary.replaceChildren(total, bar);
            for (const entry of data.storage) {
                const label = ({s3: 'S3', ftp: 'FTP', local: 'Локально'})[entry.type] || 'Другое';
                const row = node('div', 'ml-breakdown', label + ' · ' + entry.count);
                const segment = node('span', '');
                row.dataset.storage = segment.dataset.storage = entry.type;
                segment.style.width = (data.bytes ? 100 * entry.bytes / data.bytes : 0) + '%';
                bar.append(segment);
                row.append(node('b', '', size(entry.bytes)));
                summary.append(row);
            }
            const saving = node('div', 'ml-saving');
            saving.append(node('b', '', data.copies ? 'Можно освободить до ' + size(data.savings) : 'Дубликатов пока не найдено'));
            if (data.copies) saving.append(node('div', '', 'Лишних копий — ' + data.copies + '. Оценка оставляет по одному файлу в каждой группе. Перед удалением проверьте привязки.'));
            if (data.pending) saving.append(node('div', '', 'Осталось проверить файлов — ' + data.pending + '. Проверка читает оригиналы, включая объекты S3.'));
            if (data.trashBytes) summary.append(node('div', 'ml-trash-size', 'Дополнительно в корзине · ' + size(data.trashBytes)));
            summary.append(saving);
            duplicates.hidden = !data.copies && !data.pending;
            duplicates.textContent = data.pending ? 'Проверить и показать дубликаты' : 'Показать дубликаты';
            duplicates.onclick = () => {
                stats.close();
                selection.clear();
                updateSelection();
                folder = search.value = from.value = to.value = '';
                type.tomselect.setValue('', true);
                review.tomselect.setValue('duplicates', true);
                if ($('#ml-filters').hidden) $('#ml-toggle').click();
                load(1, !!data.pending);
            };
        } catch (error) {
            summary.textContent = error.message;
        }
    };
    const transfer = $('#ml-transfer-dialog'), destination = picker($('#ml-destination'));
    function updateSelection() {
        batch.hidden = !selecting;
        choose.setAttribute('aria-pressed', String(selecting));
        choose.querySelector('span').textContent = selecting ? 'Готово' : 'Выбрать';
        $('#ml-selected').textContent = 'Выбрано ' + selection.size;
        for (const tile of items.querySelectorAll('.ml-item')) {
            tile.classList.toggle('ml-selectable', selecting);
            if (selecting) tile.setAttribute('aria-pressed', String(selection.has(tile.dataset.id)));
            else tile.removeAttribute('aria-pressed');
        }
        for (const control of batch.querySelectorAll('button')) {
            control.disabled = batchBusy || (control.id !== 'ml-select-page' && !selection.size);
        }
        choose.disabled = batchBusy;
    }
    choose.onclick = () => {
        selecting = !selecting;
        selection.clear();
        updateSelection();
    };
    $('#ml-clear').onclick = () => {
        selection.clear();
        updateSelection();
    };
    $('#ml-select-page').onclick = () => {
        for (const tile of items.querySelectorAll('.ml-item')) {
            if (selection.size >= Number(batch.dataset.limit)) {
                message('Достигнут лимит выбора: ' + batch.dataset.limit + ' файлов.');
                break;
            }
            selection.add(tile.dataset.id);
        }
        updateSelection();
    };
    $('#ml-transfer').onclick = () => {
        destination.clear(true);
        destination.clearOptions();
        destination.addOption({value: '0', text: 'Без папки'});
        for (const entry of folders) destination.addOption({value: String(entry.id), text: entry.name});
        destination.setValue('0', true);
        $('#ml-transfer-title').textContent = 'Переместить файлов: ' + selection.size;
        transfer.querySelector('[role=alert]').textContent = '';
        transfer.showModal();
    };
    async function runBatch(operation) {
        if (batchBusy || !selection.size) return;
        const moving = operation === 'move';
        if (operation === 'delete' && !confirm('Отправить в корзину выбранные файлы (' + selection.size + '), включая другие страницы? Используемые файлы будут пропущены.')) return;
        if (operation === 'purge' && !confirm('Удалить навсегда выбранные файлы (' + selection.size + '), включая другие страницы? Восстановить их будет нельзя.')) return;
        const ids = [...selection];
        batchBusy = true;
        updateSelection();
        transfer.querySelector('[type=submit]').disabled = true;
        try {
            const response = await request('batch', {operation, ids, folder: destination.getValue()});
            if (transfer.open) transfer.close();
            selection.clear();
            selecting = false;
            await load(page);
            showResult(operation, response);
        } catch (error) {
            if (transfer.open) transfer.querySelector('[role=alert]').textContent = error.message;
            else message(error.message);
        } finally {
            batchBusy = false;
            updateSelection();
            transfer.querySelector('[type=submit]').disabled = false;
        }
    }
    transfer.querySelector('form').onsubmit = event => { event.preventDefault(); runBatch('move'); };
    $('#ml-discard').onclick = () => runBatch(inTrash() ? 'purge' : 'delete');
    $('#ml-restore-selected').onclick = () => runBatch('restore');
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
        if (!files.length || uploading || inTrash()) return;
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
        if (!inTrash() && !uploading && !root.querySelector('dialog[open]')) overlay.hidden = false;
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
