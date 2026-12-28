export const CONTAINER_ID_PATTERN = /^GTM-[A-Z0-9]{1,20}$/;
export const SERVER_CONTAINER_URL_PATTERN = /^https:\/\/[A-Za-z0-9-]+(\.[A-Za-z0-9-]+)+(:\d{1,5})?(\/[A-Za-z0-9._~-]+)*$/;
export const MEASUREMENT_ID_PATTERN = /^G-[A-Z0-9]{4,20}$/;
export const API_SECRET_PATTERN = /^[A-Za-z0-9_-]{8,64}$/;

export const EVENTS = [
    'view_item',
    'view_item_list',
    'select_item',
    'search',
    'add_to_cart',
    'remove_from_cart',
    'view_cart',
    'add_to_wishlist',
    'begin_checkout',
    'add_shipping_info',
    'add_payment_info',
    'purchase',
    'login',
    'logout',
    'sign_up',
    'view_promotion',
    'select_promotion',
    'share',
];

export const SETTINGS_CARDS = [
    {
        name: 'base',
        fields: [
            { key: 'containerId', type: 'text', placeholder: 'GTM-XXXXXXX', pattern: CONTAINER_ID_PATTERN },
            { key: 'serverContainerUrl', type: 'text', placeholder: 'https://gtm.example.com', pattern: SERVER_CONTAINER_URL_PATTERN },
            {
                key: 'tagPosition',
                type: 'select',
                options: [
                    { value: 'head', snippet: 'tagPositionHead' },
                    { value: 'body', snippet: 'tagPositionBody' },
                ],
            },
            { key: 'active', type: 'switch' },
            { key: 'debug', type: 'switch' },
        ],
        banners: [
            { snippet: 'notOperational', variant: 'critical', when: 'notOperational' },
        ],
    },
    {
        name: 'consent',
        fields: [
            {
                key: 'consentSource',
                type: 'select',
                options: [
                    { value: 'shopware', snippet: 'consentSourceShopware' },
                    { value: 'cmp', snippet: 'consentSourceCmp' },
                    { value: 'none', snippet: 'consentSourceNone' },
                ],
            },
            { key: 'consentCookieLifetime', type: 'number', min: 1, max: 395, step: 30, when: 'consentManaged' },
            { key: 'consentMode', type: 'switch', when: 'externalCmpActive' },
            { key: 'advancedConsentMode', type: 'switch', when: 'consentManaged' },
            { key: 'consentWaitForUpdate', type: 'number', min: 0, max: 10000, step: 100, when: 'advancedConsentActive' },
        ],
        banners: [
            { snippet: 'requireConsentWarning', variant: 'critical', when: 'consentUnmanaged' },
            { snippet: 'advancedConsentWarning', variant: 'attention', when: 'advancedConsentActive' },
            { snippet: 'externalCmpBridgeWarning', variant: 'attention', when: 'externalCmpActive' },
        ],
    },
    {
        name: 'advanced',
        fields: [
            { key: 'dataLayerEnabled', type: 'switch', snippet: 'dataLayer' },
            { key: 'remarketing', type: 'switch' },
            { key: 'userIdTracking', type: 'switch' },
            { key: 'customerTracking', type: 'switch' },
            { key: 'anonymizeSearchTerm', type: 'switch' },
            {
                key: 'enhancedConversions',
                type: 'select',
                options: [
                    { value: 'off', snippet: 'enhancedConversionsOff' },
                    { value: 'email', snippet: 'enhancedConversionsEmail' },
                    { value: 'full', snippet: 'enhancedConversionsFull' },
                ],
            },
        ],
        banners: [
            { snippet: 'enhancedConversionsWarning', variant: 'attention', when: 'enhancedConversionsActive' },
        ],
    },
    {
        name: 'server',
        fields: [
            { key: 'measurementId', type: 'text', placeholder: 'G-XXXXXXXXXX', pattern: MEASUREMENT_ID_PATTERN },
            { key: 'apiSecret', type: 'password', pattern: API_SECRET_PATTERN },
            { key: 'serverSidePurchase', type: 'switch' },
            { key: 'trackRefunds', type: 'switch' },
        ],
        banners: [
            { snippet: 'missingMeasurementId', variant: 'attention', when: 'serverMeasurementIdMissing' },
            { snippet: 'missingApiSecret', variant: 'attention', when: 'serverApiSecretMissing' },
        ],
    },
    {
        name: 'forms',
        fields: [
            { key: 'trackContactForm', type: 'switch', snippet: 'contactForm' },
            { key: 'trackNewsletter', type: 'switch', snippet: 'newsletter' },
            { key: 'trackCustomForms', type: 'switch', snippet: 'customForms' },
        ],
        banners: [],
    },
    {
        name: 'events',
        when: 'dataLayerActive',
        fields: EVENTS.map((event) => ({ key: `std.${event}`, type: 'switch', snippet: event })),
        banners: [],
    },
];
