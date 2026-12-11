#!/usr/bin/env bash

set -u

BASE="${BASE:-${1:-http://localhost:8006}}"
HOST="${HOST:-}"
CONSENT_COOKIES='s4gtm-analytics=1; s4gtm-marketing=1'
FAILED=0

curl_page() {
    local path="$1"
    shift
    if [ -n "$HOST" ]; then
        curl -sS -H "Host: ${HOST}" "$@" "${BASE}${path}"
    else
        curl -sS "$@" "${BASE}${path}"
    fi
}

pass() {
    printf 'PASS  %s\n' "$1"
}

fail() {
    FAILED=$((FAILED + 1))
    printf 'FAIL  %s\n' "$1"
    if [ "$#" -gt 1 ]; then
        printf '      erwartet: %s\n      erhalten: %s\n' "$2" "$3"
    fi
}

check() {
    if [ "$2" = "$3" ]; then
        pass "$1"
    else
        fail "$1" "$2" "$3"
    fi
}

check_contains() {
    if printf '%s' "$3" | grep -q "$2"; then
        pass "$1"
    else
        fail "$1" "enthaelt ${2}" '(nicht gefunden)'
    fi
}

check_lacks() {
    if printf '%s' "$3" | grep -q "$2"; then
        fail "$1" "ohne ${2}" '(gefunden)'
    else
        pass "$1"
    fi
}

consent_default() {
    grep -o '"analytics_storage":"[a-z]*"' | head -1 | sed 's/.*:"//;s/"//'
}

bootstrap_script() {
    tr '\n' ' ' | grep -o '<script[^>]*data-s4gtm-bootstrap>.*</script>' | sed 's#</script>.*##'
}

echo "Shop: ${BASE}${HOST:+ (Host: ${HOST})}"
echo

home_anonymous="$(curl_page '/')"
home_consented="$(curl_page '/' -b "$CONSENT_COOKIES")"
cart_anonymous="$(curl_page '/checkout/cart')"
cart_consented="$(curl_page '/checkout/cart' -b "$CONSENT_COOKIES")"

check 'Startseite: consent default denied' 'denied' "$(printf '%s' "$home_anonymous" | consent_default)"
check_lacks 'Startseite: kein fest eingebautes gtm.js' 'src="[^"]*gtm\.js' "$home_anonymous"
check_lacks 'Startseite: kein noscript-Iframe' 'ns\.html' "$home_anonymous"

check 'Startseite mit Consent-Cookie: HTML kennt die Einwilligung nicht (Cache-Schutz)' \
    "$(printf '%s' "$home_anonymous" | bootstrap_script)" "$(printf '%s' "$home_consented" | bootstrap_script)"
check 'Warenkorb mit Consent-Cookie: HTML kennt die Einwilligung nicht' \
    "$(printf '%s' "$cart_anonymous" | bootstrap_script)" "$(printf '%s' "$cart_consented" | bootstrap_script)"
check_lacks 'Warenkorb mit Consent-Cookie: kein "granted" im HTML' '"granted"' \
    "$(printf '%s' "$cart_consented" | bootstrap_script | sed 's/"\(functionality\|security\)_storage":"granted"//g')"

user_data_headers="$(curl_page '/s4gtm/user-data' -D- -o /dev/null -H 'X-Requested-With: XMLHttpRequest')"
check_contains '/s4gtm/user-data ist no-store' 'no-store' "$user_data_headers"
check '/s4gtm/user-data ohne Einwilligung leer' \
    '{"user":{}}' "$(curl_page '/s4gtm/user-data' -H 'X-Requested-With: XMLHttpRequest')"

pending_headers="$(curl_page '/s4gtm/pending-events' -X POST -D- -o /dev/null -H 'X-Requested-With: XMLHttpRequest')"
check_contains '/s4gtm/pending-events ist no-store' 'no-store' "$pending_headers"
check_lacks 'ohne Einwilligung kein s4gtm-Cookie vom Server' 's4gtm-' "$(curl_page '/' -D- -o /dev/null)"

offcanvas="$(curl_page '/cookie/offcanvas')"
check_contains 'Cookie-Banner enthaelt den Analytics-Eintrag' 's4gtm-analytics' "$offcanvas"
check_contains 'Cookie-Banner enthaelt den Marketing-Eintrag' 's4gtm-marketing' "$offcanvas"
check_lacks 'Cookie-Banner ohne eigenen Enhanced-Conversions-Eintrag' 's4gtm-enhanced' "$offcanvas"

echo
if [ "$FAILED" -eq 0 ]; then
    echo 'OK - Consent-Verhalten wie erwartet'
    exit 0
fi
echo "FEHLER - ${FAILED} Pruefung(en) fehlgeschlagen"
exit 1
