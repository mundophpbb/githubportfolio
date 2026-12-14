(function () {
    'use strict';

    var dialog = document.getElementById('gp-bulk-dialog');
    if (!dialog || typeof dialog.showModal !== 'function') {
        return;
    }

    var form = document.getElementById('acp_githubportfolio');
    var panel = document.getElementById('gp-bulk-panel');
    var action = document.getElementById('gp-bulk-action');
    var category = document.getElementById('gp-bulk-category');
    var categoryLabel = document.getElementById('gp-bulk-category-label');
    var review = document.getElementById('gp-bulk-review');
    var status = document.getElementById('gp-bulk-status');
    var selectPage = document.getElementById('gp-bulk-select-page');
    var projects = document.getElementById('gp-bulk-projects');
    var reviewAction = document.getElementById('gp-bulk-review-action');
    var rows = Array.from(form.querySelectorAll('[data-gp-bulk-select]'), function (selection) {
        return {selection: selection, element: selection.closest('[data-gp-row]')};
    });
    var cells = form.querySelectorAll('[data-gp-bulk-cell]');
    var actions = {
        hide: {field: 'visible', value: false},
        show: {field: 'visible', value: true},
        feature: {field: 'featured', value: true},
        unfeature: {field: 'featured', value: false},
        category: {field: 'category'},
        clear_category: {field: 'category', value: ''}
    };
    var pending = [];
    var refocus = false;

    function changes(selected) {
        var operation = actions[action.value];
        var value = action.value === 'category' ? category.value.trim() : operation.value;
        var property = operation.field === 'category' ? 'value' : 'checked';

        if (action.value === 'category' && value === '') {
            return [];
        }

        return selected.map(function (row) {
            return {
                name: row.element.getAttribute('data-repo-name'),
                input: row.element.querySelector('[name^="gp_' + operation.field + '["]'),
                property: property,
                value: value
            };
        }).filter(function (change) {
            return change.input && change.input[change.property] !== change.value;
        });
    }

    function update() {
        var visual = form.querySelector('input[name="gp_editor_mode"][value="visual"]').checked;
        var selected = rows.filter(function (row) { return row.selection.checked; });
        panel.hidden = !visual;
        cells.forEach(function (cell) { cell.hidden = !visual; });
        category.hidden = categoryLabel.hidden = action.value !== 'category';
        selectPage.checked = selected.length === rows.length;
        selectPage.indeterminate = selected.length > 0 && selected.length < rows.length;
        review.disabled = changes(selected).length === 0;
        status.textContent = status.getAttribute('data-count').replace('%d', selected.length);
    }

    function showReview() {
        pending = changes(rows.filter(function (row) { return row.selection.checked; }));
        if (!pending.length) {
            return;
        }

        var label = action.options[action.selectedIndex].textContent.trim();
        reviewAction.textContent = action.value === 'category' ? label + ': ' + pending[0].value : label;
        projects.replaceChildren();
        pending.forEach(function (change) {
            var item = document.createElement('li');
            item.textContent = change.name;
            projects.appendChild(item);
        });
        refocus = true;
        dialog.showModal();
    }

    form.addEventListener('change', update);
    category.addEventListener('input', update);
    category.addEventListener('keydown', function (event) {
        if (event.key === 'Enter' && !event.isComposing) {
            event.preventDefault();
            showReview();
        }
    });
    selectPage.addEventListener('change', function () {
        rows.forEach(function (row) { row.selection.checked = selectPage.checked; });
    });
    review.addEventListener('click', showReview);
    document.getElementById('gp-bulk-cancel').addEventListener('click', function () { dialog.close(); });
    dialog.addEventListener('close', function () {
        pending = [];
        if (refocus) { review.focus(); }
    });
    document.getElementById('gp-bulk-apply').addEventListener('click', function () {
        pending.forEach(function (change) {
            change.input[change.property] = change.value;
        });
        var count = pending.length;
        var first = pending[0].input;
        rows.forEach(function (row) { row.selection.checked = false; });
        first.dispatchEvent(new Event('change', {bubbles: true}));
        status.textContent = status.getAttribute('data-applied').replace('%d', count);
        refocus = false;
        dialog.close();
        action.focus();
    });
    update();
}());
