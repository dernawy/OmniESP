for (const container of document.querySelectorAll('[data-build-flag-selector]')) {

    const configuration = container.closest('[data-platform-board-selector]');
    const search = container.querySelector('[data-build-flag-search]');
    const options = container.querySelector('[data-build-flag-options]');
    const status = container.querySelector('[data-build-flag-status]');

    if (!configuration || !search || !options || !status) {
        continue;
    }

    let catalog = [];
    let selectedBoard = null;
    const selectedIds = new Set();

    try {
        catalog = JSON.parse(configuration.dataset.buildFlagCatalog || '[]');

        if (!Array.isArray(catalog)) {
            throw new Error('Invalid build flag catalogue.');
        }
    } catch {
        status.textContent = 'The build flag catalogue could not be loaded.';
        status.setAttribute('role', 'alert');
        continue;
    }

    const categories = [
        ['networking', 'Networking'],
        ['memory_psram', 'Memory and PSRAM'],
        ['performance', 'Performance'],
        ['debugging', 'Debugging and diagnostics'],
        ['esp32_arduino', 'ESP32 / Arduino configuration'],
    ];

    function getBoardMcu() {
        const mcu = selectedBoard?.metadata?.build?.mcu;

        return typeof mcu === 'string' ? mcu.trim().toLowerCase() : null;
    }

    function isCompatible(flag) {
        const families = Array.isArray(flag.chipFamilies)
            ? flag.chipFamilies
            : [];

        if (families.length === 0) {
            return true;
        }

        const mcu = getBoardMcu();

        return mcu !== null && families.includes(mcu);
    }

    function createElement(tag, className, text) {
        const element = document.createElement(tag);

        if (className) {
            element.className = className;
        }

        if (typeof text === 'string') {
            element.textContent = text;
        }

        return element;
    }

    function render() {
        const term = search.value.trim().toLocaleLowerCase();

        options.replaceChildren();

        let visibleCount = 0;
        let incompatibleSelectedCount = 0;

        for (const [categoryId, categoryLabel] of categories) {

            const categoryFlags = catalog.filter(
                (flag) => flag && flag.category === categoryId,
            );

            if (categoryFlags.length === 0) {
                continue;
            }

            const section = createElement('section', 'firmware-build-flags__category');
            section.appendChild(createElement('h6', '', categoryLabel));

            for (const flag of categoryFlags) {

                const compatible = isCompatible(flag);
                const managed = flag.managed === true || flag.selectable !== true;

                if (!compatible && selectedIds.has(flag.id)) {
                    selectedIds.delete(flag.id);
                    incompatibleSelectedCount++;
                }

                const label = createElement('label', 'firmware-build-flags__option');

                const searchable = [
                    flag.label,
                    flag.description,
                    flag.compatibility,
                    flag.id,
                    categoryLabel,
                ].filter(Boolean).join(' ').toLocaleLowerCase();

                const matchesSearch = searchable.includes(term);
                label.hidden = !matchesSearch;

                const checkbox = document.createElement('input');

                checkbox.type = 'checkbox';
                checkbox.name = 'build_flags[]';
                checkbox.value = flag.id;
                checkbox.checked = selectedIds.has(flag.id);
                checkbox.disabled = managed || !compatible;

                checkbox.addEventListener('change', () => {

                    if (checkbox.checked) {

                        if (flag.conflictGroup) {

                            for (const other of catalog) {

                                if (other.id !== flag.id && other.conflictGroup === flag.conflictGroup) {
                                    selectedIds.delete(other.id);
                                }
                            }
                        }

                        selectedIds.add(flag.id);
                    }
                    else
                    {
                        selectedIds.delete(flag.id);
                    }

                    render();
                });

                label.appendChild(checkbox);

                const content = createElement('span', 'firmware-build-flags__content');
                content.appendChild(createElement('strong', '', flag.label));
                content.appendChild(createElement('span', 'firmware-build-flags__description', flag.description));

                let compatibilityText = flag.compatibility || '';

                if (managed) {
                    compatibilityText += ' This option is managed automatically by OmniESP.';
                }
                else if (!compatible) {
                    compatibilityText += ' Not compatible with the selected board.';
                }

                content.appendChild(createElement('small', 'firmware-build-flags__compatibility', compatibilityText,));

                label.appendChild(content);
                section.appendChild(label);

                if (matchesSearch) {
                    visibleCount++;
                }
            }

            section.hidden = !categoryFlags.some((flag) => {
                const searchable = [
                    flag.label,
                    flag.description,
                    flag.compatibility,
                    flag.id,
                    categoryLabel,
                ].filter(Boolean).join(' ').toLocaleLowerCase();

                return searchable.includes(term);
            });

            options.appendChild(section);
        }



        if (visibleCount === 0) {
            options.appendChild(createElement(
                'p',
                '',
                'No build flags match the current search.',
            ));
        }

        const selectedCount = selectedIds.size;

        let message = `${selectedCount} build flag(s) selected.`;

        if (!getBoardMcu()) {
            message += ' Select a board to enable board-specific options.';
        }

        if (incompatibleSelectedCount > 0) {
            message += ` ${incompatibleSelectedCount} incompatible selection(s) were cleared.`;
        }

        status.textContent = message;
        status.setAttribute('role', 'status');
    }

    search.addEventListener('input', render);

    configuration.addEventListener('firmware:board-selected', (event) => {
        selectedBoard = event.detail?.board ?? null;
        render();
    });

    render();

    const customFlagsContainer = container.querySelector('[data-custom-build-flags]');
    const customFlagRows = customFlagsContainer?.querySelector('[data-custom-build-flag-rows]');
    const customFlagTemplate = customFlagsContainer?.querySelector('template[data-custom-build-flag-template]');
    const customFlagAdd = customFlagsContainer?.querySelector('[data-custom-build-flag-add]');
    const customFlagStatus = customFlagsContainer?.querySelector('[data-custom-build-flag-status]');

    if (customFlagsContainer && customFlagRows && customFlagTemplate && customFlagAdd && customFlagStatus) {
        const maximumCustomFlags = 20;

        function updateCustomFlagRows() {
            const rows = [...customFlagRows.querySelectorAll('.firmware-custom-build-flags__row')];

            rows.forEach((row, index) => {
                const name = row.querySelector('[data-custom-flag-name]');
                const mode = row.querySelector('[data-custom-flag-value-mode]');
                const value = row.querySelector('[data-custom-flag-value]');

                name.name = `custom_build_flags[${index}][name]`;
                mode.name = `custom_build_flags[${index}][has_value]`;
                value.name = `custom_build_flags[${index}][value]`;

                value.disabled = mode.value !== '1';
            });

            customFlagAdd.disabled = rows.length >= maximumCustomFlags;
            customFlagStatus.textContent = `${rows.length} of ${maximumCustomFlags} custom flag(s) added.`;
        }

        customFlagAdd.addEventListener('click', () => {
            if (customFlagRows.children.length >= maximumCustomFlags) {
                return;
            }

            const fragment = customFlagTemplate.content.cloneNode(true);
            const row = fragment.querySelector('.firmware-custom-build-flags__row');
            const mode = row.querySelector('[data-custom-flag-value-mode]');
            const value = row.querySelector('[data-custom-flag-value]');

            mode.addEventListener('change', () => {
                value.disabled = mode.value !== '1';
            });

            row.querySelector('[data-custom-flag-remove]').addEventListener('click', () => {
                row.remove();
                updateCustomFlagRows();
            });

            customFlagRows.appendChild(fragment);
            updateCustomFlagRows();
            row.querySelector('[data-custom-flag-name]').focus();
        });
    }
}
