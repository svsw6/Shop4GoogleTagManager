const fs = require('fs');
const path = require('path');
const { JSDOM, VirtualConsole } = require('jsdom');

const PLUGIN_ROOT = path.resolve(__dirname, '..', '..');
const BUNDLE = path.join(
    PLUGIN_ROOT,
    'src/Resources/app/storefront/dist/storefront/js/shop4-google-tag-manager/shop4-google-tag-manager.js',
);
const BOOTSTRAP_TEMPLATE = path.join(
    PLUGIN_ROOT,
    'src/Resources/views/storefront/component/gtm/bootstrap-script.html.twig',
);
const BOOTSTRAP_SCRIPT = /<script[^>]*data-s4gtm-bootstrap>([\s\S]*?)<\/script>/;
const BOOTSTRAP_CONFIG_PLACEHOLDER = /\{\{[\s\S]*?\}\}/;
const DEFAULT_MAPPING = {
    's4gtm-analytics': ['analytics_storage'],
    's4gtm-marketing': ['ad_storage', 'ad_user_data', 'ad_personalization', 'personalization_storage'],
};
const DEFAULT_BOOTSTRAP = {
    containerId: 'GTM-TEST123',
    origin: 'https://www.googletagmanager.com',
    nonce: '',
    inBody: false,
    autoLoad: false,
    signals: true,
    consentDefault: { analytics_storage: 'denied', ad_storage: 'denied', ad_user_data: 'denied' },
    mapping: DEFAULT_MAPPING,
    baseDataLayer: { pageType: 'test' },
};
const DEFAULT_CONFIG = {
    currency: 'EUR',
    consentManaged: true,
    sendConsentSignals: true,
    consentMapping: DEFAULT_MAPPING,
    consentCookieLifetime: 180,
    dataLayerEnabled: true,
    listMaxItems: 24,
};

function fixture(name) {
    return fs.readFileSync(path.join(__dirname, 'fixtures', name), 'utf8');
}

function bootstrapSource(config) {
    const template = fs.readFileSync(BOOTSTRAP_TEMPLATE, 'utf8');
    const match = template.match(BOOTSTRAP_SCRIPT);
    if (match === null) {
        throw new Error(`Bootstrap-Skript nicht gefunden: ${BOOTSTRAP_TEMPLATE}`);
    }

    return match[1].replace(BOOTSTRAP_CONFIG_PLACEHOLDER, () => JSON.stringify(config));
}

function loadPlugin(html, url) {
    if (!fs.existsSync(BUNDLE)) {
        throw new Error(`Bundle fehlt: ${BUNDLE}\nVorher bin/build-storefront.sh laufen lassen.`);
    }

    const dom = new JSDOM(html, {
        url: url || 'https://shop.example/',
        runScripts: 'outside-only',
        pretendToBeVisual: true,
        virtualConsole: new VirtualConsole(),
    });

    const { window } = dom;
    const registered = {};

    window.PluginManager = {
        register(name, ctor, selector) {
            registered[name] = { ctor, selector };
        },
        getPluginInstances() { return []; },
    };

    const pushes = [];
    window.dataLayer = {
        push(entry) { pushes.push(entry); return 1; },
    };

    const fetches = [];
    window.fetch = (input, opts) => {
        fetches.push({ url: String(input), opts });
        return Promise.resolve({
            ok: true,
            json: () => Promise.resolve(window.__s4gtmUserData || { user: {} }),
        });
    };

    const observed = [];
    window.IntersectionObserver = class {
        constructor(callback) { this._callback = callback; observed.push(this); }
        observe(el) { this._el = this._el || []; this._el.push(el); }
        unobserve(el) { this._el = (this._el || []).filter((e) => e !== el); }
        disconnect() { this._el = []; }
        trigger() {
            this._callback((this._el || []).map((target) => ({ target, isIntersecting: true })), this);
        }
    };

    window.eval(fs.readFileSync(BUNDLE, 'utf8'));

    return { dom, window, registered, pushes, fetches, observed, bootstrapped: false };
}

function bootstrap(ctx, overrides) {
    if (ctx.bootstrapped) {
        return;
    }

    ctx.bootstrapped = true;
    ctx.window.eval(bootstrapSource({ ...DEFAULT_BOOTSTRAP, ...(overrides || {}) }));
}

function configElement(window, selector) {
    let el = window.document.querySelector(selector);
    if (el === null) {
        el = window.document.createElement('script');
        el.setAttribute('type', 'application/json');
        el.setAttribute('data-s4gtm-data', '');
        window.document.body.appendChild(el);
    }
    return el;
}

function instantiate(ctx, configOverrides, bootstrapOverrides) {
    const { window, registered } = ctx;
    const entry = registered.S4GtmPlugin;
    if (!entry) {
        throw new Error('S4GtmPlugin wurde nicht registriert');
    }

    bootstrap(ctx, bootstrapOverrides);

    const el = configElement(window, entry.selector);
    const base = el.textContent.trim() === '' ? DEFAULT_CONFIG : JSON.parse(el.textContent);
    el.textContent = JSON.stringify({ ...base, ...(configOverrides || {}) });

    const instance = Object.create(entry.ctor.prototype);
    instance.el = el;
    instance.$emitter = { publish() {}, subscribe() {} };
    instance.options = {};
    instance.init();

    return instance;
}

function wait(ms) {
    return new Promise((resolve) => setTimeout(resolve, ms));
}

module.exports = { loadPlugin, bootstrap, instantiate, fixture, wait, BUNDLE };
