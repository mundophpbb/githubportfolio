(function () {
    'use strict';
    document.querySelectorAll('[data-gp-preview-url]').forEach(function (input) {
        var wrapper = document.getElementById(input.getAttribute('data-gp-preview-url'));
        var section = input.closest('details');
        if (!wrapper || !section) { return; }
        var image = wrapper.querySelector('img');
        var error = document.getElementById(input.getAttribute('data-gp-preview-error'));
        var lastUrl = '';
        var timer;
        function refreshPreview() {
            if (!section.open) { return; }
            var value = input.value.trim();
            var valid = false;
            try {
                var parsed = new URL(value);
                valid = /^https:\/\/[^/]/i.test(value) && parsed.protocol === 'https:' && !parsed.username && !parsed.password
                    && value.length <= 2048 && !/[\u0000-\u0020\u007f\\]/.test(value);
            } catch (exception) { valid = false; }
            if (error) { error.hidden = true; }
            if (!valid) {
                wrapper.hidden = true;
                image.removeAttribute('src');
                lastUrl = '';
                return;
            }
            if (value === lastUrl) { return; }
            wrapper.hidden = true;
            lastUrl = value;
            image.src = value;
        }
        image.addEventListener('load', function () {
            if (!image.getAttribute('src')) { return; }
            wrapper.hidden = false;
            if (error) { error.hidden = true; }
        });
        image.addEventListener('error', function () {
            if (!image.getAttribute('src')) { return; }
            wrapper.hidden = true;
            if (error) { error.hidden = false; }
            lastUrl = '';
        });
        input.addEventListener('input', function () {
            clearTimeout(timer);
            timer = setTimeout(refreshPreview, 350);
        });
        section.addEventListener('toggle', refreshPreview);
    });
}());
