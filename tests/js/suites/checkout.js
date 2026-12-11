const { loadPlugin, instantiate, fixture, wait } = require('../harness');
const { check, section, sequence, eventsNamed } = require('../support/check');

const FINISH_URL = 'https://shop.example/checkout/finish';
const CONFIRM_URL = 'https://shop.example/checkout/confirm';
const CONFIRM_PAGE = '<!doctype html><html><body><form id="confirmOrderForm" action="/checkout/order"></form></body></html>';
const BEGIN_CHECKOUT = {
    event: 'begin_checkout',
    _once: 'begin_checkout',
    ecommerce: { currency: 'EUR', value: 10, items: [{ item_id: 'SW-1', price: 10, quantity: 1 }] },
};
const ADD_PAYMENT_INFO = {
    event: 'add_payment_info',
    _once: 'add_payment_info',
    ecommerce: { currency: 'EUR', value: 10, payment_type: 'Invoice', items: [{ item_id: 'SW-1', price: 10, quantity: 1 }] },
};

function withAnalytics(html, url) {
    const ctx = loadPlugin(html, url);
    ctx.window.document.cookie = 's4gtm-analytics=1; path=/';
    return ctx;
}

function requestsTo(ctx, fragment) {
    return ctx.fetches.filter((request) => request.url.indexOf(fragment) !== -1);
}

async function orderingTests() {
    section('Reihenfolge im dataLayer');

    const ctx = withAnalytics(fixture('finish.html'), FINISH_URL);
    ctx.window.document.cookie = 's4gtm-marketing=1; path=/';
    ctx.window.__s4gtmUserData = {
        user: { customerGroup: 'Standard', userId: 'abc' },
        enhancedConversion: { sha256_email_address: 'deadbeef' },
    };
    instantiate(ctx);
    await wait(150);

    const order = sequence(ctx.pushes);
    const userIdx = order.findIndex((o) => o.indexOf('user') !== -1);
    const ecIdx = order.findIndex((o) => o.indexOf('enhancedConversion') !== -1);
    const purchaseIdx = order.indexOf('event:purchase');

    check('purchase-Event landet im dataLayer', purchaseIdx !== -1, JSON.stringify(order));
    check('user-Daten stehen vor dem purchase-Event',
        userIdx !== -1 && userIdx < purchaseIdx, JSON.stringify(order));
    check('enhancedConversion steht vor dem purchase-Event',
        ecIdx !== -1 && ecIdx < purchaseIdx, JSON.stringify(order));
}

async function userDataTests() {
    section('User-Data-Endpunkt');

    const ctx = withAnalytics(fixture('finish.html'), FINISH_URL);
    instantiate(ctx, { userDataUrl: null });
    await wait(60);

    check('ohne Endpunkt feuert purchase sofort',
        eventsNamed(ctx.pushes, 'purchase').length === 1, JSON.stringify(sequence(ctx.pushes)));
    check('ohne Endpunkt wird nicht angefragt', requestsTo(ctx, 'user-data').length === 0);

    const slow = withAnalytics(fixture('finish.html'), FINISH_URL);
    slow.window.fetch = () => new Promise(() => {});
    instantiate(slow);
    await wait(60);
    check('haengender Request haelt die Events zunaechst zurueck',
        eventsNamed(slow.pushes, 'purchase').length === 0);
    await wait(1700);
    check('nach dem Timeout feuert purchase trotzdem',
        eventsNamed(slow.pushes, 'purchase').length === 1, JSON.stringify(sequence(slow.pushes)));
}

async function purchaseTests() {
    section('Bestellabschluss');

    const ctx = withAnalytics(fixture('finish.html'), FINISH_URL);
    ctx.window.google_tag_manager = {};
    instantiate(ctx, { userDataUrl: null });
    await wait(60);

    const confirmations = requestsTo(ctx, 'purchase-tracked');
    check('gemeldeter Kauf wird dem Shop bestaetigt',
        confirmations.length === 1 && confirmations[0].opts.method === 'POST',
        JSON.stringify(ctx.fetches.map((request) => request.url)));

    const before = ctx.pushes.length;
    instantiate(ctx, { userDataUrl: null });
    await wait(60);
    check('Neuladen der Abschlussseite meldet den Kauf nicht doppelt',
        eventsNamed(ctx.pushes.slice(before), 'purchase').length === 0,
        JSON.stringify(sequence(ctx.pushes.slice(before))));

    const blocked = withAnalytics(fixture('finish.html'), FINISH_URL);
    instantiate(blocked, { userDataUrl: null });
    await wait(60);
    check('ohne laufenden Container keine Bestaetigung', requestsTo(blocked, 'purchase-tracked').length === 0);
}

async function funnelTests() {
    section('Checkout-Schritte');

    const ctx = withAnalytics(CONFIRM_PAGE, CONFIRM_URL);
    const config = { events: [BEGIN_CHECKOUT], orderSubmitEvents: [ADD_PAYMENT_INFO], userDataUrl: null };
    instantiate(ctx, config);
    await wait(50);

    const started = eventsNamed(ctx.pushes, 'begin_checkout');
    check('begin_checkout beim ersten Aufruf', started.length === 1, JSON.stringify(sequence(ctx.pushes)));
    check('interner Schluessel landet nicht im dataLayer',
        started.length === 1 && !('_once' in started[0]), JSON.stringify(started));
    check('add_payment_info feuert nicht beim Laden', eventsNamed(ctx.pushes, 'add_payment_info').length === 0);

    let before = ctx.pushes.length;
    instantiate(ctx, config);
    await wait(50);
    check('erneutes Laden der Seite wiederholt begin_checkout nicht',
        eventsNamed(ctx.pushes.slice(before), 'begin_checkout').length === 0,
        JSON.stringify(sequence(ctx.pushes.slice(before))));

    before = ctx.pushes.length;
    ctx.window.document.getElementById('confirmOrderForm')
        .dispatchEvent(new ctx.window.Event('submit', { bubbles: true, cancelable: true }));
    await wait(20);
    const paid = eventsNamed(ctx.pushes.slice(before), 'add_payment_info');
    check('add_payment_info beim Absenden der Bestellung',
        paid.length === 1 && paid[0].ecommerce.payment_type === 'Invoice',
        JSON.stringify(sequence(ctx.pushes.slice(before))));
}

async function pendingEventTests() {
    section('Vorgemerkte Events');

    const viaCookie = withAnalytics(fixture('finish.html'), 'https://shop.example/');
    viaCookie.window.document.cookie = 's4gtm-pending=1; path=/';
    instantiate(viaCookie, { hasPendingEvents: false, events: [], userDataUrl: null });
    await wait(80);
    check('Cookie loest den Abruf aus, auch wenn das HTML aus dem Cache kommt',
        requestsTo(viaCookie, 'pending-events').length === 1,
        JSON.stringify(viaCookie.fetches.map((request) => request.url)));

    const neither = withAnalytics(fixture('finish.html'), 'https://shop.example/');
    instantiate(neither, { hasPendingEvents: false, events: [], userDataUrl: null });
    await wait(80);
    check('ohne Flag und ohne Cookie kein Abruf', requestsTo(neither, 'pending-events').length === 0);
}

module.exports = async function checkoutSuite() {
    await orderingTests();
    await userDataTests();
    await purchaseTests();
    await funnelTests();
    await pendingEventTests();
};
