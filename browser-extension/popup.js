const defaultSettings = {
    appUrl: 'https://app.sinora.local',
    token: '',
};
const captureQueueKey = 'sinora_capture_queue';

let currentTab = null;

/**
 * Load extension settings and the active browser tab.
 *
 * @returns {Promise<void>} Resolves when the popup is ready.
 */
async function initialise() {
    const settings = await chrome.storage.local.get(defaultSettings);
    const tabs = await chrome.tabs.query({ active: true, currentWindow: true });
    currentTab = tabs[0] || null;
    document.querySelector('#page-title').textContent = currentTab?.title || currentTab?.url || 'Current page';
    document.querySelector('#save').addEventListener('click', () => savePage(settings));
    await flushPendingCaptures(settings);
}

/**
 * Send the active page to Sinora's capture endpoint.
 *
 * @param {{appUrl: string, token: string}} settings Stored local extension settings.
 * @returns {Promise<void>} Resolves when the capture request completes.
 */
async function savePage(settings) {
    const status = document.querySelector('#status');
    const button = document.querySelector('#save');
    status.classList.remove('error');

    if (!settings.token) {
        showError('Add your Sinora token in Extension settings first.');
        return;
    }

    if (!currentTab?.url || !/^https?:\/\//i.test(currentTab.url)) {
        showError('This page cannot be saved. Open a normal web page first.');
        return;
    }

    button.disabled = true;
    status.textContent = 'Saving…';

    try {
        await sendCapture(settings, { url: currentTab.url, title: currentTab.title || null });
        status.textContent = 'Saved to Sinora.';
    } catch (error) {
        if (isNetworkFailure(error)) {
            await queueCapture({ url: currentTab.url, title: currentTab.title || null });
            status.textContent = 'Saved offline; it will sync when online.';
        } else {
            showError(error.message);
        }
    } finally {
        button.disabled = false;
    }
}

/**
 * Send one capture request to Sinora.
 *
 * @param {{appUrl: string, token: string}} settings Stored local extension settings.
 * @param {{url: string, title: string|null}} capture Capture payload to send.
 * @returns {Promise<void>} Resolves when Sinora accepts the capture.
 */
async function sendCapture(settings, capture) {
    const response = await fetch(`${settings.appUrl.replace(/\/$/, '')}/api/captures`, {
        method: 'POST',
        headers: {
            Accept: 'application/json',
            Authorization: `Bearer ${settings.token}`,
            'Content-Type': 'application/json',
        },
        body: JSON.stringify(capture),
    });

    if (!response.ok) {
        throw new Error(response.status === 401 ? 'Your Sinora token was rejected.' : 'Sinora could not save this page.');
    }
}

/**
 * Identify failures that can be retried when the browser reconnects.
 *
 * @param {Error} error The failed capture error.
 * @returns {boolean} Whether the failure represents unavailable connectivity.
 */
function isNetworkFailure(error) {
    return navigator.onLine === false || error instanceof TypeError;
}

/**
 * Add a capture to extension-local storage unless the URL is already pending.
 *
 * @param {{url: string, title: string|null}} capture Capture payload to queue.
 * @returns {Promise<void>} Resolves when the local queue is stored.
 */
async function queueCapture(capture) {
    const stored = await chrome.storage.local.get({ [captureQueueKey]: [] });
    const queue = stored[captureQueueKey];
    if (!queue.some((pending) => pending.url === capture.url)) {
        queue.push(capture);
        await chrome.storage.local.set({ [captureQueueKey]: queue });
    }
}

/**
 * Retry extension-local captures when the popup opens online.
 *
 * @param {{appUrl: string, token: string}} settings Stored local extension settings.
 * @returns {Promise<void>} Resolves when pending captures are sent or retained.
 */
async function flushPendingCaptures(settings) {
    if (!settings.token || navigator.onLine === false) {
        return;
    }

    const stored = await chrome.storage.local.get({ [captureQueueKey]: [] });
    const queue = stored[captureQueueKey];
    while (queue.length > 0) {
        try {
            await sendCapture(settings, queue[0]);
            queue.shift();
            await chrome.storage.local.set({ [captureQueueKey]: queue });
        } catch (error) {
            if (isNetworkFailure(error)) {
                return;
            }

            showError(error.message);
            return;
        }
    }
}

/**
 * Display an actionable error in the popup.
 *
 * @param {string} message The error shown to the user.
 */
function showError(message) {
    const status = document.querySelector('#status');
    status.classList.add('error');
    status.textContent = message;
}

initialise().catch((error) => showError(error.message));
