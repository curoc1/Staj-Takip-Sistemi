'use strict';

// Exercise the production event handlers without sockets or browser binaries.
// The class_roster PHP suite separately checks these attributes on signed-in pages.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

function control() {
    return {
        events: {},
        focused: false,
        addEventListener(type, callback) { this.events[type] = callback; },
        focus() { this.focused = true; },
    };
}

const accept = control();
const cancel = control();
const title = control();
const detail = control();
const dialog = Object.assign(control(), {
    open: false,
    showModal() { this.open = true; },
    close() { this.open = false; this.events.close(); },
    querySelector(selector) {
        return {'[data-accept-action]': accept, '[data-cancel-action]': cancel, h2: title, p: detail}[selector];
    },
});

const button = Object.assign(control(), {
    disabled: true,
    dataset: {confirmTarget: 'Deneme sınıfı', confirmEffect: 'Sınıf arşivlenecek.'},
    textContent: 'Arşivle',
    hasAttribute(name) { return name === 'data-confirm-target'; },
});
const document = Object.assign(control(), {
    getElementById() { return dialog; },
    querySelectorAll() { return [button]; },
});
let submissions = 0;
button.form = {
    requestSubmit(submitter) {
        const event = {submitter, defaultPrevented: false, preventDefault() { this.defaultPrevented = true; }};
        document.events.submit(event);
        if (!event.defaultPrevented) submissions++;
    },
};

const source = ['view.js','confirm-action.js'].map(name =>
    fs.readFileSync(path.join(__dirname, '../public/assets', name), 'utf8')).join('\n');
const runtime = {AbortController, window: {}};
vm.runInNewContext(source, {...runtime, document: {...document, getElementById: () => null}});
assert.equal(button.disabled, true);
vm.runInNewContext(source, {...runtime, document});
assert.equal(button.disabled, false);
button.form.requestSubmit(button);
assert.equal(title.textContent, 'Arşivle — Deneme sınıfı');
assert.equal(detail.textContent, 'Sınıf arşivlenecek.');
assert.equal(dialog.open, true);
assert.equal(cancel.focused, true);
document.activeElement = cancel;
let wrapped = false;
dialog.events.keydown({key: 'Tab', shiftKey: true, preventDefault() { wrapped = true; }});
assert.equal(wrapped, true);
assert.equal(accept.focused, true);
cancel.events.click();
assert.equal(submissions, 0);
assert.equal(button.focused, true);
button.form.requestSubmit(button);
accept.events.click();
assert.equal(submissions, 1);
console.log('PASS: named confirmation, cancellation, focus return and one approved submission.');
