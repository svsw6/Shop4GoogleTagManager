const ORDER_FORM_ID = 'confirmOrderForm';
const CONTAINER_POLL_INTERVAL = 250;
const CONTAINER_POLL_ATTEMPTS = 20;

export default class GtmCheckoutTracker {
    constructor(context) {
        this._context = context;
    }

    onSubmit(form) {
        if (form.id !== ORDER_FORM_ID) {
            return false;
        }

        (this._context.config.orderSubmitEvents || []).forEach((event) => this._context.push(event));
        return true;
    }

    onPageEventPushed(event) {
        const url = this._context.config.purchaseTrackedUrl;
        if (!url || !(event.ecommerce && event.ecommerce.transaction_id)) {
            return;
        }

        this._whenContainerRuns(() => {
            fetch(url, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                keepalive: true,
            }).catch(() => {});
        });
    }

    _whenContainerRuns(callback, attemptsLeft = CONTAINER_POLL_ATTEMPTS) {
        if (window.google_tag_manager) {
            callback();
            return;
        }
        if (attemptsLeft > 0) {
            window.setTimeout(() => this._whenContainerRuns(callback, attemptsLeft - 1), CONTAINER_POLL_INTERVAL);
        }
    }
}
