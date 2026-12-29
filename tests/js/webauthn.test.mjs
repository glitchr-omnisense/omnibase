// node --test "tests/js/*.test.mjs"   (needs jsdom)
//
// The passkeys' buttons with the script a site serves (public/, what entrypoints.json names): what is asked of the
// server and of the device, where the page goes, and what a person is told when it fails.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { test } from 'node:test';
import { fileURLToPath } from 'node:url';
import { JSDOM } from 'jsdom';

const published = join(dirname(fileURLToPath(import.meta.url)), '../../public');
const { entrypoints } = JSON.parse(readFileSync(join(published, 'entrypoints.json'), 'utf8'));
const script = () => entrypoints.webauthn.js.map((file) => readFileSync(join(published, file.replace('/bundles/base/', '')), 'utf8')).join('\n');

const SENTENCES = {
    cancelledLogin: 'no key used', cancelledRegister: 'not added', alreadyRegistered: 'already there', notSupported: 'no device',
    misconfigured: 'wrong domain', unsupportedBrowser: 'old browser', serverError: 'refused: __REASON__', generic: 'failed (__REASON__)',
};

/**
 * A page with the two buttons. `answers`: what the server says, by address, `redirected` when it sent elsewhere first;
 * `device`: what navigator.credentials does; `leads`: the address on the sign-in button. `went`: where the script goes.
 */
function page({ answers = {}, device = {}, capable = true, sentences = SENTENCES, leads = '/account' } = {}) {
    const asked = [];
    const told = [];
    const went = [];
    const dom = new JSDOM(`<!doctype html><html><body>
        <button id="login" type="button" data-passkey-login="${leads}"><i id="icon"></i> Passkey</button>
        <button id="add" type="button" data-passkey-register="ada">Add</button>
        ${sentences ? `<script type="application/json" id="passkey-messages">${JSON.stringify(sentences)}</script>` : ''}
        </body></html>`, { runScripts: 'outside-only', pretendToBeVisual: true, url: 'https://example.org/login' });
    const { window } = dom;
    window.alert = (sentence) => told.push(sentence);
    window.fetch = async (url, request) => {
        asked.push([url, request.method, request.headers['Content-Type'], request.body]);
        const [status, body, redirected = false] = answers[url] ?? [200, { status: 'ok', errorMessage: '', challenge: `for ${url}` }];

        return { ok: status < 400, status, redirected, json: async () => (typeof body === 'string' ? JSON.parse(body) : body) };
    };
    const credential = { toJSON: () => ({ id: 'key' }) };
    if (capable) {
        window.PublicKeyCredential = { parseCreationOptionsFromJSON: (json) => ({ creation: json.challenge }), parseRequestOptionsFromJSON: (json) => ({ request: json.challenge }) };
    }
    const wanted = [];
    Object.defineProperty(window.navigator, 'credentials', {
        value: {
            create: async (options) => { wanted.push(options); return device.create ? device.create(window) : credential; },
            get: async (options) => { wanted.push(options); return device.get ? device.get(window) : credential; },
        },
    });
    // jsdom goes nowhere, nor tells where a script would: the script is given a window whose location keeps it.
    const location = { origin: window.location.origin, get href() { return window.location.href; }, set href(to) { went.push(to); }, reload() { went.push('reload'); } };
    const seen = new Proxy(window, { get: (target, name) => ('location' === name ? location : target[name]) });
    const run = () => new window.Function('window', script())(seen);
    run();
    window.document.dispatchEvent(new window.Event('DOMContentLoaded'));

    return {
        window, asked, told, went, wanted, run,
        button: (id) => window.document.getElementById(id),
        async press(id) {
            window.document.getElementById(id).dispatchEvent(new window.MouseEvent('click', { bubbles: true, cancelable: true }));
            await new Promise((done) => { setTimeout(done, 20); });
        },
    };
}

/** An object of the page's window, as one of this file's: the two have their own Object. */
const plain = (value) => JSON.parse(JSON.stringify(value));

const refuses = (name) => (window) => { throw new window.DOMException('for developers', name); };

test('signing in asks the options, the device, then the server, and goes where the button says', async () => {
    const { press, asked, wanted, told, went } = page();
    await press('icon');

    assert.deepEqual(asked, [
        ['/login/passkey/options', 'POST', 'application/json', '{}'],
        ['/login/passkey', 'POST', 'application/json', '{"id":"key"}'],
    ]);
    assert.deepEqual(plain(wanted), [{ publicKey: { request: 'for /login/passkey/options' } }]);
    assert.deepEqual(told, []);
    assert.deepEqual(went, ['https://example.org/account']);
});

test('adding one asks the settings\' addresses, and the page is read again', async () => {
    const { press, asked, wanted, told, went } = page();
    await press('add');

    assert.deepEqual(asked.map(([url]) => url), ['/settings/passkeys/register/options', '/settings/passkeys/register']);
    assert.deepEqual(plain(wanted), [{ publicKey: { creation: 'for /settings/passkeys/register/options' } }]);
    assert.deepEqual(told, []);
    assert.deepEqual(went, ['reload']);
});

test('a sign-in leads to an address of the site only: the one on the button may be any page one comes from', async () => {
    for (const [leads, to] of [
        ['https://example.org/orders?page=2#last', 'https://example.org/orders?page=2#last'],
        ['', 'https://example.org/'],
        ['https://elsewhere.example/', '/'],
        ['//elsewhere.example/orders', '/'],
        ['http://example.org/orders', '/'],
        ['javascript:void(0)', '/'],
        ['https://', '/'],
    ]) {
        const { press, went } = page({ leads });
        await press('login');

        assert.deepEqual(went, [to], leads);
    }
});

test('the script run again at each page swapped asks once', async () => {
    const { press, asked, run } = page();
    run();
    run();
    await press('login');

    assert.equal(asked.length, 2);
});

test('a failure is told in the page\'s words, and the button can be pressed again', async () => {
    for (const [button, method, name, sentence] of [
        ['login', 'get', 'NotAllowedError', 'no key used'],
        ['login', 'get', 'AbortError', 'no key used'],
        ['add', 'create', 'NotAllowedError', 'not added'],
        ['add', 'create', 'InvalidStateError', 'already there'],
        ['add', 'create', 'NotSupportedError', 'no device'],
        ['login', 'get', 'SecurityError', 'wrong domain'],
        ['login', 'get', 'DataError', 'failed (DataError: for developers)'],
    ]) {
        const { press, told, asked, button: element } = page({ device: { [method]: refuses(name) } });
        await press(button);

        assert.deepEqual(told, [sentence], name);
        assert.equal(asked.length, 1, 'nothing is sent of a key that was not given');
        assert.equal(element(button).disabled, false);
    }
});

test('what the server refuses is told in its words, and a page in place of an answer by its status', async () => {
    const refused = page({ answers: { '/login/passkey': [401, { status: 'error', errorMessage: 'This account is closed: $& $1.' }] } });
    await refused.press('login');
    assert.deepEqual(refused.told, ['refused: This account is closed: $& $1.']);
    assert.deepEqual(refused.went, []);

    const absent = page({ answers: { '/settings/passkeys/register/options': [404, '<html>'] } });
    await absent.press('add');
    assert.deepEqual(absent.told, ['refused: 404']);
    assert.deepEqual(absent.wanted, [], 'the device is not asked');

    const plainly = page({ answers: { '/settings/passkeys/register/options': [404, '<html>'] }, sentences: null });
    await plainly.press('add');
    assert.deepEqual(plainly.told, ['404'], 'without the page\'s sentences too');
});

test('whoever was signed out meanwhile is asked to sign in, and told nothing', async () => {
    const { press, told, went, wanted } = page({ answers: { '/settings/passkeys/register/options': [200, '<html>', true] } });
    await press('add');

    assert.deepEqual([told, went, wanted], [[], ['reload'], []]);
});

test('a page without the sentences says nothing of a cancel', async () => {
    for (const [button, method] of [['login', 'get'], ['add', 'create']]) {
        const { press, told, button: element } = page({ device: { [method]: refuses('NotAllowedError') }, sentences: null });
        await press(button);

        assert.deepEqual(told, []);
        assert.equal(element(button).disabled, false);
    }
});

test('a browser that cannot is offered no button, and told so if one is left', async () => {
    const { button, press, told, asked } = page({ capable: false });
    assert.equal(button('login').hidden, true);
    assert.equal(button('add').classList.contains('d-none'), true);

    await press('login');
    assert.deepEqual(told, ['old browser']);
    assert.deepEqual(asked, []);
});
