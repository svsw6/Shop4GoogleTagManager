const BLOCKING_DEADLINE = 1500;

export default class GtmUserDataService {
    constructor(config, dataLayer) {
        this._dataLayer = dataLayer;
        this._url = config.userDataUrl || '';
        this._loggedIn = config.loginStatus === 'logged-in';
        this._enhancedConversions = config.enhancedConversions === true;
        this._pageEnhancedConversion = config.enhancedConversion || {};

        this._grants = { analytics: false, adUserData: false };
        this._pushed = { user: false, enhancedConversion: false };
        this._fetching = false;
        this._blocking = false;
        this._deadline = null;
        this._listeners = [];
    }

    onSettled(listener) {
        this._listeners.push(listener);
    }

    isSettled() {
        return !this._blocking;
    }

    sync(grants) {
        this._grants = grants;
        this._pushPageEnhancedConversion();

        const wanted = this._wanted();
        if (this._fetching || !this._url || !this._loggedIn || !(wanted.user || wanted.enhancedConversion)) {
            return;
        }

        this._fetching = true;
        this._block();

        fetch(this._url, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
            .then((response) => (response.ok ? response.json() : null))
            .then((payload) => this._pushFetched(payload || {}, wanted))
            .catch(() => {})
            .then(() => {
                this._fetching = false;
                this._release();
                this.sync(this._grants);
            });
    }

    _wanted() {
        return {
            user: this._grants.analytics && !this._pushed.user,
            enhancedConversion: this._enhancedConversions && this._grants.adUserData && !this._pushed.enhancedConversion,
        };
    }

    _pushPageEnhancedConversion() {
        if (this._pushed.enhancedConversion || !this._grants.adUserData || !this._hasContent(this._pageEnhancedConversion)) {
            return;
        }

        this._dataLayer.push({ enhancedConversion: this._pageEnhancedConversion });
        this._pushed.enhancedConversion = true;
    }

    _pushFetched(payload, wanted) {
        if (wanted.user) {
            if (this._hasContent(payload.user)) {
                this._dataLayer.push({ user: payload.user });
            }
            this._pushed.user = true;
        }

        if (wanted.enhancedConversion) {
            if (this._hasContent(payload.enhancedConversion)) {
                this._dataLayer.push({ enhancedConversion: payload.enhancedConversion });
            }
            this._pushed.enhancedConversion = true;
        }
    }

    _hasContent(value) {
        return !!value && typeof value === 'object' && Object.keys(value).length > 0;
    }

    _block() {
        this._blocking = true;
        this._deadline = window.setTimeout(() => this._release(), BLOCKING_DEADLINE);
    }

    _release() {
        window.clearTimeout(this._deadline);
        if (!this._blocking) {
            return;
        }

        this._blocking = false;
        this._listeners.forEach((listener) => listener());
    }
}
