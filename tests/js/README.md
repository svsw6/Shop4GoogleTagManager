# Storefront-Tests

jsdom-Integrationstests gegen das **gebaute** Bundle
(`src/Resources/app/storefront/dist/.../shop4-google-tag-manager.js`) und gegen echtes
Shop-Markup. Geprüft wird damit das Artefakt, das im Shop ausgeliefert wird.

```bash
cd tests/js
npm install
npm test
```

Vorher muss `bin/build-storefront.sh` gelaufen sein, sonst fehlt das Bundle.

## Nach jedem Build: stempeln

`npm test` vergleicht zuerst eine Prüfsumme der Storefront-Quellen mit `bundle.sha256`. Passt
sie nicht, bricht der Lauf ab, sonst würden die Tests unbemerkt gegen veralteten Code laufen.
Nach dem Build und dem Zurückholen des `dist/`-Bundles gehört deshalb dazu:

```bash
npm run stamp
```

## Aufbau

- `storefront.test.js` startet die Suites nacheinander.
- `suites/` enthält je Thema eine Datei: `listing`, `cart`, `engagement`, `checkout`, `consent`.
- `harness.js` lädt das Bundle in jsdom und führt davor das echte Skript aus
  `component/gtm/bootstrap-script.html.twig` aus. So laufen die Tests mit demselben
  Start-Code wie der Shop (Consent-Default, früher Container-Start bei vorhandenem Cookie).
- `support/check.js` zählt und meldet die Ergebnisse.

## Fixtures

Bis auf `wishlist.html` stammen alle aus einem echten Shop.

- `listing.html`: gekürzte Kategorieseite eines Shops, dessen Theme die Produktbox selbst
  aufbaut. Das eigene `<data>`-Element des Plugins fehlt darin, Shopwares
  `data-product-information` ist vorhanden.
- `offcanvas-cart.html`: Offcanvas-Warenkorb als `<template>`, das der Test in den DOM hängt
  und wieder entfernt (Öffnen, Neurendern, Mengenänderung, Schließen).
- `cart-page.html`: Positionsliste der Warenkorbseite mit dem Mengen-Formular.
- `finish.html`: Bestellabschluss mit `purchase`-Event, eingeloggtem Kunden und aktiven
  Enhanced Conversions.
- `wishlist.html`: Merkzettel-Button, Kampagnenbanner und Teilen-Button. Aus dem
  Core-Template `component/product/card/wishlist.html.twig` zusammengesetzt, weil der Testshop
  die Merkzettel-Funktion deaktiviert hat.

## Was nicht abgedeckt ist

Der `IntersectionObserver` ist in jsdom nicht vorhanden und wird im Harness ersetzt. Geprüft
wird also die Verdrahtung von `view_promotion` und der Slider-Listen, nicht der
Sichtbarkeitsschwellwert selbst.
