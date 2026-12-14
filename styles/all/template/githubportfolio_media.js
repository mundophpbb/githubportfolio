(function () {
    'use strict';
    function initialize() {
        document.querySelectorAll('[data-gp-image]').forEach(function (image) {
            var wrapper = image.closest('[data-gp-image-wrap]');
            if (!wrapper) { return; }
            image.addEventListener('error', function () { wrapper.hidden = true; });
            image.addEventListener('load', function () { wrapper.hidden = false; });
            if (image.complete && image.naturalWidth === 0) { wrapper.hidden = true; }
        });
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initialize);
    } else {
        initialize();
    }
}());
