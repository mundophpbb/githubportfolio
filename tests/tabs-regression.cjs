'use strict';
const assert = require('assert/strict');
const fs = require('fs');
const vm = require('vm');
let checks = 0;
function equal(actual, expected, label) { assert.deepEqual(actual, expected, label); checks++; }

function node(attrs = {}) {
    const classes = new Set();
    return {
        attrs, listeners: {}, hidden: false, tabIndex: 0, focused: false,
        getAttribute(k) { return this.attrs[k] === undefined ? null : this.attrs[k]; },
        setAttribute(k, v) { this.attrs[k] = String(v); },
        addEventListener(k, fn) { this.listeners[k] = fn; },
        fire(k, event = {}) { this.listeners[k].call(this, event); },
        focus() { this.focused = true; },
        classList: {
            add(c) { classes.add(c); }, contains(c) { return classes.has(c); },
            toggle(c, on) { if (on) { classes.add(c); } else { classes.delete(c); } }
        },
        closest() { return null; }
    };
}

const keys = ['status', 'catalog', 'settings', 'portal', 'featured'];
const panels = {}, tabs = [];
for (const key of keys) {
    panels[key] = node({'data-gp-tab-panel': key});
    panels[key].closest = function () { return this; };
    tabs.push(node({'data-gp-tab': key, 'aria-controls': 'gp-panel-' + key}));
}
function field(name, panel, value = '', type = 'text') {
    const f = node(); f.name = name; f.type = type; f.value = value; f.checked = false;
    f.closest = () => panels[panel];
    return f;
}
const username = field('mundophpbb_githubportfolio_username', 'settings', 'octocat');
const download = field('gp_dc[id]', 'catalog', '');
const portal = field('mundophpbb_githubportfolio_show_portal_block', 'portal', '1', 'radio');
const token = field('creation_time', 'catalog', '1', 'hidden');
const anchor = node(); anchor.closest = () => panels.catalog;

function run({hash = '', stored = null, defaultTab = null, storage = true} = {}) {
    const list = node({hidden: ''}); list.hidden = true;
    if (defaultTab) { list.attrs['data-gp-default-tab'] = defaultTab; }
    list.querySelectorAll = () => tabs;
    const form = node();
    form.elements = [username, download, portal, token];
    const saved = {gpAcpTab: stored};
    const listeners = {};
    const window = {
        location: {hash},
        addEventListener(k, fn) { listeners[k] = fn; },
        get sessionStorage() {
            if (!storage) { throw new Error('denied'); }
            return {getItem: k => saved[k] ?? null, setItem: (k, v) => { saved[k] = v; }};
        }
    };
    const ids = {acp_githubportfolio: form, 'gp-dc-id': anchor};
    keys.forEach(k => { ids['gp-panel-' + k] = panels[k]; });
    const document = {querySelector: () => list, getElementById: id => ids[id] || null};
    vm.runInNewContext(fs.readFileSync(__dirname + '/../adm/style/githubportfolio_acp_tabs.js', 'utf8'),
        {window, document, Map, decodeURIComponent});
    return {list, form, saved, listeners, window};
}
function active() { return keys.filter(k => !panels[k].hidden); }
function selected() { return tabs.filter(t => t.getAttribute('aria-selected') === 'true').map(t => t.getAttribute('data-gp-tab')); }

let page = run();
equal(page.list.hidden, false, 'Tab bar is revealed once the script runs');
equal(page.form.classList.contains('gp-has-tabs'), true, 'Form is marked as tabbed');
equal(active(), ['status'], 'First tab is shown by default');
equal(selected(), ['status'], 'Only the shown tab is selected');
equal(tabs.map(t => t.tabIndex), [0, -1, -1, -1, -1], 'Roving tabindex keeps one tab in the tab order');

tabs[2].fire('click');
equal(active(), ['settings'], 'Clicking a tab shows its panel only');
equal(page.saved.gpAcpTab, 'settings', 'Chosen tab is remembered for the session');

tabs[2].fire('keydown', {key: 'ArrowRight', preventDefault() {}});
equal(active(), ['portal'], 'ArrowRight moves to the next tab');
equal(tabs[3].focused, true, 'Keyboard navigation moves focus');
tabs[0].fire('keydown', {key: 'ArrowLeft', preventDefault() {}});
equal(active(), ['featured'], 'ArrowLeft wraps to the last tab');
tabs[4].fire('keydown', {key: 'Home', preventDefault() {}});
equal(active(), ['status'], 'Home goes to the first tab');
tabs[0].fire('keydown', {key: 'End', preventDefault() {}});
equal(active(), ['featured'], 'End goes to the last tab');

page.form.listeners.invalid({target: download});
equal(active(), ['catalog'], 'An invalid field in a hidden tab opens that tab');

page.window.location.hash = '#gp-dc-id';
tabs[0].fire('click');
page.listeners.hashchange();
equal(active(), ['catalog'], 'In-page links open the tab holding their target');

username.value = 'someone'; page.form.fire('input');
equal(tabs[2].classList.contains('is-dirty'), true, 'Tab with an unsaved change is marked');
equal(tabs[1].classList.contains('is-dirty'), false, 'Unchanged tabs are not marked');
username.value = 'octocat'; page.form.fire('input');
equal(tabs[2].classList.contains('is-dirty'), false, 'Reverting the change clears the mark');
portal.checked = true; page.form.fire('change');
equal(tabs[3].classList.contains('is-dirty'), true, 'Radio changes mark their tab');
portal.checked = false; page.form.fire('change');

run({stored: 'portal'});
equal(active(), ['portal'], 'Remembered tab is restored');
run({stored: 'portal', defaultTab: 'catalog'});
equal(active(), ['catalog'], 'Catalog search, filters or paging reopen the catalog tab');
run({stored: 'settings', hash: '#gp-panel-featured', defaultTab: 'catalog'});
equal(active(), ['featured'], 'A hash pointing into a tab wins');
run({stored: 'missing'});
equal(active(), ['status'], 'An unknown remembered tab falls back to the first');
run({storage: false});
equal(active(), ['status'], 'Blocked storage does not break the tabs');
run({hash: '#%E0%A4%A'});
equal(active(), ['status'], 'A malformed hash is ignored');

console.log(`tabs-regression: ${checks} checks passed`);
