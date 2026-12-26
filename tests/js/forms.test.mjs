// node --test "tests/js/*.test.mjs"   (needs jsdom)
//
// The forms' scripts as a site serves them (public/, what entrypoints.json names):
// Enter where several lines are written.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { test } from 'node:test';
import { fileURLToPath } from 'node:url';
import { JSDOM } from 'jsdom';

const published = join(dirname(fileURLToPath(import.meta.url)), '../../public');
const { entrypoints } = JSON.parse(readFileSync(join(published, 'entrypoints.json'), 'utf8'));

/** A page of that body, the bundles' scripts run, then its load. */
function page(body, ...entries) {
    const dom = new JSDOM(`<!doctype html><html><body>${body}</body></html>`, { runScripts: 'outside-only', pretendToBeVisual: true });
    const { window } = dom;
    for (const entry of entries) {
        for (const file of entrypoints[entry].js) {
            window.eval(readFileSync(join(published, file.replace('/bundles/base/', '')), 'utf8'));
        }
    }
    // The page's own load (jsdom's comes later): the scripts initialise the forms on it, once.
    window.document.dispatchEvent(new window.Event('DOMContentLoaded'));
    window.dispatchEvent(new window.Event('load'));

    return { window, document: window.document };
}

/** Enter pressed there: whether the browser is left to do what it does with it. */
function enter(window, element) {
    return element.dispatchEvent(new window.KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true }));
}

test('Enter makes a new line where several are written, and submits from a line of text', () => {
    const { window, document } = page(`
        <form>
            <div><input id="name" type="text"></div>
            <div><textarea id="message"></textarea></div>
            <div><div id="editor" contenteditable="true"><p id="paragraph">text</p></div></div>
            <div><button id="send" type="submit">Send</button></div>
        </form>`, 'form-defer');
    let sent = 0;
    document.getElementById('send').addEventListener('click', (event) => { event.preventDefault(); sent++; });

    assert.equal(enter(window, document.getElementById('message')), true, 'the textarea keeps its new line');
    assert.equal(enter(window, document.getElementById('paragraph')), true, 'the editor keeps its new line');
    assert.equal(sent, 0);

    assert.equal(enter(window, document.getElementById('name')), false);
    assert.equal(sent, 1);
});

test('Enter makes a new line in a form of several buttons too', () => {
    const { window, document } = page(`
        <form>
            <div><textarea id="excerpt"></textarea></div>
            <div><button type="submit">Save</button></div>
            <div><button type="submit">Save and leave</button></div>
        </form>`, 'form-defer');

    assert.equal(enter(window, document.getElementById('excerpt')), true);
});
