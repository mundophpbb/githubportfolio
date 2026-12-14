(function () {
    'use strict';
    document.addEventListener('DOMContentLoaded', function () {
        var page = document.querySelector('.githubportfolio-page');
        if (!page) { return; }
        var filterBar = document.getElementById('githubportfolio-language-filter');
        var buttons = filterBar ? Array.prototype.slice.call(filterBar.querySelectorAll('[data-filter-language]')) : [];
        var cards = Array.prototype.slice.call(page.querySelectorAll('[data-language]'));
        var panels = Array.prototype.slice.call(page.querySelectorAll('[data-filter-panel]'));
        var grids = Array.prototype.slice.call(page.querySelectorAll('[data-filter-grid]'));
        var emptyState = document.getElementById('githubportfolio-filter-empty');
        var resetButton = document.getElementById('githubportfolio-filter-reset');
        var search = document.getElementById('githubportfolio-search');
        var category = document.getElementById('githubportfolio-category');
        var sort = document.getElementById('githubportfolio-sort');
        var results = document.getElementById('githubportfolio-results');
        var currentLanguage = 'all';
        var originalPosition = new Map();
        cards.forEach(function (card, index) { originalPosition.set(card, index); });

        // Match the server: ignore accents and case ("relatorio" finds "Relatório").
        function fold(value) {
            var text = String(value || '');
            if (text.normalize) {
                text = text.normalize('NFD').replace(/[\u0300-\u036f\u1ab0-\u1aff\u1dc0-\u1dff\u20d0-\u20ff\ufe20-\ufe2f]/g, '');
            }
            return text.toLocaleLowerCase();
        }

        function applyFilters() {
            var query = search ? fold(search.value.trim()) : '';
            var categoryKey = category ? category.value : 'all';
            var visibleCount = 0;
            cards.forEach(function (card) {
                var title = card.querySelector('.githubportfolio-title');
                var description = card.querySelector('.githubportfolio-description');
                var text = (title ? title.textContent : '') + ' ' + (description ? description.textContent : '') + ' ' + (card.getAttribute('data-repository') || '');
                var matches = (currentLanguage === 'all' || card.getAttribute('data-language') === currentLanguage)
                    && (categoryKey === 'all' || card.getAttribute('data-category') === categoryKey)
                    && fold(text).indexOf(query) !== -1;
                card.hidden = !matches;
                card.classList.toggle('is-hidden-by-filter', !matches);
                if (matches) { visibleCount++; }
            });
            panels.forEach(function (panel) {
                var count = panel.querySelectorAll('.githubportfolio-card:not([hidden])').length;
                panel.hidden = count === 0;
                var counter = panel.querySelector('[data-filter-count]');
                if (counter) { counter.textContent = String(count); }
            });
            if (emptyState) { emptyState.hidden = visibleCount > 0; }
            if (results) { results.textContent = visibleCount + ' ' + results.getAttribute('data-results-label'); }
        }

        function setLanguage(key) {
            currentLanguage = key;
            buttons.forEach(function (button) {
                var active = button.getAttribute('data-filter-language') === key;
                button.classList.toggle('is-active', active);
                button.setAttribute('aria-pressed', active ? 'true' : 'false');
            });
        }

        function applySort() {
            var mode = sort ? sort.value : 'default';
            grids.forEach(function (grid) {
                var items = cards.filter(function (card) { return card.parentElement === grid; });
                items.sort(function (a, b) {
                    var comparison = 0;
                    if (mode === 'name') {
                        comparison = (a.getAttribute('data-sort-name') || '').localeCompare(b.getAttribute('data-sort-name') || '', undefined, {sensitivity: 'base', numeric: true});
                    } else if (mode === 'updated' || mode === 'stars') {
                        comparison = Number(b.getAttribute('data-sort-' + mode) || 0) - Number(a.getAttribute('data-sort-' + mode) || 0);
                    }
                    return comparison || originalPosition.get(a) - originalPosition.get(b);
                });
                items.forEach(function (card) { grid.appendChild(card); });
            });
        }

        buttons.forEach(function (button) {
            button.addEventListener('click', function () {
                setLanguage(button.getAttribute('data-filter-language') || 'all');
                applyFilters();
            });
        });
        if (search) { search.addEventListener('input', applyFilters); }
        if (category) { category.addEventListener('change', applyFilters); }
        if (sort) { sort.addEventListener('change', applySort); }
        if (resetButton) {
            resetButton.addEventListener('click', function () {
                if (search) { search.value = ''; }
                if (category) { category.value = 'all'; }
                setLanguage('all');
                applyFilters();
                if (buttons[0]) { buttons[0].focus(); }
            });
        }
        applyFilters();
    });
}());
