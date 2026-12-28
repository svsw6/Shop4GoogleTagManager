const { loadPlugin, instantiate, fixture, wait } = require('../harness');
const { check, section, sequence, eventsNamed } = require('../support/check');

const LISTING_URL = 'https://shop.example/Food/Bakery-products/';
const LIST_EVENT = {
    event: 'view_item_list',
    ecommerce: {
        currency: 'EUR',
        item_list_id: 'kategorie-1',
        item_list_name: 'Backwaren',
        items: [],
    },
};
const ANNOTATED_LISTING = `<!doctype html><html><body>
<div class="cms-element-product-listing-wrapper">
    <div class="product-box" data-product-information='{"id":"id-1","name":"Brot","price":3}'><a href="/brot">Brot</a><data class="s4gtm-product-data" hidden data-s4gtm-item='{"item_id":"SW-1","item_name":"Brot","price":3,"quantity":1,"item_category":"Backwaren"}'></data></div>
    <div class="product-box" data-product-information='{"id":"id-2","name":"Kuchen","price":9}'><a href="/kuchen">Kuchen</a><data class="s4gtm-product-data" hidden data-s4gtm-item='{"item_id":"SW-2","item_name":"Kuchen","price":9,"quantity":1,"item_category":"Konditorei"}'></data></div>
</div>
<div class="cms-element-product-slider">
    <div class="cms-element-title-paragraph">Dazu passt</div>
    <div class="product-box" data-product-information='{"id":"id-3","name":"Butter","sku":"SW-3","price":2}'><a href="/butter">Butter</a></div>
    <div class="product-box" data-product-information='{"id":"id-4","name":"Honig","sku":"SW-4","price":6}'><a href="/honig">Honig</a></div>
</div>
</body></html>`;

function click(ctx, element) {
    element.dispatchEvent(new ctx.window.MouseEvent('click', { bubbles: true, cancelable: true }));
}

function openListing(html, overrides = {}) {
    const ctx = loadPlugin(html, LISTING_URL);
    ctx.window.document.cookie = 's4gtm-analytics=1; path=/';
    instantiate(ctx, { events: [LIST_EVENT], listItemCategory: 'Backwaren', userDataUrl: null, ...overrides });
    return ctx;
}

async function coreFallbackTests() {
    section('Listing ohne eigenes data-Element (Theme ersetzt die Produktbox)');

    const ctx = openListing(fixture('listing.html'));
    const { window } = ctx;
    await wait(50);

    check('Fixture enthaelt kein eigenes data-Element',
        window.document.querySelectorAll('.s4gtm-product-data').length === 0);

    const form = window.document.querySelector('form[action*="/checkout/line-item/add"]');
    let before = ctx.pushes.length;
    form.dispatchEvent(new window.Event('submit', { bubbles: true, cancelable: true }));
    await wait(20);

    const added = eventsNamed(ctx.pushes.slice(before), 'add_to_cart');
    check('add_to_cart feuert ueber data-product-information', added.length === 1,
        JSON.stringify(sequence(ctx.pushes.slice(before))));
    if (added.length === 1) {
        const item = added[0].ecommerce.items[0];
        check('Item traegt item_id und numerischen Preis',
            typeof item.item_id === 'string' && item.item_id !== '' && typeof item.price === 'number',
            JSON.stringify(item));
        check('Item ohne eigene Kategorie bekommt die Kategorie des Listings',
            item.item_category === 'Backwaren', JSON.stringify(item));
    }

    const wrapper = window.document.querySelector('.cms-element-product-listing-wrapper');
    before = ctx.pushes.length;
    const box = wrapper.querySelector('[data-product-information]');
    box.parentElement.removeChild(box);
    await wait(300);

    const lists = eventsNamed(ctx.pushes.slice(before), 'view_item_list');
    check('view_item_list nach AJAX-Austausch der Liste', lists.length === 1,
        JSON.stringify(sequence(ctx.pushes.slice(before))));
    if (lists.length === 1) {
        check('nachgetracktes Event traegt Liste und Items',
            lists[0].ecommerce.item_list_id === 'kategorie-1' && lists[0].ecommerce.items.length > 0);
    }

    before = ctx.pushes.length;
    wrapper.setAttribute('data-noise', '1');
    await wait(300);
    check('kein doppeltes view_item_list bei unveraenderter Liste',
        eventsNamed(ctx.pushes.slice(before), 'view_item_list').length === 0);
}

async function selectItemTests() {
    section('select_item und Listen-Zuordnung');

    const ctx = openListing(fixture('listing.html'));
    await wait(50);

    let before = ctx.pushes.length;
    click(ctx, ctx.window.document.querySelector('[data-product-information] a'));
    await wait(20);

    const selected = eventsNamed(ctx.pushes.slice(before), 'select_item');
    check('select_item beim Klick auf die Produktkachel', selected.length === 1,
        JSON.stringify(sequence(ctx.pushes.slice(before))));
    if (selected.length !== 1) {
        return;
    }

    const item = selected[0].ecommerce.items[0];
    check('select_item traegt Liste und Position',
        selected[0].ecommerce.item_list_id === 'kategorie-1' && typeof item.index === 'number',
        JSON.stringify(selected[0].ecommerce));

    before = ctx.pushes.length;
    instantiate(ctx, {
        userDataUrl: null,
        events: [{
            event: 'view_item',
            ecommerce: { currency: 'EUR', value: 1, items: [{ item_id: item.item_id, item_name: 'X', price: 1, quantity: 1 }] },
        }],
    });
    await wait(50);

    const viewed = eventsNamed(ctx.pushes.slice(before), 'view_item');
    check('view_item uebernimmt die Liste des Klicks',
        viewed.length === 1 && viewed[0].ecommerce.item_list_id === 'kategorie-1',
        JSON.stringify(viewed.map((v) => v.ecommerce)));

    before = ctx.pushes.length;
    click(ctx, ctx.window.document.querySelector('form[action*="/checkout/line-item/add"] button'));
    await wait(20);
    check('Warenkorb-Button loest kein select_item aus',
        eventsNamed(ctx.pushes.slice(before), 'select_item').length === 0);
}

async function annotatedSiblingTests() {
    section('Eigenes data-Element in der Produktbox');

    const ctx = openListing(ANNOTATED_LISTING);
    await wait(50);

    const before = ctx.pushes.length;
    click(ctx, ctx.window.document.querySelector('a[href="/kuchen"]'));
    await wait(20);

    const selected = eventsNamed(ctx.pushes.slice(before), 'select_item');
    const item = selected.length === 1 ? selected[0].ecommerce.items[0] : {};
    check('select_item liest das data-Element der angeklickten Kachel',
        item.item_id === 'SW-2' && item.item_category === 'Konditorei', JSON.stringify(item));
    check('Position stammt aus der Liste', item.index === 1, JSON.stringify(item));
}

async function sliderTests() {
    section('Produkt-Slider');

    const ctx = openListing(ANNOTATED_LISTING);
    await wait(50);

    let before = ctx.pushes.length;
    ctx.observed.forEach((observer) => observer.trigger());
    await wait(20);

    const lists = eventsNamed(ctx.pushes.slice(before), 'view_item_list');
    check('view_item_list beim Sichtbarwerden des Sliders', lists.length === 1,
        JSON.stringify(sequence(ctx.pushes.slice(before))));
    if (lists.length === 1) {
        check('Slider-Liste traegt Namen und beide Produkte',
            lists[0].ecommerce.item_list_name === 'Dazu passt'
            && lists[0].ecommerce.item_list_id === 'slider_dazu_passt'
            && lists[0].ecommerce.items.length === 2
            && lists[0].ecommerce.items[0].item_category === undefined,
            JSON.stringify(lists[0].ecommerce));
    }

    before = ctx.pushes.length;
    click(ctx, ctx.window.document.querySelector('a[href="/honig"]'));
    await wait(20);
    const selected = eventsNamed(ctx.pushes.slice(before), 'select_item');
    check('Klick im Slider ordnet die Slider-Liste zu',
        selected.length === 1 && selected[0].ecommerce.item_list_id === 'slider_dazu_passt'
        && selected[0].ecommerce.items[0].index === 1,
        JSON.stringify(selected.map((s) => s.ecommerce)));
}

async function disabledSliderTests() {
    const ctx = openListing(ANNOTATED_LISTING, { clientEvents: { view_item_list: false } });
    await wait(50);

    const before = ctx.pushes.length;
    ctx.observed.forEach((observer) => observer.trigger());
    await wait(20);

    check('ausgeschaltetes view_item_list feuert auch im Slider nicht',
        eventsNamed(ctx.pushes.slice(before), 'view_item_list').length === 0);
}

module.exports = async function listingSuite() {
    await coreFallbackTests();
    await selectItemTests();
    await annotatedSiblingTests();
    await sliderTests();
    await disabledSliderTests();
};
