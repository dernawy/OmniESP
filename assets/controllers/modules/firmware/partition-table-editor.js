const PARTITION_TYPES = {
    app: [
        ['factory', 'Factory'],
        ['test', 'Test'],
        ...Array.from({ length: 16 }, (_, index) => [
            `ota_${index}`,
            `OTA ${index}`,
        ]),
    ],
    data: [
        ['nvs', 'NVS'],
        ['ota', 'OTA data'],
        ['phy', 'PHY initialization'],
        ['nvs_keys', 'NVS keys'],
        ['coredump', 'Core dump'],
        ['fat', 'FAT'],
        ['spiffs', 'SPIFFS'],
        ['littlefs', 'LittleFS'],
    ],
};

const PARTITION_SIZE_UNITS = ['B', 'K', 'M'];

function partitionOption(value, label) {
    const option = document.createElement('option');
    option.value = value;
    option.textContent = label;

    return option;
}

function partitionField(tagName, attributes = {}) {
    const element = document.createElement(tagName);

    for (const [name, value] of Object.entries(attributes)) {
        if (name === 'textContent') {
            element.textContent = value;
        } else {
            element.setAttribute(name, value);
        }
    }

    return element;
}

function createPartitionEditorRow(initial = {}, onUpdate = () => {}) {
    const row = document.createElement('tr');
    row.dataset.partitionRow = '';

    const nameCell = document.createElement('td');
    const name = partitionField('input', {
        type: 'text',
        maxlength: '16',

        'aria-label': 'Partition name',
        'data-partition-field': 'name',
        value: initial.name ?? '',
    });
    nameCell.appendChild(name);

    const typeCell = document.createElement('td');
    const type = partitionField('select', {

        'aria-label': 'Partition type',
        'data-partition-field': 'type',
    });
    type.append(
        partitionOption('app', 'app'),
        partitionOption('data', 'data'),
    );
    type.value = initial.type ?? 'data';
    typeCell.appendChild(type);

    const subtypeCell = document.createElement('td');
    const subtype = partitionField('select', {

        'aria-label': 'Partition subtype',
        'data-partition-field': 'subtype',
    });
    subtypeCell.appendChild(subtype);

    const offsetCell = document.createElement('td');
    const offsetMode = partitionField('select', {
        'aria-label': 'Offset mode',
        'data-partition-field': 'offset-mode',
    });
    offsetMode.append(
        partitionOption('auto', 'Automatic'),
        partitionOption('manual', 'Manual'),
    );
    offsetMode.value = initial.offset ? 'manual' : 'auto';

    const offset = partitionField('input', {
        type: 'text',
        maxlength: '16',
        placeholder: 'e.g. 0x9000',
        'aria-label': 'Partition offset',
        'data-partition-field': 'offset',
        value: initial.offset ?? '',
    });
    offset.disabled = offsetMode.value === 'auto';

    offsetCell.append(offsetMode, offset);

    const sizeCell = document.createElement('td');
    const size = partitionField('input', {
        type: 'number',
        min: '1',
        step: '1',
        'aria-label': 'Partition size',
        'data-partition-field': 'size',
        value: initial.size ?? '',
    });

    const sizeUnit = partitionField('select', {
        'aria-label': 'Partition size unit',
        'data-partition-field': 'size-unit',
    });

    for (const unit of PARTITION_SIZE_UNITS) {
        sizeUnit.appendChild(partitionOption(unit, unit));
    }

    sizeUnit.value = initial.sizeUnit ?? 'K';
    sizeCell.append(size, sizeUnit);

    const flagsCell = document.createElement('td');
    const flags = partitionField('input', {
        type: 'text',
        maxlength: '128',
        placeholder: 'e.g. encrypted',
        'aria-label': 'Partition flags',
        'data-partition-field': 'flags',
        value: initial.flags ?? '',
    });
    flagsCell.appendChild(flags);

    const actionsCell = document.createElement('td');
    actionsCell.className = 'firmware-partition-editor__actions';

    const moveUp = partitionField('button', {
        type: 'button',
        'data-partition-action': 'up',
        'aria-label': 'Move partition up',
        textContent: '↑',
    });

    const moveDown = partitionField('button', {
        type: 'button',
        'data-partition-action': 'down',
        'aria-label': 'Move partition down',
        textContent: '↓',
    });

    const remove = partitionField('button', {
        type: 'button',
        'data-partition-action': 'remove',
        'aria-label': 'Remove partition',
        textContent: 'Remove',
    });

    actionsCell.append(moveUp, moveDown, remove);

    row.append(
        nameCell,
        typeCell,
        subtypeCell,
        offsetCell,
        sizeCell,
        flagsCell,
        actionsCell,
    );

    function refreshSubtypes() {
        const previous = subtype.value;
        const choices = PARTITION_TYPES[type.value] ?? [];

        subtype.replaceChildren(
            partitionOption('', 'Select subtype'),
        );

        for (const [value, label] of choices) {
            subtype.appendChild(partitionOption(value, label));
        }

        subtype.value = choices.some(([value]) => value === previous)
            ? previous
            : '';
    }

    type.addEventListener('change', () => {
        refreshSubtypes();
        onUpdate();
    });

    offsetMode.addEventListener('change', () => {
        offset.disabled = offsetMode.value === 'auto';

        if (offset.disabled) {
            offset.value = '';
        }

        onUpdate();
    });

    row.addEventListener('input', onUpdate);
    row.addEventListener('change',onUpdate);

    refreshSubtypes();

    if (initial.subtype) {
        subtype.value = initial.subtype;
    }

    return row;
}

function serializePartitionRows(rows) {

    const lines = [
        '# Name, Type, SubType, Offset, Size, Flags',
    ];

    for (const row of rows) {
        const get = (field) => row.querySelector(
            `[data-partition-field="${field}"]`,
        );

        const name = get('name').value.trim();
        const type = get('type').value;
        const subtype = get('subtype').value;
        const offsetMode = get('offset-mode').value;
        const offset = offsetMode === 'auto'
            ? ''
            : get('offset').value.trim();
        const size = get('size').value.trim();
        const sizeUnit = get('size-unit').value;
        const flags = get('flags').value.trim();

        const normalizedSize = size === ''
            ? ''
            : `${size}${sizeUnit}`;

        lines.push([
            name,
            type,
            subtype,
            offset,
            normalizedSize,
            flags,
        ].join(','));
    }

    return `${lines.join('\n')}\n`;
}

for (const editor of document.querySelectorAll('[data-partition-editor]')) {

    const form = editor.closest('form');
    const rowsContainer = editor.querySelector('[data-partition-rows]');
    const addButton = editor.querySelector('[data-partition-add]');
    const csvInput = editor.querySelector('[data-partition-visual-csv]');
    const status = editor.querySelector('[data-partition-editor-status]');
    const modeSelect = form?.querySelector('[data-partition-mode]');

    if (!form || !rowsContainer || !addButton || !csvInput || !status || !modeSelect) {
        continue;
    }

    function getRows() {
        return Array.from(rowsContainer.querySelectorAll('[data-partition-row]'),);
    }

    function updateNativeValidation() {
        const visualEditorActive = modeSelect.value === 'visual';

        for (const row of getRows()) {
            for (const fieldName of ['name', 'type', 'subtype', 'size']) {
                const field = row.querySelector(`[data-partition-field="${fieldName}"]`,);

                if (field) {
                    field.required = visualEditorActive;
                }
            }
        }
    }

    function updatePartitionEditor() {
        updateNativeValidation();

        const rows = getRows();
        const csv = serializePartitionRows(rows);

        csvInput.value = csv;

        const complete = rows.length > 0 && rows.every((row) => {
            const value = (field) => row.querySelector(`[data-partition-field="${field}"]`,).value.trim();

            const name = value('name');
            const type = value('type');
            const subtype = value('subtype');
            const size = value('size');
            const offsetMode = value('offset-mode');
            const offset = value('offset');

            return (
                /^[a-zA-Z0-9_-]{1,16}$/.test(name)
                && Object.hasOwn(PARTITION_TYPES, type)
                && PARTITION_TYPES[type].some(([candidate]) => candidate === subtype)
                && /^\d+$/.test(size)
                && Number(size) > 0
                && (
                    offsetMode === 'auto'
                    || /^0x[0-9a-fA-F]+$/.test(offset)
                )
            );
        });

        status.textContent = complete
            ? `${rows.length} partition row(s) ready. Full structural validation will be performed by the server in the next validation step.`
            : 'Complete each partition name, type, subtype, size, and any manual offset before submitting.';

        status.setAttribute('role', complete ? 'status' : 'alert');

        csvInput.setCustomValidity(
            modeSelect.value === 'visual' && !complete
                ? 'Complete all visual partition rows before submitting.'
                : '',
        );
    }

    function addRow(initial = {}) {
        rowsContainer.appendChild(
            createPartitionEditorRow(initial, updatePartitionEditor),
        );
        updatePartitionEditor();
    }

    addButton.addEventListener('click', () => {
        addRow();
    });

    rowsContainer.addEventListener('click', (event) => {
        const button = event.target.closest('[data-partition-action]');

        if (!button) {
            return;
        }

        const row = button.closest('[data-partition-row]');

        if (!row) {
            return;
        }

        const action = button.dataset.partitionAction;

        if (action === 'remove') {
            row.remove();
        } else if (action === 'up' && row.previousElementSibling) {
            rowsContainer.insertBefore(row, row.previousElementSibling);
        } else if (action === 'down' && row.nextElementSibling) {
            rowsContainer.insertBefore(row.nextElementSibling, row);
        }

        updatePartitionEditor();
    });

    modeSelect.addEventListener('change', () => {
        updatePartitionEditor();
    });

    form.addEventListener('submit', (event) => {
        if (modeSelect.value !== 'visual') {
            return;
        }

        updatePartitionEditor();

        if (!csvInput.value || csvInput.validationMessage) {
            event.preventDefault();
            status.focus();
        }
    });

    addRow();
}
