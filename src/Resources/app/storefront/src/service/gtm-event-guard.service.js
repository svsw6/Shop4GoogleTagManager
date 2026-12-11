import { PERSISTENT_STORES, SESSION_STORES } from './gtm-storage.service';

const TRANSACTIONS_KEY = 's4gtm_tracked_transactions';
const ONCE_KEY = 's4gtm_once';
const ONCE_FIELD = '_once';
const MAX_ENTRIES = 50;

export default class GtmEventGuard {
    constructor(storage) {
        this._storage = storage;
    }

    admit(event) {
        const transactionId = this._transactionId(event);
        const onceKey = event[ONCE_FIELD] || null;

        if (this._isKnown(TRANSACTIONS_KEY, PERSISTENT_STORES, transactionId)
            || this._isKnown(ONCE_KEY, SESSION_STORES, onceKey)) {
            return null;
        }

        if (transactionId !== null) {
            this._remember(TRANSACTIONS_KEY, PERSISTENT_STORES, transactionId);
            this._storage.remove(ONCE_KEY, SESSION_STORES);
        }
        if (onceKey !== null) {
            this._remember(ONCE_KEY, SESSION_STORES, onceKey);
        }

        const admitted = { ...event };
        delete admitted[ONCE_FIELD];
        return admitted;
    }

    _transactionId(event) {
        return (event.ecommerce && event.ecommerce.transaction_id) || null;
    }

    _isKnown(key, stores, value) {
        return value !== null && this._list(key, stores).indexOf(value) !== -1;
    }

    _remember(key, stores, value) {
        const list = this._list(key, stores).concat(value);
        this._storage.writeJson(key, list.slice(-MAX_ENTRIES), stores);
    }

    _list(key, stores) {
        const list = this._storage.readJson(key, stores);
        return Array.isArray(list) ? list : [];
    }
}
