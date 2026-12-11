const FORM_PATH = '/form/';
const CONTACT_PATH = '/form/contact';
const NEWSLETTER_PATH = '/form/newsletter';
const CUSTOM_FORM_ATTRIBUTE = 'data-s4gtm-form';

export default class GtmFormTracker {
    constructor(context, pendingEvents) {
        this._context = context;
        this._pendingEvents = pendingEvents;
    }

    onSubmit(form, action) {
        const config = this._context.config;

        if (action.indexOf(NEWSLETTER_PATH) !== -1) {
            if (config.trackNewsletter === true) {
                this._pendingEvents.pullAfterAsyncSubmit();
            }
        } else if (action.indexOf(CONTACT_PATH) !== -1) {
            if (config.trackContactForm === true) {
                this._push('generate_lead', form, 'contact');
            }
        } else if (config.trackCustomForms === true && this._isCustomForm(form, action)) {
            this._push('form_submit', form, this._lastPathSegment(action));
        } else {
            return false;
        }
        return true;
    }

    _isCustomForm(form, action) {
        return form.hasAttribute(CUSTOM_FORM_ATTRIBUTE) || action.indexOf(FORM_PATH) !== -1;
    }

    _push(eventName, form, destination) {
        this._context.push({
            event: eventName,
            form_id: form.getAttribute(CUSTOM_FORM_ATTRIBUTE) || form.getAttribute('id') || form.getAttribute('name') || '',
            form_destination: destination,
        });
    }

    _lastPathSegment(action) {
        const path = action.split('?')[0].replace(/\/+$/, '');
        return path.substring(path.lastIndexOf('/') + 1) || 'form';
    }
}
