export default class GtmContainerService {
    isLoaded() {
        return window.s4gtm?.containerLoaded === true;
    }

    load() {
        window.s4gtm?.loadContainer?.();
    }
}
