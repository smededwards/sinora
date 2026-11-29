const defaultSettings = {
    appUrl: 'https://app.sinora.local',
    token: '',
};

/**
 * Load saved extension settings into the options form.
 *
 * @returns {Promise<void>} Resolves when the form is populated.
 */
async function loadSettings() {
    const settings = await chrome.storage.local.get(defaultSettings);
    document.querySelector('#app-url').value = settings.appUrl;
    document.querySelector('#token').value = settings.token;
}

/**
 * Persist the options form values for the capture popup.
 *
 * @param {SubmitEvent} event The submitted settings form event.
 * @returns {Promise<void>} Resolves when settings are stored.
 */
async function saveSettings(event) {
    event.preventDefault();
    await chrome.storage.local.set({
        appUrl: document.querySelector('#app-url').value.replace(/\/$/, ''),
        token: document.querySelector('#token').value.trim(),
    });
    document.querySelector('#status').textContent = 'Settings saved.';
}

document.querySelector('#settings-form').addEventListener('submit', saveSettings);
loadSettings();
