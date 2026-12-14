'use strict';
const fs = require('fs');
const vm = require('vm');
const assert = require('assert/strict');
const root = __dirname + '/../';
let checks = 0;
function equal(actual, expected, label) { assert.deepEqual(actual, expected, label); checks++; }
function element(attrs = {}) {
    const classes = new Set();
    return {attrs, hidden: false, events: {}, value: '', textContent: '',
        setAttribute(key, value) { this.attrs[key] = value; },
        getAttribute(key) { return this.attrs[key]; },
        addEventListener(key, fn) { this.events[key] = fn; },
        focus() { this.focused = true; },
        classList: {toggle(key, value) { if (value) { classes.add(key); } else { classes.delete(key); } }}};
}
const buttons = ['all', 'php', 'csharp'].map(key => element({'data-filter-language': key}));
function grid() {
    return {items: [], appendChild(card) { this.items = this.items.filter(item => item !== card); this.items.push(card); card.parentElement = this; }};
}
const featured = grid(), regular = grid();
function card(name, language, category, stars, updated, parent, identity = name) {
    const result = element({'data-language': language, 'data-category': category, 'data-sort-name': name,
        'data-sort-stars': String(stars), 'data-sort-updated': String(updated), 'data-repository': identity});
    result.querySelector = selector => ({textContent: selector === '.githubportfolio-title' ? name : 'Project description'});
    parent.appendChild(result);
    return result;
}
const cards = [card('Zeta', 'php', 'extensions', 1, 100, featured),
    card('Beta', 'php', 'extensions', 2, 200, regular, 'repo-beta'),
    card('Alpha', 'csharp', 'tools', 10, 400, regular),
    card('Gamma', 'php', 'none', 0, 300, regular)];
function panel(parent) {
    const result = element(), count = element();
    result.counter = count;
    result.querySelectorAll = () => parent.items.filter(item => !item.hidden);
    result.querySelector = () => count;
    return result;
}
const panels = [panel(featured), panel(regular)];
const filter = element(); filter.querySelectorAll = () => buttons;
const search = element(), category = element(), sort = element(), reset = element(), empty = element();
category.value = 'all'; sort.value = 'default';
const results = element({'data-results-label': 'projects displayed'});
const ids = {'githubportfolio-language-filter': filter, 'githubportfolio-search': search,
    'githubportfolio-category': category, 'githubportfolio-sort': sort, 'githubportfolio-results': results,
    'githubportfolio-filter-reset': reset, 'githubportfolio-filter-empty': empty};
const page = {querySelectorAll(selector) {
    if (selector === '[data-language]') { return cards; }
    if (selector === '[data-filter-panel]') { return panels; }
    return [featured, regular];
}};
const document = {addEventListener(name, fn) { fn(); }, getElementById(name) { return ids[name]; }, querySelector() { return page; }};
vm.runInNewContext(fs.readFileSync(root + 'styles/all/template/githubportfolio.js', 'utf8'), {document, Map});
const visible = () => cards.filter(item => !item.hidden).map(item => item.attrs['data-sort-name']);
const order = () => regular.items.map(item => item.attrs['data-sort-name']);
equal(visible(), ['Zeta', 'Beta', 'Alpha', 'Gamma'], 'Initial view keeps all projects');
equal(results.textContent, '4 projects displayed', 'Live result count initialized');
category.value = 'extensions'; category.events.change();
equal(visible(), ['Zeta', 'Beta'], 'Category filter selects matching cards');
equal(panels[1].counter.textContent, '1', 'Section counter follows category filtering');
buttons[2].events.click();
equal(visible(), [], 'Language and category filters intersect');
equal(empty.hidden, false, 'Empty state appears for an empty intersection');
equal(panels[0].hidden, true, 'Empty section is hidden');
equal(buttons[2].attrs['aria-pressed'], 'true', 'Language pressed state follows selection');
buttons[0].events.click(); search.value = 'repo-beta'; search.events.input();
equal(visible(), ['Beta'], 'Search retains the original repository identity');
search.value = 'project description'; search.events.input();
equal(visible(), ['Zeta', 'Beta'], 'Search includes project descriptions');
category.value = 'none'; category.events.change();
equal(visible(), ['Gamma'], 'Uncategorized filter works');
reset.events.click();
equal(visible(), ['Zeta', 'Beta', 'Alpha', 'Gamma'], 'Reset restores all filter dimensions');
equal(category.value, 'all', 'Reset clears category');
equal(search.value, '', 'Reset clears search');
equal(buttons[0].focused, true, 'Reset restores keyboard focus');
sort.value = 'name'; sort.events.change();
equal(order(), ['Alpha', 'Beta', 'Gamma'], 'Name sorting uses displayed project names');
equal(featured.items[0], cards[0], 'Sorting retains the featured section');
sort.value = 'updated'; sort.events.change();
equal(order(), ['Alpha', 'Gamma', 'Beta'], 'Updated sorting is descending');
sort.value = 'stars'; sort.events.change();
equal(order(), ['Alpha', 'Beta', 'Gamma'], 'Star sorting is descending');
sort.value = 'default'; sort.events.change();
equal(order(), ['Beta', 'Alpha', 'Gamma'], 'Default sorting restores the original portfolio order');
category.value = 'tools'; category.events.change();
sort.value = 'updated'; sort.events.change();
equal(visible(), ['Alpha'], 'Sorting does not clear active filters');
category.value = 'all'; category.events.change();
search.value = 'DESCRICAO'; cards[3].querySelector = selector => ({textContent: selector === '.githubportfolio-title' ? 'Gamma' : 'Descrição do relatório'});
search.events.input();
equal(visible(), ['Gamma'], 'Search ignores accents and case (DESCRICAO finds Descrição)');
search.value = 'Relato\u0301rio'; search.events.input();
equal(visible(), ['Gamma'], 'Search treats decomposed (NFD) input like composed text');
console.log('Completed ' + checks + ' JavaScript behavior checks.');
