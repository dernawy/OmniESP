const REQUEST_FAILURE = 'The requested PlatformIO information could not be retrieved. Please try again.';

const SELECT_VERSION = 'Select a platform version';
const SELECT_BOARD = 'Select a development board';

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
    }
    catch {
        throw new Error(REQUEST_FAILURE);
    }

    if (!response.ok) {
        throw new Error(typeof payload.error === 'string' ? payload.error : REQUEST_FAILURE);
    }

    return payload;
}

for (const container of document.querySelectorAll('[data-platform-board-selector]')) {

    const versionsUrl = container.dataset.versionsUrl;
    const boardsUrl = container.dataset.boardsUrl;

    const versionSelect = container.querySelector('[data-platform-version]');

    const boardSearch = container.querySelector('[data-board-search]');

    const boardSelect = container.querySelector('[data-board-select]');

    const status = container.querySelector('[data-selector-status]');

    if (!versionsUrl || !boardsUrl || !versionSelect || !boardSearch || !boardSelect || !status) {
        continue;
    }

    let availableBoards = [];
    let boardRequestSequence = 0;

    function resetBoards(message = SELECT_VERSION) {

        availableBoards = [];

        boardSearch.value = '';
        boardSearch.disabled = true;

        boardSelect.replaceChildren(createOption('', message));

        boardSelect.disabled = true;
    }

    function renderBoards(searchTerm = '') {

        const normalizedTerm = searchTerm.trim().toLocaleLowerCase();

        const filteredBoards = availableBoards.filter((board) => {

            const searchableText = [board.id, board.name,].filter(Boolean).join(' ').toLocaleLowerCase();

            return searchableText.includes(normalizedTerm);
        });

        const previousSelection = boardSelect.value;

        boardSelect.replaceChildren(createOption('', SELECT_BOARD));

        for (const board of filteredBoards) {

            const label = board.name ? `${board.name} (${board.id})` : board.id;

            boardSelect.appendChild(createOption(board.id, label));
        }

        const selectionStillExists = filteredBoards.some((board) => board.id === previousSelection);

        boardSelect.value = selectionStillExists ? previousSelection : '';

        if (filteredBoards.length === 0) {
            setStatus(status, 'No boards match the current search.');
        }
        else
        {
            setStatus(status, `${filteredBoards.length} compatible board(s) available.`);
        }
    }

    async function loadBoards(platformVersion) {

        const requestSequence = ++boardRequestSequence;

        resetBoards('Loading compatible boards...');

        if (!platformVersion) {
            setStatus(status, SELECT_VERSION);
            return;
        }

        setStatus(status, 'Retrieving boards for the selected platform version...');

        try {

            const url = new URL(boardsUrl, window.location.origin);

            url.searchParams.set('platform_version', platformVersion);

            url.searchParams.set('framework', 'arduino');

            const payload = await fetchJson(url.toString());

            if (requestSequence !== boardRequestSequence) {
                return;
            }

            if (payload.platformVersion !== platformVersion || payload.framework !== 'arduino' || !Array.isArray(payload.boards)) {
                throw new Error('The returned board catalog does not match the selected platform configuration.');
            }

            availableBoards = payload.boards.filter((board) => (board && typeof board.id === 'string' && /^[a-zA-Z0-9_-]{1,64}$/.test(board.id) && (typeof board.name === 'string' || board.name === null || typeof board.name === 'undefined')));

            if (availableBoards.length === 0) {

                resetBoards('No compatible boards found.');

                setStatus(status, 'No Arduino-compatible boards were found for this platform version.', true);

                return;
            }

            boardSearch.disabled = false;
            boardSelect.disabled = false;

            renderBoards(boardSearch.value);
        }
        catch (error) {

            if (requestSequence !== boardRequestSequence) {
                return;
            }

            resetBoards('Board catalog unavailable');

            setStatus(status, error instanceof Error ? error.message : REQUEST_FAILURE, true);
        }
    }

    async function loadVersions() {

        versionSelect.disabled = true;
        resetBoards();

        setStatus(status, 'Retrieving available PlatformIO versions...');

        try {
            const payload = await fetchJson(versionsUrl);

            if (!Array.isArray(payload.versions)) {
                throw new Error('The PlatformIO Registry returned an invalid version list.');
            }

            const versions = [
                ...new Set(payload.versions.filter((version) => (typeof version === 'string' && /^\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?(?:\+[0-9A-Za-z.-]+)?$/.test(version)))),
            ];

            if (versions.length === 0) {
                throw new Error('No valid PlatformIO platform versions are currently available.');
            }

            const previousSelection = versionSelect.value;

            versionSelect.replaceChildren(createOption('', SELECT_VERSION));

            for (const version of versions) {
                versionSelect.appendChild(createOption(version, `espressif32 ${version}`));
            }

            versionSelect.disabled = false;

            const selectedVersion = versions.includes(previousSelection) ? previousSelection : (typeof payload.defaultVersion === 'string' && versions.includes(payload.defaultVersion) ? payload.defaultVersion : '');

            versionSelect.value = selectedVersion;

            if (!selectedVersion) {

                resetBoards();

                setStatus(status, 'The default platform version is unavailable. Please select an available version.');

                return;
            }

            await loadBoards(selectedVersion);

        } catch (error) {

            versionSelect.replaceChildren(createOption('', 'Versions unavailable'));

            versionSelect.disabled = true;

            resetBoards();

            setStatus(status, error instanceof Error ? error.message : REQUEST_FAILURE, true);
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

    loadVersions();
}
