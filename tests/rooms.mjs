import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
const specialSource = readFileSync(new URL('../media/js/src/sindelfingen.js', import.meta.url), 'utf8');
const scriptSource = readFileSync(new URL('../media/js/src/script.js', import.meta.url), 'utf8');
let response;
const cards = [7, 13, 14].map(id => ({
    classes: new Set(), getAttribute: () => String(id),
    addEventListener() {}, removeEventListener() {},
    get classList() { return { add: c => this.classes.add(c), remove: c => this.classes.delete(c) }; }
}));
const context = vm.createContext({
    document: {
        addEventListener() {}, querySelectorAll: () => cards,
        getElementById: () => ({ getAttribute: () => '2026-12-10 12:00:00' })
    },
    Joomla: { getOptions: () => ({ base: '' }) },
    XMLHttpRequest: class {
        open() {} setRequestHeader() {}
        send() { this.status = 200; this.responseText = JSON.stringify(response); this.onload(); }
    }
});
vm.runInContext(specialSource.replaceAll('export ', '') + '\n' + scriptSource.replace(/^import .*;\n/gm, '').replaceAll('export ', ''), context);
function blockedIds(data) {
    response = data;
    vm.runInContext("updateRoomStatus('2026-12-10', 10)", context);
    return cards.flatMap((card, i) => card.classes.has('disabled') ? [[7,13,14][i]] : []);
}
assert.deepEqual(blockedIds({ rooms: [7] }), [7], 'Missing reservation list must not crash or block the whole room');
assert.deepEqual(blockedIds({ rooms: ['7'], roomsReserved: ['7'] }), [7,13], 'Reserved part blocks whole room, including string IDs');
assert.deepEqual(blockedIds({ rooms: [13], roomsReserved: [13] }), [7,13,14], 'Reserved whole room blocks its parts');
assert.deepEqual(blockedIds({ rooms: ['all available'] }), [], 'All rooms available');
assert.deepEqual(blockedIds({}), [], 'Missing room list does not crash');
assert.deepEqual(blockedIds({ rooms: [], roomsReserved: [] }), [], 'Empty lists clear previous room restrictions');
console.log('Room availability regression checks passed');
