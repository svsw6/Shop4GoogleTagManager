# 2.0.1 (28.12.2026)

- Prepared for Shopware 6.8. The versions supported so far keep working.

# 1.2.0 (11.12.2026)

Now requires Shopware 6.7.3 or higher.

## Please check after the update

- The setting "Eager load in checkout" no longer exists. If a visitor has already agreed, the container now starts immediately in the page head on every page.
- The cookie banner entry "Enhanced conversion tracking" is gone. The hashed customer data for Enhanced Conversions now depends on the consent to "Google Ads". The text of this entry then points to the contact data. Please adjust your privacy policy if it names the old entry.
- With the Shopware cookie banner, the plugin always sends the consent signals to Google. The switch for this only appears with an external consent manager.
- `begin_checkout`, `add_shipping_info` and `add_payment_info` are counted less often than before, because they no longer fire every time the order overview is reloaded. The numbers in Google Analytics therefore drop to the correct value.

## New

- Consent now lasts 180 days instead of 30. You can set the duration under "Consent validity (days)".
- If a visitor withdraws consent, the plugin deletes the cookies of Google Analytics and Google Ads.
- Server-side measurement (new card in the settings): if a buyer does not return to the order completion page after paying, the shop reports the purchase to Google Analytics itself after 30 minutes. Refunds and cancellations can be reported as `refund`. This needs the measurement ID and API secret from Google Analytics.
- Search results and product sliders (including cross-selling) now report `view_item_list`.
- `add_to_cart` is now also counted when a product is added to the cart via the product number field, or when several products are added at once.
- Quantity changes in the offcanvas cart are counted as `add_to_cart` or `remove_from_cart`.
- The login page in the checkout counts as `begin_checkout`.
- Enhanced Conversions now also work for guest orders.
- Besides products, other cart items with a price now also count as items, for example bundles.

## Fixed

- Visitors who had already agreed were captured late on every page, because the container waited for the shop JavaScript. Short visits were lost as a result.
- `begin_checkout`, `add_shipping_info` and `add_payment_info` all fired together every time the order overview was opened. `begin_checkout` now fires once per checkout, the other two when the order is submitted, with the chosen shipping and payment method.
- Items in the cart, checkout and purchase had no category, and items in the offcanvas cart had neither brand nor variant.
- With a theme that builds the product box itself, category and variant were missing on clicks and on the cart button in listings. The product data now sits in a place that such themes take over.
- Clicks on a product card and the wishlist on pages with cross-selling were sometimes assigned to the wrong product or not at all.
- A guest order triggered `sign_up`, `login` and, after the purchase, `logout`. Guests no longer count as a login.
- `newsletter_signup` always reported "double-opt-in", even if the shop works without a confirmation email.
- The notice cookie `s4gtm-pending` and the remembered product list were stored even without consent. Both now only happen with consent to statistics.
- Calls to the shop API could create a session although they do not need one.
- With late consent, events could end up before the customer data in the `dataLayer`.
- The position of a product in the list was wrong on the last page of a category.
- The plugin uses the new Shopware interface for cookie entries. The old one is removed with Shopware 6.8.

## Note on revenue

- `value` is the goods total without shipping, less discounts, as the customer sees it in the cart. With gross prices it includes VAT. Nothing has changed here, but it is now stated in the README.

# 1.1.1

- The plugin no longer ships a source map file
- Tested with Shopware 6.7.17

# 1.1.0

## Fixed tracking failures

- `user_id`, customer group and the hashed enhanced conversion data were fetched asynchronously and therefore always landed in the `dataLayer` **after** the page events. GA4 and Ads tags read empty variables when firing, so enhanced conversions effectively never worked. The page events now wait for this data (at most 1.5 seconds, after which they fire without it).
- `Eager load in checkout` set the `consent default` to `denied` **and** `wait_for_update` to `0`, so GTM fired cookielessly right away even though the consent was known server-side. On `no-store` pages (cart, order confirmation, order completion) the purposes already granted now go straight into the default as `granted`, and `wait_for_update` keeps its configured value. On cacheable pages everything stays `denied` so that no one else's consent can be served from the HTTP cache.
- `add_to_cart` from category pages, sliders and search results failed completely as soon as a theme replaced the `component_product_box` block without `{{ parent() }}`. Shopware's own `data-product-information` attribute on the product box is now used as a fallback.
- `view_item_list` only fired on a full page render. Filters, sorting and page changes swap the list via AJAX – those impressions are now tracked client-side.
- The hint flag for queued events (`login`, `logout`, `sign_up`, `newsletter_signup`) lived only in the HTML and could come from the HTTP cache after a logout. It is now also kept in the `s4gtm-pending` cookie.

## Consent

- `ad_user_data` now belongs to the marketing entry of the cookie banner instead of the separate "Enhanced conversion tracking" checkbox. Consent Mode v2 already requires the signal for ordinary Google Ads conversion measurement; previously conversions were lost from visitors who had explicitly agreed to marketing use.
- The banner entry "Enhanced conversion tracking" is now only shown when Enhanced Conversions are actually enabled. Previously it appeared as soon as remarketing was on and thus described a data transmission that never took place.
- The storefront JS no longer re-sets the gate cookies when the Shopware banner manages them anyway. With a partial consent that would have unlocked too much.

## Changed defaults

- "Anonymise search term" is now **off**. A `search` event without `search_term` carries no meaningful information, and the term is only transmitted after statistics consent anyway. Existing installations keep their stored setting.

## Data quality

- `value` of the cart, checkout and purchase events now subtracts the discount line items. Shopware leaves product prices untouched for promotions, so GA4 previously reported inflated revenue for every redeemed voucher.
- **Category path instead of a single category:** `item_category` is now the top level below the sales channel entry point, `item_category2` to `item_category5` the deeper ones – as GA4 expects. For products with only one category nothing changes.

## New events

- **`select_item`** when a product card is clicked – including list id, list name and position.
- **List attribution across the page change:** the clicked list follows the product into `view_item` and `add_to_cart` (`sessionStorage`, 30 minutes, product and list context only). Without that bridge GA4 list reports stay empty.
- **`view_cart` in the offcanvas cart** – for many visitors the only cart view. It fires on opening, not on every re-render. **The number of `view_cart` events rises noticeably**; it can be turned off in the "Events" tab.
- **Cart quantity changes** send the difference as `add_to_cart` or `remove_from_cart`.
- **`add_to_wishlist`** when a product is added to the wishlist.
- **`view_promotion`, `select_promotion` and `share`** via the opt-in attributes `data-s4gtm-promotion` and `data-s4gtm-share`. Shopware has no core equivalent for these – without the attributes in your markup nothing happens.
- The GTM container template now ships tags and triggers for all new events, and for the first time also for `generate_lead` and `form_submit`.

## Server-side tagging

- New field **Server container URL**: `gtm.js` and the `noscript` fallback then load from your own GTM server container instead of `googletagmanager.com`. Only `https` addresses without query parameters are accepted; an invalid entry is discarded and the container loads from Google again. Consent gating is unchanged.

## Quality assurance

- `npm test` uses a checksum to verify that the committed bundle matches the storefront sources – otherwise the tests would run against stale code.
- New script `tests/integration/consent-matrix.sh` checks the consent behaviour against a running shop, among other things that a cacheable page never serves `granted`.
- The configuration defaults parity test now compares the **values** too, not just the keys.

## Other

- The "Tag position" dropdown was missing the actual value: the labels contained `<head>` and `<body>`, and the HTML parser swallowed both tags when rendering the option. Now without angle brackets.
- The `noscript` fallback is rendered again – but only where the container is allowed to load without consent anyway. An iframe cannot be held back depending on consent after the fact.
- The tag position "at the end of the body" is now honoured when the container is loaded after consent as well.
- The `/s4gtm/user-data` endpoint is no longer called when customer tracking, user ID tracking and Enhanced Conversions are all off – the response would be guaranteed empty.
- The plugin configuration can no longer be saved with an invalid container ID, and the admin now points out when the plugin is active but delivers nothing for lack of a valid ID.
- New: jsdom integration tests of the built storefront bundle against real shop markup (`tests/js`), plus a PHPStan configuration (level 5, clean).
- The README still described the old consent model with two switches; it has been rewritten for the actual configuration (consent source).

# 1.0.9

- Fixed inheritance switches in the plugin configuration not showing the inherited default value: a sales-channel switch in the inherited state now correctly reflects the global setting instead of always appearing as off.
