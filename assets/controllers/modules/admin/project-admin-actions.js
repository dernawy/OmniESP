/**
 * Initializes confirmation prompts for destructive project administration
 * actions.
 *
 * Forms without a confirmation message are submitted normally.
 *
 * @returns {void}
 */
function initializeProjectAdminConfirmations() {

    const forms = document.querySelectorAll('[data-project-confirm]');

    forms.forEach((form) => {

        form.addEventListener('submit', (event) => {

            const message = form.dataset.projectConfirm;

            if (!message) {
                return;
            }

            if (!window.confirm(message)) {
                event.preventDefault();
            }
        });
    });
}

document.addEventListener('DOMContentLoaded', initializeProjectAdminConfirmations);
