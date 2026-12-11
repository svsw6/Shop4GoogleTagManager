const FLAGGED_VALUE = '1';
const RETRY_DELAYS = [1500, 4000];

export default class GtmPendingEventsService {
    constructor(config, cookies, push) {
        this._url = config.pendingEventsUrl || '';
        this._cookieName = config.pendingCookie || '';
        this._flaggedByServer = config.hasPendingEvents === true;
        this._cookies = cookies;
        this._push = push;
    }

    pull(force = false) {
        if (!this._url || !(force || this._isFlagged())) {
            return;
        }

        fetch(this._url, {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        })
            .then((response) => (response.ok ? response.json() : null))
            .then((payload) => {
                const events = payload && Array.isArray(payload.events) ? payload.events : [];
                events.forEach((event) => this._push(event));
            })
            .catch(() => {});
    }

    pullAfterAsyncSubmit() {
        RETRY_DELAYS.forEach((delay) => window.setTimeout(() => this.pull(true), delay));
    }

    _isFlagged() {
        return this._flaggedByServer || this._cookies.read(this._cookieName) === FLAGGED_VALUE;
    }
}
