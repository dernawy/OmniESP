/**
 * Device administration interactions.
 *
 * Provides confirmation dialogs for destructive device administration
 * actions without using inline JavaScript in Twig templates.
 */

/**
 * Registers confirmation handling for forms marked with data-confirm.
 *
 * Event delegation ensures that dynamically rendered forms are handled
 * without registering individual listeners for every form.
 *
 * @returns {void}
 */
function initializeDeviceAdminConfirmations() {

    document.addEventListener('submit', (event) => {

        const form = event.target;

        if (!(form instanceof HTMLFormElement)) {
            return;
        }

        const confirmationMessage = form.dataset.confirm;

        if (!confirmationMessage) {
            return;
        }

        if (!window.confirm(confirmationMessage)) {
            event.preventDefault();
        }
    });
}

initializeDeviceAdminConfirmations();
