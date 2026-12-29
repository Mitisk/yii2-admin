(() => {
    'use strict';
    function init() {
        const form = document.querySelector('form[data-record-form]');
        if (!form) return;
        const status = form.querySelector('.rf-status');
        const fields = Array.from(form.querySelectorAll('fieldset[data-record-field]'));
        const shortcut = form.querySelector('.rf-stay') || form.querySelector('.rf-save');
        const more = form.querySelector('.rf-more');
        const toggle = more.querySelector('summary');
        const label = status.querySelector('span');
        const icon = status.querySelector('i');
        const states = {
            idle: [icon.className, label.textContent],
            dirty: ['fa-solid fa-pen', 'Не сохранено'],
            draft: ['fa-solid fa-cloud', 'Черновик сохранён'],
            busy: ['fa-solid fa-circle-notch fa-spin', 'Сохраняем…'],
            error: ['fa-solid fa-circle-exclamation', 'Не сохранено'],
        };
        if (/Mac|iPhone|iPad/.test(navigator.platform)) {
            form.querySelectorAll('.rf-stay kbd').forEach(key => { key.textContent = '⌘S'; });
        }
        const showStatus = (state, message = states[state][1]) => {
            if (status.dataset.state === state && label.textContent === message) return;
            status.dataset.state = state;
            icon.className = states[state][0];
            label.textContent = message;
        };
        document.addEventListener('click', event => {
            if (more.open && !toggle.contains(event.target)) more.open = false;
        });
        more.addEventListener('keydown', event => {
            if (event.key === 'Escape' && more.open) {
                more.open = false;
                toggle.focus();
            }
        });
        document.addEventListener('focusin', event => {
            if (more.open && !more.contains(event.target)) more.open = false;
        });
        const summary = form.querySelector('.rf-errors');
        let saving = false;
        let timer;

        function focusField(field) {
            const control = Array.from(field.querySelectorAll('input,textarea,select,[contenteditable=true],button'))
                .find(el => !el.disabled && el.getClientRects().length && el.tabIndex >= 0);
            if (!control) field.tabIndex = -1;
            (control || field).focus({preventScroll: true});
            field.scrollIntoView({block: 'center'});
        }

        function showErrors() {
            if (!summary) return;
            let first;
            summary.querySelectorAll('[data-record-error]').forEach((item, index) => {
                const field = fields.find(f => f.dataset.recordField === item.dataset.recordError);
                if (!field) return;
                first ||= field;
                const message = document.createElement('div');
                message.id = 'rf-error-' + index;
                message.className = 'rf-message';
                message.textContent = item.textContent;
                field.append(message);
                field.classList.add('rf-invalid');
                field.querySelectorAll('input:not([type=hidden]),textarea,select').forEach(el => {
                    el.setAttribute('aria-invalid', 'true');
                    el.setAttribute('aria-describedby', [el.getAttribute('aria-describedby'), message.id].filter(Boolean).join(' '));
                });
                const link = document.createElement('button');
                link.type = 'button';
                link.textContent = item.textContent;
                link.addEventListener('click', () => focusField(field));
                item.replaceChildren(link);
            });
            if (first) focusField(first);
            else summary.focus();
        }

        // Учитываем повторяющиеся имена и снятые флажки, содержимое файлов не читаем.
        function snapshot() {
            const data = new FormData(form);
            const states = new Map();
            for (const [name, value] of data) {
                if (name === '_recordNext') continue;
                if (!states.has(name)) states.set(name, []);
                states.get(name).push(value instanceof File ? [value.name, value.size, value.name ? value.lastModified : 0] : value);
            }
            for (const [name, values] of states) states.set(name, JSON.stringify(values));
            return states;
        }
        const original = snapshot();
        const prompt = form.querySelector('[data-draft]');
        const allowed = JSON.parse(form.dataset.draftFields || '[]');
        const controls = new Map();
        for (const field of fields) {
            const name = field.dataset.recordField;
            const el = field.querySelector('input[type=text],input[type=number],textarea');
            if (allowed.includes(name) && el && !el.disabled && !el.readOnly) controls.set(name, el);
        }
        let draftTimer;
        let pending = Promise.resolve();
        let lastDraft = '{}';
        let draftReady = !prompt;
        const draftValues = () => {
            const values = Object.create(null);
            for (const [name, el] of controls) {
                if (summary || el.value !== el.defaultValue) values[name] = el.value;
            }
            return JSON.stringify(values);
        };
        const storeDraft = (json, discard = false) => {
            pending = pending.then(async () => {
                if (saving || (!discard && json === lastDraft)) return;
                const body = new URLSearchParams({_recordDraft: json, [yii.getCsrfParam()]: yii.getCsrfToken()});
                const version = form.elements.namedItem('_recordVersion');
                if (version) body.set('_recordVersion', version.value);
                const response = await fetch(form.action, {method: 'POST', body,
                    headers: {'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json'}});
                if (!response.ok || !(await response.json()).saved) throw Error();
                lastDraft = json;
                if (saving) return;
                if (discard) {
                    prompt.remove();
                    draftReady = true;
                    refresh();
                } else if (json !== '{}' && json === draftValues()) {
                    showStatus('draft');
                }
            }).catch(() => {
                if (saving) return;
                showStatus('error', discard ? 'Черновик не удалён' : 'Черновик не сохранён');
            });
        };
        if (prompt) {
            prompt.querySelector('[data-discard]').addEventListener('click', () => storeDraft('{}', true));
            prompt.querySelector('[data-restore]').addEventListener('click', () => {
                const values = JSON.parse(prompt.dataset.draft);
                if (changed().size && !confirm('Заменить введённые значения данными из черновика?')) return;
                for (const [name, value] of Object.entries(values)) {
                    const el = controls.get(name);
                    if (!el) continue;
                    el.value = value;
                    el.dispatchEvent(new Event('input', {bubbles: true}));
                }
                lastDraft = draftValues();
                prompt.remove();
                draftReady = true;
                refresh();
            });
        }
        const changed = () => {
            const current = snapshot();
            const names = new Set([...original.keys(), ...current.keys()]);
            return new Set([...names].filter(key => current.get(key) !== original.get(key)));
        };
        const refresh = () => {
            if (saving) return;
            const names = changed();
            fields.forEach(field => {
                const dirty = Array.from(field.querySelectorAll('[name]')).some(el => names.has(el.name));
                field.classList.toggle('rf-changed', dirty);
            });
            showStatus(summary ? 'error' : names.size ? 'dirty' : 'idle');
            clearTimeout(draftTimer);
            if (draftReady && controls.size && (names.size || !summary)) {
                draftTimer = setTimeout(() => storeDraft(draftValues()), 1200);
            }
        };
        const schedule = () => {
            clearTimeout(timer);
            timer = setTimeout(refresh, 120);
        };
        form.addEventListener('input', schedule);
        form.addEventListener('change', schedule);
        form.addEventListener('invalid', event => {
            more.open = false;
            event.target.closest('fieldset')?.classList.add('rf-checked');
        }, true);
        window.addEventListener('beforeunload', event => {
            if (saving || (!summary && !changed().size)) return;
            event.preventDefault();
            event.returnValue = '';
        });
        document.addEventListener('keydown', event => {
            if ((!event.ctrlKey && !event.metaKey) || event.altKey || event.shiftKey || event.code !== 'KeyS') return;
            if (document.querySelector('.modal.show, dialog[open]') || !form.getClientRects().length) return;
            event.preventDefault();
            if (!event.repeat && !saving) shortcut.click();
        }, true);
        // Yii запоминает кнопку по mouseup/keyup, которые не приходят при программном click().
        form.addEventListener('submit', event => {
            const active = $(form).data('yiiActiveForm');
            if (active && event.submitter) active.submitObject = $(event.submitter);
        }, true);
        // Yii отправляет форму повторно после валидации. Не отключаем кнопку до передачи её значения.
        const begin = () => {
            if (saving) return false;
            saving = true;
            clearTimeout(draftTimer);
            form.setAttribute('aria-busy', 'true');
            more.open = false;
            showStatus('busy');
        };
        $(form).on('beforeSubmit', begin);
        form.addEventListener('submit', event => {
            if (!event.defaultPrevented && !$(form).data('yiiActiveForm') && begin() === false) event.preventDefault();
        });
        window.addEventListener('pageshow', event => {
            if (!event.persisted) return;
            saving = false;
            form.removeAttribute('aria-busy');
            refresh();
        });
        if (summary) {
            refresh();
            requestAnimationFrame(showErrors);
        }
    }
    jQuery(() => setTimeout(init, 0));
})();
