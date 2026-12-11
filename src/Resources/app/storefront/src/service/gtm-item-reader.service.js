export const PRODUCT_DATA_SELECTOR = '.s4gtm-product-data';
export const CART_ITEM_DATA_SELECTOR = '.s4gtm-cart-item-data';
export const CORE_PRODUCT_SELECTOR = '[data-product-information]';

const LISTING_SELECTOR = '.cms-element-product-listing-wrapper';

export default class GtmItemReader {
    constructor(listItemCategory = null) {
        this._listItemCategory = listItemCategory || null;
    }

    parseAnnotated(el) {
        try {
            return this._withListCategory(JSON.parse(el.getAttribute('data-s4gtm-item')), el);
        } catch (error) {
            return null;
        }
    }

    parseCoreProduct(box) {
        let data;
        try {
            data = JSON.parse(box.getAttribute('data-product-information'));
        } catch (error) {
            return null;
        }

        if (!data || !(data.sku || data.id)) {
            return null;
        }

        const item = {
            item_id: data.sku || data.id,
            item_name: data.name,
            price: typeof data.price === 'number' ? data.price : 0,
            quantity: 1,
        };

        if (data.brand) {
            item.item_brand = data.brand;
        }

        return this._withListCategory(item, box);
    }

    forBox(box) {
        const annotated = box.querySelector(PRODUCT_DATA_SELECTOR);
        return annotated === null ? this.parseCoreProduct(box) : this.parseAnnotated(annotated);
    }

    forElement(el) {
        const box = el.closest(CORE_PRODUCT_SELECTOR);
        if (box !== null) {
            return this.forBox(box);
        }

        const nearest = this._nearest(el, PRODUCT_DATA_SELECTOR);
        return nearest === null ? null : this.parseAnnotated(nearest);
    }

    forForm(form, selector) {
        const annotated = form.querySelector(selector) || this._nearest(form, selector);
        if (annotated !== null) {
            return this.parseAnnotated(annotated);
        }

        const box = selector === PRODUCT_DATA_SELECTOR ? form.closest(CORE_PRODUCT_SELECTOR) : null;
        return box === null ? null : this.parseCoreProduct(box);
    }

    collectProducts(root) {
        const annotated = this._unique(root.querySelectorAll(PRODUCT_DATA_SELECTOR), (node) => this.parseAnnotated(node));
        if (annotated.length > 0) {
            return annotated;
        }

        return this._unique(root.querySelectorAll(CORE_PRODUCT_SELECTOR), (node) => this.parseCoreProduct(node));
    }

    collectCartItems(root) {
        return this._unique(root.querySelectorAll(CART_ITEM_DATA_SELECTOR), (node) => this.parseAnnotated(node));
    }

    _withListCategory(item, el) {
        if (item && this._listItemCategory !== null && item.item_category === undefined && el.closest(LISTING_SELECTOR) !== null) {
            item.item_category = this._listItemCategory;
        }
        return item;
    }

    _nearest(origin, selector) {
        const candidates = Array.from(document.querySelectorAll(selector));
        if (candidates.length <= 1) {
            return candidates[0] || null;
        }

        const depthOfAncestor = new Map();
        let depth = 0;
        for (let node = origin; node; node = node.parentElement) {
            depthOfAncestor.set(node, depth);
            depth += 1;
        }

        let best = null;
        let bestDepth = Infinity;
        let ambiguous = false;

        candidates.forEach((candidate) => {
            const candidateDepth = this._sharedAncestorDepth(candidate, depthOfAncestor);
            if (candidateDepth < bestDepth) {
                best = candidate;
                bestDepth = candidateDepth;
                ambiguous = false;
            } else if (candidateDepth === bestDepth) {
                ambiguous = true;
            }
        });

        return ambiguous ? null : best;
    }

    _sharedAncestorDepth(candidate, depthOfAncestor) {
        for (let node = candidate; node; node = node.parentElement) {
            if (depthOfAncestor.has(node)) {
                return depthOfAncestor.get(node);
            }
        }
        return Infinity;
    }

    _unique(nodes, parse) {
        const items = [];
        const seen = new Set();

        Array.prototype.forEach.call(nodes, (node) => {
            const item = parse(node);
            if (item === null || item.item_id === undefined || seen.has(item.item_id)) {
                return;
            }
            seen.add(item.item_id);
            items.push(item);
        });

        return items;
    }
}
