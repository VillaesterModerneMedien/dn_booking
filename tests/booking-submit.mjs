import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

// Exercise the actual browser bundle and registered click handlers, including module imports.
function runBooking(roomId, hasDecoration) {
    const nodes = new Map();
    const requests = [];
    let ready;
    const makeNode = () => ({
        value: '1', checked: true, style: {}, className: '', nextSibling: null,
        listeners: {}, classList: { add() {}, remove() {} },
        setAttribute(name, value) { this[name] = value; },
        getAttribute(name) { return name === 'data-alt-value' ? this.value : this[name]; },
        addEventListener(name, callback) { this.listeners[name] = callback; },
        querySelectorAll: () => [{}], addRow() {}, removeRow() {},
        insertBefore() {}, appendChild() {}
    });
    const node = id => { if (!nodes.has(id)) nodes.set(id, makeNode()); return nodes.get(id); };
    const radio = node('radio');
    radio.value = String(roomId);
    const decoration = node('decoration');
    decoration.querySelector = () => node('decoration-count');
    node('jform_reservation_date').value = '10.12.2026 12:00:00';
    node('extraList').parentNode = makeNode();
    const document = {
        addEventListener(name, callback) { if (name === 'DOMContentLoaded') ready = callback; },
        getElementById: node, createElement() { const n = makeNode(); n.parentNode = makeNode(); return n; },
        querySelectorAll(selector) { return selector.includes('input[type="radio"]') ? [radio] : []; },
        querySelector(selector) {
            if (selector === '.extraList') return node('extraList');
            if (selector === '.deko.checked') return hasDecoration ? decoration : null;
            return node('subform');
        }
    };
    const context = vm.createContext({ document, JoomlaLang: {}, URLSearchParams,
        Joomla: { getOptions: () => ({ base: '' }) },
        FormData: class { *[Symbol.iterator]() {} },
        XMLHttpRequest: class {
            open(method, url) { this.url = url; }
            setRequestHeader() {}
            send() { requests.push(this.url); }
        }
    });
    vm.runInContext(readFileSync(new URL('../media/js/script.js', import.meta.url), 'utf8'), context);
    ready();
    radio.listeners.click.call(radio);
    node('checkBooking').listeners.click();
    assert.equal(requests.length, 1);
    assert.ok(requests[0].endsWith('task=reservation.getOrderHTML'));
    if (hasDecoration) assert.equal(Number(node('decoration-count').value), roomId === 13 ? 2 : 1);
}
runBooking(13, true);
runBooking(7, true);
runBooking(13, false);
console.log('Built booking bundle: room selection and booking preview checks passed');
