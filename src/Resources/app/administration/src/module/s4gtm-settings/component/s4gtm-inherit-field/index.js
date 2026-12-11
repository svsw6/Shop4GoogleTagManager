import template from './s4gtm-inherit-field.html.twig';

const { Component } = Shopware;

Component.register('s4gtm-inherit-field', {
    template,

    props: {
        value: {
            type: [String, Number],
            required: false,
            default: null,
        },
        inheritedValue: {
            type: [String, Number],
            required: false,
            default: null,
        },
        hasParent: {
            type: Boolean,
            required: false,
            default: false,
        },
        type: {
            type: String,
            required: false,
            default: 'text',
        },
        label: {
            type: String,
            required: false,
            default: '',
        },
        helpText: {
            type: String,
            required: false,
            default: '',
        },
        placeholder: {
            type: String,
            required: false,
            default: '',
        },
        options: {
            type: Array,
            required: false,
            default: () => [],
        },
        error: {
            type: Object,
            required: false,
            default: null,
        },
        min: {
            type: Number,
            required: false,
            default: undefined,
        },
        max: {
            type: Number,
            required: false,
            default: undefined,
        },
        step: {
            type: Number,
            required: false,
            default: 1,
        },
    },

    emits: ['update:value'],
});
