const { loadPlugin, instantiate, fixture, wait } = require('../harness');
const { check, section, sequence, eventsNamed } = require('../support/check');

function open(fixtureName, url) {
    const ctx = loadPlugin(fixture(fixtureName), url);
    ctx.window.document.cookie = 's4gtm-analytics=1; path=/';
    instantiate(ctx, { events: [], userDataUrl: null });
    return ctx;
}

async function offcanvasCartTests() {
    section('Offcanvas-Warenkorb');

    const ctx = open('offcanvas-cart.html', 'https://shop.example/');
    const { document } = ctx.window;
    await wait(50);

    const template = document.getElementById('offcanvas-cart');
    const openCart = () => document.body.appendChild(template.content.cloneNode(true));
    const closeCart = () => {
        const el = document.querySelector('.offcanvas');
        if (el !== null) {
            el.parentElement.removeChild(el);
        }
    };

    let before = ctx.pushes.length;
    openCart();
    await wait(300);
    const first = eventsNamed(ctx.pushes.slice(before), 'view_cart');
    check('view_cart beim Oeffnen des Offcanvas-Warenkorbs', first.length === 1,
        JSON.stringify(sequence(ctx.pushes.slice(before))));
    if (first.length === 1) {
        check('view_cart traegt Positionen und Wert',
            first[0].ecommerce.items.length > 0 && typeof first[0].ecommerce.value === 'number');
    }

    before = ctx.pushes.length;
    document.querySelector('.s4gtm-offcanvas-cart').setAttribute('data-noise', '1');
    await wait(300);
    check('kein zweites view_cart waehrend der Warenkorb offen bleibt',
        eventsNamed(ctx.pushes.slice(before), 'view_cart').length === 0);

    before = ctx.pushes.length;
    const input = document.querySelector('.js-offcanvas-cart-change-quantity-number');
    input.value = String(parseInt(input.value, 10) + 2);
    input.dispatchEvent(new ctx.window.Event('change', { bubbles: true }));
    await wait(20);
    const added = eventsNamed(ctx.pushes.slice(before), 'add_to_cart');
    check('Mengenaenderung im Offcanvas sendet add_to_cart mit der Differenz',
        added.length === 1 && added[0].ecommerce.items[0].quantity === 2,
        JSON.stringify(sequence(ctx.pushes.slice(before))));

    before = ctx.pushes.length;
    closeCart();
    await wait(300);
    openCart();
    await wait(300);
    check('erneutes Oeffnen feuert wieder view_cart',
        eventsNamed(ctx.pushes.slice(before), 'view_cart').length === 1,
        JSON.stringify(sequence(ctx.pushes.slice(before))));
}

async function cartQuantityTests() {
    section('Mengenaenderung auf der Warenkorbseite');

    const ctx = open('cart-page.html', 'https://shop.example/checkout/cart');
    const { document } = ctx.window;
    await wait(50);

    const form = document.querySelector('form[action*="change-quantity"]');
    const data = document.querySelector('.s4gtm-cart-item-data');
    const input = form === null ? null : form.querySelector('[name="quantity"]');
    check('Mengen-Formular, Mengenfeld und Positionsdaten gefunden', input !== null && data !== null);
    if (input === null || data === null) {
        return;
    }

    const current = JSON.parse(data.getAttribute('data-s4gtm-item')).quantity;
    const submitWith = async (quantity) => {
        const before = ctx.pushes.length;
        input.value = String(quantity);
        form.dispatchEvent(new ctx.window.Event('submit', { bubbles: true, cancelable: true }));
        await wait(20);
        return ctx.pushes.slice(before);
    };

    const added = eventsNamed(await submitWith(current + 3), 'add_to_cart');
    check('Erhoehen sendet add_to_cart mit der Differenz',
        added.length === 1 && added[0].ecommerce.items[0].quantity === 3,
        JSON.stringify(added.map((a) => a.ecommerce.items[0])));

    const removed = eventsNamed(await submitWith(Math.max(0, current - 1)), 'remove_from_cart');
    check('Verringern sendet remove_from_cart mit der Differenz',
        removed.length === 1 && removed[0].ecommerce.items[0].quantity === 1,
        JSON.stringify(removed.map((r) => r.ecommerce.items[0])));

    const unchanged = await submitWith(current);
    check('unveraenderte Menge sendet nichts', unchanged.length === 0, JSON.stringify(sequence(unchanged)));
}

module.exports = async function cartSuite() {
    await offcanvasCartTests();
    await cartQuantityTests();
};
