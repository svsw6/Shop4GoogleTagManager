import { CORE_PRODUCT_SELECTOR } from '../service/gtm-item-reader.service';

const WISHLIST_BUTTON_SELECTOR = '[data-add-to-wishlist]';
const WISHLIST_NOT_ADDED_CLASS = 'product-wishlist-not-added';

export default class GtmProductTracker {
    constructor(context, items, listAttribution, consent, listProviders) {
        this._context = context;
        this._items = items;
        this._listAttribution = listAttribution;
        this._consent = consent;
        this._listProviders = listProviders;
    }

    onClick(target) {
        const wishlistButton = target.closest(WISHLIST_BUTTON_SELECTOR);
        if (wishlistButton !== null) {
            this._trackAddToWishlist(wishlistButton);
            return true;
        }

        const link = target.closest('a');
        const box = link === null ? null : link.closest(CORE_PRODUCT_SELECTOR);
        if (box === null) {
            return false;
        }

        this._trackSelectItem(box);
        return true;
    }

    _trackAddToWishlist(button) {
        const item = button.classList.contains(WISHLIST_NOT_ADDED_CLASS) ? this._items.forElement(button) : null;
        if (item === null) {
            return;
        }

        this._context.pushStandard('add_to_wishlist', {
            ecommerce: {
                currency: this._context.currency(),
                value: this._context.itemsValue([item]),
                items: [item],
            },
        });
    }

    _trackSelectItem(box) {
        const item = this._context.isStandardEventActive('select_item') ? this._items.forBox(box) : null;
        if (item === null) {
            return;
        }

        const list = this._listFor(box, item);
        if (list !== null) {
            item.item_list_id = list.item_list_id;
            item.item_list_name = list.item_list_name;
            if (typeof list.index === 'number') {
                item.index = list.index;
            }
            this._rememberList(item, list);
        }

        this._context.pushStandard('select_item', {
            ecommerce: {
                item_list_id: item.item_list_id,
                item_list_name: item.item_list_name,
                items: [item],
            },
        });
    }

    _listFor(box, item) {
        for (let i = 0; i < this._listProviders.length; i += 1) {
            const list = this._listProviders[i].listFor(box, item);
            if (list !== null) {
                return list;
            }
        }
        return null;
    }

    _rememberList(item, list) {
        if (this._consent.hasAnalyticsConsent()) {
            this._listAttribution.remember(item.item_id, list);
        }
    }
}
