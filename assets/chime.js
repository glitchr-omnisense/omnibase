/*
 * Chime - a short sound, and a system notification when the page is not
 * looked at, for "it is done" moments (an analysis finished, a notification
 * arrived). Encore entry "chime" (base build), also bundled into
 * notifications-defer, whose toasts use it.
 *
 *   window.omnibaseChime.play()                       two soft notes, made here (no file)
 *   window.omnibaseChime.notify({title, body, url, tag, icon, sound, always})
 *                                                     the chime, plus a system notification when the
 *                                                     tab is hidden (always: even when it is seen) and
 *                                                     the browser allows it; resolves to whether one was shown
 *   window.omnibaseChime.ask()                        asks the browser's permission (call it from a click)
 *   window.omnibaseChime.permission()                 "granted" | "denied" | "default" | "unsupported"
 *   window.omnibaseChime.muted(bool?)                 reads or sets the sound's mute, kept in this browser
 *
 * Browsers only let sound start after a click or a key: the audio context is
 * made (or woken) on the first one, then kept. Before any gesture, play() is
 * silent - never an error.
 *
 * The system notification goes through the site's service worker when one is
 * registered (Android Chrome refuses `new Notification` in a page), with the
 * url it opens on click (/sw.js focuses the tab already there). Without one, a
 * page notification whose click brings this tab forward. Same tag twice: the
 * second replaces the first, so a page and a push about one event do not pile up.
 *
 * Idempotent: loaded twice (its entry and notifications-defer), one instance.
 */
(function (root, factory) {
    var api = root.omnibaseChime || (root.omnibaseChime = factory(root));
    if (typeof module === 'object' && module.exports) module.exports = api;
})(typeof window !== 'undefined' ? window : this, function (window) {
    var document = window.document;
    var MUTE_KEY = 'omnibase/chime/muted';
    var ctx = null;

    function wake() {
        try {
            var AC = window.AudioContext || window.webkitAudioContext;
            if (!AC) return;
            ctx = ctx || new AC();
            if (ctx.state === 'suspended') ctx.resume();
        } catch (e) { /* no sound here */ }
    }
    if (document) {
        ['pointerdown', 'keydown', 'touchend'].forEach(function (t) {
            document.addEventListener(t, wake, { capture: true, passive: true });
        });
    }

    function muted(value) {
        try {
            if (value === true) window.localStorage.setItem(MUTE_KEY, '1');
            else if (value === false) window.localStorage.removeItem(MUTE_KEY);
            return window.localStorage.getItem(MUTE_KEY) === '1';
        } catch (e) { return false; }
    }

    function play() {
        if (!ctx || muted()) return false;
        try {
            if (ctx.state === 'suspended') ctx.resume();
            var t0 = ctx.currentTime + 0.05;
            [[880, 0], [1318.5, 0.16]].forEach(function (n) {
                var o = ctx.createOscillator(), g = ctx.createGain();
                o.type = 'sine';
                o.frequency.value = n[0];
                g.gain.setValueAtTime(0.0001, t0 + n[1]);
                g.gain.exponentialRampToValueAtTime(0.25, t0 + n[1] + 0.02);
                g.gain.exponentialRampToValueAtTime(0.0001, t0 + n[1] + 0.9);
                o.connect(g);
                g.connect(ctx.destination);
                o.start(t0 + n[1]);
                o.stop(t0 + n[1] + 1);
            });
            return true;
        } catch (e) { return false; }
    }

    function supported() { return 'Notification' in window && window.isSecureContext !== false; }

    function permission() { return supported() ? window.Notification.permission : 'unsupported'; }

    function ask() {
        if (!supported()) return Promise.resolve('unsupported');
        if (window.Notification.permission !== 'default') return Promise.resolve(window.Notification.permission);
        try {
            var asked = window.Notification.requestPermission();
            // Safari's old form answers through a callback only
            return asked && asked.then ? asked : new Promise(function (ok) { window.Notification.requestPermission(ok); });
        } catch (e) { return Promise.resolve(window.Notification.permission); }
    }

    function registration() {
        var sw = window.navigator && window.navigator.serviceWorker;
        if (!sw || !sw.getRegistration) return Promise.resolve(null);
        return sw.getRegistration('/').catch(function () { return null; });
    }

    function notify(opts) {
        opts = opts || {};
        if (opts.sound !== false) play();
        var hidden = document && document.visibilityState === 'hidden';
        if ((!hidden && !opts.always) || permission() !== 'granted') return Promise.resolve(false);
        var title = opts.title || (window.location && window.location.hostname) || '';
        var url = opts.url || (window.location && window.location.href) || '/';
        var options = { body: opts.body || '', icon: opts.icon || '/apple-touch-icon.png', tag: opts.tag || undefined, renotify: !!opts.tag, data: { url: url } };
        return registration().then(function (reg) {
            if (reg && reg.showNotification) return reg.showNotification(title, options).then(function () { return true; });
            var n = new window.Notification(title, options);
            n.onclick = function () {
                try { window.focus(); } catch (e) {}
                if (opts.url && window.location.href !== new URL(opts.url, window.location.href).href) window.location.assign(opts.url);
                n.close();
            };
            return true;
        }).catch(function () { return false; });
    }

    return { play: play, notify: notify, ask: ask, permission: permission, muted: muted, wake: wake };
});
