const { loadPlugin, instantiate, fixture, wait } = require('../harness');
const { check, section, sequence, eventsNamed } = require('../support/check');

module.exports = async function engagementSuite() {
    section('Merkzettel, Promotionen und Teilen');

    const ctx = loadPlugin(fixture('wishlist.html'), 'https://shop.example/produkt');
    const { document } = ctx.window;
    document.cookie = 's4gtm-analytics=1; path=/';
    instantiate(ctx, { events: [], userDataUrl: null });
    await wait(50);

    const clickOn = async (element) => {
        const before = ctx.pushes.length;
        element.dispatchEvent(new ctx.window.MouseEvent('click', { bubbles: true, cancelable: true }));
        await wait(20);
        return ctx.pushes.slice(before);
    };

    const button = document.querySelector('[data-add-to-wishlist]');
    const wished = eventsNamed(await clickOn(button), 'add_to_wishlist');
    check('add_to_wishlist beim Merken traegt das Produkt',
        wished.length === 1 && wished[0].ecommerce.items[0].item_id === 'SW-WISH-1',
        JSON.stringify(wished.map((w) => w.ecommerce)));

    button.classList.remove('product-wishlist-not-added');
    button.classList.add('product-wishlist-added');
    check('Entfernen vom Merkzettel sendet kein Event',
        eventsNamed(await clickOn(button), 'add_to_wishlist').length === 0);

    const before = ctx.pushes.length;
    check('Promotion-Banner wird beobachtet', ctx.observed.length === 1);
    ctx.observed.forEach((observer) => observer.trigger());
    await wait(20);
    const viewed = eventsNamed(ctx.pushes.slice(before), 'view_promotion');
    check('view_promotion beim Sichtbarwerden traegt die Kampagnendaten',
        viewed.length === 1
        && viewed[0].ecommerce.promotion_id === 'SOMMER25'
        && viewed[0].ecommerce.creative_name === 'hero',
        JSON.stringify(sequence(ctx.pushes.slice(before))));

    const promotionClick = await clickOn(document.querySelector('[data-s4gtm-promotion] a'));
    check('select_promotion beim Klick', eventsNamed(promotionClick, 'select_promotion').length === 1,
        JSON.stringify(sequence(promotionClick)));

    const shared = eventsNamed(await clickOn(document.querySelector('[data-s4gtm-share]')), 'share');
    check('share traegt method und item_id',
        shared.length === 1 && shared[0].method === 'whatsapp' && shared[0].item_id === 'SW-WISH-1',
        JSON.stringify(shared));
};
