// node --test "tests/js/*.test.mjs"   (needs jsdom)
//
// The forms' scripts as a site serves them (public/, what entrypoints.json names):
// Enter where several lines are written and where a field has buttons of its own, and
// what a collection and an array initialise when an element is added to them.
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

test('Enter in a line of text leaves the entries of a collection alone', () => {
    const { window, document } = page(`
        <form id="quote">
            <div><input id="title" type="text"></div>
            <div class="form-collection" data-collection-field data-num-items="0" data-form-type-name-placeholder="__name__"
                 data-prototype="<div class='form-collection-item'></div>">
                <div class="empty collection-empty"></div>
                <button id="add" type="button" class="form-collection-add-button" data-enter-ignore>Add</button>
            </div>
        </form>
        <button id="send" type="submit" form="quote">Send</button>`, 'form-defer');

    assert.equal(enter(window, document.getElementById('title')), true, 'the browser submits the form');
    assert.equal(document.querySelectorAll('.form-collection-item').length, 0);
});

test('Enter on a button it ignores elsewhere is that button', () => {
    const { window, document } = page(`
        <form>
            <div><input type="text"><button id="add" type="button" data-enter-ignore>Add</button></div>
            <div><button id="send" type="submit">Send</button></div>
        </form>`, 'form-defer');
    let sent = 0;
    document.getElementById('send').addEventListener('click', (event) => { event.preventDefault(); sent++; });

    assert.equal(enter(window, document.getElementById('add')), true, 'the browser presses it');
    assert.equal(sent, 0);
});

const price = (id, value) => `<div><input id="${id}" value="${value}" data-currency-field="${id}-currency" data-scale-field="2"></div>`;
const list = (id) => `
    <div>
        <select id="${id}"><option value="draft">Draft</option><option value="published">Published</option></select>
        <span id="${id}-holder" data-select2-field="${id}" data-select2-options='{"selected": ["draft"], "data": []}'></span>
    </div>`;

test('an element added to a collection is initialised alone: what was typed and chosen elsewhere stays', () => {
    const element = `<div class="form-group"><div class="form-collection-item">${price('line___name___price', '7,00')}${list('line___name___state')}</div></div>`;
    const { window, document } = page(`
        <form>
            ${price('price', '12,00')}
            ${list('state')}
            <div class="form-collection" data-collection-field data-num-items="0" data-form-type-name-placeholder="__name__">
                <div class="empty collection-empty"></div>
                <button type="button" class="form-collection-add-button">Add</button>
            </div>
        </form>`, 'form-defer', 'form-defer.select2');
    document.querySelector('[data-collection-field]').dataset.prototype = element;

    const typed = document.getElementById('price');
    const chosen = document.getElementById('state');
    assert.equal(chosen.value, 'draft', 'the list starts from what the server rendered');
    typed.value = '1 234,50';
    chosen.value = 'published';

    document.querySelector('.form-collection-add-button').click();

    assert.equal(chosen.value, 'published');
    assert.equal(typed.value, '1 234,50');
    assert.ok(document.getElementById('line_0_state').classList.contains('select2-hidden-accessible'), 'the new element has its list');
    assert.equal(document.querySelectorAll('.select2-container').length, 2, 'one list each');

    // A second element leaves the first one as it was filled in.
    document.getElementById('line_0_state').value = 'published';
    document.querySelector('.form-collection-add-button').click();
    assert.equal(document.getElementById('line_0_state').value, 'published');
    assert.ok(document.getElementById('line_1_state').classList.contains('select2-hidden-accessible'));
});

/** The field of a collection or an array (`kind`) that adds that entry; what goes wrong on the page is kept. */
function entries(kind, entry, ...bundles) {
    const { window, document } = page(`
        <form>
            <div class="form-${kind}" data-${kind}-field data-num-items="0" data-form-type-name-placeholder="__name__" data-empty-${kind}="<div class='empty ${kind}-empty'></div>">
                <div class="empty ${kind}-empty"></div>
                <button type="button" class="form-${kind}-add-button">Add</button>
            </div>
        </form>`, 'form-defer', ...bundles);
    document.querySelector(`[data-${kind}-field]`).dataset.prototype = entry;
    const errors = [];
    window.addEventListener('error', (event) => { event.preventDefault(); errors.push(event.message); });

    return { window, document, errors, add: () => document.querySelector(`.form-${kind}-add-button`).click() };
}

test('a field that is the whole entry is initialised', () => {
    const { document, errors, add } = entries('collection', `
        <div data-password-field="secret___name__" data-password-minlength="8" data-password-minlength[feedback]="Too short">
            <input id="secret___name___plain" type="password"><i id="secret___name___revealer"></i>
        </div>`);

    add();
    add();
    document.getElementById('secret_1_revealer').click();

    assert.deepEqual(errors, []);
    assert.equal(document.getElementById('secret_0_plain').type, 'password');
    assert.equal(document.getElementById('secret_1_plain').type, 'text', 'the eye shows what is typed');
    assert.equal(document.getElementById('secret_1_plain').validationMessage, 'Too short');
});

test('an entry is added to an array, and deleted from it', async () => {
    const item = `<div class="accordion form-array-item"><h2 class="accordion-header">
        <div class="accordion-button collapsed"><input id="size___name__" data-number-field="size___name__" data-number-up="1" data-number-down="1"></div>
        <button type="button" class="form-array-delete-button">Delete</button></h2></div>`;
    const { window, document, errors, add } = entries('array', item, 'form-defer.array');

    add();
    add();
    assert.equal(document.querySelectorAll('.form-array-item').length, 2);

    document.querySelector('.form-array-delete-button').click();
    await new Promise((resolve) => window.setTimeout(resolve, 600));

    assert.deepEqual(errors, []);
    assert.deepEqual([...document.querySelectorAll('.form-array-item input')].map((input) => input.id), ['size_1']);
});

test('an entry of several elements is initialised whole', () => {
    const { document, errors, add } = entries('array', `
        <div class="form-array-item"></div>
        ${price('line___name___price', '7,00')}${list('line___name___state')}
        <button type="button" class="form-array-delete-button">Delete</button>`, 'form-defer.array', 'form-defer.select2');

    add();
    add();

    assert.deepEqual(errors, []);
    assert.ok(document.getElementById('line_0_state').classList.contains('select2-hidden-accessible'));
    assert.ok(document.getElementById('line_1_state').classList.contains('select2-hidden-accessible'));
    assert.equal(document.querySelectorAll('.select2-container').length, 2, 'one list each');
});

test('the preview of an entry added is shown, then that of the photo chosen', () => {
    const { window, document, errors, add } = entries('collection', `
        <div class="form-collection-item"><div data-image-field="photo___name__" data-image-thumbnail="/none.svg">
            <figure><img id="photo___name___thumbnail" data-src="/none.svg"><figcaption id="photo___name___figcaption"></figcaption></figure>
            <input id="photo___name___file" type="hidden"><input id="photo___name___raw" type="file">
        </div></div>`, 'form-defer.dropzone');
    window.URL.createObjectURL = () => 'blob:chosen';

    add();
    const preview = document.getElementById('photo_0_thumbnail');
    assert.equal(preview.getAttribute('src'), '/none.svg');
    assert.ok(preview.classList.contains('loaded'), 'an image that is not is hidden');

    const raw = document.getElementById('photo_0_raw');
    Object.defineProperties(raw, { value: { value: 'C:\\fakepath\\a.jpg' }, files: { value: [{}] } });
    raw.dispatchEvent(new window.Event('change', { bubbles: true }));

    assert.deepEqual(errors, []);
    assert.equal(preview.getAttribute('src'), 'blob:chosen');
    assert.ok(preview.classList.contains('loaded'));
});
