const defaultSettings = {
    appUrl: 'https://app.sinora.local',
    token: '',
};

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
        const response = await fetch(`${settings.appUrl.replace(/\/$/, '')}/api/captures`, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                Authorization: `Bearer ${settings.token}`,
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({ url: currentTab.url, title: currentTab.title || null }),
        });

        if (!response.ok) {
            throw new Error(response.status === 401 ? 'Your Sinora token was rejected.' : 'Sinora could not save this page.');
        }

        status.textContent = 'Saved to Sinora.';
    } catch (error) {
        showError(error.message);
    } finally {
        button.disabled = false;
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
