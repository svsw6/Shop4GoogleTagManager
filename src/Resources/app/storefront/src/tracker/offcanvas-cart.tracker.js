const MARKER_SELECTOR = '.s4gtm-offcanvas-cart';
const OFFCANVAS_SELECTOR = '.offcanvas';
const DEBOUNCE = 150;

export default class GtmOffcanvasCartTracker {
    constructor(context, items) {
        this._context = context;
        this._items = items;
        this._open = false;
        this._timer = null;
    }

    start() {
        if (typeof MutationObserver === 'undefined') {
            return;
        }

        const observer = new MutationObserver(() => {
            window.clearTimeout(this._timer);
            this._timer = window.setTimeout(() => this._check(), DEBOUNCE);
        });
        observer.observe(document.body, { childList: true, subtree: true });
    }

    _check() {
        const marker = document.querySelector(MARKER_SELECTOR);
        const wasOpen = this._open;
        this._open = marker !== null;

        if (!this._open || wasOpen) {
            return;
        }

        const items = this._items.collectCartItems(marker.closest(OFFCANVAS_SELECTOR) || document);
        if (items.length === 0) {
            return;
        }

        this._context.pushStandard('view_cart', {
            ecommerce: {
                currency: this._context.currency(),
                value: this._context.itemsValue(items),
                items,
            },
        });
    }
}
