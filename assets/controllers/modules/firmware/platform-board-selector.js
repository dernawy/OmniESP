const REQUEST_FAILURE =
    'The requested PlatformIO information could not be retrieved. Please try again.';

const SELECT_VERSION = 'Select a platform version';
const SELECT_BOARD = 'Select a development board';

const STAGE_MESSAGES = {
    starting: 'Starting PlatformIO catalog retrieval...',
    checking: 'Checking the selected PlatformIO version and catalog cache...',
    downloading: 'Downloading the selected PlatformIO platform package...',
    downloaded: 'Platform package downloaded and exact version verified.',
    retrieving: 'Retrieving compatible board definitions...',
    cached: 'Using the cached board catalog...',
    success: 'Compatible board catalog retrieved successfully.',
    error: 'PlatformIO board catalog retrieval failed.',
};

function setStatus(element, message, isError = false) {
    element.textContent = message;
    element.setAttribute('role', isError ? 'alert' : 'status');
}

function createOption(value, label) {
    const option = document.createElement('option');
    option.value = value;
    option.textContent = label;

    return option;
}

function createProgressId() {
    const bytes = new Uint8Array(16);
    window.crypto.getRandomValues(bytes);

    return Array.from(
        bytes,
        (byte) => byte.toString(16).padStart(2, '0'),
    ).join('');
}

function delay(milliseconds) {
    return new Promise((resolve) => {
        window.setTimeout(resolve, milliseconds);
    });
}

async function fetchJson(url) {
    const response = await fetch(url, {
        method: 'GET',
        credentials: 'same-origin',
        cache: 'no-store',
        headers: {
            Accept: 'application/json',
        },
    });

    let payload;

    try {
        payload = await response.json();
    } catch {
        throw new Error(REQUEST_FAILURE);
    }

    if (!response.ok) {
        throw new Error(
            typeof payload.error === 'string'
                ? payload.error
                : REQUEST_FAILURE,
        );
    }

    return payload;
}

for (const container of document.querySelectorAll('[data-platform-board-selector]',)) {

    const versionsUrl = container.dataset.versionsUrl;
    const boardsUrl = container.dataset.boardsUrl;
    const progressUrlTemplate = container.dataset.progressUrl;


    const versionSelect = container.querySelector(
        '[data-platform-version]',
    );

    const versionIndicator = container.querySelector(
        '[data-version-indicator]',
    );

    const versionStage = container.querySelector(
        '[data-version-stage]',
    );

    const boardSearch = container.querySelector(
        '[data-board-search]',
    );

    const boardSelect = container.querySelector(
        '[data-board-select]',
    );

    const flashCapacitySelect = container.querySelector(
        '[data-flash-capacity]',
    );

    const flashCapacityStatus = container.querySelector(
        '[data-flash-capacity-status]',
    );

    const flashModeSelect = container.querySelector('[data-flash-mode]');
    const flashFrequencySelect = container.querySelector('[data-flash-frequency]');
    const monitorSpeedSelect = container.querySelector('[data-monitor-speed]');

    const boardIndicator = container.querySelector(
        '[data-board-indicator]',
    );

    const boardIndicatorStatus = container.querySelector(
        '[data-board-indicator-status]',
    );

    const status = container.querySelector(
        '[data-selector-status]',
    );

    const firmwareForm = container.closest('form');

    const partitionMode = firmwareForm?.querySelector(
        '[data-partition-mode]',
    );

    const partitionUpload = firmwareForm?.querySelector(
        '[data-partition-upload]',
    );

    const partitionCsv = firmwareForm?.querySelector(
        '[data-partition-csv]',
    );

    const partitionStatus = firmwareForm?.querySelector(
        '[data-partition-status]',
    );

    if (
        !versionsUrl
        || !boardsUrl
        || !progressUrlTemplate
        || !versionSelect
        || !versionIndicator
        || !versionStage
        || !boardSearch
        || !boardSelect
        || !boardIndicator
        || !boardIndicatorStatus
        || !status
        || !partitionMode
        || !partitionUpload
        || !partitionCsv
        || !partitionStatus
        || !flashCapacitySelect
        || !flashModeSelect
        || !flashFrequencySelect
        || !monitorSpeedSelect
        || !flashCapacityStatus
    ) {
        continue;
    }

    let availableBoards = [];
    let boardRequestSequence = 0;

    let partitionAvailability = {};

    function updatePartitionSelection() {
        const availability = partitionAvailability[boardSelect.value] ?? {
            board_default: false,
            huge_app: false,
        };

        const defaultOption = partitionMode.querySelector(
            'option[value="board_default"]',
        );

        const hugeOption = partitionMode.querySelector(
            'option[value="huge_app"]',
        );

        defaultOption.disabled = !availability.board_default;
        hugeOption.disabled = !availability.huge_app;

        if (
            partitionMode.value === 'board_default'
            && !availability.board_default
        ) {
            partitionMode.value = '';
        }

        if (
            partitionMode.value === 'huge_app'
            && !availability.huge_app
        ) {
            partitionMode.value = '';
        }

        if (!partitionMode.value) {
            if (availability.board_default) {
                partitionMode.value = 'board_default';
            } else if (availability.huge_app) {
                partitionMode.value = 'huge_app';
            }
        }

        const customSelected = partitionMode.value === 'custom_csv';

        partitionUpload.hidden = !customSelected;
        partitionCsv.required = customSelected;

        if (!boardSelect.value) {
            partitionStatus.textContent =
                'Select a board to retrieve its partition-table options.';
        } else if (!availability.board_default && !availability.huge_app) {
            partitionStatus.textContent =
                'No framework partition preset was discovered for this board. You can upload a custom CSV.';
        } else {
            partitionStatus.textContent =
                'Partition presets are available for the selected board and platform version.';
        }
    }

    function setVersionIndicator(state, message) {
        versionIndicator.dataset.state = state;
        versionStage.textContent = message;
    }

    function setBoardIndicator(state, message) {
        boardIndicator.dataset.state = state;
        boardIndicatorStatus.textContent = message;
    }

    function resetBoards(message = SELECT_VERSION) {

        availableBoards = [];

        boardSearch.value = '';
        boardSearch.disabled = true;

        boardSelect.replaceChildren(
            createOption('', message),
        );

        boardSelect.disabled = true;

        notifySelectedBoard();

        setBoardIndicator('idle', '');
    }

    function renderBoards(searchTerm = '') {

        const normalizedTerm = searchTerm.trim().toLocaleLowerCase();

        const filteredBoards = availableBoards.filter((board) => {
            const searchableText = [board.id, board.name,].filter(Boolean).join(' ').toLocaleLowerCase();

            return searchableText.includes(normalizedTerm);
        });

        const previousSelection = boardSelect.value;

        boardSelect.replaceChildren(createOption('', SELECT_BOARD),);

        for (const board of filteredBoards) {

            const label = board.name ? `${board.name} (${board.id})` : board.id;

            boardSelect.appendChild(createOption(board.id, label),);
        }

        const selectionStillExists = filteredBoards.some((board) => board.id === previousSelection,);

        boardSelect.value = selectionStillExists ? previousSelection : '';

        if (filteredBoards.length === 0) {
            setStatus(status, 'No boards match the current search.',);
        }
        else
        {
            setStatus(status, `${filteredBoards.length} compatible board(s) available.`,);
        }

        updatePartitionSelection();
        updateFlashCapacityFromSelectedBoard();
        notifySelectedBoard();
    }

    function applyProgressStage(stage) {
        const message = STAGE_MESSAGES[stage];

        if (!message) {
            return;
        }

        if (stage === 'error') {
            setVersionIndicator('error', message);
            setBoardIndicator('error', message);

            return;
        }

        if (
            stage === 'downloaded'
            || stage === 'cached'
            || stage === 'success'
        ) {
            setVersionIndicator('success', message);
            return;
        }

        if (stage === 'retrieving') {
            versionStage.textContent = message;
            return;
        }

        if (
            stage === 'starting'
            || stage === 'checking'
            || stage === 'downloading'
        ) {
            setVersionIndicator('working', message);
        }
    }

    async function pollProgress(progressId, requestSequence, isCancelled,) {

        const progressUrl = progressUrlTemplate.replace(/0{32}$/, progressId,);

        while (requestSequence === boardRequestSequence && !isCancelled()) {

            await delay(400);

            if (requestSequence !== boardRequestSequence || isCancelled()) {
                return;
            }

            try {
                const payload = await fetchJson(progressUrl);

                if (requestSequence !== boardRequestSequence || isCancelled()) {
                    return;
                }

                if (typeof payload.stage === 'string') {
                    applyProgressStage(payload.stage);
                }

                if (payload.terminal === true) {
                    return;
                }
            }
            catch {
                /*
                 * A temporary polling failure must not cancel the
                 * actual board request. The board endpoint remains
                 * authoritative for the final result.
                 */
            }
        }
    }

    function updateFlashCapacityFromSelectedBoard() {
        const selectedBoard = availableBoards.find(
            (board) => board.id === boardSelect.value,
        );

        if (!selectedBoard) {
            flashCapacitySelect.value = '';
            flashCapacitySelect.disabled = true;

            flashCapacityStatus.textContent =
                'Select a board to retrieve its default physical flash capacity.';

            return;
        }

        const flashSize = selectedBoard.metadata?.upload?.flash_size;

        if (typeof flashSize !== 'string') {
            flashCapacitySelect.value = '';
            flashCapacitySelect.disabled = true;

            flashCapacityStatus.textContent =
                'The selected board does not provide a readable default flash capacity.';

            return;
        }

        const match = flashSize.trim().match(/^([0-9]+)\s*(?:MB|M)$/i);

        if (!match) {
            flashCapacitySelect.value = '';
            flashCapacitySelect.disabled = true;

            flashCapacityStatus.textContent =
                'The selected board reports an unsupported flash-capacity format.';

            return;
        }

        const capacity = match[1];
        const supportedCapacities = ['2', '4', '8', '16', '32', '64', '128'];

        if (!supportedCapacities.includes(capacity)) {
            flashCapacitySelect.value = '';
            flashCapacitySelect.disabled = true;

            flashCapacityStatus.textContent =
                'The selected board reports an unsupported default flash capacity.';

            return;
        }

        flashCapacitySelect.disabled = false;
        flashCapacitySelect.value = capacity;

        flashCapacityStatus.textContent =
            `Board default: ${capacity} MB. You can select another supported physical capacity if your board has a custom flash configuration.`;
    }

    function updateBuildSettingsFromSelectedBoard() {
        const selectedBoard = availableBoards.find(
            (board) => board.id === boardSelect.value,
        );

        const build = selectedBoard?.metadata?.build;

        if (!selectedBoard || !build || typeof build !== 'object') {
            flashModeSelect.value = '';
            flashFrequencySelect.value = '';
            monitorSpeedSelect.value = '';

            return;
        }

        const supportedFlashModes = ['qio', 'qout', 'dio', 'dout'];
        const supportedFlashFrequencies = [
            '80000000L',
            '40000000L',
            '26000000L',
            '20000000L',
        ];

        const boardFlashMode = typeof build.flash_mode === 'string'
            ? build.flash_mode.trim().toLowerCase()
            : '';

        const boardFlashFrequency = typeof build.f_flash === 'string'
            ? build.f_flash.trim()
            : '';

        flashModeSelect.value = supportedFlashModes.includes(boardFlashMode)
            ? boardFlashMode
            : '';

        flashFrequencySelect.value = supportedFlashFrequencies.includes(boardFlashFrequency)
            ? boardFlashFrequency
            : '';

        const rawMonitorSpeed =
            selectedBoard.metadata.monitor_speed
            ?? build.monitor_speed
            ?? null;

        const monitorSpeed = typeof rawMonitorSpeed === 'number'
            ? rawMonitorSpeed
            : (
                typeof rawMonitorSpeed === 'string'
                && /^[0-9]+$/.test(rawMonitorSpeed.trim())
                    ? Number(rawMonitorSpeed.trim())
                    : null
            );

        monitorSpeedSelect.value = '';

        if (
            Number.isInteger(monitorSpeed)
            && monitorSpeed >= 300
            && monitorSpeed <= 5000000
        ) {
            const value = String(monitorSpeed);

            let option = Array.from(monitorSpeedSelect.options).find(
                (candidate) => candidate.value === value,
            );

            if (!option) {
                option = createOption(
                    value,
                    `${value} baud (board default)`,
                );

                option.dataset.boardDefault = 'true';
                monitorSpeedSelect.appendChild(option);
            }

            monitorSpeedSelect.value = value;
        }
    }

    function notifySelectedBoard() {

        const board = availableBoards.find((candidate) => candidate.id === boardSelect.value,) ?? null;

        container.dispatchEvent(new CustomEvent('firmware:board-selected', {
            detail: { board },
        }));
    }

    async function loadBoards(platformVersion) {

        const requestSequence = ++boardRequestSequence;

        resetBoards('Loading compatible boards...');

        if (!platformVersion) {
            setVersionIndicator(
                'idle',
                SELECT_VERSION,
            );

            setStatus(status, SELECT_VERSION);

            return;
        }

        const progressId = createProgressId();

        let pollingCancelled = false;

        setVersionIndicator(
            'working',
            STAGE_MESSAGES.starting,
        );

        setBoardIndicator(
            'working',
            'Retrieving compatible boards...',
        );

        setStatus(
            status,
            'Retrieving boards for the selected platform version...',
        );

        const polling = pollProgress(
            progressId,
            requestSequence,
            () => pollingCancelled,
        );

        try {
            const url = new URL(
                boardsUrl,
                window.location.origin,
            );

            url.searchParams.set(
                'platform_version',
                platformVersion,
            );

            url.searchParams.set('framework', 'arduino');
            url.searchParams.set('progress_id', progressId);

            const payload = await fetchJson(url.toString());

            if (requestSequence !== boardRequestSequence) {
                return;
            }

            pollingCancelled = true;

            if (payload.platformVersion !== platformVersion || payload.framework !== 'arduino' || !Array.isArray(payload.boards)) {
                throw new Error('The returned board catalog does not match the selected platform configuration.',);
            }

            if (!payload.partitionAvailability || typeof payload.partitionAvailability !== 'object' || Array.isArray(payload.partitionAvailability)) {
                throw new Error(
                    'The returned partition-table availability data is invalid.',
                );
            }

            partitionAvailability = payload.partitionAvailability;

            availableBoards = payload.boards.filter(
                (board) => (
                    board
                    && typeof board.id === 'string'
                    && /^[a-zA-Z0-9_-]{1,64}$/.test(board.id)
                    && (
                        typeof board.name === 'string'
                        || board.name === null
                        || typeof board.name === 'undefined'
                    )
                ),
            );

            if (availableBoards.length === 0) {
                resetBoards('No compatible boards found.');

                setVersionIndicator(
                    'success',
                    STAGE_MESSAGES.success,
                );

                setBoardIndicator(
                    'success',
                    'Board catalog retrieved, but no Arduino-compatible boards were found.',
                );

                setStatus(
                    status,
                    'No Arduino-compatible boards were found for this platform version.',
                    true,
                );

                return;
            }

            boardSearch.disabled = false;
            boardSelect.disabled = false;

            renderBoards(boardSearch.value);

            setVersionIndicator(
                'success',
                STAGE_MESSAGES.success,
            );

            setBoardIndicator(
                'success',
                `${availableBoards.length} compatible board(s) retrieved.`,
            );
        } catch (error) {
            pollingCancelled = true;

            if (requestSequence !== boardRequestSequence) {
                return;
            }

            resetBoards('Board catalog unavailable');

            setVersionIndicator(
                'error',
                STAGE_MESSAGES.error,
            );

            setBoardIndicator(
                'error',
                'Board catalog retrieval failed.',
            );

            setStatus(
                status,
                error instanceof Error
                    ? error.message
                    : REQUEST_FAILURE,
                true,
            );
        } finally {
            pollingCancelled = true;
            await polling;
        }
    }

    async function loadVersions() {
        versionSelect.disabled = true;

        resetBoards();

        setVersionIndicator(
            'working',
            'Checking available PlatformIO versions...',
        );

        setStatus(
            status,
            'Retrieving available PlatformIO versions...',
        );

        try {
            const payload = await fetchJson(versionsUrl);

            if (!Array.isArray(payload.versions)) {
                throw new Error(
                    'The PlatformIO Registry returned an invalid version list.',
                );
            }

            const versions = [
                ...new Set(
                    payload.versions.filter(
                        (version) => (
                            typeof version === 'string'
                            && /^\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?(?:\+[0-9A-Za-z.-]+)?$/.test(version)
                        ),
                    ),
                ),
            ];

            if (versions.length === 0) {
                throw new Error(
                    'No valid PlatformIO platform versions are currently available.',
                );
            }

            const previousSelection = versionSelect.value;

            versionSelect.replaceChildren(
                createOption('', SELECT_VERSION),
            );

            for (const version of versions) {
                versionSelect.appendChild(
                    createOption(
                        version,
                        `espressif32 ${version}`,
                    ),
                );
            }

            versionSelect.disabled = false;

            const selectedVersion = versions.includes(
                previousSelection,
            )
                ? previousSelection
                : (
                    typeof payload.defaultVersion === 'string'
                    && versions.includes(payload.defaultVersion)
                        ? payload.defaultVersion
                        : ''
                );

            versionSelect.value = selectedVersion;

            if (!selectedVersion) {
                resetBoards();

                setVersionIndicator(
                    'idle',
                    'Select an available PlatformIO version.',
                );

                setStatus(
                    status,
                    'The default platform version is unavailable. Please select an available version.',
                );

                return;
            }

            await loadBoards(selectedVersion);
        } catch (error) {
            versionSelect.replaceChildren(
                createOption('', 'Versions unavailable'),
            );

            versionSelect.disabled = true;

            resetBoards();

            setVersionIndicator(
                'error',
                error instanceof Error
                    ? error.message
                    : REQUEST_FAILURE,
            );

            setStatus(
                status,
                error instanceof Error
                    ? error.message
                    : REQUEST_FAILURE,
                true,
            );
        }
    }

    versionSelect.addEventListener('change', () => {
        boardRequestSequence++;
        boardSearch.value = '';

        loadBoards(versionSelect.value);
    });

    boardSearch.addEventListener('input', () => {
        renderBoards(boardSearch.value);
    });

    boardSelect.addEventListener('change', () => {
        updatePartitionSelection();
        updateFlashCapacityFromSelectedBoard();
        updateBuildSettingsFromSelectedBoard();
        notifySelectedBoard();
    });

    const partitionEditor = container.closest('form')?.querySelector('[data-partition-editor]');

    function updatePartitionModeVisibility() {

        const customSelected = partitionMode.value === 'custom_csv';
        const visualSelected = partitionMode.value === 'visual';

        partitionUpload.hidden = !customSelected;
        partitionCsv.required = customSelected;

        if (partitionEditor) {
            partitionEditor.hidden = !visualSelected;
        }

        if (customSelected) {
            partitionStatus.textContent =
                'Upload a CSV file. Its size, encoding, and checksum will be checked before saving.';
        } else if (visualSelected) {
            partitionStatus.textContent =
                'Design the partition rows in the visual editor. The generated CSV will be stored with this firmware configuration.';
        } else {
            partitionStatus.textContent =
                'The selected partition preset will be retrieved and verified on the server.';
        }
    }

    partitionMode.addEventListener('change', updatePartitionModeVisibility);
    updatePartitionModeVisibility();

    loadVersions();
}
