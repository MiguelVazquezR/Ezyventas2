import ConfirmationEventBus from 'primevue/confirmationeventbus';
import { PrimeVueConfirmSymbol } from 'primevue/useconfirm';

/**
 * Every confirmation in the app is destructive or, at least, irreversible from
 * the user's point of view, so the accept button is always the red one and the
 * cancel button steps back to the neutral gray. A screen can still override
 * either set of props when it needs a different label or icon.
 */
export const CONFIRM_ACCEPT_PROPS = Object.freeze({ severity: 'danger' });
export const CONFIRM_REJECT_PROPS = Object.freeze({ severity: 'secondary' });

/**
 * Merges the shared button defaults under the options of each call, so callers
 * keep the last word on labels, icons and severities.
 */
const withButtonDefaults = (options = {}) => ({
    ...options,
    acceptProps: { ...CONFIRM_ACCEPT_PROPS, ...options.acceptProps },
    rejectProps: { ...CONFIRM_REJECT_PROPS, ...options.rejectProps },
});

const confirmation = {
    require: (options) => ConfirmationEventBus.emit('confirm', withButtonDefaults(options)),
    close: () => ConfirmationEventBus.emit('close'),
};

/**
 * Drop-in replacement for primevue/confirmationservice that applies the button
 * defaults above to every ConfirmDialog and ConfirmPopup of the project.
 */
const ConfirmationPlugin = {
    install(app) {
        app.config.globalProperties.$confirm = confirmation;
        app.provide(PrimeVueConfirmSymbol, confirmation);
    },
};

export default ConfirmationPlugin;
