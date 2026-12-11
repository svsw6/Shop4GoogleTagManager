const SLIDER_SELECTOR = '.cms-element-product-slider';
const TITLE_SELECTOR = '.cms-element-title-paragraph';
const TAB_PANE_SELECTOR = '.tab-pane';
const TAB_PANE_SUFFIX = /-pane$/;
const DEFAULT_NAME = 'Product slider';
const ID_PREFIX = 'slider_';
const VISIBILITY_THRESHOLD = 0.5;

export default class GtmSliderTracker {
    constructor(context, items) {
        this._context = context;
        this._items = items;
    }

    start() {
        const sliders = document.querySelectorAll(SLIDER_SELECTOR);
        if (sliders.length === 0 || typeof IntersectionObserver === 'undefined') {
            return;
        }

        const observer = new IntersectionObserver((entries) => {
            entries.filter((entry) => entry.isIntersecting).forEach((entry) => {
                observer.unobserve(entry.target);
                this._trackView(entry.target);
            });
        }, { threshold: VISIBILITY_THRESHOLD });

        Array.prototype.forEach.call(sliders, (slider) => observer.observe(slider));
    }

    listFor(box, item) {
        const slider = box.closest(SLIDER_SELECTOR);
        if (slider === null) {
            return null;
        }

        const position = this._items.collectProducts(slider).findIndex((candidate) => candidate.item_id === item.item_id);

        return { ...this._describe(slider), index: position === -1 ? undefined : position };
    }

    _trackView(slider) {
        const list = this._describe(slider);
        const items = this._items.collectProducts(slider).slice(0, this._context.config.listMaxItems || undefined);
        if (items.length === 0) {
            return;
        }

        items.forEach((item, index) => {
            item.index = index;
            item.item_list_id = list.item_list_id;
            item.item_list_name = list.item_list_name;
        });

        this._context.pushStandard('view_item_list', {
            ecommerce: { currency: this._context.currency(), ...list, items },
        });
    }

    _describe(slider) {
        const name = this._title(slider) || this._tabLabel(slider) || DEFAULT_NAME;

        return {
            item_list_id: ID_PREFIX + name.toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, ''),
            item_list_name: name,
        };
    }

    _title(slider) {
        const title = slider.querySelector(TITLE_SELECTOR);
        return title === null ? '' : title.textContent.trim();
    }

    _tabLabel(slider) {
        const pane = slider.closest(TAB_PANE_SELECTOR);
        const tab = pane === null || !pane.id ? null : document.getElementById(pane.id.replace(TAB_PANE_SUFFIX, ''));
        return tab === null ? '' : tab.textContent.trim();
    }
}
