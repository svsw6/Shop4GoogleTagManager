const PROMOTION_ATTRIBUTE = 'data-s4gtm-promotion';
const SHARE_ATTRIBUTE = 'data-s4gtm-share';
const SHARE_CONTENT_TYPE_ATTRIBUTE = 'data-s4gtm-share-content-type';
const SHARE_ITEM_ID_ATTRIBUTE = 'data-s4gtm-share-item-id';
const PROMOTION_FIELDS = ['promotion_id', 'promotion_name', 'creative_name', 'creative_slot', 'location_id'];
const VISIBILITY_THRESHOLD = 0.5;

export default class GtmEngagementTracker {
    constructor(context) {
        this._context = context;
    }

    start() {
        const banners = document.querySelectorAll(`[${PROMOTION_ATTRIBUTE}]`);
        if (banners.length === 0 || typeof IntersectionObserver === 'undefined') {
            return;
        }

        const observer = new IntersectionObserver((entries) => {
            entries.filter((entry) => entry.isIntersecting).forEach((entry) => {
                observer.unobserve(entry.target);
                this._trackPromotion('view_promotion', entry.target);
            });
        }, { threshold: VISIBILITY_THRESHOLD });

        Array.prototype.forEach.call(banners, (banner) => observer.observe(banner));
    }

    onClick(target) {
        const share = target.closest(`[${SHARE_ATTRIBUTE}]`);
        if (share !== null) {
            this._trackShare(share);
            return true;
        }

        const promotion = target.closest(`[${PROMOTION_ATTRIBUTE}]`);
        if (promotion !== null) {
            this._trackPromotion('select_promotion', promotion);
            return true;
        }

        return false;
    }

    _trackShare(el) {
        const body = { method: el.getAttribute(SHARE_ATTRIBUTE) || 'unknown' };

        const contentType = el.getAttribute(SHARE_CONTENT_TYPE_ATTRIBUTE);
        if (contentType) {
            body.content_type = contentType;
        }
        const itemId = el.getAttribute(SHARE_ITEM_ID_ATTRIBUTE);
        if (itemId) {
            body.item_id = itemId;
        }

        this._context.pushStandard('share', body);
    }

    _trackPromotion(eventName, el) {
        const promotion = this._readPromotion(el);
        if (promotion === null) {
            return;
        }

        this._context.pushStandard(eventName, {
            ecommerce: { ...promotion, items: [{ ...promotion }] },
        });
    }

    _readPromotion(el) {
        let data;
        try {
            data = JSON.parse(el.getAttribute(PROMOTION_ATTRIBUTE));
        } catch (error) {
            return null;
        }
        if (!data || typeof data !== 'object') {
            return null;
        }

        const promotion = {};
        PROMOTION_FIELDS.forEach((field) => {
            if (typeof data[field] === 'string' && data[field] !== '') {
                promotion[field] = data[field];
            }
        });

        return promotion.promotion_id === undefined && promotion.promotion_name === undefined ? null : promotion;
    }
}
