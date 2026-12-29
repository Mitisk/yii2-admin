(() => {
    const dialog = document.getElementById('me-dialog');
    if (!dialog) return;
    const $ = id => dialog.querySelector('#me-' + id);
    const buttons = attr => [...dialog.querySelectorAll('button[data-' + attr + ']')];
    const formats = buttons('mime'), ratios = buttons('ratio');
    const width = $('width'), height = $('height'), quality = $('quality'), save = $('save');
    const result = $('result'), preview = $('preview'), canvas = $('canvas');
    const limit = Number(dialog.closest('#media-library').dataset.limit);
    let context, cropper, source, image, format, blob, timer, generation = 0, revision = 0;
    let locked, aspect, saving = false, original, sourceUrl, resultUrl, ready = false;
    const pressed = (button, value) => button.setAttribute('aria-pressed', String(value));
    function compare(on) {
        result.hidden = !on;
        canvas.style.visibility = on ? 'hidden' : '';
        pressed(preview, on);
        preview.querySelector('span').textContent = on ? 'Кадрировать' : 'Результат';
        preview.querySelector('i').className = on ? 'icon-crop' : 'icon-eye';
    }
    function clear() {
        clearTimeout(timer);
        generation++;
        revision++;
        ready = false;
        cropper?.destroy();
        cropper = image = null;
        canvas.replaceChildren();
        result.removeAttribute('src');
        if (sourceUrl) URL.revokeObjectURL(sourceUrl);
        if (resultUrl) URL.revokeObjectURL(resultUrl);
        sourceUrl = resultUrl = blob = null;
        save.disabled = preview.disabled = true;
        compare(false);
    }
    function message(value) {
        $('message').textContent = value;
    }
    function schedule() {
        const token = ++revision;
        clearTimeout(timer);
        save.disabled = preview.disabled = true;
        blob = null;
        message('');
        $('size').textContent = '';
        $('output').textContent = '';
        if (!ready) return;
        const w = width.valueAsNumber, h = height.valueAsNumber;
        if (!width.validity.valid || !height.validity.valid || w * h > Number(dialog.dataset.pixels)) {
            message('Укажите размеры до ' + width.max + ' пикс. и не более 24 Мп.');
            return;
        }
        $('output').textContent = w + ' × ' + h + ' · ' + format.textContent;
        $('size').textContent = 'Расчёт размера…';
        // Сохраняем именно тот Blob, который пользователь видит в предпросмотре.
        timer = setTimeout(async () => {
            try {
                const mime = format.dataset.mime;
                // Один проход из исходника сразу в конечный размер, без промежуточного сжатия.
                const crop = cropper.getData();
                const bounds = cropper.getCanvasData();
                const output = document.createElement('canvas');
                output.width = w;
                output.height = h;
                const ctx = output.getContext('2d');
                if (mime === 'image/jpeg') {
                    ctx.fillStyle = '#fff';
                    ctx.fillRect(0, 0, w, h);
                }
                ctx.imageSmoothingQuality = 'high';
                ctx.scale(w / crop.width, h / crop.height);
                ctx.translate(bounds.naturalWidth / 2 - crop.x, bounds.naturalHeight / 2 - crop.y);
                ctx.rotate(crop.rotate * Math.PI / 180);
                ctx.scale(crop.scaleX, crop.scaleY);
                ctx.drawImage(image, -image.naturalWidth / 2, -image.naturalHeight / 2);
                const file = await new Promise(resolve => output.toBlob(resolve, mime, Number(quality.value) / 100));
                if (token !== revision) return;
                if (!file || file.type !== mime) throw new Error();
                if (resultUrl) URL.revokeObjectURL(resultUrl);
                result.src = resultUrl = URL.createObjectURL(file);
                preview.disabled = false;
                const diff = Math.round((file.size / source.size - 1) * 100);
                $('size').textContent = context.size(source.size) + ' → ' + context.size(file.size)
                    + ' (' + (diff > 0 ? '+' : '') + diff + '%)';
                if (file.size > limit) {
                    message('Копия превышает лимит ' + context.size(limit) + '. Уменьшите размер или качество.');
                    return;
                }
                blob = file;
                save.disabled = false;
            } catch {
                if (token !== revision) return;
                $('size').textContent = '';
                message('Браузер не смог подготовить файл. Выберите другой формат или уменьшите размер.');
            }
        }, 220);
    }
    function updateDimensions() {
        if (!ready) return;
        const data = cropper.getData(true);
        width.value = Math.max(1, data.width);
        height.value = Math.max(1, data.height);
        const crop = cropper.getData();
        aspect = crop.width / crop.height;
        schedule();
    }
    function setFormat(button) {
        format = button;
        formats.forEach(b => pressed(b, b === button));
        $('quality-label').hidden = button.dataset.mime === 'image/png';
        $('hint').textContent = button.dataset.mime === 'image/jpeg' ? 'Прозрачный фон станет белым.'
            : button.dataset.mime === 'image/png' ? 'Сжатие без потери качества.' : 'С поддержкой прозрачности.';
        $('quality-label').querySelector('output').textContent = quality.value + '%';
        schedule();
    }
    function setLock(value) {
        locked = value;
        pressed($('lock'), locked);
        $('lock').querySelector('i').className = locked ? 'icon-link' : 'icon-unlock';
    }
    function defaults() {
        setLock(true);
        quality.value = 85;
        ratios.forEach((b, i) => pressed(b, !i));
        setFormat(formats.find(b => b.dataset.mime === source.type) || formats[0]);
    }
    async function openSource(useOriginal) {
        clear();
        const token = generation;
        original = useOriginal;
        const {item, size} = context;
        $('source').textContent = item.name;
        $('original').hidden = !item.original;
        $('original').textContent = useOriginal ? 'К текущей копии' : 'Вернуть оригинал';
        $('loading').hidden = false;
        $('loading').textContent = 'Загрузка…';
        dialog.querySelector('.me-options').inert = true;
        width.value = height.value = '';
        $('size').textContent = $('output').textContent = '';
        message('');
        try {
            const url = new URL(context.sourceUrl, location.href);
            url.searchParams.set('id', useOriginal ? item.original : item.id);
            const response = await fetch(url, {headers: {'X-Requested-With': 'XMLHttpRequest'}});
            if (!response.ok) {
                const error = await response.json().catch(() => null);
                throw new Error(response.status < 500 && error?.message || 'Не удалось прочитать файл.');
            }
            const data = await response.blob();
            if (token !== generation) return;
            source = data;
            image = new Image();
            image.src = sourceUrl = URL.createObjectURL(source);
            await image.decode();
            if (token !== generation) return;
            $('source').textContent = (useOriginal ? 'Оригинал' : item.name) + ' · '
                + image.naturalWidth + ' × ' + image.naturalHeight + ' · ' + size(source.size);
            canvas.replaceChildren(image);
            defaults();
            cropper = new Cropper(image, {
                viewMode: 1, autoCropArea: 1, background: false, zoomable: false, checkOrientation: false,
                minContainerWidth: 0, minContainerHeight: 0, toggleDragModeOnDblclick: false,
                responsive: false, restore: false,
                ready() {
                    if (generation !== token) return;
                    ready = true;
                    $('loading').hidden = true;
                    dialog.querySelector('.me-options').inert = false;
                    updateDimensions();
                },
                cropstart() {
                    revision++;
                    clearTimeout(timer);
                    save.disabled = preview.disabled = true;
                },
                cropend: updateDimensions
            });
        } catch (error) {
            if (token !== generation) return;
            $('loading').textContent = 'Изображение недоступно';
            message(error instanceof DOMException ? 'Не удалось открыть изображение.' : error.message);
        }
    }
    new ResizeObserver(() => {
        if (!ready || !dialog.open) return;
        const crop = cropper.getData();
        cropper.resize();
        cropper.setData(crop);
    }).observe(canvas);
    dialog.addEventListener('edit', event => {
        context = event.detail;
        dialog.showModal();
        openSource(false);
    });
    dialog.addEventListener('cancel', event => { if (saving) event.preventDefault(); });
    dialog.addEventListener('close', () => {
        clear();
        source = context = null;
    });
    $('close').onclick = () => { if (!saving) dialog.close(); };
    preview.onclick = () => compare(result.hidden);
    $('original').onclick = () => openSource(!original);
    $('reset').onclick = () => {
        if (!ready) return openSource(original);
        compare(false);
        cropper.reset().setAspectRatio(NaN);
        defaults();
        updateDimensions();
    };
    $('lock').onclick = () => {
        setLock(!locked);
        if (locked) height.value = Math.max(1, Math.round(width.valueAsNumber / aspect));
        schedule();
    };
    for (const input of [width, height]) input.oninput = () => {
        if (locked && input.validity.valid) {
            if (input === width) height.value = Math.max(1, Math.round(width.valueAsNumber / aspect));
            else width.value = Math.max(1, Math.round(height.valueAsNumber * aspect));
        }
        schedule();
    };
    formats.forEach(b => b.onclick = () => setFormat(b));
    quality.oninput = () => setFormat(format);
    ratios.forEach(button => button.onclick = () => {
        if (!ready) return;
        compare(false);
        ratios.forEach(b => pressed(b, b === button));
        const [x, y] = button.dataset.ratio.split(':').map(Number);
        const crop = cropper.getData();
        cropper.setAspectRatio(x / y);
        if (!y) cropper.setData(crop);
        updateDimensions();
    });
    buttons('transform').forEach(button => button.onclick = () => {
        if (!ready) return;
        compare(false);
        const op = button.dataset.transform;
        const data = cropper.getData();
        const {naturalWidth: w, naturalHeight: h} = cropper.getCanvasData();
        if (op === 'horizontal' || op === 'vertical') {
            const horizontal = op === 'horizontal';
            const swapped = Math.abs(data.rotate) % 180 === 90;
            if (horizontal !== swapped) cropper.scaleX(-data.scaleX);
            else cropper.scaleY(-data.scaleY);
            cropper.setData(horizontal ? {x: w - data.x - data.width} : {y: h - data.y - data.height});
        } else {
            // Поворачиваем и рамку в координатах исходника, иначе Cropper обрезает длинную сторону.
            const right = op === 'right';
            const box = cropper.getContainerData();
            const scale = Math.min(box.width / h, box.height / w);
            cropper.clear().rotate(right ? 90 : -90).setCanvasData({
                width: h * scale, left: (box.width - h * scale) / 2, top: (box.height - w * scale) / 2
            });
            const preset = ratios.find(b => b.getAttribute('aria-pressed') === 'true');
            const reverse = preset.dataset.ratio.split(':').reverse().join(':');
            const next = ratios.find(b => b.dataset.ratio === reverse) || ratios[0];
            ratios.forEach(b => pressed(b, b === next));
            const [a, b] = next.dataset.ratio.split(':').map(Number);
            cropper.crop().setAspectRatio(a / b).setData({
                x: right ? h - data.y - data.height : data.y,
                y: right ? data.x : w - data.x - data.width,
                width: data.height, height: data.width
            });
            aspect = 1 / aspect;
            [width.value, height.value] = [height.value, width.value];
        }
        schedule();
    });
    save.onclick = async () => {
        if (!blob || saving) return;
        const {item, request, saved} = context;
        const name = item.name.replace(/\.[^.]+$/, '').slice(0, 205) + '-edit.' + format.dataset.ext;
        const file = new File([blob], name, {type: blob.type});
        saving = true;
        dialog.querySelector('.me-layout').inert = true;
        save.disabled = $('close').disabled = true;
        message('');
        try {
            const copy = await request('image-copy', {id: item.id, file});
            dialog.close();
            saved(copy);
        } catch (error) {
            message(error.message);
        } finally {
            saving = false;
            dialog.querySelector('.me-layout').inert = false;
            save.disabled = $('close').disabled = false;
        }
    };
})();
