export default class GtmTrackingContext {
    constructor(config, consent, dataLayer, guard) {
        this.config = config;
        this._consent = consent;
        this._dataLayer = dataLayer;
        this._guard = guard;
    }

    isEnabled() {
        return this.config.dataLayerEnabled !== false;
    }

    currency() {
        return this.config.currency || undefined;
    }

    round(value) {
        return Math.round(value * 100) / 100;
    }

    itemsValue(items) {
        return this.round(items.reduce((sum, item) => sum + (item.price || 0) * (item.quantity || 1), 0));
    }

    push(event, onPushed = null) {
        this._consent.onReady(() => {
            const admitted = this._guard.admit(event);
            if (admitted === null) {
                return;
            }

            this._dataLayer.pushEvent(admitted);
            if (onPushed !== null) {
                onPushed(admitted);
            }
        });
    }

    pushStandard(eventName, body) {
        const eventConfig = this._eventConfig(eventName);
        if (eventConfig === null) {
            return;
        }

        this.push({
            event: eventConfig.ga4Event || eventName,
            ...body,
            ...(eventConfig.payload || {}),
        });
    }

    isStandardEventActive(eventName) {
        return this._eventConfig(eventName) !== null;
    }

    _eventConfig(eventName) {
        const eventConfig = (this.config.clientEvents || {})[eventName];
        if (eventConfig === undefined) {
            return { ga4Event: eventName, payload: {} };
        }
        return eventConfig.active === false ? null : eventConfig;
    }
}
