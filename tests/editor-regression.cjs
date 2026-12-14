'use strict';
const assert = require('assert/strict');
const fs = require('fs');
const vm = require('vm');
let checks = 0;
function equal(actual, expected, label) { assert.deepEqual(actual, expected, label); checks++; }
function node(attrs = {}) {
    const n = {attrs, listeners: {}, hidden: false, textContent: '', value: '', name: '', type: 'text', checked: false,
        getAttribute(k) { return this.attrs[k] === undefined ? null : this.attrs[k]; },
        removeAttribute(k) { delete this.attrs[k]; },
        addEventListener(k, fn) { this.listeners[k] = fn; }, focus() { this.focused = true; },
        classList: {toggle() {}}, fire(k, event = {}) { this.listeners[k].call(this, event); }};
    Object.defineProperty(n, 'innerHTML', {set() { throw new Error('Unsafe HTML assignment'); }});
    return n;
}
function input(name, value = '', type = 'text') { const n = node(); n.name = name; n.type = type; n.value = value; return n; }
const fields = {
    title: input('gp_title[id]'), description: input('gp_description[id]'), category: input('gp_category[id]'),
    image: input('gp_image[id]'), demo: input('gp_demo[id]'), discussion: input('gp_discussion[id]'),
    dc: input('gp_dc[id]', '42'), featured: input('gp_featured[id]', '1', 'checkbox'),
    visible: input('gp_visible[id]', '1', 'checkbox')
};
fields.visible.checked = true;
const search = input('', ''), token = input('form_token', 'csrf', 'hidden');
const form = node({'data-gp-refresh-warning': 'Discard edits and refresh?'});
form.elements = [...Object.values(fields), search, token];
const state = node({'data-clean-label': 'Clean', 'data-dirty-label': 'Unsaved'});
const row = node({'data-repo-name': 'repository-name', 'data-repo-description': 'Upstream description', 'data-repo-language': 'C#',
    'data-repo-stars': '12', 'data-repo-updated': '16 Nov 2026', 'data-repo-filtered': '0',
    'data-download-id': '42', 'data-download-available': '1', 'data-download-version': '1.3.5'});
row.querySelector = selector => fields[selector.match(/gp_(\w+)\[/)[1]];
const trigger = node(); trigger.closest = () => row;
form.querySelectorAll = () => [trigger];
const dialog = node({'data-no-description': 'No description', 'data-featured-label': 'Featured',
    'data-hidden-label': 'Hidden project', 'data-filtered-label': 'Filtered project', 'data-new-download-label': 'Pending download'});
const parts = {};
for (const key of ['title','name','description','category','language','featured','stars','updated','demo','discussion','download','version','status','image','image-wrap','close']) { parts[key] = node(); }
const card = node(); let imageRequests = 0;
Object.defineProperty(parts.image, 'src', {set(v) { this.attrs.src = v; this.complete = false; imageRequests++; }});
dialog.querySelector = selector => selector === '[data-gp-card]' ? card : parts[selector.match(/data-gp-card-([^\]]+)/)[1]];
dialog.open = false; dialog.showModal = function () { this.open = true; };
dialog.close = function () { this.open = false; this.fire('close'); };
const listeners = {}, timers = [];
let confirmResult = false, confirmations = 0;
const window = {
    addEventListener(k, fn) { listeners[k] = fn; }, removeEventListener(k) { delete listeners[k]; },
    confirm() { confirmations++; return confirmResult; }, setTimeout(fn) { timers.push(fn); }
};
const document = {getElementById(id) { return {'acp_githubportfolio':form,'gp-editor-state':state,'gp-card-dialog':dialog}[id] || null; }};
vm.runInNewContext(fs.readFileSync(__dirname + '/../adm/style/githubportfolio_acp_editor.js','utf8'), {window,document,URL,JSON,Number,Array});
function flush() { timers.splice(0).forEach(fn => fn()); }
function event(submitter) { return {submitter,defaultPrevented:false,preventDefault() { this.defaultPrevented = true; }}; }
function open() { trigger.fire('click'); }
function close() { parts.close.fire('click'); }
equal(state.textContent, 'Clean', 'Initial form is clean');
equal(!!listeners.beforeunload, false, 'Clean forms do not register a navigation blocker');
search.value = 'search only'; form.fire('input');
equal(state.textContent, 'Clean', 'ACP search is excluded from saved-change tracking');
fields.title.value = 'Local title'; form.fire('input');
equal(state.textContent, 'Unsaved', 'Editing project content marks the form dirty');
equal(!!listeners.beforeunload, true, 'Unsaved edits register a navigation warning');
const leave = event(); listeners.beforeunload(leave);
equal(leave.defaultPrevented, true, 'Leaving with unsaved edits is blocked by the native warning');
fields.title.value = ''; form.fire('input');
equal(state.textContent, 'Clean', 'Restoring the original value clears dirty state');
equal(!!listeners.beforeunload, false, 'Restored values remove the navigation blocker');
fields.featured.checked = true; form.fire('change');
equal(state.textContent, 'Unsaved', 'Checkbox changes are tracked');
const refresh = event({name:'refresh_cache'}); form.fire('submit',refresh);
equal(refresh.defaultPrevented, true, 'Cancelling refresh preserves unsaved edits');
equal(confirmations,1,'Refresh asks once before discarding edits');
equal(!!listeners.beforeunload,true,'Cancelled refresh keeps navigation protection');
confirmResult = true; const accepted = event({name:'refresh_cache'}); form.fire('submit',accepted); flush();
equal(accepted.defaultPrevented,false,'Confirmed refresh can submit');
equal(!!listeners.beforeunload,false,'Confirmed refresh avoids a second warning');
listeners.pageshow();
equal(!!listeners.beforeunload,true,'Returning to a cached page restores unsaved-change protection');
const save = event({name:'submit'}); form.fire('submit',save); flush();
equal(!!listeners.beforeunload,false,'Saving does not prompt to discard changes');
listeners.pageshow();
const cancelled = event({name:'submit'}); form.fire('submit',cancelled); cancelled.preventDefault(); flush();
equal(!!listeners.beforeunload,true,'A submission cancelled by another handler restores protection');
open();
equal(dialog.open,true,'Preview opens a native dialog');
equal(parts.title.textContent,'repository-name','Empty title uses the repository identity');
equal(parts.description.textContent,'Upstream description','Empty description uses GitHub data');
equal(parts.version.textContent,'1.3.5','Saved verified download version appears in the preview');
equal(parts.download.hidden,false,'Saved download mapping appears as an illustrative action');
equal(imageRequests,0,'Opening an image-free preview sends no image request');
equal(card.className.includes('csharp'),true,'Preview uses the matching public language class');
close();
equal(trigger.focused,true,'Closing the dialog restores trigger focus');
fields.title.value = '<img src=x onerror=alert(1)>'; fields.description.value = 'Local description'; fields.category.value = 'Tools';
fields.demo.value = 'javascript:alert(1)'; fields.dc.value = '99'; fields.visible.checked = false;
open();
equal(parts.title.textContent,fields.title.value,'Preview inserts titles as literal text');
equal(parts.description.textContent,'Local description','Preview reflects unsaved descriptions');
equal(parts.category.textContent,'Tools','Preview reflects the current category');
equal(parts.demo.hidden,true,'Unsafe demo URLs do not appear as preview actions');
equal(parts.version.hidden,true,'A new download mapping does not invent a version');
equal(parts.status.textContent.includes('Pending download'),true,'Unverified download changes are labelled');
equal(parts.status.textContent.includes('Hidden project'),true,'Hidden projects are identified without hiding the preview');
close(); fields.image.value = 'https://assets.example/card.png'; open();
equal(imageRequests,1,'Images load only when explicitly previewed');
parts.image.fire('load');
equal(parts['image-wrap'].hidden,false,'Loaded image becomes visible');
parts.image.fire('error');
equal(parts['image-wrap'].hidden,true,'Broken preview images hide their frame');
close(); fields.image.value = 'http://assets.example/card.png'; open();
equal(imageRequests,1,'Insecure image URLs are not requested');
equal(parts.image.getAttribute('src'),null,'Invalid image fields clear old preview sources');
console.log('Completed ' + checks + ' ACP editor behavior checks.');
