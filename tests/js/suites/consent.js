const { loadPlugin, bootstrap, instantiate, fixture, wait } = require('../harness');
const { check, section, sequence, eventsNamed } = require('../support/check');

const FINISH_URL = 'https://shop.example/checkout/finish';
const EC_PAYLOAD = { user: {}, enhancedConversion: { sha256_email_address: 'deadbeef' } };
const INITIAL_COOKIES = ['s4gtm-analytics=1', 's4gtm-marketing=1', '_ga=GA1.1.1', '_ga_ABC123=GS1.1', '_gcl_au=1.1.1', 'session-=keep'];

function containerScripts(ctx) {
    return Array.from(ctx.window.document.querySelectorAll('script[src*="/gtm.js"]'));
}

function consentCalls(ctx, type) {
    return ctx.pushes.filter((entry) => entry[0] === 'consent' && entry[1] === type);
}

function updateShopwareConsent(ctx, detail) {
    ctx.window.document.dispatchEvent(new ctx.window.CustomEvent('CookieConfiguration_Update', { detail }));
}

function cookieNames(ctx) {
    return ctx.window.document.cookie.split('; ').map((entry) => entry.split('=')[0]);
}

function hasEnhancedConversion(ctx) {
    return ctx.pushes.some((entry) => entry.enhancedConversion !== undefined);
}

async function gatingTests() {
    section('Ohne Einwilligung');

    const ctx = loadPlugin(fixture('finish.html'), FINISH_URL);
    instantiate(ctx);
    await wait(120);

    check('Consent-Default wird gesetzt', consentCalls(ctx, 'default').length === 1, JSON.stringify(sequence(ctx.pushes)));
    check('kein purchase-Event', eventsNamed(ctx.pushes, 'purchase').length === 0, JSON.stringify(sequence(ctx.pushes)));
    check('kein gtm.js', containerScripts(ctx).length === 0);
    check('keine Kundendaten angefragt', ctx.fetches.length === 0, JSON.stringify(ctx.fetches.map((f) => f.url)));

    updateShopwareConsent(ctx, { 's4gtm-analytics': true });
    await wait(120);

    check('nach Einwilligung feuert purchase genau einmal',
        eventsNamed(ctx.pushes, 'purchase').length === 1, JSON.stringify(sequence(ctx.pushes)));
    check('nach Einwilligung wird gtm.js genau einmal eingehaengt', containerScripts(ctx).length === 1);
    check('Consent-Update steht vor dem purchase-Event',
        ctx.pushes.findIndex((entry) => entry[0] === 'consent' && entry[1] === 'update')
        < ctx.pushes.findIndex((entry) => entry.event === 'purchase'),
        JSON.stringify(sequence(ctx.pushes)));
}

async function returningVisitorTests() {
    section('Wiederkehrender Besucher mit Einwilligung');

    const ctx = loadPlugin(fixture('finish.html'), FINISH_URL);
    ctx.window.document.cookie = 's4gtm-analytics=1; path=/';
    bootstrap(ctx);

    check('gtm.js laedt schon im head, bevor das Plugin startet', containerScripts(ctx).length === 1);
    const updates = consentCalls(ctx, 'update');
    check('Consent-Update aus dem Cookie',
        updates.length === 1 && updates[0][2].analytics_storage === 'granted' && updates[0][2].ad_storage === undefined,
        JSON.stringify(updates.map((entry) => entry[2])));

    instantiate(ctx, { userDataUrl: null });
    await wait(60);
    check('Plugin haengt gtm.js kein zweites Mal ein', containerScripts(ctx).length === 1);
    check('Plugin wiederholt das Consent-Update nicht', consentCalls(ctx, 'update').length === 1,
        JSON.stringify(sequence(ctx.pushes)));
    check('purchase feuert', eventsNamed(ctx.pushes, 'purchase').length === 1);

    updateShopwareConsent(ctx, { 's4gtm-analytics': true });
    await wait(20);
    check('unveraenderte Einwilligung wird nicht erneut gemeldet', consentCalls(ctx, 'update').length === 1,
        JSON.stringify(sequence(ctx.pushes)));
}

async function withdrawalTests() {
    section('Widerruf');

    const ctx = loadPlugin(fixture('finish.html'), 'https://shop.example/');
    const { document } = ctx.window;
    INITIAL_COOKIES.forEach((cookie) => {
        document.cookie = `${cookie}; path=/`;
    });
    instantiate(ctx, { events: [], userDataUrl: null });
    await wait(50);

    updateShopwareConsent(ctx, { 's4gtm-analytics': false });
    await wait(20);
    check('Analyse-Widerruf loescht die GA-Cookies',
        cookieNames(ctx).filter((name) => name.indexOf('_ga') === 0).length === 0, JSON.stringify(cookieNames(ctx)));
    check('Werbe-Cookies bleiben beim Analyse-Widerruf', cookieNames(ctx).indexOf('_gcl_au') !== -1);

    updateShopwareConsent(ctx, { 's4gtm-marketing': false });
    await wait(20);
    check('Marketing-Widerruf loescht die Werbe-Cookies', cookieNames(ctx).indexOf('_gcl_au') === -1,
        JSON.stringify(cookieNames(ctx)));
    check('fremde Cookies bleiben unberuehrt', cookieNames(ctx).indexOf('session-') !== -1);
}

async function enhancedConversionTests() {
    section('Enhanced Conversions');

    const marketing = loadPlugin(fixture('finish.html'), FINISH_URL);
    marketing.window.document.cookie = 's4gtm-marketing=1; path=/';
    marketing.window.__s4gtmUserData = EC_PAYLOAD;
    instantiate(marketing);
    await wait(150);
    check('Marketing-Einwilligung uebergibt die gehashten Kundendaten',
        hasEnhancedConversion(marketing), JSON.stringify(sequence(marketing.pushes)));

    const analytics = loadPlugin(fixture('finish.html'), FINISH_URL);
    analytics.window.document.cookie = 's4gtm-analytics=1; path=/';
    analytics.window.__s4gtmUserData = EC_PAYLOAD;
    instantiate(analytics);
    await wait(150);
    check('Analyse-Einwilligung allein uebergibt keine gehashten Kundendaten',
        !hasEnhancedConversion(analytics), JSON.stringify(sequence(analytics.pushes)));

    const guest = loadPlugin(fixture('finish.html'), FINISH_URL);
    guest.window.document.cookie = 's4gtm-marketing=1; path=/';
    instantiate(guest, { loginStatus: 'logged-out', enhancedConversion: { sha256_email_address: 'guest' } });
    await wait(60);
    const order = sequence(guest.pushes);
    check('Gastbestellung: Kundendaten der Abschlussseite stehen vor purchase',
        order.indexOf('enhancedConversion') !== -1
        && order.indexOf('enhancedConversion') < order.indexOf('event:purchase'),
        JSON.stringify(order));
}

async function serverContainerTests() {
    section('Server-Side Tagging');

    const ctx = loadPlugin(fixture('finish.html'), FINISH_URL);
    instantiate(ctx, { userDataUrl: null }, { origin: 'https://gtm.example.com' });
    await wait(50);
    updateShopwareConsent(ctx, { 's4gtm-analytics': true });
    await wait(80);

    const sources = containerScripts(ctx).map((script) => script.src);
    check('gtm.js wird vom eigenen Server-Container geladen',
        sources.length === 1 && sources[0].indexOf('https://gtm.example.com/gtm.js?id=') === 0,
        JSON.stringify(sources));
}

module.exports = async function consentSuite() {
    await gatingTests();
    await returningVisitorTests();
    await withdrawalTests();
    await enhancedConversionTests();
    await serverContainerTests();
};
