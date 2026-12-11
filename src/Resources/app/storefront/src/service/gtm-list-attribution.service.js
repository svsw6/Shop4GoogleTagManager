import { SESSION_STORES } from './gtm-storage.service';

const STORAGE_KEY = 's4gtm_list_attribution';
const TTL = 30 * 60 * 1000;

export default class GtmListAttribution {
    constructor(storage, now = () => Date.now()) {
        this._storage = storage;
        this._now = now;
    }

    remember(itemId, list) {
        if (!itemId || !list || !list.item_list_id) {
            return;
        }

        this._storage.writeJson(STORAGE_KEY, {
            item_id: itemId,
            item_list_id: list.item_list_id,
            item_list_name: list.item_list_name,
            index: list.index,
            ts: this._now(),
        }, SESSION_STORES);
    }

    apply(item) {
        const stored = this._read();
        if (stored === null || !item || stored.item_id !== item.item_id) {
            return false;
        }

        item.item_list_id = stored.item_list_id;
        if (stored.item_list_name !== undefined) {
            item.item_list_name = stored.item_list_name;
        }
        if (typeof stored.index === 'number' && item.index === undefined) {
            item.index = stored.index;
        }

        return true;
    }

    enrichSingleItemEvent(event) {
        const ecommerce = event && event.ecommerce;
        if (!ecommerce || ecommerce.item_list_id || !Array.isArray(ecommerce.items) || ecommerce.items.length !== 1) {
            return;
        }

        const item = ecommerce.items[0];
        if (!this.apply(item)) {
            return;
        }

        ecommerce.item_list_id = item.item_list_id;
        if (item.item_list_name !== undefined) {
            ecommerce.item_list_name = item.item_list_name;
        }
    }

    _read() {
        const stored = this._storage.readJson(STORAGE_KEY, SESSION_STORES);
        if (!stored || typeof stored !== 'object' || this._now() - stored.ts > TTL) {
            return null;
        }
        return stored;
    }
}
