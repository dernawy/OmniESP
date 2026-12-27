/**
 * OmniESP hardware component connection form.
 *
 * Manages the dynamic signal collection in the connection form.
 * Symfony generates the collection prototype; this script only clones
 * that prototype and updates its collection index.
 */

/**
 * Creates a signal row from the Symfony-generated prototype.
 *
 * The placeholder "__name__" is replaced with the current collection
 * index so Symfony can correctly map the submitted signal values.
 *
 * @param {HTMLElement} collection The signal collection container.
 * @returns {HTMLElement|null} The newly created row, or null if unavailable.
 */
function createSignalRow(collection) {
    const prototype = collection.dataset.prototype;

    if (!prototype) {
        return null;
    }

    const index = Number.parseInt(collection.dataset.index ?? '0', 10);

    if (!Number.isInteger(index) || index < 0) {
        return null;
    }

    const row = document.createElement('div');
    row.className = 'hardware-admin__collection-item';

    const fieldMarkup = prototype.replaceAll('__name__', String(index));

    row.innerHTML = fieldMarkup;

    const removeButton = document.createElement('button');
    removeButton.type = 'button';
    removeButton.className = 'hardware-admin__button hardware-admin__button--small ' + 'hardware-admin__button--secondary';
    removeButton.dataset.removeSignal = '';
    removeButton.textContent = 'Remove';
    removeButton.setAttribute('aria-label', 'Remove signal');

    row.append(removeButton);

    collection.dataset.index = String(index + 1);

    return row;
}

/**
 * Adds a new signal row to the collection.
 *
 * The new input receives focus so keyboard users can immediately enter
 * the signal name.
 *
 * @param {HTMLElement} collection The signal collection container.
 * @returns {void}
 */
function addSignalRow(collection) {
    const list = collection.querySelector('[data-hardware-signals-list]');

    if (!list) {
        return;
    }

    const row = createSignalRow(collection);

    if (!row) {
        return;
    }

    list.append(row);

    const input = row.querySelector('input');

    if (input instanceof HTMLElement) {
        input.focus();
    }
}

/**
 * Removes the signal row containing the activated remove button.
 *
 * Event delegation allows this handler to work for both existing rows
 * and rows created after the page has loaded.
 *
 * @param {HTMLElement} button The activated remove button.
 * @returns {void}
 */
function removeSignalRow(button) {
    const row = button.closest('.hardware-admin__collection-item');

    if (row) {
        row.remove();
    }
}

/**
 * Initializes the dynamic signal collection controls.
 *
 * If the current page does not contain a signal collection, initialization
 * ends without changing the page.
 *
 * @returns {void}
 */
function initializeHardwareSignalCollection() {
    const collection = document.querySelector('[data-hardware-signals]');

    if (!collection) {
        return;
    }

    collection.addEventListener('click', (event) => {
        const target = event.target;

        if (!(target instanceof Element)) {
            return;
        }

        const addButton = target.closest('[data-add-signal]');

        if (addButton) {
            addSignalRow(collection);
            return;
        }

        const removeButton = target.closest('[data-remove-signal]');

        if (removeButton instanceof HTMLElement) {
            removeSignalRow(removeButton);
        }
    });
}

document.addEventListener(
    'DOMContentLoaded',
    initializeHardwareSignalCollection
);
