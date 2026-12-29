(() => {
    'use strict';
    function resizeColumn(head, cells, layout, save) {
        const column = head.dataset.listColumn;
        const input = layout.elements.namedItem('layout[columns][' + column + '][width]');
        if (!input) return;
        const clamp = value => Math.max(+input.min, Math.min(+input.max, Math.round(value)));
        const grip = document.createElement('span');
        grip.className = 'rl-resize';
        grip.tabIndex = 0;
        grip.title = 'Перетащите для изменения ширины. Двойной щелчок — автоширина';
        grip.setAttribute('role', 'separator');
        grip.setAttribute('aria-orientation', 'vertical');
        grip.setAttribute('aria-label', input.getAttribute('aria-label'));
        grip.setAttribute('aria-valuemin', '0');
        grip.setAttribute('aria-valuemax', input.max);
        head.append(grip);

        let saved = Number(head.dataset.listWidth || 0);
        let current = saved;
        let revision = 0;
        let drag = null;
        const draw = width => {
            cells.forEach(cell => {
                if (width) cell.style.setProperty('--rl-width', width + 'px');
                else cell.style.removeProperty('--rl-width');
                cell.classList.toggle('rl-sized', !!width);
            });
            grip.setAttribute('aria-valuenow', width);
            grip.setAttribute('aria-valuetext', width ? width + ' пикс.' : 'Автоматически');
        };
        const apply = width => {
            current = width;
            input.value = width || '';
            if (width) head.dataset.listWidth = width;
            else delete head.dataset.listWidth;
            if (!drag) draw(width);
        };
        const commit = width => {
            if (width === current) return;
            apply(width);
            const change = ++revision;
            save(column, width).then(() => { saved = width; }, () => {
                if (revision === change) apply(saved);
            });
        };
        draw(saved);
        grip.addEventListener('pointerdown', event => {
            if (event.button !== 0 || !event.isPrimary || drag) return;
            event.preventDefault();
            grip.focus({preventScroll: true});
            grip.setPointerCapture(event.pointerId);
            drag = {id: event.pointerId, x: event.clientX, start: head.offsetWidth};
        });
        grip.addEventListener('pointermove', event => {
            if (drag?.id !== event.pointerId) return;
            const delta = event.clientX - drag.x;
            if (!drag.width && Math.abs(delta) < 3) return;
            const width = clamp(drag.start + delta);
            if (width === drag.width) return;
            drag.width = width;
            draw(width);
        });
        const finish = event => {
            if (drag?.id !== event.pointerId) return;
            const width = drag.width;
            drag = null;
            if (width && event.type === 'pointerup' && width !== current) commit(width);
            else if (width) draw(current);
        };
        ['pointerup', 'pointercancel', 'lostpointercapture'].forEach(type => grip.addEventListener(type, finish));
        grip.addEventListener('dblclick', () => commit(0));
        grip.addEventListener('keydown', event => {
            if (drag && event.key === 'Escape') grip.releasePointerCapture(drag.id);
            if (drag || !['ArrowLeft', 'ArrowRight', 'Home'].includes(event.key)) return;
            event.preventDefault();
            commit(event.key === 'Home' ? 0 : clamp(head.offsetWidth + (event.key === 'ArrowRight' ? 10 : -10)));
        });
    }

    function listSelect(select, settings = {}) {
        if (!window.TomSelect || select.tomselect || select.multiple || select.hasAttribute('data-raw-select')) return;
        const modal = select.closest('.modal');
        const size = select.id === 'crud-page-size';
        const searchable = select.options.length > 8;
        const user = !!select.dataset.userUrl;
        const placeholder = modal && !user ? select.options[0]?.text : '';
        const picker = new TomSelect(select, {
            allowEmptyOption: !modal,
            onDelete: () => user,
            maxOptions: null,
            dropdownParent: modal || 'body',
            render: {no_results: () => '<div class="no-results">Ничего не найдено</div>'},
            ...(searchable ? {plugins: ['dropdown_input'], placeholder} : {}),
            ...(!searchable && !user ? {controlInput: null} : {}),
            ...settings,
        });
        picker.wrapper.classList.remove('form-control');
        picker.dropdown.classList.add('rl-options');
        if (placeholder) picker.control.dataset.placeholder = placeholder;
        if (searchable) {
            picker.control_input.placeholder = 'Поиск…';
            picker.control_input.setAttribute('aria-label', 'Поиск по вариантам');
        }
        if (select.getAttribute('aria-label')) {
            picker.focus_node.setAttribute('aria-label', select.getAttribute('aria-label'));
        }

        // Меню лежит вне прокручиваемой таблицы, а в модальном окне остаётся внутри области фокуса.
        picker.hook('instead', 'positionDropdown', () => {
            const rect = picker.control.getBoundingClientRect();
            const width = Math.min(innerWidth - 16, Math.max(rect.width, size ? 96 : 170));
            const below = innerHeight - rect.bottom;
            const above = below < 250 && rect.top > below;
            const room = (above ? rect.top : below) - 16;
            Object.assign(picker.dropdown.style, {
                width: width + 'px',
                left: Math.max(8, Math.min(size ? rect.right - width : rect.left, innerWidth - width - 8)) + 'px',
                top: above ? 'auto' : rect.bottom + 5 + 'px',
                bottom: above ? innerHeight - rect.top + 5 + 'px' : 'auto',
            });
            picker.dropdown_content.style.maxHeight = Math.max(50, Math.min(244, room - (searchable ? 60 : 0))) + 'px';
        });
        const scroller = select.closest('.table-responsive, .modal-body');
        scroller?.addEventListener('scroll', () => { if (picker.isOpen) picker.close(); });
        modal?.addEventListener('hide.bs.modal', () => picker.close());
    }

    function init(root) {
        const one = selector => root.querySelector(selector);
        const each = (selector, fn) => root.querySelectorAll(selector).forEach(fn);
        const layout = one('#rl-layout');
        const list = one('.rl-column-list');
        each('.modern-table .filters select, #crud-page-size, #rl-operation', select => listSelect(select));
        const info = one('.rl-info');
        if (info) {
            document.getElementById('infoModal').addEventListener('show.bs.modal', () => {
                $('#infoModalBody').load(info.href, function (_, status) {
                    if (status === 'error') this.textContent = 'Не удалось загрузить инструкцию.';
                });
            });
        }
        each('.rl-main details', menu => {
            const toggle = menu.querySelector('summary');
            const closeOutside = event => {
                if (menu.open && !menu.contains(event.target)) menu.open = false;
            };
            document.addEventListener('click', closeOutside);
            document.addEventListener('focusin', closeOutside);
            menu.addEventListener('keydown', event => {
                if (event.key === 'Escape' && menu.open) {
                    menu.open = false;
                    toggle.focus();
                }
            });
            menu.addEventListener('click', event => {
                const item = event.target.closest('button, a');
                if (!item) return;
                menu.open = false;
                const target = item.dataset.bsTarget;
                if (target) {
                    document.querySelector(target)?.addEventListener('hidden.bs.modal', () => toggle.focus(), {once: true});
                }
            });
        });
        if (window.Sortable) {
            Sortable.create(list, {handle: '.rl-grip', animation: 130});
        }
        each('[data-move]', button => button.addEventListener('click', () => {
            const item = button.closest('.rl-column');
            const up = button.dataset.move === 'up';
            const other = up ? item.previousElementSibling : item.nextElementSibling;
            if (other) {
                list.insertBefore(up ? item : other, up ? other : item);
                button.focus();
            }
        }));
        layout.addEventListener('submit', event => {
            if (event.submitter?.value === 'reset') return;
            if (one('.rl-visible') && !one('.rl-visible:checked')) {
                event.preventDefault();
                one('#rl-layout .rl-error').hidden = false;
            }
        });
        each('[data-ask]', button => button.addEventListener('click', event => {
            if (!confirm(button.dataset.ask)) event.preventDefault();
        }));
        const table = one('table.modern-table');
        if (!table) return;
        const headers = Array.from(table.tHead.rows[0].cells);
        const pinned = [];
        const error = document.createElement('p');
        error.className = 'rl-error';
        error.setAttribute('role', 'alert');
        error.hidden = true;
        table.before(error);
        // Запросы меняют одну раскладку, поэтому отправляем их последовательно.
        let pending = Promise.resolve();
        const saveWidth = (column, width) => {
            const request = pending.then(async () => {
                const body = new URLSearchParams({operation: 'width', column, width,
                    [yii.getCsrfParam()]: yii.getCsrfToken()});
                const response = await fetch(layout.action, {method: 'POST', body, keepalive: true,
                    headers: {'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json'}});
                const data = await response.json();
                if (!response.ok || data.column !== column || data.width !== width) throw Error();
                error.hidden = true;
            });
            pending = request.catch(() => {
                error.textContent = 'Не удалось сохранить ширину колонки. Попробуйте ещё раз.';
                error.hidden = false;
            });
            return request;
        };
        headers.forEach((head, index) => {
            const label = head.textContent.trim();
            const cells = Array.from(table.rows, row => row.cells[index]).filter(cell => cell && cell.colSpan === 1);
            cells.forEach(cell => {
                if (cell !== head && label) cell.dataset.caption = label;
            });
            if (head.dataset.listColumn) resizeColumn(head, cells, layout, saveWidth);
            if (head.dataset.listPinned) pinned.push({head, cells});
        });
        if (pinned.length) {
            const position = () => {
                let left = 0;
                for (const {head, cells} of pinned) {
                    cells.forEach(cell => {
                        cell.classList.add('rl-sticky');
                        cell.style.setProperty('--rl-offset', left + 'px');
                    });
                    left += head.offsetWidth;
                }
            };
            position();
            if (window.ResizeObserver) {
                const observer = new ResizeObserver(position);
                pinned.forEach(({head}) => observer.observe(head));
            } else window.addEventListener('resize', position);
        }

        const boxes = Array.from(table.querySelectorAll('tbody input[name="selection[]"]'));
        if (!boxes.length) return;
        const storage = 'admin-list-' + root.dataset.selectionKey;
        const bar = one('.rl-batch');
        const form = one('#rl-batch-form');
        const all = one('[data-select-all]');
        const master = table.querySelector('.select-on-check-all');
        const total = Number(root.dataset.total);
        let ids = new Set();
        const render = () => {
            boxes.forEach(box => {
                box.checked = ids.has(box.value);
                box.closest('tr').classList.toggle('rl-selected', box.checked);
            });
            const count = boxes.filter(box => box.checked).length;
            if (master) {
                master.checked = count === boxes.length;
                master.indeterminate = count > 0 && count < boxes.length;
            }
            each('[data-count]', el => el.textContent = ids.size);
            bar.hidden = !ids.size;
            all.hidden = ids.size >= total;
            form.elements.selection.value = JSON.stringify(Array.from(ids));
            try {
                if (ids.size) sessionStorage.setItem(storage, form.elements.selection.value);
                else sessionStorage.removeItem(storage);
            } catch (_) { /* В приватном режиме доступен выбор на текущей странице. */ }
        };
        const restore = () => {
            try {
                const stored = JSON.parse(sessionStorage.getItem(storage) || '[]');
                if (Array.isArray(stored)) ids = new Set(stored.map(String));
            } catch (_) {}
            render();
        };
        restore();
        window.addEventListener('pageshow', event => { if (event.persisted) restore(); });
        const toggle = (id, checked) => checked ? ids.add(id) : ids.delete(id);
        boxes.forEach(box => box.addEventListener('change', () => {
            toggle(box.value, box.checked);
            render();
        }));
        if (master) master.addEventListener('change', () => {
            boxes.forEach(box => toggle(box.value, master.checked));
            render();
        });
        const clear = () => { ids.clear(); render(); };
        one('[data-clear]').addEventListener('click', clear);
        const post = (url, operation) => {
            if (!ids.size) return;
            const target = document.createElement('form');
            target.method = 'post';
            target.action = url;
            const values = {selection: JSON.stringify(Array.from(ids)), operation};
            values[yii.getCsrfParam()] = yii.getCsrfToken();
            Object.entries(values).forEach(([name, value]) => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = name;
                input.value = value;
                target.appendChild(input);
            });
            document.body.appendChild(target);
            target.submit();
            target.remove();
        };
        all.addEventListener('click', async () => {
            all.disabled = true;
            const error = bar.querySelector('.rl-error');
            error.textContent = '';
            try {
                const body = new URLSearchParams({[yii.getCsrfParam()]: yii.getCsrfToken()});
                const response = await fetch(bar.dataset.selectUrl, {method: 'POST', body});
                const data = await response.json();
                if (!response.ok || !Array.isArray(data.ids)) throw Error();
                ids = new Set(data.ids.map(String));
                render();
            } catch (_) {
                error.textContent = 'Не удалось выбрать записи. Обновите страницу.';
            } finally { all.disabled = false; }
        });
        one('[data-delete]')?.addEventListener('click', () => {
            if (confirm('Удалить выбранные записи (' + ids.size + '), включая другие страницы? Это действие нельзя отменить.')) {
                post(bar.dataset.batchDeleteUrl, 'delete');
                clear();
            }
        });
        one('[data-export]')?.addEventListener('click', () => post(form.action, 'export'));
        const operation = form.elements.operation;
        operation.addEventListener('change', () => {
            each('[data-field]', group => {
                const select = group.querySelector('select');
                const show = operation.value === group.dataset.field;
                group.hidden = !show;
                select.disabled = !show;
                if (show && !select.tomselect) {
                    listSelect(select, select.dataset.userUrl ? {
                        valueField: 'id', labelField: 'label', searchField: [], maxItems: 1,
                        placeholder: 'Введите имя или логин',
                        load: async (text, callback) => {
                            try {
                                const url = new URL(select.dataset.userUrl, location.href);
                                url.searchParams.set('q', text);
                                const users = await (await fetch(url)).json();
                                callback(users.map(u => ({id: u.id, label: (u.name || u.login) + ' · #' + u.id})));
                            } catch (_) { callback(); }
                        },
                    } : {});
                }
                if (select.tomselect) show ? select.tomselect.enable() : select.tomselect.disable();
            });
        });
        form.addEventListener('submit', event => {
            if (!ids.size) { event.preventDefault(); return; }
            try { sessionStorage.removeItem(storage); } catch (_) {}
            form.querySelector('button[type="submit"]').disabled = true;
        });
    }
    const start = () => document.querySelectorAll('.record-list').forEach(init);
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
    else start();
})();
