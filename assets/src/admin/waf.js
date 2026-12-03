(function () {
    'use strict';

    var root = document.querySelector('[data-waf]');
    if (!root) { return; }

    var tabs = Array.from(root.querySelectorAll('.waf-tab'));
    var panes = Array.from(root.querySelectorAll('[data-waf-pane]'));
    var names = panes.map(function (pane) { return pane.dataset.wafPane; });
    var renderedTab = panes.find(function (pane) { return !pane.hidden; });
    var initialTab = renderedTab ? renderedTab.dataset.wafPane : 'settings';
    var tabBar = root.querySelector('.waf-tabs');

    function activate(name) {
        tabs.forEach(function (tab) {
            if (tab.dataset.wafGo === name) { tab.setAttribute('aria-current', 'page'); }
            else { tab.removeAttribute('aria-current'); }
        });
        panes.forEach(function (pane) { pane.hidden = pane.dataset.wafPane !== name; });
    }

    function activateFromUrl() {
        var name = new URLSearchParams(location.search).get('tab');
        var legacyTab = location.hash.slice(1);
        activate(names.includes(name) ? name : (names.includes(legacyTab) ? legacyTab : initialTab));
    }

    root.addEventListener('click', function (event) {
        var link = event.target.closest('a[data-waf-go]');
        if (!link || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) { return; }
        event.preventDefault();
        if (link.href !== location.href) { history.pushState(null, '', link.href); }
        activate(link.dataset.wafGo);
        if (!link.classList.contains('waf-tab')) { tabBar.scrollIntoView({block: 'nearest'}); }
    });
    window.addEventListener('popstate', activateFromUrl);
    window.addEventListener('hashchange', activateFromUrl);
    activateFromUrl();

    var form = root.querySelector('[data-waf-settings-form]');
    var dirtyMessage = root.querySelector('[data-waf-dirty]');

    function snapshot() {
        return JSON.stringify(Array.from(new FormData(form)));
    }

    var initial = snapshot();
    var dirty = false;
    function beforeLeave(event) {
        event.preventDefault();
        event.returnValue = '';
    }
    function updateDirty() {
        var changed = initial !== snapshot();
        if (changed === dirty) { return; }
        dirty = changed;
        root.dataset.wafDirtyState = changed ? 'true' : 'false';
        dirtyMessage.hidden = !dirty;
        if (dirty) { window.addEventListener('beforeunload', beforeLeave); }
        else { window.removeEventListener('beforeunload', beforeLeave); }
    }
    form.addEventListener('input', updateDirty);
    form.addEventListener('change', updateDirty);
    form.addEventListener('invalid', function (event) {
        var disclosure = event.target.closest('details');
        if (disclosure) { disclosure.open = true; }
    }, true);
    root.addEventListener('submit', function (event) {
        var question = (event.submitter && event.submitter.dataset.wafConfirm) || event.target.dataset.wafConfirm;
        if (question && !window.confirm(question)) {
            event.preventDefault();
            return;
        }
        if (event.target === form) { window.removeEventListener('beforeunload', beforeLeave); }
    });

    var addIp = root.querySelector('[data-waf-add-ip]');
    var allowList = root.querySelector('#waf-allow-ips');
    if (addIp && allowList) {
        addIp.hidden = false;
        addIp.addEventListener('click', function () {
            var value = addIp.dataset.wafAddIp;
            var lines = allowList.value.split(/[\r\n,]+/).map(function (item) { return item.trim(); });
            if (!lines.includes(value)) {
                var previous = allowList.value.trimEnd();
                allowList.value = previous ? previous + '\n' + value : value;
                updateDirty();
            }
            allowList.focus();
            allowList.setSelectionRange(allowList.value.length, allowList.value.length);
        });
    }

    var filter = root.querySelector('[data-waf-pattern-search]');
    var patterns = Array.from(root.querySelectorAll('[data-waf-pattern]'));
    var noPatterns = root.querySelector('[data-waf-pattern-empty]');
    var patternCount = root.querySelector('[data-waf-pattern-count]');
    filter.addEventListener('input', function () {
        var term = filter.value.trim().toLowerCase();
        var visible = 0;
        patterns.forEach(function (pattern) {
            pattern.hidden = !pattern.textContent.trim().toLowerCase().includes(term);
            visible += pattern.hidden ? 0 : 1;
        });
        noPatterns.hidden = visible > 0;
    });
    form.addEventListener('change', function (event) {
        if (event.target.name !== 'Waf[enabledPatterns][]') { return; }
        patternCount.textContent = form.querySelectorAll('[data-waf-pattern] input:checked').length + ' из ' + patterns.length;
    });

    var secretToggle = root.querySelector('[data-waf-secret-toggle]');
    var secret = root.querySelector('#waf-captcha-secret');
    secretToggle.hidden = false;
    secretToggle.addEventListener('click', function () {
        var showing = secret.type === 'text';
        secret.type = showing ? 'password' : 'text';
        secretToggle.textContent = showing ? 'Показать' : 'Скрыть';
    });
})();
