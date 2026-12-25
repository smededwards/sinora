<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import { enqueueCapture, flushCaptureQueue as flushQueuedCaptures, readCaptureQueue as readStoredCaptureQueue } from '../captureQueue';
import { clearOfflineArticles, listOfflineArticles, removeOfflineArticle, saveOfflineArticle } from '../offlineStore';
import UiBadge from './ui/UiBadge.vue';
import UiButton from './ui/UiButton.vue';

const tokenKey = 'sinora_token';
const themeKey = 'sinora_theme';
const queueLayoutKey = 'sinora_queue_layout';
const captureQueueKey = 'sinora_capture_queue';
const automaticOfflineKey = 'sinora_automatic_offline_downloads';
const syncMutationQueueKey = 'sinora_sync_mutations';
const syncCursorKey = 'sinora_sync_cursor';
const offlineLastSyncedKey = 'sinora_offline_last_synced';
const token = ref(localStorage.getItem(tokenKey));
const themePreference = ref(readThemePreference());
const systemThemeQuery = window.matchMedia('(prefers-color-scheme: dark)');
const systemTheme = ref(systemThemeQuery.matches ? 'dark' : 'light');
const theme = computed(() => themePreference.value === 'system' ? systemTheme.value : themePreference.value);
const email = ref('sinora@example.test');
const password = ref('password');
const captureUrl = ref('');
const sharedTitle = ref('');
const sharedCapturePending = ref(false);
const loginError = ref('');
const actionMessage = ref('');
const feeds = ref([]);
const navigationTags = ref([]);
const articles = ref([]);
const loading = ref(true);
const refreshing = ref(false);
const markingAllRead = ref(false);
const retryingFeedId = ref(null);
const loadingFeedHistoryId = ref(null);
const feedHistory = ref({});
const retryingArticleId = ref(null);
const downloadingFeedId = ref(null);
const unsubscribingFeedId = ref(null);
const downloadingTagId = ref(null);
const editingTagId = ref(null);
const editingTagName = ref('');
const savingTagId = ref(null);
const deletingTagId = ref(null);
const removingDownloadId = ref(null);
const exportingOpml = ref(false);
const pendingCaptureCount = ref(readCaptureQueue().length);
const activeFilter = ref('latest');
const activeFeedId = ref(null);
const activeTagId = ref(null);
const managingFeeds = ref(false);
const articleCounts = ref({ latest: 0, saved: 0, downloads: 0, unread: 0 });
const selectedArticle = ref(null);
const selectedArticleIds = ref([]);
const selectionMode = ref(false);
const bulkActionInProgress = ref(false);
const selectedArticleIndex = computed(() => articles.value.findIndex((article) => article.id === selectedArticle.value?.id));
const hasPreviousArticle = computed(() => selectedArticleIndex.value > 0);
const hasNextArticle = computed(() => selectedArticleIndex.value >= 0 && selectedArticleIndex.value < articles.value.length - 1);
const selectedArticleCount = computed(() => selectedArticleIds.value.length);
const allArticlesSelected = computed(() => articles.value.length > 0 && selectedArticleCount.value === articles.value.length);
const searchQuery = ref('');
const readingScale = ref(readReadingScale());
const queueLayout = ref(readQueueLayout());
const isOnline = ref(navigator.onLine);
const offlineArticleCount = ref(0);
const offlineLastSyncedAt = ref(localStorage.getItem(offlineLastSyncedKey));
const offlineStorageUsage = ref(null);
const offlineStorageQuota = ref(null);
const feedUrl = ref('');
const feedSearch = ref('');
const feedTagId = ref('');
const feedTagName = ref('');
const addingFeed = ref(false);
const automaticOffline = ref(readAutomaticOfflinePreferences());
const pendingSyncCount = ref(readSyncMutationQueue().length);
const navigationOpen = ref(false);
const navigationToggle = ref(null);
const navigationPanel = ref(null);

applyTheme(themePreference.value);

const sharedParameters = new URLSearchParams(window.location.search);
const sharedValue = sharedParameters.get('url') || sharedParameters.get('text') || '';
if (/^https?:\/\//i.test(sharedValue)) {
    captureUrl.value = sharedValue;
    sharedTitle.value = sharedParameters.get('title') || '';
    sharedCapturePending.value = true;
}

const filters = [
    { key: 'latest', label: 'Latest' },
    { key: 'saved', label: 'Saved' },
    { key: 'downloads', label: 'Downloads' },
    { key: 'unread', label: 'Unread' },
];

/**
 * Read the user's preferred article text scale.
 *
 * @returns {number} The validated text scale.
 */
function readReadingScale() {
    const savedScale = Number(localStorage.getItem('sinora_reading_scale'));

    return [1, 1.15, 1.3].includes(savedScale) ? savedScale : 1;
}

/**
 * Change and persist the article text scale.
 *
 * @param {number} scale The requested text scale.
 * @returns {void}
 */
function setReadingScale(scale) {
    readingScale.value = scale;
    localStorage.setItem('sinora_reading_scale', String(scale));
}

/**
 * Read the user's preferred article queue layout.
 *
 * @returns {'comfortable'|'compact'} The validated queue layout.
 */
function readQueueLayout() {
    const savedLayout = localStorage.getItem(queueLayoutKey);

    return savedLayout === 'compact' ? 'compact' : 'comfortable';
}

/**
 * Change and persist the article queue layout.
 *
 * @param {'comfortable'|'compact'} layout The requested layout.
 * @returns {void}
 */
function setQueueLayout(layout) {
    queueLayout.value = layout;
    localStorage.setItem(queueLayoutKey, layout);
}

/**
 * Open or close the navigation overlay and place focus in the active surface.
 *
 * @returns {Promise<void>} Resolves after focus has moved.
 */
async function toggleNavigation() {
    navigationOpen.value = !navigationOpen.value;
    await nextTick();
    if (navigationOpen.value) {
        navigationPanel.value?.querySelector('button, a[href], input, select')?.focus();
    } else {
        navigationToggle.value?.focus();
    }
}

/**
 * Close navigation and return focus to its opening control.
 *
 * @returns {Promise<void>} Resolves after focus has moved.
 */
async function closeNavigation() {
    navigationOpen.value = false;
    await nextTick();
    navigationToggle.value?.focus();
}

/**
 * Keep keyboard focus inside the full-screen navigation overlay.
 *
 * @param {KeyboardEvent} event The keyboard interaction.
 * @returns {void}
 */
function handleNavigationKeydown(event) {
    if (event.key === 'Escape') {
        event.preventDefault();
        closeNavigation();
        return;
    }
    if (event.key !== 'Tab' || !navigationPanel.value) {
        return;
    }

    const focusable = [...navigationPanel.value.querySelectorAll('button:not([disabled]), a[href], input:not([disabled]), select:not([disabled])')];
    const first = focusable[0];
    const last = focusable[focusable.length - 1];
    if (!first || !last) {
        return;
    }
    if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus();
    }
}

/**
 * Open the focused feed-management screen from navigation.
 *
 * @returns {void}
 */
async function openFeedManagement() {
    managingFeeds.value = true;
    selectedArticle.value = null;
    selectedArticleIds.value = [];
    selectionMode.value = false;
    await closeNavigation();
}

/**
 * Return to the current article queue from feed management.
 *
 * @returns {void} The reader queue becomes the active screen.
 */
function closeFeedManagement() {
    managingFeeds.value = false;
}

/**
 * Toggle bulk article selection without showing checkboxes in the reading list.
 *
 * @returns {void} Selection state is enabled or cleared.
 */
function toggleSelectionMode() {
    selectionMode.value = !selectionMode.value;
    if (!selectionMode.value) {
        selectedArticleIds.value = [];
    }
}

/**
 * Format a feed URL so similarly named subscriptions can be distinguished.
 *
 * @param {Object} feed The feed whose source address should be shown.
 * @returns {string} The feed host and path, or its original URL when invalid.
 */
function feedAddress(feed) {
    try {
        const url = new URL(feed.xml_url);

        return `${url.hostname}${url.pathname.replace(/\/$/, '')}`;
    } catch {
        return feed.xml_url || '';
    }
}

const tags = computed(() => navigationTags.value.length > 0
    ? navigationTags.value
    : feeds.value
        .flatMap((feed) => feed.tags || [])
        .reduce((uniqueTags, tag) => uniqueTags.some((item) => item.id === tag.id) ? uniqueTags : [...uniqueTags, tag], []));
const visibleFeeds = computed(() => {
    const query = feedSearch.value.trim().toLocaleLowerCase();

    return feeds.value.filter((feed) => feed.title.toLocaleLowerCase().includes(query));
});

const activeScopeLabel = computed(() => {
    if (activeFeedId.value) {
        return feeds.value.find((feed) => feed.id === activeFeedId.value)?.title || 'Feed';
    }
    if (activeTagId.value) {
        return tags.value.find((tag) => tag.id === activeTagId.value)?.name || 'Tag';
    }

    return filters.find((filter) => filter.key === activeFilter.value)?.label || 'Latest';
});

const selectedContent = computed(() => {
    if (!selectedArticle.value?.content) {
        return '<p>This feed did not provide article content. Open the source to continue reading.</p>';
    }

    const document = new DOMParser().parseFromString(selectedArticle.value.content, 'text/html');
    const allowedElements = new Set([
        'a', 'article', 'b', 'blockquote', 'br', 'code', 'dd', 'div', 'dl', 'dt',
        'em', 'figcaption', 'figure', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'hr',
        'i', 'img', 'li', 'ol', 'p', 'pre', 'span', 'strong', 'table', 'tbody',
        'td', 'tfoot', 'th', 'thead', 'tr', 'u', 'ul',
    ]);
    const dangerousElements = new Set([
        'base', 'embed', 'form', 'iframe', 'link', 'meta', 'object', 'script', 'style', 'svg',
    ]);
    const allowedAttributes = new Set(['alt', 'height', 'href', 'src', 'title', 'width']);
    document.body.querySelectorAll('*').forEach((element) => {
        if (!allowedElements.has(element.tagName.toLowerCase())) {
            if (dangerousElements.has(element.tagName.toLowerCase())) {
                element.remove();
            } else {
                element.replaceWith(...element.childNodes);
            }
            return;
        }

        [...element.attributes].forEach((attribute) => {
            if (!allowedAttributes.has(attribute.name.toLowerCase())) {
                element.removeAttribute(attribute.name);
            }
        });

        if (['a', 'img'].includes(element.tagName.toLowerCase())) {
            const attribute = element.tagName.toLowerCase() === 'a' ? 'href' : 'src';
            const value = element.getAttribute(attribute) || '';
            let url;
            try {
                url = new URL(value, window.location.origin);
            } catch {
                url = null;
            }

            if (!url || !['http:', 'https:'].includes(url.protocol)) {
                element.removeAttribute(attribute);
            }
        }
    });
    document.querySelectorAll('a').forEach((link) => {
        const href = link.getAttribute('href') || '';
        if (!/^https?:\/\//i.test(href)) {
            link.removeAttribute('href');
        }
        link.setAttribute('target', '_blank');
        link.setAttribute('rel', 'noreferrer noopener');
    });

    return document.body.innerHTML;
});

/**
 * Make an authenticated JSON request to the Sinora API.
 *
 * @param {string} path The API path relative to /api.
 * @param {RequestInit} options Fetch options for the request.
 * @returns {Promise<any>} The decoded JSON response.
 */
async function request(path, options = {}) {
    const response = await fetch(`/api${path}`, {
        ...options,
        headers: {
            Accept: 'application/json',
            ...(token.value ? { Authorization: `Bearer ${token.value}` } : {}),
            ...(options.body ? { 'Content-Type': 'application/json' } : {}),
            ...options.headers,
        },
    });

    if (response.status === 401) {
        signOut();
        throw new Error('Please sign in again.');
    }

    if (!response.ok) {
        const data = await response.json().catch(() => ({}));
        throw new Error(data.message || 'Something went wrong.');
    }

    return response.json();
}

/**
 * Sign the user in and load their reading queue.
 *
 * @returns {Promise<void>} Resolves when authentication and initial loading finish.
 */
async function signIn() {
    loginError.value = '';
    actionMessage.value = '';

    try {
        const data = await request('/login', {
            method: 'POST',
            body: JSON.stringify({ email: email.value, password: password.value }),
        });

        token.value = data.token;
        localStorage.setItem(tokenKey, data.token);
        await loadReader();
        await syncStateAfterReconnect();
    } catch (error) {
        loginError.value = error.message;
    }
}

/**
 * Clear the local session and reset the visible reader state.
 */
async function signOut() {
    const currentToken = token.value;
    if (currentToken) {
        await fetch('/api/logout', {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                Authorization: `Bearer ${currentToken}`,
            },
        }).catch(() => undefined);
    }

    token.value = null;
    localStorage.removeItem(tokenKey);
    feeds.value = [];
    articles.value = [];
}

/**
 * Read the user's saved colour theme, defaulting to the device preference.
 *
 * @returns {'system'|'light'|'dark'} The saved or default theme preference.
 */
function readThemePreference() {
    let savedTheme = null;
    try {
        savedTheme = localStorage.getItem(themeKey);
    } catch {
        savedTheme = null;
    }

    if (!savedTheme) {
        const savedCookie = document.cookie
            .split('; ')
            .find((cookie) => cookie.startsWith(`${themeKey}=`));
        savedTheme = savedCookie?.split('=')[1] || null;
    }

    return ['system', 'light', 'dark'].includes(savedTheme) ? savedTheme : 'system';
}

/**
 * Persist the selected colour theme across WebView reloads.
 *
 * @param {'system'|'light'|'dark'} selectedPreference The selected theme preference.
 * @returns {void}
 */
function persistThemePreference(selectedPreference) {
    try {
        localStorage.setItem(themeKey, selectedPreference);
    } catch {
        // The cookie fallback below keeps the preference available when storage is restricted.
    }

    document.cookie = `${themeKey}=${selectedPreference}; Max-Age=31536000; Path=/; SameSite=Lax`;
}

/**
 * Apply a colour theme preference to the document root.
 *
 * @param {'system'|'light'|'dark'} selectedPreference The theme preference to apply.
 * @returns {void}
 */
function applyTheme(selectedPreference) {
    const selectedTheme = selectedPreference === 'system' ? theme.value : selectedPreference;
    document.documentElement.dataset.theme = selectedTheme;
    document.documentElement.style.colorScheme = selectedTheme;
}

/**
 * Toggle and persist the reader's colour theme.
 *
 * @returns {void}
 */
function toggleTheme() {
    themePreference.value = theme.value === 'dark' ? 'light' : 'dark';
    persistThemePreference(themePreference.value);
    applyTheme(themePreference.value);
}

/**
 * Keep the reader aligned with the device when no manual theme override exists.
 *
 * @param {MediaQueryListEvent} event The updated device colour preference.
 * @returns {void}
 */
function handleSystemThemeChange(event) {
    systemTheme.value = event.matches ? 'dark' : 'light';
    if (themePreference.value === 'system') {
        applyTheme('system');
    }
}

/**
 * Read the user's automatic offline selections from browser storage.
 *
 * @returns {{feedIds: Array<number>, tagIds: Array<number>}} Stored selections.
 */
function readAutomaticOfflinePreferences() {
    try {
        const preferences = JSON.parse(localStorage.getItem(automaticOfflineKey) || '{}');

        return {
            feedIds: Array.isArray(preferences.feedIds) ? preferences.feedIds.filter(Number.isInteger) : [],
            tagIds: Array.isArray(preferences.tagIds) ? preferences.tagIds.filter(Number.isInteger) : [],
        };
    } catch {
        return { feedIds: [], tagIds: [] };
    }
}

/**
 * Persist the user's automatic offline selections in browser storage.
 *
 * @returns {void}
 */
function writeAutomaticOfflinePreferences() {
    localStorage.setItem(automaticOfflineKey, JSON.stringify(automaticOffline.value));
}

/**
 * Read pending article-state mutations from browser storage.
 *
 * @returns {Array<{id: string, type: string, payload: Object}>} Pending mutations.
 */
function readSyncMutationQueue() {
    try {
        const queue = JSON.parse(localStorage.getItem(syncMutationQueueKey) || '[]');

        return Array.isArray(queue) ? queue : [];
    } catch {
        return [];
    }
}

/**
 * Persist pending article-state mutations in browser storage.
 *
 * @param {Array<{id: string, type: string, payload: Object}>} queue Pending mutations.
 * @returns {void}
 */
function writeSyncMutationQueue(queue) {
    localStorage.setItem(syncMutationQueueKey, JSON.stringify(queue));
    pendingSyncCount.value = queue.length;
}

/**
 * Queue one article-state mutation for the next online sync.
 *
 * @param {Object} payload The article state change to apply on the server.
 * @returns {void}
 */
function queueSyncMutation(payload) {
    const queue = readSyncMutationQueue();
    queue.push({ id: crypto.randomUUID(), type: 'article_state', payload });
    writeSyncMutationQueue(queue);
}

/**
 * Check whether a feed is selected for automatic offline downloads.
 *
 * @param {Object} feed The feed to inspect.
 * @returns {boolean} Whether the feed is selected.
 */
function isAutomaticFeed(feed) {
    return automaticOffline.value.feedIds.includes(feed.id);
}

/**
 * Check whether a tag is selected for automatic offline downloads.
 *
 * @param {Object} tag The tag to inspect.
 * @returns {boolean} Whether the tag is selected.
 */
function isAutomaticTag(tag) {
    return automaticOffline.value.tagIds.includes(tag.id);
}

/**
 * Add or remove a feed from the automatic offline selection.
 *
 * @param {Object} feed The feed whose selection should change.
 * @returns {Promise<void>} Resolves when an enabled feed has been downloaded.
 */
async function toggleAutomaticFeed(feed) {
    const feedIds = new Set(automaticOffline.value.feedIds);
    if (feedIds.has(feed.id)) {
        feedIds.delete(feed.id);
        automaticOffline.value = { ...automaticOffline.value, feedIds: [...feedIds] };
        writeAutomaticOfflinePreferences();
        actionMessage.value = `Stopped automatic offline downloads for ${feed.title}.`;
        return;
    }

    feedIds.add(feed.id);
    automaticOffline.value = { ...automaticOffline.value, feedIds: [...feedIds] };
    writeAutomaticOfflinePreferences();
    await downloadFeed(feed);
}

/**
 * Add or remove a tag from the automatic offline selection.
 *
 * @param {Object} tag The tag whose selection should change.
 * @returns {Promise<void>} Resolves when an enabled tag has been downloaded.
 */
async function toggleAutomaticTag(tag) {
    const tagIds = new Set(automaticOffline.value.tagIds);
    if (tagIds.has(tag.id)) {
        tagIds.delete(tag.id);
        automaticOffline.value = { ...automaticOffline.value, tagIds: [...tagIds] };
        writeAutomaticOfflinePreferences();
        actionMessage.value = `Stopped automatic offline downloads for ${tag.name}.`;
        return;
    }

    tagIds.add(tag.id);
    automaticOffline.value = { ...automaticOffline.value, tagIds: [...tagIds] };
    writeAutomaticOfflinePreferences();
    await downloadTag(tag);
}

/**
 * Start editing a tag name in the sidebar.
 *
 * @param {Object} tag The tag to edit.
 * @returns {void}
 */
function startTagEdit(tag) {
    editingTagId.value = tag.id;
    editingTagName.value = tag.name;
}

/**
 * Cancel the active tag rename.
 *
 * @returns {void}
 */
function cancelTagEdit() {
    editingTagId.value = null;
    editingTagName.value = '';
}

/**
 * Persist a tag rename and refresh the sidebar data.
 *
 * @param {Object} tag The tag to rename.
 * @returns {Promise<void>} Resolves when the tag has been updated.
 */
async function saveTag(tag) {
    if (!editingTagName.value.trim()) {
        return;
    }

    savingTagId.value = tag.id;
    try {
        await request('/tags/' + tag.id, {
            method: 'PATCH',
            body: JSON.stringify({ name: editingTagName.value.trim() }),
        });
        cancelTagEdit();
        actionMessage.value = 'Tag renamed.';
        await loadReader(activeFilter.value);
    } catch (error) {
        actionMessage.value = error.message;
    } finally {
        savingTagId.value = null;
    }
}

/**
 * Delete a tag after confirmation without removing its feeds.
 *
 * @param {Object} tag The tag to delete.
 * @returns {Promise<void>} Resolves when the tag has been removed.
 */
async function deleteTag(tag) {
    if (!window.confirm('Delete the "' + tag.name + '" tag? Feeds will be kept.')) {
        return;
    }

    deletingTagId.value = tag.id;
    try {
        await request('/tags/' + tag.id, { method: 'DELETE' });
        automaticOffline.value = {
            ...automaticOffline.value,
            tagIds: automaticOffline.value.tagIds.filter((tagId) => tagId !== tag.id),
        };
        writeAutomaticOfflinePreferences();
        actionMessage.value = 'Tag deleted; feeds were kept.';
        await loadReader(activeFilter.value);
    } catch (error) {
        actionMessage.value = error.message;
    } finally {
        deletingTagId.value = null;
    }
}

/**
 * Load feeds and articles for the selected reading filter.
 *
 * @param {string} filter The API filter key to load.
 * @returns {Promise<void>} Resolves when the reader state has been refreshed.
 */
async function loadReader(filter = activeFilter.value) {
    if (!token.value) {
        loading.value = false;
        return;
    }

    loading.value = true;
    try {
        const params = new URLSearchParams();
        if (filter !== 'latest') {
            params.set('filter', filter);
        }
        if (searchQuery.value.trim()) {
            params.set('q', searchQuery.value.trim());
        }
        if (activeFeedId.value) {
            params.set('feed_id', String(activeFeedId.value));
        }
        if (activeTagId.value) {
            params.set('tag_id', String(activeTagId.value));
        }
        const articlePath = params.toString() ? `/articles?${params.toString()}` : '/articles';
        const [navigationData, articleData, countData] = await Promise.all([
            navigator.onLine ? request('/navigation') : Promise.resolve({ feeds: feeds.value, tags: navigationTags.value }),
            filter === 'downloads' && navigator.onLine === false
                ? listOfflineArticles()
                : request(articlePath),
            navigator.onLine ? request('/article-counts') : Promise.resolve(articleCounts.value),
        ]);
        feeds.value = navigationData.feeds || [];
        navigationTags.value = navigationData.tags || [];
        articles.value = articleData;
        articleCounts.value = countData;
        await updateOfflineArticleCount();
        await captureSharedPage();
        await flushCaptureQueue();
    } catch (error) {
        if (isNetworkFailure(error)) {
            const localArticles = await listOfflineArticles();
            activeFilter.value = 'downloads';
            articles.value = localArticles;
            selectedArticle.value = null;
            actionMessage.value = localArticles.length > 0
                ? 'Sinora is offline. Showing downloaded articles.'
                : 'Sinora is offline. Download articles while connected to read them here.';
            return;
        }

        actionMessage.value = error.message;
    } finally {
        loading.value = false;
    }
}

/**
 * Refresh the number of articles stored in the local offline store.
 *
 * @returns {Promise<void>} Resolves after the local count is updated.
 */
async function updateOfflineArticleCount() {
    const localArticles = await listOfflineArticles();
    offlineArticleCount.value = localArticles.length;
    if (navigator.storage?.estimate) {
        const estimate = await navigator.storage.estimate();
        offlineStorageUsage.value = estimate.usage || 0;
        offlineStorageQuota.value = estimate.quota || 0;
    }
}

/**
 * Format a byte count for the offline storage summary.
 *
 * @param {number|null} bytes The byte count to format.
 * @returns {string} A compact human-readable size.
 */
function formatStorageSize(bytes) {
    if (!bytes) {
        return '0 B';
    }

    const units = ['B', 'KB', 'MB', 'GB'];
    const index = Math.min(Math.floor(Math.log(bytes) / Math.log(1024)), units.length - 1);

    return `${(bytes / (1024 ** index)).toFixed(index ? 1 : 0)} ${units[index]}`;
}

/**
 * Clear locally stored article copies without changing server subscriptions.
 *
 * @returns {Promise<void>} Resolves after local offline storage is cleared.
 */
async function clearOfflineStorage() {
    if (!offlineArticleCount.value || !window.confirm('Clear all locally downloaded articles from this device?')) {
        return;
    }

    await clearOfflineArticles();
    await updateOfflineArticleCount();
    if (activeFilter.value === 'downloads' && navigator.onLine === false) {
        articles.value = [];
    }
    actionMessage.value = 'Local offline articles cleared. Your server subscriptions are unchanged.';
}

/**
 * Update the visible connectivity state when the browser changes network.
 *
 * @param {boolean} connected Whether the device is currently online.
 * @returns {void}
 */
function updateConnectivity(connected) {
    isOnline.value = connected;
}

/**
 * Search the authenticated article queue by title, author, feed or content.
 *
 * @returns {Promise<void>} Resolves when matching articles are loaded.
 */
async function searchArticles() {
    if (navigator.onLine === false) {
        actionMessage.value = 'Connect to Sinora before searching articles.';
        return;
    }

    selectedArticle.value = null;
    await loadReader();
}

/**
 * Clear the active article search and restore the current reading queue.
 *
 * @returns {Promise<void>} Resolves when the reading queue is restored.
 */
async function clearSearch() {
    searchQuery.value = '';
    await loadReader();
}

/**
 * Read locally queued captures without allowing malformed storage to break the reader.
 *
 * @returns {Array<{url: string, title: string|null}>} Pending capture payloads.
 */
function readCaptureQueue() {
    return readStoredCaptureQueue(localStorage, captureQueueKey);
}

/**
 * Persist the pending capture queue in local browser storage.
 *
 * @param {Array<{url: string, title: string|null}>} queue Pending capture payloads.
 */
function writeCaptureQueue(queue) {
    localStorage.setItem(captureQueueKey, JSON.stringify(queue));
    pendingCaptureCount.value = queue.length;
}

/**
 * Add a capture to the local queue unless the same URL is already pending.
 *
 * @param {string} url The page URL to save.
 * @param {string|null} title The optional page title.
 */
function queueCapture(url, title = null) {
    writeCaptureQueue(enqueueCapture(readCaptureQueue(), url, title));
}

/**
 * Identify failures that are safe to retry when connectivity returns.
 *
 * @param {Error} error The failed request error.
 * @returns {boolean} Whether the failure represents unavailable connectivity.
 */
function isNetworkFailure(error) {
    return navigator.onLine === false
        || error instanceof TypeError
        || /failed to fetch|networkerror|network request failed/i.test(error?.message || '');
}

/**
 * Submit a capture or queue it when the client cannot reach Sinora.
 *
 * @param {string} url The page URL to save.
 * @param {string|null} title The optional page title.
 * @returns {Promise<boolean>} Whether the capture was queued locally.
 */
async function submitCapture(url, title = null) {
    try {
        await request('/captures', {
            method: 'POST',
            body: JSON.stringify({ url, title }),
        });
        return false;
    } catch (error) {
        if (!isNetworkFailure(error)) {
            throw error;
        }

        queueCapture(url, title);
        return true;
    }
}

/**
 * Retry locally queued captures in insertion order after reconnecting.
 *
 * @returns {Promise<void>} Resolves when the queue is flushed or connectivity is unavailable.
 */
async function flushCaptureQueue() {
    if (!token.value || navigator.onLine === false) {
        return;
    }

    const queue = readCaptureQueue();
    const hadPendingCaptures = queue.length > 0;
    const result = await flushQueuedCaptures(queue, (capture) => request('/captures', {
        method: 'POST',
        body: JSON.stringify(capture),
    }));
    writeCaptureQueue(result.remaining);

    if (result.error) {
        if (!isNetworkFailure(result.error)) {
            actionMessage.value = result.error?.message || 'Unable to sync offline captures.';
        }

        return;
    }

    if (hadPendingCaptures && pendingCaptureCount.value === 0) {
        actionMessage.value = 'Offline captures synced.';
    }
}

/**
 * Apply pulled server state to articles currently loaded in the reader.
 *
 * @param {Array<Object>} states State records returned by the sync endpoint.
 * @returns {void}
 */
function applyPulledArticleStates(states) {
    const stateByArticleId = new Map(states.map((state) => [state.article_id, state]));
    articles.value.forEach((article) => {
        const state = stateByArticleId.get(article.id);
        if (state) {
            Object.assign(article, state);
        }
    });

    if (selectedArticle.value) {
        const state = stateByArticleId.get(selectedArticle.value.id);
        if (state) {
            Object.assign(selectedArticle.value, state);
        }
    }
}

/**
 * Push queued mutations and pull server state after reconnecting.
 *
 * @returns {Promise<void>} Resolves when the sync cursor has advanced.
 */
async function syncStateAfterReconnect() {
    if (!token.value || navigator.onLine === false) {
        return;
    }

    try {
        const queue = readSyncMutationQueue();
        if (queue.length > 0) {
            const data = await request('/sync/push', {
                method: 'POST',
                body: JSON.stringify({ mutations: queue.slice(0, 100) }),
            });
            const acknowledged = new Set([...(data.accepted || []), ...(data.ignored || [])]);
            writeSyncMutationQueue(queue.filter((mutation) => !acknowledged.has(mutation.id)));
        }

        const cursor = localStorage.getItem(syncCursorKey);
        const query = cursor ? `?cursor=${encodeURIComponent(cursor)}` : '';
        const data = await request(`/sync/pull${query}`);
        applyPulledArticleStates(data.article_states || []);
        localStorage.setItem(syncCursorKey, data.cursor);
        offlineLastSyncedAt.value = new Date().toISOString();
        localStorage.setItem(offlineLastSyncedKey, offlineLastSyncedAt.value);
    } catch (error) {
        if (!isNetworkFailure(error)) {
            actionMessage.value = error.message;
        }
    }
}

/**
 * Save a URL received through the Android share sheet after authentication.
 *
 * @returns {Promise<void>} Resolves when the shared URL is captured or no share is pending.
 */
async function captureSharedPage() {
    if (!sharedCapturePending.value || !token.value) {
        return;
    }

    try {
        const queued = await submitCapture(captureUrl.value, sharedTitle.value || null);
        sharedCapturePending.value = false;
        captureUrl.value = '';
        window.history.replaceState({}, '', '/');
        actionMessage.value = queued ? 'Shared page saved offline; it will sync when online.' : 'Shared page saved to Sinora.';
    } catch (error) {
        actionMessage.value = error.message;
    }
}

/**
 * Change the active reading filter and reload its queue.
 *
 * @param {string} filter The filter key selected in the sidebar.
 * @returns {Promise<void>} Resolves when the selected queue has loaded.
 */
async function selectFilter(filter) {
    managingFeeds.value = false;
    selectionMode.value = false;
    selectedArticleIds.value = [];
    activeFilter.value = filter;
    activeFeedId.value = null;
    activeTagId.value = null;
    closeNavigation();
    searchQuery.value = '';
    selectedArticle.value = null;
    await loadReader(filter);
}

/**
 * Show articles from one subscribed feed.
 *
 * @param {Object} feed The selected feed.
 * @returns {Promise<void>} Resolves when the feed queue has loaded.
 */
async function selectFeed(feed) {
    managingFeeds.value = false;
    selectionMode.value = false;
    selectedArticleIds.value = [];
    activeFilter.value = 'latest';
    activeFeedId.value = feed.id;
    activeTagId.value = null;
    closeNavigation();
    searchQuery.value = '';
    selectedArticle.value = null;
    await loadReader('latest');
}

/**
 * Show articles from all subscribed feeds in one tag.
 *
 * @param {Object} tag The selected tag.
 * @returns {Promise<void>} Resolves when the tag queue has loaded.
 */
async function selectTag(tag) {
    managingFeeds.value = false;
    selectionMode.value = false;
    selectedArticleIds.value = [];
    activeFilter.value = 'latest';
    activeFeedId.value = null;
    activeTagId.value = tag.id;
    closeNavigation();
    searchQuery.value = '';
    selectedArticle.value = null;
    await loadReader('latest');
}

/**
 * Add a feed to Sinora and queue its initial refresh.
 *
 * @returns {Promise<void>} Resolves when the feed has been accepted.
 */
async function addFeed() {
    if (!feedUrl.value.trim()) {
        return;
    }

    addingFeed.value = true;
    try {
        const data = await request('/feeds', {
            method: 'POST',
            body: JSON.stringify({
                xml_url: feedUrl.value.trim(),
                ...(feedTagId.value ? { tag_id: Number(feedTagId.value) } : {}),
                ...(feedTagName.value.trim() ? { tag_name: feedTagName.value.trim() } : {}),
            }),
        });
        feedUrl.value = '';
        feedTagName.value = '';
        feedTagId.value = '';
        actionMessage.value = data.queued
            ? 'Feed added and refresh queued.'
            : 'Feed is already in Sinora.';
        await loadReader(activeFilter.value);
    } catch (error) {
        actionMessage.value = error.message;
    } finally {
        addingFeed.value = false;
    }
}

/**
 * Load an article detail response and mark it read when opened.
 *
 * @param {Object} article The article currently displayed in the queue.
 * @returns {Promise<void>} Resolves when article detail is visible.
 */
async function openArticle(article) {
    try {
        const data = navigator.onLine ? await request(`/articles/${article.id}`) : article;
        selectedArticle.value = data;
        await nextTick();
        document.getElementById('latest')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        if (!data.is_read) {
            await updateState(article, { is_read: true });
            selectedArticle.value.is_read = true;
        }
    } catch (error) {
        actionMessage.value = error.message;
    }
}

/**
 * Open the adjacent article in the current queue.
 *
 * @param {number} direction The queue direction, either -1 or 1.
 * @returns {Promise<void>} Resolves after the adjacent article is loaded.
 */
async function openAdjacentArticle(direction) {
    const nextIndex = selectedArticleIndex.value + direction;
    const nextArticle = articles.value[nextIndex];

    if (!nextArticle) {
        return;
    }

    await openArticle(nextArticle);
}

/**
 * Handle desktop article-triage shortcuts without intercepting text entry.
 *
 * @param {KeyboardEvent} event The keyboard event to interpret.
 * @returns {Promise<void>} Resolves after a shortcut action completes.
 */
async function handleKeyboardShortcut(event) {
    const target = event.target;
    const isTyping = target instanceof HTMLElement
        && (['INPUT', 'SELECT', 'TEXTAREA'].includes(target.tagName) || target.isContentEditable);

    if (isTyping || event.metaKey || event.ctrlKey || event.altKey) {
        return;
    }

    const key = event.key.toLowerCase();
    if (key === 'escape') {
        if (navigationOpen.value) {
            closeNavigation();
        } else if (selectedArticle.value) {
            selectedArticle.value = null;
        }

        return;
    }

    if (key === 'j' || key === 'k') {
        event.preventDefault();
        if (!selectedArticle.value) {
            const article = key === 'j' ? articles.value[0] : articles.value.at(-1);
            if (article) {
                await openArticle(article);
            }

            return;
        }

        await openAdjacentArticle(key === 'j' ? 1 : -1);

        return;
    }

    if (!selectedArticle.value) {
        return;
    }

    if (['m', 's', 'd'].includes(key)) {
        event.preventDefault();
    }
    if (key === 'm') {
        await updateState(selectedArticle.value, { is_read: !selectedArticle.value.is_read });
    } else if (key === 's') {
        await updateState(selectedArticle.value, { is_saved: !selectedArticle.value.is_saved });
    } else if (key === 'd') {
        if (selectedArticle.value.downloaded_at) {
            await removeDownload(selectedArticle.value);
        } else {
            await download(selectedArticle.value);
        }
    }
}

/**
 * Return the reader-facing content state for an article.
 *
 * @param {Object} article The article whose extraction state is displayed.
 * @returns {string} A concise content-state label.
 */
function extractionLabel(article) {
    if (article.extraction_status === 'available' && article.content_source === 'extracted') {
        return 'Full article';
    }
    if (article.extraction_status === 'failed') {
        return 'Feed excerpt, extraction failed';
    }
    if (article.extraction_status === 'fetching' || article.extraction_status === 'pending') {
        return 'Full article queued';
    }

    return 'Feed excerpt';
}

/**
 * Return a compact relative publication age for an article.
 *
 * @param {Object} article The article whose publication time is displayed.
 * @returns {string|null} A relative age and local timestamp, or null when unavailable.
 */
function publishedLabel(article) {
    if (!article.published_at) {
        return null;
    }

    const publishedAt = new Date(article.published_at);
    const publishedTimestamp = publishedAt.getTime();

    if (Number.isNaN(publishedTimestamp)) {
        return null;
    }

    const differenceInSeconds = Math.round((Date.now() - publishedTimestamp) / 1000);
    const absoluteDifference = Math.abs(differenceInSeconds);
    const units = [
        { limit: 60, divisor: 1, name: 'second' },
        { limit: 3600, divisor: 60, name: 'minute' },
        { limit: 86400, divisor: 3600, name: 'hour' },
        { limit: 604800, divisor: 86400, name: 'day' },
        { limit: 2629800, divisor: 604800, name: 'week' },
        { limit: 31557600, divisor: 2629800, name: 'month' },
        { limit: Number.POSITIVE_INFINITY, divisor: 31557600, name: 'year' },
    ];
    const unit = units.find(({ limit }) => absoluteDifference < limit) || units.at(-1);
    const value = Math.max(1, Math.floor(absoluteDifference / unit.divisor));
    const relativeTime = differenceInSeconds < 0
        ? `in ${value} ${unit.name}${value === 1 ? '' : 's'}`
        : `${value} ${unit.name}${value === 1 ? '' : 's'} ago`;

    if (absoluteDifference < 604800) {
        return relativeTime;
    }

    const exactTime = publishedAt.toLocaleString(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short',
    });

    return exactTime;
}

/**
 * Queue a fresh canonical-page extraction for the open article.
 *
 * @param {Object} article The article whose extraction should be retried.
 * @returns {Promise<void>} Resolves when the retry has been queued.
 */
async function retryArticleExtraction(article) {
    if (navigator.onLine === false) {
        actionMessage.value = 'Connect to Sinora before retrying article extraction.';
        return;
    }

    retryingArticleId.value = article.id;
    try {
        await request(`/articles/${article.id}/extract`, { method: 'POST' });
        article.extraction_status = 'pending';
        article.extraction_error = null;
        actionMessage.value = 'Full article extraction queued.';
    } catch (error) {
        actionMessage.value = error.message;
    } finally {
        retryingArticleId.value = null;
    }
}

/**
 * Refresh all configured feeds and reload the active queue.
 *
 * @returns {Promise<void>} Resolves when the refresh and reload finish.
 */
async function refresh() {
    if (!token.value) {
        return;
    }

    refreshing.value = true;
    actionMessage.value = 'Refreshing feeds…';
    try {
        const queued = await request('/refresh', { method: 'POST' });
        let pending = false;
        if (queued.queued > 0) {
            for (let attempt = 0; attempt < 20; attempt++) {
                await new Promise((resolve) => window.setTimeout(resolve, 1000));
                const navigationData = await request('/navigation');
                feeds.value = navigationData.feeds || [];
                navigationTags.value = navigationData.tags || [];
                pending = feeds.value.some((feed) => feed.health_status === 'pending');
                if (!pending) {
                    break;
                }
            }
        }

        await loadReader(activeFilter.value);
        actionMessage.value = queued.queued === 0
            ? 'No feeds are waiting to refresh.'
            : pending ? 'Some feeds are still refreshing.' : 'Latest articles updated.';
    } catch (error) {
        actionMessage.value = error.message;
    } finally {
        refreshing.value = false;
    }
}

/**
 * Mark all articles from active feeds as read for the current account.
 *
 * @returns {Promise<void>} Resolves when the bulk state change is complete.
 */
async function markAllRead() {
    if (navigator.onLine === false) {
        actionMessage.value = 'Connect to Sinora before marking articles as read.';
        return;
    }
    if (!window.confirm('Mark all articles from active feeds as read?')) {
        return;
    }

    markingAllRead.value = true;
    try {
        const data = await request('/articles/mark-all-read', { method: 'POST' });
        articles.value.forEach((article) => {
            article.is_read = true;
        });
        actionMessage.value = data.updated === 1
            ? '1 article marked as read.'
            : `${data.updated} articles marked as read.`;
    } catch (error) {
        actionMessage.value = error.message;
    } finally {
        markingAllRead.value = false;
    }
}

/**
 * Queue a retry for one feed after a failed refresh.
 *
 * @param {Object} feed The feed to retry.
 * @returns {Promise<void>} Resolves when the retry has been queued.
 */
async function retryFeed(feed) {
    retryingFeedId.value = feed.id;
    try {
        await request(`/feeds/${feed.id}/refresh`, { method: 'POST' });
        feed.health_status = 'pending';
        feed.last_error = null;
        actionMessage.value = `Refresh queued for ${feed.title}.`;
    } catch (error) {
        actionMessage.value = error.message;
    } finally {
        retryingFeedId.value = null;
    }
}

/**
 * Remove a feed subscription while preserving its articles.
 *
 * @param {Object} feed The feed to unsubscribe.
 * @returns {Promise<void>} Resolves when the feed is hidden from active feeds.
 */
async function unsubscribeFeed(feed) {
    if (!window.confirm('Remove "' + feed.title + '" from your feeds? Its articles will be kept.')) {
        return;
    }

    unsubscribingFeedId.value = feed.id;
    try {
        await request('/feeds/' + feed.id, { method: 'DELETE' });
        automaticOffline.value = {
            ...automaticOffline.value,
            feedIds: automaticOffline.value.feedIds.filter((feedId) => feedId !== feed.id),
        };
        writeAutomaticOfflinePreferences();
        actionMessage.value = 'Feed removed; its articles were kept.';
        await loadReader(activeFilter.value);
    } catch (error) {
        actionMessage.value = error.message;
    } finally {
        unsubscribingFeedId.value = null;
    }
}

/**
 * Load or hide the recent refresh history for one feed.
 *
 * @param {Object} feed The feed whose history should be displayed.
 * @returns {Promise<void>} Resolves when the history has been loaded.
 */
async function toggleFeedHistory(feed) {
    if (feedHistory.value[feed.id]) {
        const nextHistory = { ...feedHistory.value };
        delete nextHistory[feed.id];
        feedHistory.value = nextHistory;
        return;
    }

    loadingFeedHistoryId.value = feed.id;
    try {
        const history = await request(`/feeds/${feed.id}/refresh-history`);
        feedHistory.value = { ...feedHistory.value, [feed.id]: history };
    } catch (error) {
        actionMessage.value = error.message;
    } finally {
        loadingFeedHistoryId.value = null;
    }
}

/**
 * Download every article currently available in one feed.
 *
 * @param {Object} feed The feed whose articles should be stored locally.
 * @param {boolean} silent Whether to suppress the per-feed status message.
 * @returns {Promise<boolean>} Whether the feed download completed.
 */
async function downloadFeed(feed, silent = false) {
    if (navigator.onLine === false) {
        actionMessage.value = 'Connect to Sinora before downloading a feed.';
        return false;
    }

    downloadingFeedId.value = feed.id;
    try {
        const downloaded = await downloadCollection(`/feeds/${feed.id}/download`);
        if (!silent) {
            actionMessage.value = `${downloaded} article${downloaded === 1 ? '' : 's'} downloaded from ${feed.title}.`;
        }
        if (activeFilter.value === 'downloads') {
            await loadReader('downloads');
        }
        return true;
    } catch (error) {
        actionMessage.value = error.message;
        return false;
    } finally {
        downloadingFeedId.value = null;
    }
}

/**
 * Download every article belonging to a tag's feeds.
 *
 * @param {Object} tag The tag whose articles should be stored locally.
 * @param {boolean} silent Whether to suppress the per-tag status message.
 * @returns {Promise<boolean>} Whether the tag download completed.
 */
async function downloadTag(tag, silent = false) {
    if (navigator.onLine === false) {
        actionMessage.value = 'Connect to Sinora before downloading a tag.';
        return false;
    }

    downloadingTagId.value = tag.id;
    try {
        const downloaded = await downloadCollection(`/tags/${tag.id}/download`);
        if (!silent) {
            actionMessage.value = `${downloaded} article${downloaded === 1 ? '' : 's'} downloaded for ${tag.name}.`;
        }
        if (activeFilter.value === 'downloads') {
            await loadReader('downloads');
        }
        return true;
    } catch (error) {
        actionMessage.value = error.message;
        return false;
    } finally {
        downloadingTagId.value = null;
    }
}

/**
 * Download a feed or tag through bounded API pages and store each page locally.
 *
 * @param {string} path The collection download endpoint.
 * @returns {Promise<number>} The total number of articles stored locally.
 */
async function downloadCollection(path) {
    let cursor = null;
    let downloaded = 0;

    do {
        const params = new URLSearchParams({ limit: '100' });
        if (cursor) {
            params.set('cursor', cursor);
        }

        const data = await request(`${path}?${params.toString()}`, { method: 'POST' });
        await Promise.all(data.articles.map((article) => saveOfflineArticle(article)));
        downloaded += data.downloaded;
        cursor = data.next_cursor;
    } while (cursor);

    return downloaded;
}

/**
 * Download all currently selected feeds and tags for offline reading.
 *
 * @returns {Promise<void>} Resolves after the selected scopes are processed.
 */
async function syncAutomaticOfflineDownloads() {
    if (!token.value || navigator.onLine === false) {
        return;
    }

    const selectedFeeds = feeds.value.filter((feed) => isAutomaticFeed(feed));
    const selectedTags = tags.value.filter((tag) => isAutomaticTag(tag));
    if (!selectedFeeds.length && !selectedTags.length) {
        return;
    }

    actionMessage.value = 'Syncing automatic offline downloads…';
    let allSynced = true;
    for (const feed of selectedFeeds) {
        allSynced = await downloadFeed(feed, true) && allSynced;
    }
    for (const tag of selectedTags) {
        allSynced = await downloadTag(tag, true) && allSynced;
    }
    actionMessage.value = allSynced
        ? 'Automatic offline downloads synced.'
        : 'Automatic offline downloads partially synced.';
}

/**
 * Persist a read or saved state change for an article.
 *
 * @param {Object} article The article whose state should change.
 * @param {Object} state The partial state mutation to persist.
 * @returns {Promise<void>} Resolves when the local article state is updated.
 */
async function updateState(article, state) {
    const payload = {
        article_id: article.id,
        ...state,
        client_updated_at: new Date().toISOString(),
    };

    if (navigator.onLine === false) {
        Object.assign(article, state);
        queueSyncMutation(payload);
        actionMessage.value = 'State saved offline; it will sync when online.';
        return;
    }

    try {
        await request('/sync/push', {
            method: 'POST',
            body: JSON.stringify({
                mutations: [{ id: crypto.randomUUID(), type: 'article_state', payload }],
            }),
        });
        Object.assign(article, state);
    } catch (error) {
        if (isNetworkFailure(error)) {
            Object.assign(article, state);
            queueSyncMutation(payload);
            actionMessage.value = 'State saved offline; it will sync when online.';
            return;
        }

        actionMessage.value = error.message;
    }
}

/**
 * Mark an article for offline reading.
 *
 * @param {Object} article The article to add to downloads.
 * @returns {Promise<void>} Resolves when the download marker is stored.
 */
async function download(article) {
    try {
        if (navigator.onLine === false) {
            article.downloaded_at = new Date().toISOString();
            await saveOfflineArticle(article);
            queueSyncMutation({
                article_id: article.id,
                downloaded_at: article.downloaded_at,
                client_updated_at: new Date().toISOString(),
            });
            actionMessage.value = 'Article saved locally for offline reading.';
            return;
        }

        const data = await request(`/articles/${article.id}/download`, { method: 'POST' });
        await saveOfflineArticle(data.article);
        article.downloaded_at = data.downloaded_at;
        actionMessage.value = 'Article downloaded for offline reading.';
    } catch (error) {
        if (isNetworkFailure(error)) {
            article.downloaded_at = new Date().toISOString();
            await saveOfflineArticle(article);
            queueSyncMutation({
                article_id: article.id,
                downloaded_at: article.downloaded_at,
                client_updated_at: new Date().toISOString(),
            });
            actionMessage.value = 'Article saved offline; it will sync when online.';
            return;
        }

        actionMessage.value = error.message;
    }
}

/**
 * Remove an article from local and server-backed offline downloads.
 *
 * @param {Object} article The article to remove from offline reading.
 * @returns {Promise<void>} Resolves when the local copy has been removed.
 */
async function removeDownload(article) {
    removingDownloadId.value = article.id;
    let queuedForSync = false;
    try {
        if (navigator.onLine) {
            try {
                await request(`/articles/${article.id}/download`, { method: 'DELETE' });
            } catch (error) {
                if (!isNetworkFailure(error)) {
                    throw error;
                }

                queueSyncMutation({
                    article_id: article.id,
                    downloaded_at: null,
                    client_updated_at: new Date().toISOString(),
                });
                queuedForSync = true;
            }
        } else {
            queueSyncMutation({
                article_id: article.id,
                downloaded_at: null,
                client_updated_at: new Date().toISOString(),
            });
            queuedForSync = true;
        }
        await removeOfflineArticle(article);
        article.downloaded_at = null;
        actionMessage.value = queuedForSync
            ? 'Article removed locally; server state will sync when online.'
            : 'Article removed from offline reading.';
        if (activeFilter.value === 'downloads') {
            await loadReader('downloads');
        }
    } catch (error) {
        actionMessage.value = error.message;
    } finally {
        removingDownloadId.value = null;
    }
}

/**
 * Toggle one article in the bulk-action selection.
 *
 * @param {number} articleId The article identifier to toggle.
 */
function toggleArticleSelection(articleId) {
    selectedArticleIds.value = selectedArticleIds.value.includes(articleId)
        ? selectedArticleIds.value.filter((id) => id !== articleId)
        : [...selectedArticleIds.value, articleId];
}

/**
 * Select or clear every article currently visible in the queue.
 */
function toggleAllArticleSelection() {
    selectedArticleIds.value = allArticlesSelected.value ? [] : articles.value.map((article) => article.id);
}

/**
 * Apply a bulk action to the selected queue articles.
 *
 * @param {string} action The server-supported bulk action.
 * @returns {Promise<void>} Resolves after the selected articles are updated.
 */
async function applyBulkAction(action) {
    if (!selectedArticleCount.value || bulkActionInProgress.value) {
        return;
    }

    bulkActionInProgress.value = true;
    const selectedArticles = articles.value.filter((article) => selectedArticleIds.value.includes(article.id));
    try {
        if (navigator.onLine === false) {
            actionMessage.value = 'Bulk actions need a connection. Reconnect to continue.';
            return;
        }

        await request('/articles/bulk-action', {
            method: 'POST',
            body: JSON.stringify({ article_ids: selectedArticleIds.value, action }),
        });
        if (action === 'download') {
            await Promise.all(selectedArticles.map((article) => saveOfflineArticle(article)));
        } else if (action === 'remove_download') {
            await Promise.all(selectedArticles.map((article) => removeOfflineArticle(article)));
        }

        selectedArticles.forEach((article) => {
            if (action === 'mark_read') article.is_read = true;
            if (action === 'mark_unread') article.is_read = false;
            if (action === 'save') article.is_saved = true;
            if (action === 'unsave') article.is_saved = false;
            if (action === 'download') article.downloaded_at = new Date().toISOString();
            if (action === 'remove_download') article.downloaded_at = null;
        });
        const count = selectedArticleCount.value;
        actionMessage.value = `${count} article${count === 1 ? '' : 's'} updated.`;
        selectedArticleIds.value = [];
        await loadReader();
    } catch (error) {
        actionMessage.value = error.message;
    } finally {
        bulkActionInProgress.value = false;
    }
}

/**
 * Queue the URL currently entered in the capture form.
 *
 * @returns {Promise<void>} Resolves when the capture has been accepted.
 */
async function capture() {
    if (!captureUrl.value) {
        return;
    }

    try {
        const queued = await submitCapture(captureUrl.value);
        captureUrl.value = '';
        actionMessage.value = queued ? 'Saved offline; it will sync when online.' : 'Saved to Sinora.';
    } catch (error) {
        actionMessage.value = error.message;
    }
}

/**
 * Download the authenticated feed list as an OPML file.
 *
 * @returns {Promise<void>} Resolves when the browser download is started.
 */
async function exportOpml() {
    exportingOpml.value = true;
    try {
        const response = await fetch('/api/opml/export', {
            headers: {
                Accept: 'application/xml',
                ...(token.value ? { Authorization: `Bearer ${token.value}` } : {}),
            },
        });
        if (response.status === 401) {
            signOut();
            throw new Error('Please sign in again.');
        }
        if (!response.ok) {
            throw new Error('Unable to export feeds.');
        }

        const objectUrl = URL.createObjectURL(await response.blob());
        const link = document.createElement('a');
        link.href = objectUrl;
        link.download = 'sinora-feeds.opml';
        link.click();
        URL.revokeObjectURL(objectUrl);
        actionMessage.value = 'OPML export downloaded.';
    } catch (error) {
        actionMessage.value = error.message;
    } finally {
        exportingOpml.value = false;
    }
}

/**
 * Flush pending captures when the browser regains connectivity.
 */
async function handleOnline() {
    updateConnectivity(true);
    await flushCaptureQueue();
    await syncStateAfterReconnect();
    await syncAutomaticOfflineDownloads();
}

/**
 * Mark the reader offline without clearing locally stored content.
 */
function handleOffline() {
    updateConnectivity(false);
}

onMounted(async () => {
    window.addEventListener('online', handleOnline);
    window.addEventListener('offline', handleOffline);
    window.addEventListener('keydown', handleKeyboardShortcut);
    systemThemeQuery.addEventListener('change', handleSystemThemeChange);
    await updateOfflineArticleCount();
    if (navigator.onLine === false && token.value) {
        activeFilter.value = 'downloads';
    }
    await loadReader(activeFilter.value);
    if (navigator.onLine) {
        await refresh();
    }
    await syncStateAfterReconnect();
    await syncAutomaticOfflineDownloads();
});

onUnmounted(() => {
    window.removeEventListener('online', handleOnline);
    window.removeEventListener('offline', handleOffline);
    window.removeEventListener('keydown', handleKeyboardShortcut);
    systemThemeQuery.removeEventListener('change', handleSystemThemeChange);
    document.body.style.overflow = '';
});

watch(navigationOpen, (open) => {
    document.body.style.overflow = open ? 'hidden' : '';
});
</script>

<template>
    <main v-if="!token" class="auth-shell">
        <section class="auth-card" aria-labelledby="sign-in-heading">
            <h1 id="sign-in-heading">Sinora</h1>
            <p class="muted">Sign in to keep your reading queue private and in sync.</p>
            <form @submit.prevent="signIn">
                <label for="email">Email</label>
                <input id="email" v-model="email" type="email" autocomplete="email" required>
                <label for="password">Password</label>
                <input id="password" v-model="password" type="password" autocomplete="current-password" required>
                <p v-if="loginError" class="error" role="alert">{{ loginError }}</p>
                <UiButton type="submit">Sign in</UiButton>
            </form>
            <button class="quiet-button theme-toggle" type="button" :aria-label="theme === 'dark' ? 'Use light mode' : 'Use dark mode'" @click="toggleTheme">
                {{ theme === 'dark' ? 'Light mode' : 'Dark mode' }}
            </button>
        </section>
    </main>
    <main v-else class="sinora-shell">
        <header class="app-header">
            <div class="brand-mark" aria-label="Sinora">
                <svg viewBox="0 0 100 100" role="img" aria-label="Sinora" focusable="false">
                    <rect width="100" height="100" fill="var(--primary)" />
                    <text x="50" y="73" text-anchor="middle" fill="var(--primary-foreground)" font-family="Georgia, 'Times New Roman', serif" font-size="68" font-weight="600">S</text>
                </svg>
            </div>
            <div class="app-header-actions">
                <button class="refresh-toggle" type="button" :disabled="refreshing || !isOnline" aria-label="Refresh feeds" title="Refresh feeds" @click="refresh">
                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                        <path d="M20 11a8 8 0 0 0-14.9-4L4 9" />
                        <path d="M4 4v5h5" />
                        <path d="M4 13a8 8 0 0 0 14.9 4L20 15" />
                        <path d="M20 20v-5h-5" />
                    </svg>
                </button>
                <button
                    ref="navigationToggle"
                    class="navigation-toggle"
                    type="button"
                    aria-controls="reader-navigation"
                    :aria-expanded="navigationOpen"
                    :aria-label="navigationOpen ? 'Close navigation' : 'Open navigation'"
                    title="Navigation"
                    @click="toggleNavigation"
                >
                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                        <path d="M4 6h16M4 12h16M4 18h16" />
                    </svg>
                </button>
            </div>
        </header>
        <button v-show="navigationOpen" class="navigation-backdrop" type="button" aria-label="Close navigation" tabindex="-1" @click="closeNavigation"></button>
        <aside v-show="navigationOpen" ref="navigationPanel" id="reader-navigation" class="sidebar" role="dialog" aria-modal="true" aria-label="Navigation" @keydown="handleNavigationKeydown">
            <div class="navigation-panel-header">
                <div class="navigation-brand">
                    <div class="brand-mark brand-mark-small" aria-hidden="true">
                        <svg viewBox="0 0 100 100" focusable="false">
                            <rect width="100" height="100" fill="var(--primary)" />
                            <text x="50" y="73" text-anchor="middle" fill="var(--primary-foreground)" font-family="Georgia, 'Times New Roman', serif" font-size="68" font-weight="600">S</text>
                        </svg>
                    </div>
                    <div>
                        <p class="navigation-panel-title">Your library</p>
                        <p class="muted">Feeds, saved stories and downloads</p>
                    </div>
                </div>
                <button class="navigation-close" type="button" aria-label="Close navigation" title="Close navigation" @click="closeNavigation">
                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                        <path d="m6 6 12 12M18 6 6 18" />
                    </svg>
                </button>
            </div>
            <div class="navigation-columns">
                <div class="navigation-column">
                    <h2 class="navigation-section-label">Library</h2>
                    <nav aria-label="Sinora sections">
                        <button v-for="filter in filters" :key="filter.key" class="nav-link" :class="{ active: activeFilter === filter.key && !activeFeedId && !activeTagId && !managingFeeds }" type="button" @click="selectFilter(filter.key)">
                            {{ filter.label }} <span>{{ articleCounts[filter.key] || 0 }}</span>
                        </button>
                    </nav>
                </div>
                <div class="navigation-column navigation-feeds">
                    <div class="navigation-section-heading">
                        <h2 class="navigation-section-label">Feeds</h2>
                        <button class="text-action" type="button" @click="openFeedManagement">Manage feeds</button>
                    </div>
                    <label class="sr-only" for="feed-search">Find a feed</label>
                    <input id="feed-search" v-model="feedSearch" type="search" placeholder="Find a feed…">
                    <nav aria-label="Feed sources">
                        <button v-for="feed in visibleFeeds" :key="'source-feed-' + feed.id" class="nav-link nav-link-source" :class="{ active: activeFeedId === feed.id }" type="button" @click="selectFeed(feed)">
                            <span class="feed-nav-label"><span>{{ feed.title }}</span><small>{{ feedAddress(feed) }}</small></span>
                            <span class="feed-nav-count">{{ feed.unread_count || 0 }}</span>
                        </button>
                        <p v-if="!visibleFeeds.length" class="navigation-empty">{{ feeds.length ? 'No matching feeds.' : 'No feeds yet. Add one in Manage feeds.' }}</p>
                    </nav>
                    <details class="navigation-tags" v-if="tags.length">
                        <summary>Tags <span>{{ tags.length }}</span></summary>
                        <nav aria-label="Feed tags">
                            <button v-for="tag in tags" :key="'source-tag-' + tag.id" class="nav-link" :class="{ active: activeTagId === tag.id }" type="button" @click="selectTag(tag)">
                                <span># {{ tag.name }}</span><span>{{ tag.unread_count || 0 }}</span>
                            </button>
                        </nav>
                    </details>
                    <p v-else class="navigation-empty">Tags help group your feeds.</p>
                </div>
            </div>
            <details class="navigation-settings">
                <summary>Settings and offline reading</summary>
                <section class="offline-summary" aria-labelledby="offline-summary-heading">
                    <h2 id="offline-summary-heading" class="navigation-section-label">Offline reading</h2>
                    <p class="offline-summary-line"><strong>{{ offlineArticleCount }}</strong> article{{ offlineArticleCount === 1 ? '' : 's' }} stored on this device</p>
                    <p class="offline-summary-line">{{ automaticOffline.feedIds.length + automaticOffline.tagIds.length }} automatic scope{{ automaticOffline.feedIds.length + automaticOffline.tagIds.length === 1 ? '' : 's' }}</p>
                    <p class="offline-summary-line">Last sync: {{ offlineLastSyncedAt ? new Date(offlineLastSyncedAt).toLocaleString() : 'Not synced yet' }}</p>
                    <p class="offline-summary-line">Storage: {{ formatStorageSize(offlineStorageUsage) }}<span v-if="offlineStorageQuota"> of {{ formatStorageSize(offlineStorageQuota) }}</span></p>
                    <button class="quiet-button" type="button" :disabled="!offlineArticleCount" @click="clearOfflineStorage">Clear local downloads</button>
                </section>
                <section class="queue-layout-settings" aria-labelledby="queue-layout-heading">
                    <h2 id="queue-layout-heading" class="navigation-section-label">Queue layout</h2>
                    <div class="queue-layout-options" role="group" aria-label="Queue layout">
                        <button class="quiet-button" type="button" :aria-pressed="queueLayout === 'comfortable'" @click="setQueueLayout('comfortable')">Comfortable</button>
                        <button class="quiet-button" type="button" :aria-pressed="queueLayout === 'compact'" @click="setQueueLayout('compact')">Compact</button>
                    </div>
                </section>
                <section class="keyboard-shortcuts" aria-labelledby="keyboard-shortcuts-heading">
                    <h2 id="keyboard-shortcuts-heading" class="navigation-section-label">Keyboard shortcuts</h2>
                    <p><kbd>J</kbd><kbd>K</kbd> Move between articles</p>
                    <p><kbd>M</kbd> Read or unread <kbd>S</kbd> Save</p>
                    <p><kbd>D</kbd> Download <kbd>Esc</kbd> Close</p>
                </section>
                <button class="quiet-button" type="button" @click="signOut">Sign out</button>
                <button class="quiet-button theme-toggle" type="button" :aria-label="theme === 'dark' ? 'Use light mode' : 'Use dark mode'" @click="toggleTheme">
                    {{ theme === 'dark' ? 'Light mode' : 'Dark mode' }}
                </button>
            </details>
        </aside>
        <section id="latest" class="content" :class="{ 'is-managing-feeds': managingFeeds }" aria-labelledby="latest-heading">
            <header class="content-header">
                <div v-if="selectedArticle">
                    <button class="back-button" type="button" @click="selectedArticle = null">Back to queue</button>
                    <h2 id="latest-heading">Reading article</h2>
                </div>
                <div v-else>
                    <h2 id="latest-heading">{{ managingFeeds ? 'Your feeds' : (searchQuery ? 'Search results' : activeScopeLabel) }}</h2>
                    <p v-if="!managingFeeds && !searchQuery" class="queue-count">{{ articles.length }} stories</p>
                </div>
                <div class="content-header-actions">
                    <span v-if="!managingFeeds" class="connectivity-status" :class="{ 'is-offline': !isOnline }" role="status">
                        {{ isOnline ? 'Online' : `Offline, ${offlineArticleCount} downloaded` }}
                    </span>
                    <button v-if="managingFeeds" class="quiet-button" type="button" @click="closeFeedManagement">Back to reading</button>
                    <button v-else-if="!selectedArticle" class="quiet-button" type="button" :aria-pressed="selectionMode" @click="toggleSelectionMode">
                        {{ selectionMode ? 'Done selecting' : 'Select' }}
                    </button>
                </div>
            </header>
            <section v-if="managingFeeds" id="feed-management" class="feed-management" aria-labelledby="feed-management-heading">
                <div class="feed-management-intro">
                    <div>
                        <h3 id="feed-management-heading">Subscriptions</h3>
                        <p>Add a feed or keep your current subscriptions up to date.</p>
                    </div>
                    <span class="feed-total">{{ feeds.length }} feeds</span>
                </div>
                <form class="feed-form feed-add-form" @submit.prevent="addFeed">
                    <label for="feed-url">Feed address</label>
                    <input id="feed-url" v-model="feedUrl" type="url" placeholder="Paste an RSS or Atom feed URL" required>
                    <div class="feed-tag-fields">
                        <label class="sr-only" for="feed-tag">Add to a tag</label>
                        <select id="feed-tag" v-model="feedTagId" aria-label="Existing feed tag" @change="feedTagName = ''">
                            <option value="">No tag</option>
                            <option v-for="tag in tags" :key="tag.id" :value="String(tag.id)">{{ tag.name }}</option>
                        </select>
                        <label class="sr-only" for="new-feed-tag">Create a new tag</label>
                        <input id="new-feed-tag" v-model="feedTagName" type="text" maxlength="100" placeholder="Or create a new tag" @input="feedTagId = ''">
                    </div>
                    <UiButton type="submit" :disabled="addingFeed">{{ addingFeed ? 'Adding feed…' : 'Add feed' }}</UiButton>
                </form>
                <div class="feed-management-toolbar">
                    <label class="sr-only" for="feed-search">Search subscriptions</label>
                    <input id="feed-search" v-model="feedSearch" type="search" placeholder="Search subscriptions…">
                    <span>{{ visibleFeeds.length }} shown</span>
                </div>
                <p v-if="loading" class="empty-state">Loading feeds…</p>
                <p v-else-if="!visibleFeeds.length" class="empty-state">{{ feeds.length ? 'No feeds match this search.' : 'You have not added any feeds yet.' }}</p>
                <ul v-else class="managed-feed-list" aria-label="Feed subscriptions">
                    <li v-for="feed in visibleFeeds" :key="'managed-' + feed.id" class="managed-feed">
                        <div class="managed-feed-heading">
                            <button class="managed-feed-title" type="button" @click="selectFeed(feed)">{{ feed.title }}</button>
                            <UiBadge :variant="feed.health_status === 'error' ? 'destructive' : 'secondary'">{{ feed.health_status }}</UiBadge>
                        </div>
                        <p class="managed-feed-address">{{ feedAddress(feed) }}</p>
                        <p v-if="feed.last_error" class="feed-error">{{ feed.last_error }}</p>
                        <p v-if="feed.last_fetched_at" class="feed-fetched">Last refreshed {{ new Date(feed.last_fetched_at).toLocaleString() }}</p>
                        <div class="managed-feed-actions">
                            <button class="quiet-button" type="button" :disabled="retryingFeedId === feed.id" @click="retryFeed(feed)">
                                {{ retryingFeedId === feed.id ? 'Queueing…' : (feed.health_status === 'error' ? 'Retry refresh' : 'Refresh now') }}
                            </button>
                            <button class="quiet-button destructive-action" type="button" :disabled="unsubscribingFeedId === feed.id" @click="unsubscribeFeed(feed)">
                                {{ unsubscribingFeedId === feed.id ? 'Removing…' : 'Remove' }}
                            </button>
                            <details class="managed-feed-more">
                                <summary>More</summary>
                                <div>
                                    <button class="quiet-button" type="button" :disabled="downloadingFeedId === feed.id" @click="downloadFeed(feed)">
                                        {{ downloadingFeedId === feed.id ? 'Downloading…' : 'Download articles' }}
                                    </button>
                                    <button class="quiet-button" type="button" :aria-pressed="isAutomaticFeed(feed)" @click="toggleAutomaticFeed(feed)">
                                        {{ isAutomaticFeed(feed) ? 'Offline sync on' : 'Keep offline' }}
                                    </button>
                                    <button class="quiet-button" type="button" :disabled="loadingFeedHistoryId === feed.id" @click="toggleFeedHistory(feed)">
                                        {{ loadingFeedHistoryId === feed.id ? 'Loading history…' : (feedHistory[feed.id] ? 'Hide refresh history' : 'Refresh history') }}
                                    </button>
                                </div>
                                <ol v-if="feedHistory[feed.id]" class="feed-history" :aria-label="`Refresh history for ${feed.title}`">
                                    <li v-for="refreshRun in feedHistory[feed.id]" :key="refreshRun.id">
                                        <span :class="`feed-history-status feed-history-status-${refreshRun.status}`">{{ refreshRun.status }}</span>
                                        <time :datetime="refreshRun.created_at">{{ new Date(refreshRun.created_at).toLocaleString() }}</time>
                                        <span v-if="refreshRun.status === 'succeeded'">{{ refreshRun.articles_count }} articles</span>
                                        <span v-else-if="refreshRun.error" class="feed-history-error">{{ refreshRun.error }}</span>
                                    </li>
                                </ol>
                            </details>
                        </div>
                    </li>
                </ul>
                <section v-if="tags.length" class="managed-tags" aria-labelledby="tags-heading">
                    <h3 id="tags-heading">Tags</h3>
                    <div v-for="tag in tags" :key="'managed-tag-' + tag.id" class="managed-tag">
                        <template v-if="editingTagId === tag.id">
                            <label class="sr-only" :for="'tag-name-' + tag.id">Rename {{ tag.name }}</label>
                            <input :id="'tag-name-' + tag.id" v-model="editingTagName" type="text" maxlength="100">
                            <button class="quiet-button" type="button" :disabled="savingTagId === tag.id" @click="saveTag(tag)">{{ savingTagId === tag.id ? 'Saving…' : 'Save' }}</button>
                            <button class="quiet-button" type="button" @click="cancelTagEdit">Cancel</button>
                        </template>
                        <template v-else>
                            <span>{{ tag.name }}</span>
                            <button class="quiet-button" type="button" @click="startTagEdit(tag)">Rename</button>
                            <button class="quiet-button" type="button" :disabled="downloadingTagId === tag.id" @click="downloadTag(tag)">{{ downloadingTagId === tag.id ? 'Downloading…' : 'Download tag' }}</button>
                            <button class="quiet-button" type="button" :aria-pressed="isAutomaticTag(tag)" @click="toggleAutomaticTag(tag)">{{ isAutomaticTag(tag) ? 'Offline sync on' : 'Keep offline' }}</button>
                            <button class="quiet-button destructive-action" type="button" :disabled="deletingTagId === tag.id" @click="deleteTag(tag)">{{ deletingTagId === tag.id ? 'Deleting…' : 'Delete tag' }}</button>
                        </template>
                    </div>
                </section>
            </section>
            <template v-else-if="!selectedArticle">
                <form class="queue-search" @submit.prevent="searchArticles">
                    <label class="sr-only" for="article-search">Search your articles</label>
                    <input id="article-search" v-model="searchQuery" type="search" placeholder="Search articles, feeds or authors…">
                    <UiButton type="submit">Search</UiButton>
                    <button v-if="searchQuery" class="quiet-button" type="button" @click="clearSearch">Clear</button>
                </form>
                <details class="reader-tools">
                    <summary>Save a page</summary>
                <form class="capture-form" @submit.prevent="capture">
                    <label class="sr-only" for="capture-url">Save a URL to Sinora</label>
                    <input id="capture-url" v-model="captureUrl" type="url" placeholder="Save a page URL…">
                    <UiButton type="submit">Save URL</UiButton>
                </form>
                    <div class="reader-tools-actions">
                        <button class="quiet-button" type="button" :disabled="markingAllRead" @click="markAllRead">{{ markingAllRead ? 'Marking…' : 'Mark all as read' }}</button>
                        <button class="quiet-button" type="button" :disabled="exportingOpml" @click="exportOpml">{{ exportingOpml ? 'Exporting…' : 'Export OPML' }}</button>
                    </div>
                </details>
                <div v-if="selectionMode" class="bulk-actions" aria-label="Bulk article actions">
                    <label class="bulk-select-all">
                        <input type="checkbox" :checked="allArticlesSelected" :disabled="bulkActionInProgress" @change="toggleAllArticleSelection">
                        <span>Select all {{ articles.length }}</span>
                    </label>
                    <span v-if="selectedArticleCount" class="bulk-selection-count">{{ selectedArticleCount }} selected</span>
                    <div v-if="selectedArticleCount" class="bulk-primary-actions">
                        <button class="quiet-button" type="button" :disabled="bulkActionInProgress" @click="applyBulkAction('mark_read')">Mark read</button>
                        <button class="quiet-button" type="button" :disabled="bulkActionInProgress" @click="applyBulkAction('save')">Save</button>
                        <details class="bulk-more-actions">
                            <summary>More actions</summary>
                            <div class="article-actions">
                                <button class="quiet-button" type="button" :disabled="bulkActionInProgress" @click="applyBulkAction('mark_unread')">Mark unread</button>
                                <button class="quiet-button" type="button" :disabled="bulkActionInProgress" @click="applyBulkAction('unsave')">Unsave</button>
                                <button class="quiet-button" type="button" :disabled="bulkActionInProgress" @click="applyBulkAction('download')">Download</button>
                                <button class="quiet-button" type="button" :disabled="bulkActionInProgress" @click="applyBulkAction('remove_download')">Remove download</button>
                            </div>
                        </details>
                    </div>
                </div>
            <p v-if="pendingCaptureCount" class="status">{{ pendingCaptureCount }} capture{{ pendingCaptureCount === 1 ? '' : 's' }} waiting to sync.</p>
            <p v-if="pendingSyncCount" class="status">{{ pendingSyncCount }} state change{{ pendingSyncCount === 1 ? '' : 's' }} waiting to sync.</p>
            <p v-if="actionMessage" class="status" role="status">{{ actionMessage }}</p>
            <p v-if="loading" class="empty-state">Loading your feeds…</p>
            <p v-else-if="articles.length === 0" class="empty-state">No articles in this view. Refresh your feeds or save a page to Sinora.</p>
            <ul v-else class="article-list" :class="[`is-${queueLayout}`, { 'is-selecting': selectionMode }]">
                <li v-for="article in articles" :key="article.id" class="article-card" :class="{ 'is-read': article.is_read, 'has-image': article.image_url }">
                    <img v-if="article.image_url" class="article-card-image" :src="article.image_url" :alt="''" loading="lazy" decoding="async">
                    <div class="article-card-body">
                        <div class="article-card-context">
                            <label v-if="selectionMode" class="article-selection">
                                <input type="checkbox" :checked="selectedArticleIds.includes(article.id)" :disabled="bulkActionInProgress" :aria-label="`Select ${article.title}`" @change="toggleArticleSelection(article.id)">
                            </label>
                            <p class="article-source">{{ article.feed?.title }}</p>
                            <time v-if="publishedLabel(article)" class="article-age" :datetime="article.published_at">{{ publishedLabel(article) }}</time>
                            <div class="article-state-list" aria-label="Article state">
                                <span v-if="article.is_saved" class="article-state">Saved</span>
                                <span v-if="article.downloaded_at" class="article-state">Offline</span>
                            </div>
                            <div class="article-menu">
                                <details>
                                    <summary :aria-label="`Actions for ${article.title}`" :title="`Actions for ${article.title}`">
                                        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="5" cy="12" r="1"/><circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/></svg>
                                    </summary>
                                    <div class="article-menu-items">
                                        <button type="button" @click="updateState(article, { is_read: !article.is_read })">{{ article.is_read ? 'Mark unread' : 'Mark read' }}</button>
                                        <button type="button" @click="updateState(article, { is_saved: !article.is_saved })">{{ article.is_saved ? 'Remove from saved' : 'Save for later' }}</button>
                                        <button type="button" :disabled="removingDownloadId === article.id" @click="article.downloaded_at ? removeDownload(article) : download(article)">{{ removingDownloadId === article.id ? 'Removing…' : (article.downloaded_at ? 'Remove download' : 'Download for offline') }}</button>
                                    </div>
                                </details>
                            </div>
                        </div>
                        <h3><button class="article-title" type="button" @click="openArticle(article)">{{ article.title }}</button></h3>
                        <p class="article-meta"><span v-if="article.author">{{ article.author }}</span><span>{{ extractionLabel(article) }}</span></p>
                    </div>
                </li>
            </ul>
            </template>
            <template v-else>
                <p v-if="actionMessage" class="status" role="status">{{ actionMessage }}</p>
            <article v-if="selectedArticle" class="article-reader">
                <p class="article-source">{{ selectedArticle.feed?.title }}</p>
                <h3>{{ selectedArticle.title }}</h3>
                <p class="article-meta">
                    <span v-if="selectedArticle.author">{{ selectedArticle.author }}</span>
                    <span>{{ extractionLabel(selectedArticle) }}</span>
                    <time v-if="publishedLabel(selectedArticle)" :datetime="selectedArticle.published_at">{{ publishedLabel(selectedArticle) }}</time>
                </p>
                <div class="article-reader-toolbar">
                    <nav class="article-reader-navigation" aria-label="Article navigation">
                        <button class="quiet-button" type="button" :disabled="!hasPreviousArticle" @click="openAdjacentArticle(-1)">Previous</button>
                        <span v-if="selectedArticleIndex >= 0" class="article-position">{{ selectedArticleIndex + 1 }} of {{ articles.length }}</span>
                        <button class="quiet-button" type="button" :disabled="!hasNextArticle" @click="openAdjacentArticle(1)">Next</button>
                    </nav>
                    <div class="article-reader-actions" aria-label="Article actions">
                        <button class="quiet-button" type="button" @click="updateState(selectedArticle, { is_saved: !selectedArticle.is_saved })">
                            {{ selectedArticle.is_saved ? 'Unsave' : 'Save' }}
                        </button>
                        <button class="quiet-button" type="button" :disabled="removingDownloadId === selectedArticle.id" @click="selectedArticle.downloaded_at ? removeDownload(selectedArticle) : download(selectedArticle)">
                            {{ removingDownloadId === selectedArticle.id ? 'Removing…' : (selectedArticle.downloaded_at ? 'Remove download' : 'Download') }}
                        </button>
                    </div>
                </div>
                <div class="reading-controls" aria-label="Reading controls">
                    <span>Text size</span>
                    <button class="quiet-button" type="button" :aria-pressed="readingScale === 1" @click="setReadingScale(1)">Standard</button>
                    <button class="quiet-button" type="button" :aria-pressed="readingScale === 1.15" @click="setReadingScale(1.15)">Large</button>
                    <button class="quiet-button" type="button" :aria-pressed="readingScale === 1.3" @click="setReadingScale(1.3)">Larger</button>
                </div>
                <img v-if="selectedArticle.image_url" class="reader-image" :src="selectedArticle.image_url" alt="">
                <div class="article-content" :style="{ '--reading-scale': readingScale }" v-html="selectedContent"></div>
                <button v-if="selectedArticle.extraction_status === 'failed'" class="quiet-button" type="button" :disabled="retryingArticleId === selectedArticle.id" @click="retryArticleExtraction(selectedArticle)">
                    {{ retryingArticleId === selectedArticle.id ? 'Retrying…' : 'Retry full article' }}
                </button>
                <a class="source-link" :href="selectedArticle.url" target="_blank" rel="noreferrer">Read the original article ↗</a>
            </article>
            </template>
        </section>
    </main>
</template>

<style scoped>
:deep(button:focus-visible),
:deep(a:focus-visible),
:deep(input:focus-visible),
:deep(select:focus-visible),
:deep(summary:focus-visible) {
    outline: 2px solid var(--ring);
    outline-offset: 2px;
}

:deep(button:active:not(:disabled)),
:deep(a:active) {
    background-color: var(--accent);
}

:deep(button:disabled) {
    color: var(--muted-foreground);
    background: var(--muted);
    border-color: var(--border);
    cursor: not-allowed;
}

.content-header h2,
.article-card h3,
.article-reader h3 {
    min-width: 0;
    overflow-wrap: break-word;
    text-wrap: balance;
}
</style>
