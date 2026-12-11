const WRAPPER_SELECTOR = '.cms-element-product-listing-wrapper';
const PAGE_PARAMETER = 'p';
const DEBOUNCE = 150;

export default class GtmListingTracker {
    constructor(context, items) {
        this._context = context;
        this._items = items;
        this._list = null;
        this._signature = '';
        this._timer = null;
    }

    start() {
        const wrapper = document.querySelector(WRAPPER_SELECTOR);
        const initial = (this._context.config.events || []).find((event) => this._isListEvent(event));
        if (wrapper === null || initial === undefined || typeof MutationObserver === 'undefined') {
            return;
        }

        const items = this._items.collectProducts(wrapper);
        this._list = {
            id: initial.ecommerce.item_list_id,
            name: initial.ecommerce.item_list_name,
            eventName: initial.event,
            payload: this._extraPayload(initial),
            pageSize: this._pageSize(initial, items.length),
        };
        this._signature = this._signatureOf(items);

        const observer = new MutationObserver(() => {
            window.clearTimeout(this._timer);
            this._timer = window.setTimeout(() => this._trackUpdate(wrapper), DEBOUNCE);
        });
        observer.observe(wrapper, { childList: true, subtree: true });
    }

    listFor(box, item) {
        const wrapper = this._list === null ? null : box.closest(WRAPPER_SELECTOR);
        if (wrapper === null) {
            return null;
        }

        const position = this._items.collectProducts(wrapper).findIndex((candidate) => candidate.item_id === item.item_id);

        return {
            item_list_id: this._list.id,
            item_list_name: this._list.name,
            index: position === -1 ? undefined : this._startIndex() + position,
        };
    }

    _trackUpdate(wrapper) {
        const items = this._items.collectProducts(wrapper).slice(0, this._context.config.listMaxItems || undefined);
        const signature = this._signatureOf(items);
        if (items.length === 0 || signature === this._signature) {
            return;
        }
        this._signature = signature;

        const start = this._startIndex();
        items.forEach((item, offset) => {
            item.index = start + offset;
            item.item_list_id = this._list.id;
            item.item_list_name = this._list.name;
        });

        this._context.push({
            event: this._list.eventName,
            ecommerce: {
                currency: this._context.currency(),
                item_list_id: this._list.id,
                item_list_name: this._list.name,
                items,
            },
            ...this._list.payload,
        });
    }

    _isListEvent(event) {
        return !!(event && event.ecommerce && event.ecommerce.item_list_id && Array.isArray(event.ecommerce.items));
    }

    _extraPayload(event) {
        const payload = { ...event };
        delete payload.event;
        delete payload.ecommerce;
        delete payload._once;
        return payload;
    }

    _pageSize(initial, renderedCount) {
        const page = this._currentPage();
        const firstIndex = (initial.ecommerce.items[0] || {}).index;

        return page > 1 && typeof firstIndex === 'number' ? firstIndex / (page - 1) : renderedCount;
    }

    _startIndex() {
        return (this._currentPage() - 1) * (this._list.pageSize || 0);
    }

    _currentPage() {
        const page = parseInt(new URLSearchParams(window.location.search).get(PAGE_PARAMETER), 10);
        return Number.isNaN(page) || page < 1 ? 1 : page;
    }

    _signatureOf(items) {
        return items.map((item) => item.item_id).join('|');
    }
}
