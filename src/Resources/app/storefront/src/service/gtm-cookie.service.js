const GRANTED_VALUE = '1';
const SECONDS_PER_DAY = 86400;

export default class GtmCookieService {
    read(name) {
        if (!name) {
            return null;
        }

        const entry = this._entries().find(([key]) => key === name);
        return entry === undefined ? null : entry[1];
    }

    isGranted(name) {
        return this.read(name) === GRANTED_VALUE;
    }

    grant(name, lifetimeDays) {
        this._write(name, GRANTED_VALUE, lifetimeDays * SECONDS_PER_DAY);
    }

    remove(name) {
        this._write(name, '', 0);
    }

    removeMatching(patterns) {
        this._entries()
            .map(([name]) => name)
            .filter((name) => patterns.some((pattern) => pattern.test(name)))
            .forEach((name) => this._removeOnAllDomains(name));
    }

    _entries() {
        return document.cookie.split('; ').filter(Boolean).map((entry) => {
            const separator = entry.indexOf('=');
            return separator === -1 ? [entry, ''] : [entry.substring(0, separator), entry.substring(separator + 1)];
        });
    }

    _write(name, value, maxAge, domain = null) {
        if (!name) {
            return;
        }

        const secure = window.location.protocol === 'https:' ? '; Secure' : '';
        const scope = domain === null ? '' : `; domain=${domain}`;
        document.cookie = `${name}=${value}; path=/; max-age=${maxAge}; SameSite=Lax${secure}${scope}`;
    }

    _removeOnAllDomains(name) {
        this.remove(name);
        this._parentDomains().forEach((domain) => this._write(name, '', 0, domain));
    }

    _parentDomains() {
        const labels = window.location.hostname.split('.');
        const domains = [];
        for (let start = 0; start < labels.length - 1; start += 1) {
            domains.push(`.${labels.slice(start).join('.')}`);
        }
        return domains;
    }
}
