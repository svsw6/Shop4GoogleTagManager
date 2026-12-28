import template from './s4gtm-settings.html.twig';
import './s4gtm-settings.scss';
import { SETTINGS_CARDS, EVENTS, CONTAINER_ID_PATTERN, MEASUREMENT_ID_PATTERN, API_SECRET_PATTERN } from '../../constant/settings-cards';

const { Component, Mixin } = Shopware;

const DOMAIN = 'Shop4GoogleTagManager.config';
const PREFIX = `${DOMAIN}.`;
const SNIPPET_ROOT = 's4gtm-settings.card';

Component.register('s4gtm-settings', {
    template,

    inject: ['systemConfigApiService'],

    mixins: [
        Mixin.getByName('notification'),
    ],

    data() {
        return {
            isLoading: false,
            salesChannelId: null,
            globalConfig: this.getDefaults(),
            channelConfig: {},
            showConsentWarningModal: false,
        };
    },

    computed: {
        cards() {
            return SETTINGS_CARDS.filter((card) => card.when === undefined || this.conditions[card.when]);
        },

        hasParent() {
            return this.salesChannelId !== null;
        },

        editConfig() {
            return this.hasParent ? this.channelConfig : this.globalConfig;
        },

        conditions() {
            const serverFeatureActive = this.effective('serverSidePurchase') === true || this.effective('trackRefunds') === true;

            return {
                notOperational: this.effective('active') === true && !CONTAINER_ID_PATTERN.test(this.effective('containerId')),
                dataLayerActive: this.effective('dataLayerEnabled') === true,
                consentManaged: this.effective('consentSource') !== 'none',
                consentUnmanaged: this.effective('consentSource') === 'none',
                externalCmpActive: this.effective('consentSource') === 'cmp',
                advancedConsentActive: this.effective('consentSource') !== 'none' && this.effective('advancedConsentMode') === true,
                enhancedConversionsActive: this.effective('enhancedConversions') !== 'off',
                serverMeasurementIdMissing: serverFeatureActive && !MEASUREMENT_ID_PATTERN.test(this.effective('measurementId')),
                serverApiSecretMissing: serverFeatureActive && !API_SECRET_PATTERN.test(this.effective('apiSecret')),
            };
        },

        hasInvalidField() {
            return this.cards.some((card) => card.fields.some((field) => this.fieldError(card, field) !== null));
        },
    },

    created() {
        this.loadConfig();
    },

    methods: {
        getDefaults() {
            return {
                active: true,
                containerId: '',
                serverContainerUrl: '',
                debug: false,
                tagPosition: 'head',
                consentSource: 'shopware',
                consentMode: true,
                advancedConsentMode: false,
                consentWaitForUpdate: 500,
                consentCookieLifetime: 180,
                dataLayerEnabled: true,
                remarketing: true,
                userIdTracking: false,
                customerTracking: true,
                enhancedConversions: 'off',
                measurementId: '',
                apiSecret: '',
                serverSidePurchase: false,
                trackRefunds: false,
                trackContactForm: false,
                trackNewsletter: true,
                trackCustomForms: false,
                anonymizeSearchTerm: false,
                ...Object.fromEntries(EVENTS.map((event) => [`std.${event}`, true])),
            };
        },

        effective(key) {
            const own = this.channelConfig[key];
            const inherits = this.hasParent && (own === undefined || own === null || own === '');

            return inherits ? this.globalConfig[key] : this.editConfig[key];
        },

        visibleFields(card) {
            return card.fields.filter((field) => field.when === undefined || this.conditions[field.when]);
        },

        visibleBanners(card) {
            return card.banners.filter((banner) => this.conditions[banner.when]);
        },

        snippet(card, name) {
            return this.$t(`${SNIPPET_ROOT}.${card.name}.${name}`);
        },

        fieldLabel(card, field) {
            return this.snippet(card, field.snippet || field.key);
        },

        fieldHelp(card, field) {
            const name = `${field.snippet || field.key}Help`;
            return this.$te(`${SNIPPET_ROOT}.${card.name}.${name}`) ? this.snippet(card, name) : '';
        },

        fieldOptions(card, field) {
            return (field.options || []).map((option) => ({
                value: option.value,
                label: this.snippet(card, option.snippet),
            }));
        },

        fieldError(card, field) {
            const value = this.effective(field.key);
            if (field.pattern === undefined || !value || field.pattern.test(value)) {
                return null;
            }

            return { detail: this.snippet(card, `${field.key}Invalid`) };
        },

        async loadConfig() {
            this.isLoading = true;
            try {
                const global = await this.systemConfigApiService.getValues(DOMAIN, null);
                this.globalConfig = { ...this.getDefaults(), ...this.stripPrefix(global) };

                this.channelConfig = this.hasParent
                    ? this.stripPrefix(await this.systemConfigApiService.getValues(DOMAIN, this.salesChannelId))
                    : {};
            } finally {
                this.isLoading = false;
            }
        },

        stripPrefix(values) {
            const stripped = {};
            Object.keys(values).forEach((fullKey) => {
                stripped[fullKey.replace(PREFIX, '')] = values[fullKey];
            });
            return stripped;
        },

        onSalesChannelChanged(salesChannelId) {
            this.salesChannelId = salesChannelId;
            this.loadConfig();
        },

        onSave() {
            if (this.hasInvalidField) {
                this.createNotificationError({ message: this.$t('s4gtm-settings.general.saveBlocked') });
                return;
            }

            if (this.conditions.consentUnmanaged) {
                this.showConsentWarningModal = true;
                return;
            }
            this.performSave();
        },

        onConfirmSaveWithoutConsent() {
            this.showConsentWarningModal = false;
            this.performSave();
        },

        onConsentModalChange(isOpen) {
            this.showConsentWarningModal = isOpen;
        },

        buildPayload() {
            const payload = {};
            Object.keys(this.getDefaults()).forEach((key) => {
                const value = this.editConfig[key];
                payload[PREFIX + key] = this.hasParent && value === undefined ? null : value;
            });
            return payload;
        },

        async performSave() {
            this.isLoading = true;
            try {
                await this.systemConfigApiService.saveValues(this.buildPayload(), this.salesChannelId);
                this.createNotificationSuccess({ message: this.$t('s4gtm-settings.general.saveSuccess') });
                await this.loadConfig();
            } catch (error) {
                this.createNotificationError({ message: this.$t('s4gtm-settings.general.saveError') });
            } finally {
                this.isLoading = false;
            }
        },
    },
});
