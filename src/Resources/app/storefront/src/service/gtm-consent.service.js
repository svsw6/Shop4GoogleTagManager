const SHOPWARE_UPDATE_EVENT = 'CookieConfiguration_Update';
const BRIDGE_EVENT = 's4gtm:consent-update';
const GRANTED = 'granted';
const DENIED = 'denied';
const ANALYTICS_KEY = 'analytics_storage';
const AD_STORAGE_KEY = 'ad_storage';
const AD_USER_DATA_KEY = 'ad_user_data';
const GOOGLE_COOKIES = {
    [ANALYTICS_KEY]: [/^_ga($|_)/, /^_gid$/, /^_gat/],
    [AD_STORAGE_KEY]: [/^_gcl_/, /^_gac_/],
};

export default class GtmConsentService {
    constructor(config, dataLayer, container, userData, cookies) {
        this._mapping = config.consentMapping || {};
        this._managed = config.consentManaged === true;
        this._sendSignals = config.sendConsentSignals === true;
        this._bridgeEnabled = config.externalCmpBridge === true;
        this._cookieLifetime = config.consentCookieLifetime || 180;

        this._dataLayer = dataLayer;
        this._container = container;
        this._userData = userData;
        this._cookies = cookies;

        this._granted = { [ANALYTICS_KEY]: !this._managed, [AD_USER_DATA_KEY]: !this._managed };
        this._signaled = {};
        this._readyCallbacks = [];
    }

    init() {
        this._userData.onSettled(() => this._flushReady());
        this._apply(this._stateFromCookies(), !this._container.hasBootstrap());

        document.addEventListener(SHOPWARE_UPDATE_EVENT, (event) => this._onShopwareUpdate(event.detail || {}));
        if (this._bridgeEnabled) {
            document.addEventListener(BRIDGE_EVENT, (event) => this.applyExternalConsent(event.detail || {}));
        }
    }

    onReady(callback) {
        if (this._isReady()) {
            callback();
            return;
        }
        this._readyCallbacks.push(callback);
    }

    hasAnalyticsConsent() {
        return this._granted[ANALYTICS_KEY] === true;
    }

    applyExternalConsent(consentState) {
        if (!this._bridgeEnabled || !consentState || typeof consentState !== 'object') {
            return;
        }

        const state = {};
        Object.keys(consentState).forEach((key) => {
            state[key] = consentState[key] === true || consentState[key] === GRANTED ? GRANTED : DENIED;
        });

        this._syncGateCookies(state);
        this._apply(state);
    }

    _onShopwareUpdate(updatedCookies) {
        const state = {};
        Object.keys(updatedCookies).forEach((cookieName) => {
            (this._mapping[cookieName] || []).forEach((consentKey) => {
                state[consentKey] = updatedCookies[cookieName] ? GRANTED : DENIED;
            });
        });

        this._apply(state);
    }

    _stateFromCookies() {
        const state = {};
        Object.keys(this._mapping)
            .filter((cookieName) => this._cookies.isGranted(cookieName))
            .forEach((cookieName) => this._mapping[cookieName].forEach((consentKey) => {
                state[consentKey] = GRANTED;
            }));
        return state;
    }

    _apply(state, signal = true) {
        const keys = Object.keys(state);
        this._signal(state, signal);

        keys.forEach((key) => {
            this._granted[key] = state[key] === GRANTED;
        });
        this._removeGoogleCookies(keys.filter((key) => state[key] === DENIED));

        this._userData.sync({
            analytics: this._granted[ANALYTICS_KEY] === true,
            adUserData: this._granted[AD_USER_DATA_KEY] === true,
        });

        if (keys.some((key) => state[key] === GRANTED)) {
            this._container.load();
        }
        this._flushReady();
    }

    _signal(state, send) {
        const changed = {};
        Object.keys(state)
            .filter((key) => this._signaled[key] !== state[key])
            .forEach((key) => {
                changed[key] = state[key];
                this._signaled[key] = state[key];
            });

        if (send && this._sendSignals && Object.keys(changed).length > 0) {
            this._dataLayer.consentUpdate(changed);
        }
    }

    _removeGoogleCookies(deniedKeys) {
        deniedKeys
            .filter((key) => GOOGLE_COOKIES[key] !== undefined)
            .forEach((key) => this._cookies.removeMatching(GOOGLE_COOKIES[key]));
    }

    _syncGateCookies(state) {
        [ANALYTICS_KEY, AD_USER_DATA_KEY].forEach((consentKey) => {
            const cookieName = this._cookieFor(consentKey);
            if (!cookieName || !(consentKey in state)) {
                return;
            }

            if (state[consentKey] === GRANTED) {
                this._cookies.grant(cookieName, this._cookieLifetime);
            } else {
                this._cookies.remove(cookieName);
            }
        });
    }

    _cookieFor(consentKey) {
        return Object.keys(this._mapping).find((cookieName) => this._mapping[cookieName].indexOf(consentKey) !== -1) || '';
    }

    _isReady() {
        return this._container.isLoaded() && this._userData.isSettled();
    }

    _flushReady() {
        if (!this._isReady() || this._readyCallbacks.length === 0) {
            return;
        }

        const callbacks = this._readyCallbacks;
        this._readyCallbacks = [];
        callbacks.forEach((callback) => callback());
    }
}
