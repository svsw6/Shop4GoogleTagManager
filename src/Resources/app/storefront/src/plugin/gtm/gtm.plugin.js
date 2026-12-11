import Plugin from 'src/plugin-system/plugin.class';
import GtmDataLayerService from '../../service/gtm-data-layer.service';
import GtmCookieService from '../../service/gtm-cookie.service';
import GtmStorageService from '../../service/gtm-storage.service';
import GtmContainerService from '../../service/gtm-container.service';
import GtmUserDataService from '../../service/gtm-user-data.service';
import GtmConsentService from '../../service/gtm-consent.service';
import GtmEventGuard from '../../service/gtm-event-guard.service';
import GtmPendingEventsService from '../../service/gtm-pending-events.service';
import GtmListAttribution from '../../service/gtm-list-attribution.service';
import GtmItemReader from '../../service/gtm-item-reader.service';
import GtmTrackingContext from '../../service/gtm-tracking-context.service';
import GtmCartTracker from '../../tracker/cart.tracker';
import GtmOffcanvasCartTracker from '../../tracker/offcanvas-cart.tracker';
import GtmCheckoutTracker from '../../tracker/checkout.tracker';
import GtmFormTracker from '../../tracker/form.tracker';
import GtmListingTracker from '../../tracker/listing.tracker';
import GtmSliderTracker from '../../tracker/slider.tracker';
import GtmProductTracker from '../../tracker/product.tracker';
import GtmEngagementTracker from '../../tracker/engagement.tracker';

export default class GtmPlugin extends Plugin {
    init() {
        const config = this._parseConfig();
        if (config === null) {
            return;
        }

        const dataLayer = new GtmDataLayerService(config.debug);
        const cookies = new GtmCookieService();
        const storage = new GtmStorageService();
        const consent = new GtmConsentService(
            config,
            dataLayer,
            new GtmContainerService(),
            new GtmUserDataService(config, dataLayer),
            cookies,
        );

        this._consent = consent;
        this._context = new GtmTrackingContext(config, consent, dataLayer, new GtmEventGuard(storage));
        this._listAttribution = new GtmListAttribution(storage);
        this._pendingEvents = new GtmPendingEventsService(config, cookies, (event) => this._context.push(event));

        consent.init();
        this._exposeConsentBridge(config);

        if (!this._context.isEnabled()) {
            return;
        }

        this._startTrackers();
        consent.onReady(() => this._pushPageEvents(config.events || []));
    }

    _parseConfig() {
        try {
            return JSON.parse(this.el.textContent);
        } catch (error) {
            return null;
        }
    }

    _exposeConsentBridge(config) {
        if (config.externalCmpBridge !== true) {
            return;
        }

        window.s4gtm = window.s4gtm || {};
        window.s4gtm.setConsent = (state) => this._consent.applyExternalConsent(state);
    }

    _startTrackers() {
        const items = new GtmItemReader(this._context.config.listItemCategory);
        const listing = new GtmListingTracker(this._context, items);
        const slider = new GtmSliderTracker(this._context, items);

        this._checkout = new GtmCheckoutTracker(this._context);
        this._trackers = [
            new GtmCartTracker(this._context, items, this._listAttribution),
            new GtmOffcanvasCartTracker(this._context, items),
            this._checkout,
            new GtmFormTracker(this._context, this._pendingEvents),
            new GtmEngagementTracker(this._context),
            new GtmProductTracker(this._context, items, this._listAttribution, this._consent, [listing, slider]),
            listing,
            slider,
        ];

        this._trackers.forEach((tracker) => tracker.start && tracker.start());

        document.addEventListener('submit', (event) => this._onSubmit(event), true);
        document.addEventListener('click', (event) => this._dispatch('onClick', event.target), true);
        document.addEventListener('change', (event) => this._dispatch('onChange', event.target), true);
    }

    _onSubmit(event) {
        if (event.target instanceof HTMLFormElement) {
            this._dispatch('onSubmit', event.target, event.target.getAttribute('action') || '');
        }
    }

    _dispatch(handler, target, ...args) {
        if (!(target instanceof Element)) {
            return;
        }

        this._trackers.some((tracker) => typeof tracker[handler] === 'function' && tracker[handler](target, ...args) === true);
    }

    _pushPageEvents(events) {
        events.forEach((event) => {
            this._listAttribution.enrichSingleItemEvent(event);
            this._context.push(event, (pushed) => this._checkout.onPageEventPushed(pushed));
        });

        this._pendingEvents.pull();
    }
}
