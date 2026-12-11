export default class GtmContainerService {
    constructor() {
        this._loadedWithoutBootstrap = false;
    }

    hasBootstrap() {
        return this._bootstrap() !== null;
    }

    isLoaded() {
        const bootstrap = this._bootstrap();
        return bootstrap === null ? this._loadedWithoutBootstrap : bootstrap.containerLoaded === true;
    }

    load() {
        const bootstrap = this._bootstrap();
        if (bootstrap === null) {
            this._loadedWithoutBootstrap = true;
            return;
        }
        bootstrap.loadContainer();
    }

    _bootstrap() {
        const bootstrap = window.s4gtm;
        return bootstrap && typeof bootstrap.loadContainer === 'function' ? bootstrap : null;
    }
}
