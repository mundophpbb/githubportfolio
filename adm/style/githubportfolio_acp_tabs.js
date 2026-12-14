/*
 * GitHub Portfolio ACP tabs.
 * Without JavaScript every section stays visible, as before. With it, the
 * sections become tabs; all panels stay inside the one form, so saving still
 * sends every field.
 */
(function () {
    'use strict';
    var list = document.querySelector('[data-gp-tabs]');
    var form = document.getElementById('acp_githubportfolio');
    if (!list || !form) { return; }
    var tabs = Array.prototype.slice.call(list.querySelectorAll('[data-gp-tab]'));
    var panels = {};
    tabs.forEach(function (tab) {
        var panel = document.getElementById(tab.getAttribute('aria-controls'));
        if (panel) { panels[tab.getAttribute('data-gp-tab')] = panel; }
    });
    tabs = tabs.filter(function (tab) { return panels[tab.getAttribute('data-gp-tab')]; });
    if (!tabs.length) { return; }
    var storageKey = 'gpAcpTab';

    function remember(key) {
        try { window.sessionStorage.setItem(storageKey, key); } catch (error) { /* storage unavailable */ }
    }
    function remembered() {
        try { return window.sessionStorage.getItem(storageKey); } catch (error) { return null; }
    }
    function panelKeyOf(element) {
        var panel = element && element.closest ? element.closest('[data-gp-tab-panel]') : null;
        return panel ? panel.getAttribute('data-gp-tab-panel') : null;
    }
    function activate(key, focus) {
        if (!panels[key]) { return false; }
        tabs.forEach(function (tab) {
            var selected = tab.getAttribute('data-gp-tab') === key;
            tab.setAttribute('aria-selected', selected ? 'true' : 'false');
            tab.tabIndex = selected ? 0 : -1;
            tab.classList.toggle('is-active', selected);
            panels[tab.getAttribute('data-gp-tab')].hidden = !selected;
            if (selected && focus) { tab.focus(); }
        });
        remember(key);
        return true;
    }
    function fromHash() {
        var id = window.location.hash.slice(1);
        if (!id) { return null; }
        var target;
        try { target = document.getElementById(decodeURIComponent(id)); } catch (error) { target = null; }
        return panelKeyOf(target);
    }

    list.hidden = false;
    form.classList.add('gp-has-tabs');
    var initial = fromHash() || list.getAttribute('data-gp-default-tab') || remembered();
    if (!activate(initial, false)) { activate(tabs[0].getAttribute('data-gp-tab'), false); }

    tabs.forEach(function (tab, index) {
        tab.addEventListener('click', function () { activate(tab.getAttribute('data-gp-tab'), false); });
        tab.addEventListener('keydown', function (event) {
            var next = null;
            if (event.key === 'ArrowRight') { next = tabs[(index + 1) % tabs.length]; }
            else if (event.key === 'ArrowLeft') { next = tabs[(index - 1 + tabs.length) % tabs.length]; }
            else if (event.key === 'Home') { next = tabs[0]; }
            else if (event.key === 'End') { next = tabs[tabs.length - 1]; }
            if (!next) { return; }
            event.preventDefault();
            activate(next.getAttribute('data-gp-tab'), true);
        });
    });

    // In-page links (e.g. "edit Download Center link") open the tab that holds their target.
    window.addEventListener('hashchange', function () {
        var key = fromHash();
        if (key) { activate(key, false); }
    });

    // The browser cannot show a validation message on a hidden field: open its tab first.
    form.addEventListener('invalid', function (event) {
        var key = panelKeyOf(event.target);
        if (key && panels[key].hidden) { activate(key, false); }
    }, true);

    // Mark tabs whose fields differ from the loaded page, since their changes are out of sight.
    var initialValues = new Map();
    function value(field) {
        return field.type === 'checkbox' || field.type === 'radio' ? field.checked : field.value;
    }
    function fields() {
        return Array.prototype.filter.call(form.elements, function (field) {
            return field.name && field.type !== 'hidden' && field.type !== 'submit' && field.type !== 'button';
        });
    }
    fields().forEach(function (field) { initialValues.set(field, value(field)); });
    function markChanges() {
        var changed = {};
        fields().forEach(function (field) {
            if (initialValues.has(field) && initialValues.get(field) !== value(field)) {
                var key = panelKeyOf(field);
                if (key) { changed[key] = true; }
            }
        });
        tabs.forEach(function (tab) {
            tab.classList.toggle('is-dirty', !!changed[tab.getAttribute('data-gp-tab')]);
        });
    }
    form.addEventListener('input', markChanges);
    form.addEventListener('change', markChanges);
}());
