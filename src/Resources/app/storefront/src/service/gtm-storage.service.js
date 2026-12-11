export const SESSION_STORES = ['sessionStorage'];
export const PERSISTENT_STORES = ['localStorage', 'sessionStorage'];

export default class GtmStorageService {
    constructor() {
        this._memory = {};
    }

    readJson(key, storeNames) {
        const stores = this._stores(storeNames);
        for (let i = 0; i < stores.length; i += 1) {
            const value = this._attempt(() => JSON.parse(stores[i].getItem(key)));
            if (value !== null && value !== undefined) {
                return value;
            }
        }
        return key in this._memory ? this._memory[key] : null;
    }

    writeJson(key, value, storeNames) {
        this._memory[key] = value;
        this._stores(storeNames).forEach((store) => this._attempt(() => store.setItem(key, JSON.stringify(value))));
    }

    remove(key, storeNames) {
        delete this._memory[key];
        this._stores(storeNames).forEach((store) => this._attempt(() => store.removeItem(key)));
    }

    _stores(storeNames) {
        return storeNames
            .map((name) => this._attempt(() => window[name]))
            .filter((store) => !!store);
    }

    _attempt(action) {
        try {
            return action();
        } catch (error) {
            return null;
        }
    }
}
