import { PRODUCT_DATA_SELECTOR, CART_ITEM_DATA_SELECTOR } from '../service/gtm-item-reader.service';

const ADD_ACTION = '/checkout/line-item/add';
const DELETE_ACTION = '/checkout/line-item/delete';
const QUANTITY_ACTION = '/checkout/line-item/change-quantity';
const QUANTITY_FIELD_SELECTOR = '[name="quantity"], [name$="[quantity]"]';
const OFFCANVAS_QUANTITY_SELECTOR = '.js-offcanvas-cart-change-quantity, .js-offcanvas-cart-change-quantity-number';

export default class GtmCartTracker {
    constructor(context, items, listAttribution) {
        this._context = context;
        this._items = items;
        this._listAttribution = listAttribution;
    }

    onSubmit(form, action) {
        if (action.indexOf(ADD_ACTION) !== -1) {
            this._trackAdd(form);
        } else if (action.indexOf(DELETE_ACTION) !== -1) {
            this._trackRemove(form);
        } else if (action.indexOf(QUANTITY_ACTION) !== -1) {
            this._trackQuantityChange(form);
        } else {
            return false;
        }
        return true;
    }

    onChange(target) {
        const form = target.matches(OFFCANVAS_QUANTITY_SELECTOR) ? target.closest('form') : null;
        if (form !== null) {
            this._trackQuantityChange(form);
        }
    }

    _trackAdd(form) {
        if (form.querySelectorAll(QUANTITY_FIELD_SELECTOR).length > 1) {
            return;
        }

        const item = this._items.forForm(form, PRODUCT_DATA_SELECTOR);
        if (item === null) {
            return;
        }

        item.quantity = this._readQuantity(form, 1);
        this._listAttribution.apply(item);
        this._push('add_to_cart', item);
    }

    _trackRemove(form) {
        const item = this._items.forForm(form, CART_ITEM_DATA_SELECTOR);
        if (item !== null) {
            this._push('remove_from_cart', { ...item, quantity: item.quantity || 1 });
        }
    }

    _trackQuantityChange(form) {
        const item = this._items.forForm(form, CART_ITEM_DATA_SELECTOR);
        if (item === null) {
            return;
        }

        const before = item.quantity || 0;
        const delta = this._readQuantity(form, before) - before;
        if (delta !== 0) {
            this._push(delta > 0 ? 'add_to_cart' : 'remove_from_cart', { ...item, quantity: Math.abs(delta) });
        }
    }

    _push(eventName, item) {
        this._context.pushStandard(eventName, {
            ecommerce: {
                currency: this._context.currency(),
                value: this._context.itemsValue([item]),
                items: [item],
            },
        });
    }

    _readQuantity(form, fallback) {
        const field = form.querySelector(QUANTITY_FIELD_SELECTOR);
        const quantity = field === null ? NaN : parseInt(field.value, 10);
        return Number.isNaN(quantity) ? fallback : quantity;
    }
}
