/*
 * livewire-gate page script.
 *
 * Vanilla JS, no Alpine, safe under a strict Content-Security-Policy (the
 * tag carries the configured nonce, provider scripts inherit it). Every gate
 * is a [data-gate] element rendered by the gate-captcha Livewire component.
 * A small adapter per driver renders the provider widget; the token goes to
 * the component with Livewire.find(id).call('verify', token), which swaps
 * the page to the same URL on a pass: with Livewire navigate, or with a
 * plain page load when the gate has data-gate-reveal="reload".
 *
 * The script runs from the gate markup on a page load and, for a gate that
 * a Livewire update inserts (a morph never runs inline scripts), as a
 * Livewire asset. It boots once per page; running it again only rescans.
 * The MutationObserver below boots every gate that enters the DOM later
 * and tears down every gate that leaves it.
 *
 * Custom drivers: window.LivewireGate.register('name', function (ctx) {...})
 * from a 'livewire-gate:init' listener (or any time later).
 */
(function () {
    'use strict';

    var existing = window.LivewireGate;

    if (existing && existing.booted) {
        existing.scan();

        return;
    }

    var adapters = {};
    var loaders = {};
    var instances = [];
    var counter = 0;
    var revealing = false;
    var navigationStarted = false;
    var unloading = false;
    var currentScript = document.currentScript;
    var nonce = currentScript ? currentScript.nonce || currentScript.getAttribute('nonce') || '' : '';

    if (existing && existing.adapters) {
        Object.keys(existing.adapters).forEach(function (name) {
            adapters[name] = existing.adapters[name];
        });
    }

    function noop() {}

    function parse(json) {
        try {
            return JSON.parse(json || '{}') || {};
        } catch (error) {
            return {};
        }
    }

    function clean(object) {
        var result = {};

        Object.keys(object).forEach(function (key) {
            if (object[key] !== undefined && object[key] !== null && object[key] !== '') {
                result[key] = object[key];
            }
        });

        return result;
    }

    function safely(callback) {
        try {
            if (typeof callback === 'function') {
                callback();
            }
        } catch (error) {
            // A provider that is already gone has nothing left to clean up.
        }
    }

    /*
     * Load a provider script once per page (it survives wire:navigate in
     * <head>). With options.onload the provider calls a global callback
     * once its API is ready; otherwise the load event resolves.
     */
    function loadScript(url, options) {
        options = options || {};

        if (!url) {
            return Promise.resolve();
        }

        if (loaders[url]) {
            return loaders[url];
        }

        loaders[url] = new Promise(function (resolve, reject) {
            var src = url;
            var callbackName = null;
            var script = document.createElement('script');

            if (options.onload) {
                callbackName = '__livewireGateLoaded' + ++counter;
                window[callbackName] = function () {
                    resolve();
                };
                src += (src.indexOf('?') === -1 ? '?' : '&') + options.onload + '=' + callbackName;
            }

            script.src = src;
            script.async = true;
            script.defer = true;

            if (options.module) {
                script.type = 'module';
            }

            if (nonce) {
                script.nonce = nonce;
            }

            script.onload = function () {
                if (!callbackName) {
                    resolve();
                }
            };

            script.onerror = function () {
                delete loaders[url];
                reject(new Error('livewire-gate: could not load ' + url));
            };

            document.head.appendChild(script);
        });

        return loaders[url];
    }

    function waitFor(check, timeout) {
        return new Promise(function (resolve, reject) {
            var started = Date.now();

            (function poll() {
                var value = check();

                if (value) {
                    return resolve(value);
                }

                if (Date.now() - started > (timeout || 5000)) {
                    return reject(new Error('livewire-gate: provider did not initialise'));
                }

                setTimeout(poll, 50);
            })();
        });
    }

    function prefersDark() {
        return !!(window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches);
    }

    function oneOf(value, allowed, fallback) {
        return allowed.indexOf(value) === -1 ? fallback : value;
    }

    /*
     * Built-in adapters. Each receives a ctx and returns (a promise for) a
     * handle with reset() and remove().
     */
    adapters.turnstile = function (ctx) {
        var w = ctx.widget;
        var ready = window.turnstile && !loaders[w.scriptUrl] ? Promise.resolve() : loadScript(w.scriptUrl, { onload: 'onload' });

        return ready.then(function () {
            var id = window.turnstile.render(ctx.element, clean({
                sitekey: w.siteKey,
                theme: ctx.theme(true),
                size: oneOf(w.size, ['normal', 'flexible', 'compact'], 'normal'),
                language: ctx.language() || 'auto',
                action: w.action,
                retry: 'never',
                'refresh-expired': 'auto',
                callback: ctx.token,
                'expired-callback': ctx.expired,
                'timeout-callback': function () {
                    ctx.expired();
                    safely(function () { window.turnstile.reset(id); });
                },
                'error-callback': function (code) {
                    ctx.error(code);

                    return true;
                },
            }));

            return {
                reset: function () { window.turnstile.reset(id); },
                remove: function () { window.turnstile.remove(id); },
            };
        });
    };

    adapters.hcaptcha = function (ctx) {
        var w = ctx.widget;
        var invisible = !!w.invisible || w.size === 'invisible';
        var ready = window.hcaptcha && !loaders[w.scriptUrl] ? Promise.resolve() : loadScript(w.scriptUrl, { onload: 'onload' });

        return ready.then(function () {
            var hcaptcha = window.hcaptcha;
            var id;
            var again = function () {
                ctx.expired();
                hcaptcha.reset(id);

                if (invisible) {
                    hcaptcha.execute(id);
                }
            };

            id = hcaptcha.render(ctx.element, clean({
                sitekey: w.siteKey,
                theme: ctx.theme(false),
                size: invisible ? 'invisible' : oneOf(w.size, ['normal', 'compact'], 'normal'),
                hl: ctx.language(),
                callback: ctx.token,
                'expired-callback': again,
                'chalexpired-callback': again,
                'error-callback': ctx.error,
            }));

            if (invisible) {
                hcaptcha.execute(id);
            }

            return {
                reset: function () {
                    hcaptcha.reset(id);

                    if (invisible) {
                        hcaptcha.execute(id);
                    }
                },
                remove: function () {
                    if (typeof hcaptcha.remove === 'function') {
                        hcaptcha.remove(id);
                    }

                    ctx.element.replaceChildren();
                },
            };
        });
    };

    adapters.recaptcha = function (ctx) {
        var w = ctx.widget;
        var url = w.scriptUrl;

        // reCAPTCHA takes the language only as an api.js query parameter.
        if (url && ctx.language()) {
            url += (url.indexOf('?') === -1 ? '?' : '&') + 'hl=' + encodeURIComponent(ctx.language());
        }

        return loadScript(url, { onload: 'onload' }).then(function () {
            var grecaptcha = window.grecaptcha;

            if (Number(w.version) === 3 || w.invisible) {
                var run = function () {
                    grecaptcha.ready(function () {
                        grecaptcha.execute(w.siteKey, { action: w.action || 'livewire_gate' }).then(ctx.token, ctx.error);
                    });
                };

                run();

                return { reset: run, remove: noop };
            }

            var id = grecaptcha.render(ctx.element, clean({
                sitekey: w.siteKey,
                theme: ctx.theme(false),
                size: oneOf(w.size, ['normal', 'compact'], 'normal'),
                callback: ctx.token,
                'expired-callback': function () {
                    ctx.expired();
                    grecaptcha.reset(id);
                },
                'error-callback': ctx.error,
            }));

            return {
                reset: function () { grecaptcha.reset(id); },
                // reCAPTCHA has no remove(); the container leaves the DOM.
                remove: function () { ctx.element.replaceChildren(); },
            };
        });
    };

    adapters.friendlycaptcha = function (ctx) {
        var w = ctx.widget;
        var module = w.scriptModule !== undefined ? !!w.scriptModule : !!w.scriptUrl && w.scriptUrl.indexOf('compat') === -1;
        var element = document.createElement('div');

        element.className = 'frc-captcha';
        element.setAttribute('data-sitekey', w.siteKey || '');
        element.setAttribute('data-start', w.startMode || 'auto');
        element.setAttribute('data-theme', ctx.theme(true));

        if (w.apiEndpoint) {
            element.setAttribute('data-api-endpoint', w.apiEndpoint);
        }

        if (ctx.language()) {
            element.setAttribute('data-lang', ctx.language());
        }

        element.addEventListener('frc:widget.complete', function (event) {
            ctx.token(event.detail && event.detail.response);
        });
        element.addEventListener('frc:widget.expire', ctx.expired);
        element.addEventListener('frc:widget.error', function (event) {
            ctx.error(event.detail && event.detail.error);
        });

        ctx.element.appendChild(element);

        return loadScript(w.scriptUrl, { module: module })
            .then(function () {
                return waitFor(function () { return window.frcaptcha; });
            })
            .then(function (sdk) {
                var handle = null;

                if (typeof sdk.createWidget === 'function' && !element.hasChildNodes()) {
                    handle = sdk.createWidget(clean({
                        element: element,
                        sitekey: w.siteKey,
                        startMode: w.startMode || 'auto',
                        apiEndpoint: w.apiEndpoint,
                        theme: ctx.theme(true),
                        language: ctx.language(),
                    }));
                } else if (typeof sdk.attach === 'function') {
                    sdk.attach();
                }

                return {
                    reset: function () {
                        if (handle && typeof handle.reset === 'function') {
                            handle.reset();
                        }
                    },
                    remove: function () {
                        if (handle && typeof handle.destroy === 'function') {
                            handle.destroy();
                        }

                        element.remove();
                    },
                };
            });
    };

    adapters.altcha = function (ctx) {
        var w = ctx.widget;

        return loadScript(w.scriptUrl, { module: w.scriptModule !== false })
            .then(function () {
                return window.customElements.whenDefined('altcha-widget');
            })
            .then(function () {
                var element = document.createElement('altcha-widget');
                var payload = function (event) {
                    var detail = (event && event.detail) || {};
                    var input = element.querySelector('input[name="altcha"]');

                    return detail.payload || (input && input.value) || '';
                };

                // "challenge" in the current widget, "challengeurl" before it.
                element.setAttribute('challenge', w.challengeUrl || '');
                element.setAttribute('challengeurl', w.challengeUrl || '');
                element.setAttribute('auto', 'onload');
                element.setAttribute('name', 'altcha');

                if (w.theme) {
                    element.setAttribute('theme', ctx.theme(true));
                }

                if (ctx.language()) {
                    element.setAttribute('language', ctx.language());
                }

                element.addEventListener('statechange', function (event) {
                    var state = event.detail && event.detail.state;

                    if (state === 'verified' && payload(event)) {
                        ctx.token(payload(event));
                    } else if (state === 'error') {
                        ctx.error(event.detail && event.detail.error);
                    } else if (state === 'expired') {
                        ctx.expired();
                    }
                });

                element.addEventListener('verified', function (event) {
                    if (payload(event)) {
                        ctx.token(payload(event));
                    }
                });

                ctx.element.appendChild(element);

                return {
                    reset: function () {
                        if (typeof element.reset === 'function') {
                            element.reset();
                        }

                        if (typeof element.verify === 'function') {
                            element.verify();
                        }
                    },
                    remove: function () { element.remove(); },
                };
            });
    };

    /*
     * Gate instances.
     */
    function part(instance, name) {
        return instance.root.querySelector('[data-gate-' + name + ']');
    }

    function setStatus(instance, message) {
        var status = part(instance, 'status');

        if (status) {
            status.textContent = message || '';
        }
    }

    function showError(instance, message) {
        var error = part(instance, 'error');
        var text = part(instance, 'error-message');

        if (text) {
            text.textContent = message || instance.messages.error || '';
        }

        if (error) {
            error.hidden = false;
        }

        setStatus(instance, '');
    }

    function hideError(instance) {
        var error = part(instance, 'error');

        if (error) {
            error.hidden = true;
        }
    }

    function errorVisible(instance) {
        var error = part(instance, 'error');

        return !!error && !error.hidden;
    }

    function wireFor(instance) {
        var host = instance.root.closest('[wire\\:id]');

        if (!host || !window.Livewire) {
            return null;
        }

        return window.Livewire.find(host.getAttribute('wire:id'));
    }

    function onToken(instance, token) {
        if (!token || instance.busy || instance.removed || token === instance.lastToken) {
            return;
        }

        var component = wireFor(instance);

        if (!component) {
            showError(instance, instance.messages.error);

            return;
        }

        instance.busy = true;
        instance.lastToken = token;
        revealing = true;
        navigationStarted = false;
        hideError(instance);
        setStatus(instance, instance.messages.verifying);

        Promise.resolve(component.call('verify', token)).then(function () {
            instance.busy = false;

            if (errorVisible(instance)) {
                revealing = false;

                return;
            }

            setStatus(instance, instance.messages.passed);

            // The server answers with the reveal: a Livewire navigate swap
            // ("navigate") or a plain page load ("reload"). Reload only if
            // neither starts; never navigate in "reload" mode.
            setTimeout(function () {
                if (!revealing || unloading) {
                    return;
                }

                if (instance.reveal === 'reload' || !navigationStarted) {
                    window.location.reload();
                }
            }, 3000);
        }, function () {
            instance.busy = false;
            revealing = false;
            showError(instance, instance.messages.failed);
        });
    }

    function start(instance, adapter) {
        var container = part(instance, 'container');
        var widget = instance.widget;

        instance.started = true;
        container.replaceChildren();

        if (widget.invisible) {
            setStatus(instance, instance.messages.checking);
        }

        var ctx = {
            element: container,
            widget: widget,
            nonce: nonce,
            loadScript: loadScript,
            theme: function (supportsAuto) {
                var theme = widget.theme || 'auto';

                if (theme === 'auto' && !supportsAuto) {
                    return prefersDark() ? 'dark' : 'light';
                }

                return theme;
            },
            language: function () {
                return (widget.language || '').replace('_', '-');
            },
            token: function (token) { onToken(instance, token); },
            expired: function () {
                if (!instance.busy) {
                    instance.lastToken = null;
                    setStatus(instance, instance.messages.expired);
                }
            },
            error: function () {
                instance.busy = false;
                showError(instance, instance.messages.error);
            },
        };

        Promise.resolve()
            .then(function () { return adapter(ctx); })
            .then(function (handle) {
                if (instance.removed) {
                    safely(handle && handle.remove);

                    return;
                }

                instance.handle = handle || {};
            }, function (error) {
                if (window.console) {
                    window.console.warn(error);
                }

                showError(instance, instance.messages.error);
            });
    }

    function mount(root) {
        if (root.__livewireGate) {
            return;
        }

        var instance = {
            root: root,
            widget: parse(root.getAttribute('data-gate-widget')),
            messages: parse(root.getAttribute('data-gate-messages')),
            reveal: root.getAttribute('data-gate-reveal') === 'reload' ? 'reload' : 'navigate',
            handle: null,
            busy: false,
            started: false,
            removed: false,
            lastToken: null,
        };

        root.__livewireGate = instance;
        instances.push(instance);

        var adapter = adapters[instance.widget.driver];

        if (adapter) {
            start(instance, adapter);

            return;
        }

        // A custom driver whose adapter registers later.
        setTimeout(function () {
            if (!instance.started && !instance.removed) {
                if (window.console) {
                    window.console.warn('livewire-gate: no adapter registered for driver "' + instance.widget.driver + '".');
                }

                showError(instance, instance.messages.error);
            }
        }, 5000);
    }

    function teardown(instance) {
        instance.removed = true;
        safely(instance.handle && instance.handle.remove);
        instance.root.__livewireGate = null;
    }

    function scan() {
        instances = instances.filter(function (instance) {
            if (instance.root.isConnected) {
                return true;
            }

            teardown(instance);

            return false;
        });

        document.querySelectorAll('[data-gate]').forEach(mount);
    }

    function focusRevealed() {
        var marker = document.querySelector('template[data-gate-content]');

        if (!marker || (document.activeElement && document.activeElement !== document.body)) {
            return;
        }

        var follows = function (element) {
            return (marker.compareDocumentPosition(element) & Node.DOCUMENT_POSITION_FOLLOWING) !== 0
                && element.getClientRects().length > 0;
        };

        var selectors = [
            'input:not([type="hidden"]):not([disabled]), select:not([disabled]), textarea:not([disabled])',
            'button:not([disabled]), a[href], [tabindex]:not([tabindex="-1"]), [contenteditable="true"]',
        ];

        for (var i = 0; i < selectors.length; i++) {
            var candidates = document.querySelectorAll(selectors[i]);

            for (var j = 0; j < candidates.length; j++) {
                if (follows(candidates[j])) {
                    candidates[j].focus();

                    return;
                }
            }
        }
    }

    function register(name, adapter) {
        adapters[name] = adapter;

        instances.forEach(function (instance) {
            if (!instance.started && !instance.removed && instance.widget.driver === name) {
                start(instance, adapter);
            }
        });
    }

    document.addEventListener('click', function (event) {
        var button = event.target && event.target.closest ? event.target.closest('[data-gate-retry]') : null;
        var root = button ? button.closest('[data-gate]') : null;
        var instance = root ? root.__livewireGate : null;

        if (!instance) {
            return;
        }

        event.preventDefault();
        instance.busy = false;
        instance.lastToken = null;
        hideError(instance);
        setStatus(instance, instance.widget.invisible ? instance.messages.checking : '');

        var component = wireFor(instance);

        if (component) {
            component.call('retry');
        }

        if (instance.handle && typeof instance.handle.reset === 'function') {
            safely(instance.handle.reset);
        } else {
            safely(instance.handle && instance.handle.remove);
            start(instance, adapters[instance.widget.driver]);
        }
    });

    document.addEventListener('livewire:navigate', function () {
        navigationStarted = true;
    });

    // A plain page load (the "reload" reveal) has started: no fallback.
    window.addEventListener('pagehide', function () {
        unloading = true;
    });

    window.addEventListener('pageshow', function (event) {
        if (event.persisted) {
            unloading = false;
            revealing = false;
        }
    });

    document.addEventListener('livewire:navigating', function () {
        instances.forEach(teardown);
        instances = [];
    });

    document.addEventListener('livewire:navigated', function () {
        scan();

        if (revealing) {
            revealing = false;
            focusRevealed();
        }
    });

    if (window.MutationObserver) {
        var pending = false;

        new MutationObserver(function () {
            if (pending) {
                return;
            }

            pending = true;
            setTimeout(function () {
                pending = false;
                scan();
            }, 50);
        }).observe(document.documentElement, { childList: true, subtree: true });
    }

    window.LivewireGate = {
        booted: true,
        adapters: adapters,
        register: register,
        scan: scan,
        loadScript: loadScript,
    };

    document.dispatchEvent(new CustomEvent('livewire-gate:init', { detail: window.LivewireGate }));

    scan();
})();
