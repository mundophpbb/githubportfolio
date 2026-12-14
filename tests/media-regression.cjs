'use strict';
const fs = require('fs');
const vm = require('vm');
const assert = require('assert/strict');
const root = __dirname + '/../';
let checks = 0;
function equal(actual, expected, label) { assert.deepEqual(actual, expected, label); checks++; }
function node(attrs = {}) {
    return {attrs, events: {}, hidden: false, value: '',
        getAttribute(key) { return this.attrs[key] || null; },
        removeAttribute(key) { delete this.attrs[key]; },
        addEventListener(key, fn) { this.events[key] = fn; }};
}
function publicImage(complete, width) {
    const image = node(); image.complete = complete; image.naturalWidth = width;
    image.wrapper = node(); image.closest = () => image.wrapper;
    return image;
}
const broken = publicImage(true, 0), waiting = publicImage(false, 0), loaded = publicImage(true, 600);
const orphan = publicImage(false, 0); orphan.closest = () => null;
let initializer;
vm.runInNewContext(fs.readFileSync(root + 'styles/all/template/githubportfolio_media.js', 'utf8'), {
    document: {readyState: 'loading', addEventListener(name, fn) { initializer = fn; }, querySelectorAll() { return [broken, waiting, loaded, orphan]; }}
});
equal(broken.wrapper.hidden, false, 'Media initialization waits for the DOM');
initializer();
equal(broken.wrapper.hidden, true, 'Already broken images hide their frame');
equal(loaded.wrapper.hidden, false, 'Loaded images retain their frame');
waiting.events.error();
equal(waiting.wrapper.hidden, true, 'An image error hides only its frame');
waiting.events.load();
equal(waiting.wrapper.hidden, false, 'A successful image load restores the frame');
let scans = 0;
vm.runInNewContext(fs.readFileSync(root + 'styles/all/template/githubportfolio_media.js', 'utf8'), {
    document: {readyState: 'complete', querySelectorAll() { scans++; return []; }}
});
equal(scans, 1, 'Late-loaded assets initialize immediately');
const input = node({'data-gp-preview-url': 'preview', 'data-gp-preview-error': 'error'});
input.value = 'https://assets.example/preview.png';
const section = node(); section.open = false; input.closest = () => section;
const preview = node(), image = node(), error = node();
preview.hidden = true; error.hidden = true; preview.querySelector = () => image;
let requests = 0;
Object.defineProperty(image, 'src', {set(value) { requests++; image.attrs.src = value; }, get() { return image.attrs.src; }});
const timers = [];
function flushTimers() { timers.splice(0).filter(timer => !timer.cancelled).forEach(timer => timer.fn()); }
vm.runInNewContext(fs.readFileSync(root + 'adm/style/githubportfolio_acp.js', 'utf8'), {
    URL,
    setTimeout(fn) { const timer = {fn}; timers.push(timer); return timer; },
    clearTimeout(timer) { if (timer) { timer.cancelled = true; } },
    document: {
        getElementById(id) { return id === 'preview' ? preview : id === 'error' ? error : null; },
        querySelectorAll(selector) { return selector === '[data-gp-preview-url]' ? [input] : []; }
    }
});
equal(requests, 0, 'Collapsed ACP presentation does not load remote images');
section.events.toggle();
equal(requests, 0, 'Toggling a closed section does not load the preview');
section.open = true; section.events.toggle();
equal(requests, 1, 'Opening presentation loads its HTTPS preview');
equal(preview.hidden, true, 'Preview remains hidden while loading');
image.events.load();
equal(preview.hidden, false, 'A successful preview becomes visible');
section.events.toggle();
equal(requests, 1, 'An unchanged URL does not trigger duplicate preview requests');
image.events.error();
equal(preview.hidden, true, 'A failed preview hides the image');
equal(error.hidden, false, 'A failed preview displays translated feedback');
input.value = 'javascript:alert(1)'; input.events.input(); flushTimers();
equal(requests, 1, 'Unsafe preview schemes do not trigger requests');
equal(image.getAttribute('src'), null, 'Invalid URLs clear the preview source');
equal(error.hidden, true, 'Clearing an invalid preview clears previous load feedback');
input.value = 'http://assets.example/insecure.png'; input.events.input(); flushTimers();
equal(requests, 1, 'HTTP image previews are rejected');
input.value = 'https://user:secret@assets.example/a.png'; input.events.input(); flushTimers();
equal(requests, 1, 'Credentials in image previews are rejected');
input.value = 'https:assets.example/a.png'; input.events.input(); flushTimers();
equal(requests, 1, 'Non-absolute image URLs are rejected');
input.value = 'https://assets.example/old.png'; input.events.input();
input.value = 'https://assets.example/new.png'; input.events.input(); flushTimers();
equal(requests, 2, 'Rapid input changes issue only the latest preview request');
equal(image.getAttribute('src'), 'https://assets.example/new.png', 'Preview uses the most recent URL');
input.value = ''; input.events.input(); flushTimers();
equal(preview.hidden, true, 'A blank image field removes the preview');
image.events.error();
equal(error.hidden, true, 'An empty preview does not produce a stale error message');
console.log('Completed ' + checks + ' image behavior checks.');
