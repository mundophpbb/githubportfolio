(function () {
    'use strict';
    var form = document.getElementById('acp_githubportfolio');
    if (!form) { return; }
    var state = document.getElementById('gp-editor-state');
    var submitting = false;
    var listening = false;
    function values() {
        return JSON.stringify(Array.prototype.filter.call(form.elements, function (field) {
            return field.name && field.type !== 'hidden' && field.type !== 'submit' && field.type !== 'button' && !field.disabled;
        }).map(function (field) {
            return [field.name, field.type === 'checkbox' || field.type === 'radio' ? field.checked : field.value];
        }));
    }
    var baseline = values();
    function dirty() { return values() !== baseline; }
    function beforeUnload(event) {
        if (submitting || !dirty()) { return; }
        event.preventDefault();
        event.returnValue = '';
    }
    function synchronize() {
        var changed = dirty();
        if (state) {
            state.textContent = state.getAttribute(changed ? 'data-dirty-label' : 'data-clean-label');
            state.classList.toggle('is-dirty', changed);
        }
        var needed = changed && !submitting;
        if (needed && !listening) { window.addEventListener('beforeunload', beforeUnload); listening = true; }
        if (!needed && listening) { window.removeEventListener('beforeunload', beforeUnload); listening = false; }
    }
    form.addEventListener('input', synchronize);
    form.addEventListener('change', synchronize);
    form.addEventListener('submit', function (event) {
        if (event.defaultPrevented) { return; }
        var button = event.submitter;
        if (button && button.name === 'refresh_cache' && dirty()
            && !window.confirm(form.getAttribute('data-gp-refresh-warning'))) {
            event.preventDefault();
            return;
        }
        submitting = true;
        synchronize();
        // Another ACP handler may cancel the submission after this listener.
        window.setTimeout(function () {
            if (event.defaultPrevented) { submitting = false; synchronize(); }
        }, 0);
    });
    window.addEventListener('pageshow', function () { submitting = false; synchronize(); });
    synchronize();

    var dialog = document.getElementById('gp-card-dialog');
    if (!dialog || typeof dialog.showModal !== 'function') { return; }
    var selectedRow = null;
    var trigger = null;
    function node(key) { return dialog.querySelector('[data-gp-card-' + key + ']'); }
    function field(row, prefix) {
        return row.querySelector('[name^="gp_' + prefix + '["]');
    }
    function text(row, prefix) {
        var input = field(row, prefix);
        return input ? input.value.trim() : '';
    }
    function visible(row, prefix) {
        var input = field(row, prefix);
        return input && input.checked;
    }
    function label(key, value) {
        var target = node(key);
        target.textContent = value;
        target.hidden = !value;
    }
    function webUrl(value, image) {
        try {
            var url = new URL(value);
            return /^https?:\/\/[^/]/i.test(value) && !/[\u0000-\u0020\u007f\\]/.test(value)
                && value.length <= 2048 && !url.username && !url.password
                && (url.protocol === 'https:' || (!image && url.protocol === 'http:'));
        } catch (error) { return false; }
    }
    function updatePreview() {
        if (!selectedRow || !dialog.open) { return; }
        var row = selectedRow;
        var name = row.getAttribute('data-repo-name') || '';
        var title = text(row, 'title') || name;
        var description = text(row, 'description') || row.getAttribute('data-repo-description') || dialog.getAttribute('data-no-description');
        var language = row.getAttribute('data-repo-language') || '';
        var languageClass = language.toLowerCase();
        languageClass = languageClass === 'c++' ? 'cpp' : languageClass === 'c#' ? 'csharp' : languageClass.replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '') || 'generic';
        node('title').textContent = title;
        label('name', title !== name ? name : '');
        node('description').textContent = description;
        label('category', text(row, 'category'));
        label('language', language);
        label('featured', visible(row, 'featured') ? dialog.getAttribute('data-featured-label') : '');
        node('stars').textContent = '★ ' + (row.getAttribute('data-repo-stars') || '0');
        node('updated').textContent = row.getAttribute('data-repo-updated') || '-';
        node('demo').hidden = !webUrl(text(row, 'demo'), false);
        // Preview actions are inert; actual discussion and download rights are checked on save/open.
        node('discussion').hidden = !text(row, 'discussion');
        var downloadId = text(row, 'dc');
        var hasDownload = /^\d+$/.test(downloadId) && Number(downloadId) > 0 && Number(downloadId) <= 2147483647;
        var verifiedDownload = hasDownload && Number(downloadId) === Number(row.getAttribute('data-download-id')) && row.getAttribute('data-download-available') === '1';
        node('download').hidden = !hasDownload;
        label('version', verifiedDownload ? row.getAttribute('data-download-version') || '' : '');
        var notes = [];
        if (!visible(row, 'visible')) { notes.push(dialog.getAttribute('data-hidden-label')); }
        if (row.getAttribute('data-repo-filtered') === '1') { notes.push(dialog.getAttribute('data-filtered-label')); }
        if (hasDownload && !verifiedDownload) { notes.push(dialog.getAttribute('data-new-download-label')); }
        label('status', notes.join(' '));
        dialog.querySelector('[data-gp-card]').className = 'githubportfolio-card githubportfolio-card--page-portal githubportfolio-card--lang-' + languageClass + (visible(row, 'featured') ? ' githubportfolio-card--featured' : '');
        var image = node('image');
        var url = text(row, 'image');
        if (!webUrl(url, true)) {
            node('image-wrap').hidden = true;
            image.removeAttribute('src');
        } else if (image.getAttribute('src') !== url) {
            node('image-wrap').hidden = true;
            image.alt = '';
            image.src = url;
        } else {
            image.alt = '';
            node('image-wrap').hidden = image.complete && image.naturalWidth === 0;
        }
    }
    node('image').addEventListener('load', function () { if (this.getAttribute('src')) { node('image-wrap').hidden = false; } });
    node('image').addEventListener('error', function () { node('image-wrap').hidden = true; });
    form.querySelectorAll('[data-gp-card-preview]').forEach(function (button) {
        button.addEventListener('click', function () {
            selectedRow = button.closest('[data-gp-row]');
            trigger = button;
            dialog.showModal();
            updatePreview();
        });
    });
    dialog.querySelector('[data-gp-card-close]').addEventListener('click', function () { dialog.close(); });
    dialog.addEventListener('close', function () { if (trigger) { trigger.focus(); } selectedRow = null; });
}());
