/**
 * Passkeys: signing in with one, adding one to the account signed in.
 *
 *     <button type="button" data-passkey-login="/where/to/go">…</button>
 *     <button type="button" data-passkey-register="…">…</button>
 *
 * The page loads this entry (encore_entry_script_tags('webauthn')) and the sentences of its failures
 * (@Base/security/_passkey_messages.html.twig). An application's own entry named "webauthn" takes this one's place.
 *
 * It stands on the browser's own JSON helpers (parseCreationOptionsFromJSON, parseRequestOptionsFromJSON, toJSON), whose
 * JSON is the server's: no base64url to turn into bytes by hand. A browser without them is offered no button.
 */

const ENDPOINTS = {
    login: ['/login/passkey/options', '/login/passkey'],
    register: ['/settings/passkeys/register/options', '/settings/passkeys/register'],
};
const BUTTONS = '[data-passkey-login], [data-passkey-register]';
/** The answer is another page: the visitor was signed out meanwhile, and was sent to the sign-in page. */
const SIGNED_OUT = new Error('signed out');

function supported() {
    return !!(window.PublicKeyCredential
        && typeof window.PublicKeyCredential.parseCreationOptionsFromJSON === 'function'
        && typeof window.PublicKeyCredential.parseRequestOptionsFromJSON === 'function');
}

/** The page's translated sentences, by the name of the failure; none without the partial. */
function sentences() {
    try {
        return JSON.parse(document.getElementById('passkey-messages').textContent) || {};
    } catch (e) {
        return {};
    }
}

/**
 * What a person is told of a failure. The browser's own message is written for developers, and says the same of a
 * cancel, of a timeout and of a device that holds no passkey for this site; its name tells what to say instead: nothing,
 * on a page without the sentences - whoever cancels knows it. What the server refuses comes with its own sentence.
 */
function explain(error, action) {
    const say = sentences();
    const reason = (error && error.message) || String(error);
    if (!(error instanceof window.DOMException)) {
        return (say.serverError || '__REASON__').replace('__REASON__', () => reason);
    }
    switch (error.name) {
        case 'NotAllowedError':
        case 'AbortError':
            return action === 'register' ? say.cancelledRegister : say.cancelledLogin;
        case 'InvalidStateError':
            return say.alreadyRegistered || reason;
        case 'NotSupportedError':
            return say.notSupported || reason;
        case 'SecurityError':
            return say.misconfigured || reason;
        default:
            return (say.generic || '__REASON__').replace('__REASON__', () => error.name + ': ' + reason);
    }
}

async function post(url, body) {
    const response = await window.fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify(body),
    });
    let data = null;
    try {
        data = await response.json();
    } catch (e) {
        // A page and not an answer: signed out meanwhile, passkeys turned off.
        if (response.redirected) {
            throw SIGNED_OUT;
        }
    }
    if (!response.ok || !data || data.status !== 'ok') {
        throw new Error((data && data.errorMessage) || String(response.status));
    }

    return data;
}

/** From the options to what the server keeps or verifies. */
async function ceremony(action) {
    const [options, result] = ENDPOINTS[action];
    const asked = await post(options, {});
    const credential = action === 'register'
        ? await navigator.credentials.create({ publicKey: window.PublicKeyCredential.parseCreationOptionsFromJSON(asked) })
        : await navigator.credentials.get({ publicKey: window.PublicKeyCredential.parseRequestOptionsFromJSON(asked) });
    await post(result, credential.toJSON());
}

/**
 * Where a sign-in leads: an address of this site only, as after the form. The button's is often the page one comes
 * from, which may be anybody's.
 */
function destination(button) {
    try {
        const to = new URL(button.getAttribute('data-passkey-login') || '/', window.location.href);

        return to.origin === window.location.origin ? to.href : '/';
    } catch (e) {
        return '/';
    }
}

async function press(event) {
    const button = event.target.closest && event.target.closest(BUTTONS);
    if (!button) {
        return;
    }
    event.preventDefault();
    if (!supported()) {
        window.alert(sentences().unsupportedBrowser || 'This browser does not support passkeys.');

        return;
    }

    const action = button.hasAttribute('data-passkey-register') ? 'register' : 'login';
    button.disabled = true;
    try {
        await ceremony(action);
        if (action === 'register') {
            window.location.reload();
        } else {
            window.location.href = destination(button);
        }
    } catch (error) {
        if (error === SIGNED_OUT) {
            // The page asked again: the sign-in page, which then leads back to it.
            window.location.reload();

            return;
        }
        const sentence = explain(error, action);
        if (sentence) {
            window.alert(sentence);
        }
        button.disabled = false;
    }
}

/** No button where it could do nothing: `hidden`, and Bootstrap's class where a style overrides it. */
function hide() {
    if (!supported()) {
        document.querySelectorAll(BUTTONS).forEach((button) => {
            button.hidden = true;
            button.classList.add('d-none');
        });
    }
}

// Once, however many times the script is run: pages swapped without a reload run it again at each visit.
if (!window.basePasskeys) {
    window.basePasskeys = true;
    document.addEventListener('click', press);
    document.addEventListener('DOMContentLoaded', hide);
}
if (document.readyState !== 'loading') {
    hide();
}
