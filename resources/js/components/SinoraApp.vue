<script setup>
import { computed, nextTick, onMounted, ref } from 'vue';
import { listOfflineArticles, removeOfflineArticle, saveOfflineArticle } from '../offlineStore';

const tokenKey = 'sinora_token';
const captureQueueKey = 'sinora_capture_queue';
const token = ref(localStorage.getItem(tokenKey));
const email = ref('sinora@example.test');
const password = ref('password');
const captureUrl = ref('');
const sharedTitle = ref('');
const sharedCapturePending = ref(false);
const loginError = ref('');
const actionMessage = ref('');
const feeds = ref([]);
const articles = ref([]);
const loading = ref(true);
const refreshing = ref(false);
const retryingFeedId = ref(null);
const retryingArticleId = ref(null);
const downloadingFeedId = ref(null);
const downloadingTagId = ref(null);
const removingDownloadId = ref(null);
const pendingCaptureCount = ref(readCaptureQueue().length);
const activeFilter = ref('latest');
const selectedArticle = ref(null);
const searchQuery = ref('');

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

const tags = computed(() => feeds.value
    .flatMap((feed) => feed.tags || [])
    .reduce((uniqueTags, tag) => uniqueTags.some((item) => item.id === tag.id) ? uniqueTags : [...uniqueTags, tag], []));

const selectedContent = computed(() => {
    if (!selectedArticle.value?.content) {
        return '<p>This feed did not provide article content. Open the source to continue reading.</p>';
    }

    const document = new DOMParser().parseFromString(selectedArticle.value.content, 'text/html');
    document.querySelectorAll('script, style, iframe, object, embed, form').forEach((element) => element.remove());
    document.querySelectorAll('*').forEach((element) => {
        [...element.attributes].forEach((attribute) => {
            if (attribute.name.toLowerCase().startsWith('on')) {
                element.removeAttribute(attribute.name);
            }
        });
    });
    document.querySelectorAll('a').forEach((link) => {
        const href = link.getAttribute('href') || '';
        if (!/^https?:\/\//i.test(href)) {
            link.removeAttribute('href');
        }
        link.setAttribute('target', '_blank');
        link.setAttribute('rel', 'noreferrer');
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

    try {
        const data = await request('/login', {
            method: 'POST',
            body: JSON.stringify({ email: email.value, password: password.value }),
        });

        token.value = data.token;
        localStorage.setItem(tokenKey, data.token);
        await loadReader();
    } catch (error) {
        loginError.value = error.message;
    }
}

/**
 * Clear the local session and reset the visible reader state.
 */
function signOut() {
    token.value = null;
    localStorage.removeItem(tokenKey);
    feeds.value = [];
    articles.value = [];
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
        const articlePath = params.toString() ? `/articles?${params.toString()}` : '/articles';
        const [feedData, articleData] = await Promise.all([
            navigator.onLine ? request('/feeds') : Promise.resolve(feeds.value),
            filter === 'downloads' && navigator.onLine === false
                ? listOfflineArticles()
                : request(articlePath),
        ]);
        feeds.value = feedData;
        articles.value = articleData;
        await captureSharedPage();
        await flushCaptureQueue();
    } catch (error) {
        actionMessage.value = error.message;
    } finally {
        loading.value = false;
    }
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
    try {
        const queue = JSON.parse(localStorage.getItem(captureQueueKey) || '[]');
        return Array.isArray(queue) ? queue : [];
    } catch {
        return [];
    }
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
    const queue = readCaptureQueue();
    if (!queue.some((capture) => capture.url === url)) {
        queue.push({ url, title });
        writeCaptureQueue(queue);
    }
}

/**
 * Identify failures that are safe to retry when connectivity returns.
 *
 * @param {Error} error The failed request error.
 * @returns {boolean} Whether the failure represents unavailable connectivity.
 */
function isNetworkFailure(error) {
    return navigator.onLine === false || error instanceof TypeError;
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
    while (queue.length > 0) {
        try {
            await request('/captures', {
                method: 'POST',
                body: JSON.stringify(queue[0]),
            });
            queue.shift();
            writeCaptureQueue(queue);
        } catch (error) {
            if (isNetworkFailure(error)) {
                return;
            }

            actionMessage.value = error.message;
            return;
        }
    }

    if (hadPendingCaptures && pendingCaptureCount.value === 0) {
        actionMessage.value = 'Offline captures synced.';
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
    activeFilter.value = filter;
    searchQuery.value = '';
    selectedArticle.value = null;
    await loadReader(filter);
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
        return 'Feed excerpt · extraction failed';
    }
    if (article.extraction_status === 'fetching' || article.extraction_status === 'pending') {
        return 'Full article queued';
    }

    return 'Feed excerpt';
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
    refreshing.value = true;
    actionMessage.value = 'Refreshing feeds…';
    try {
        await request('/refresh', { method: 'POST' });
        actionMessage.value = 'Feed refresh queued.';
    } catch (error) {
        actionMessage.value = error.message;
    } finally {
        refreshing.value = false;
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
 * Download every article currently available in one feed.
 *
 * @param {Object} feed The feed whose articles should be stored locally.
 * @returns {Promise<void>} Resolves when the feed download is complete.
 */
async function downloadFeed(feed) {
    if (navigator.onLine === false) {
        actionMessage.value = 'Connect to Sinora before downloading a feed.';
        return;
    }

    downloadingFeedId.value = feed.id;
    try {
        const data = await request(`/feeds/${feed.id}/download`, { method: 'POST' });
        await Promise.all(data.articles.map((article) => saveOfflineArticle(article)));
        actionMessage.value = `${data.downloaded} article${data.downloaded === 1 ? '' : 's'} downloaded from ${feed.title}.`;
        if (activeFilter.value === 'downloads') {
            await loadReader('downloads');
        }
    } catch (error) {
        actionMessage.value = error.message;
    } finally {
        downloadingFeedId.value = null;
    }
}

/**
 * Download every article belonging to a tag's feeds.
 *
 * @param {Object} tag The tag whose articles should be stored locally.
 * @returns {Promise<void>} Resolves when the tag download is complete.
 */
async function downloadTag(tag) {
    if (navigator.onLine === false) {
        actionMessage.value = 'Connect to Sinora before downloading a tag.';
        return;
    }

    downloadingTagId.value = tag.id;
    try {
        const data = await request(`/tags/${tag.id}/download`, { method: 'POST' });
        await Promise.all(data.articles.map((article) => saveOfflineArticle(article)));
        actionMessage.value = `${data.downloaded} article${data.downloaded === 1 ? '' : 's'} downloaded for ${tag.name}.`;
        if (activeFilter.value === 'downloads') {
            await loadReader('downloads');
        }
    } catch (error) {
        actionMessage.value = error.message;
    } finally {
        downloadingTagId.value = null;
    }
}

/**
 * Persist a read or saved state change for an article.
 *
 * @param {Object} article The article whose state should change.
 * @param {Object} state The partial state mutation to persist.
 * @returns {Promise<void>} Resolves when the local article state is updated.
 */
async function updateState(article, state) {
    try {
        await request(`/articles/${article.id}/state`, {
            method: 'PATCH',
            body: JSON.stringify(state),
        });
        Object.assign(article, state);
    } catch (error) {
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
            actionMessage.value = 'Article saved locally for offline reading.';
            return;
        }

        const data = await request(`/articles/${article.id}/download`, { method: 'POST' });
        await saveOfflineArticle(data.article);
        article.downloaded_at = data.downloaded_at;
        actionMessage.value = 'Article downloaded for offline reading.';
    } catch (error) {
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
    try {
        if (navigator.onLine) {
            await request(`/articles/${article.id}/download`, { method: 'DELETE' });
        }
        await removeOfflineArticle(article);
        article.downloaded_at = null;
        actionMessage.value = navigator.onLine
            ? 'Article removed from offline reading.'
            : 'Article removed locally; server state will sync when online.';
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
 * Flush pending captures when the browser regains connectivity.
 */
function handleOnline() {
    flushCaptureQueue();
}

onMounted(() => {
    window.addEventListener('online', handleOnline);
    loadReader();
});
</script>

<template>
    <main v-if="!token" class="auth-shell">
        <section class="auth-card" aria-labelledby="sign-in-heading">
            <p class="eyebrow">Personal reading space</p>
            <h1 id="sign-in-heading">Sinora</h1>
            <p class="muted">Sign in to keep your reading queue private and in sync.</p>
            <form @submit.prevent="signIn">
                <label for="email">Email</label>
                <input id="email" v-model="email" type="email" autocomplete="email" required>
                <label for="password">Password</label>
                <input id="password" v-model="password" type="password" autocomplete="current-password" required>
                <p v-if="loginError" class="error" role="alert">{{ loginError }}</p>
                <button class="primary-button" type="submit">Sign in</button>
            </form>
        </section>
    </main>
    <main v-else class="sinora-shell">
        <aside class="sidebar">
            <p class="eyebrow">Personal reader</p>
            <h1>Sinora</h1>
            <nav aria-label="Sinora sections">
                <a v-for="filter in filters" :key="filter.key" class="nav-link" :class="{ active: activeFilter === filter.key }" href="#latest" @click.prevent="selectFilter(filter.key)">
                    {{ filter.label }} <span v-if="filter.key === 'latest'">{{ articles.length }}</span>
                </a>
            </nav>
            <section class="feed-list" aria-labelledby="feeds-heading">
                <h2 id="feeds-heading">Feeds</h2>
                <p v-if="loading" class="muted">Loading feeds…</p>
                    <div v-for="feed in feeds" :key="feed.id" class="feed-entry">
                        <div class="feed-link">
                            <span>{{ feed.title }}</span>
                            <small :class="`feed-status feed-status-${feed.health_status}`">{{ feed.health_status }}</small>
                        </div>
                        <p v-if="feed.last_error" class="feed-error">{{ feed.last_error }}</p>
                        <button v-if="feed.health_status === 'error'" class="feed-retry" type="button" :disabled="retryingFeedId === feed.id" @click="retryFeed(feed)">
                            {{ retryingFeedId === feed.id ? 'Queueing…' : 'Retry feed' }}
                        </button>
                        <button class="feed-download" type="button" :disabled="downloadingFeedId === feed.id" @click="downloadFeed(feed)">
                            {{ downloadingFeedId === feed.id ? 'Downloading…' : 'Download feed' }}
                        </button>
                        <time v-if="feed.last_fetched_at" class="feed-fetched" :datetime="feed.last_fetched_at">Fetched {{ new Date(feed.last_fetched_at).toLocaleString() }}</time>
                    </div>
            </section>
            <section v-if="tags.length" class="feed-list" aria-labelledby="tags-heading">
                <h2 id="tags-heading">Tags</h2>
                <div v-for="tag in tags" :key="tag.id" class="feed-entry">
                    <div class="feed-link"><span>{{ tag.name }}</span></div>
                    <button class="feed-download" type="button" :disabled="downloadingTagId === tag.id" @click="downloadTag(tag)">
                        {{ downloadingTagId === tag.id ? 'Downloading…' : 'Download tag' }}
                    </button>
                </div>
            </section>
            <button class="quiet-button" type="button" @click="signOut">Sign out</button>
        </aside>
        <section id="latest" class="content" aria-labelledby="latest-heading">
            <header class="content-header">
                <div v-if="!selectedArticle">
                    <p class="eyebrow">Your reading queue</p>
                    <h2 id="latest-heading">{{ searchQuery ? 'Search results' : `${filters.find((filter) => filter.key === activeFilter)?.label} articles` }}</h2>
                </div>
                <div v-else>
                    <button class="back-button" type="button" @click="selectedArticle = null">← Back to queue</button>
                    <p class="eyebrow">{{ selectedArticle.feed?.title }}</p>
                    <h2 id="latest-heading">Reading article</h2>
                </div>
                <button class="quiet-button" type="button" :disabled="refreshing" @click="refresh">
                    {{ refreshing ? 'Refreshing…' : 'Refresh' }}
                </button>
            </header>
            <form v-if="!selectedArticle" class="capture-form" @submit.prevent="capture">
                <label class="sr-only" for="capture-url">Save a URL to Sinora</label>
                <input id="capture-url" v-model="captureUrl" type="url" placeholder="Save a page URL…">
                <button class="primary-button" type="submit">Save URL</button>
            </form>
            <form v-if="!selectedArticle" class="capture-form" @submit.prevent="searchArticles">
                <label class="sr-only" for="article-search">Search articles</label>
                <input id="article-search" v-model="searchQuery" type="search" placeholder="Search articles…">
                <button class="primary-button" type="submit">Search</button>
                <button v-if="searchQuery" class="quiet-button" type="button" @click="clearSearch">Clear</button>
            </form>
            <p v-if="pendingCaptureCount" class="status">{{ pendingCaptureCount }} capture{{ pendingCaptureCount === 1 ? '' : 's' }} waiting to sync.</p>
            <p v-if="actionMessage" class="status" role="status">{{ actionMessage }}</p>
            <article v-if="selectedArticle" class="article-reader">
                <p class="article-source">{{ selectedArticle.feed?.title }}</p>
                <h3>{{ selectedArticle.title }}</h3>
                <p class="article-meta">{{ selectedArticle.author || 'Unknown author' }} · {{ extractionLabel(selectedArticle) }}</p>
                <img v-if="selectedArticle.image_url" class="reader-image" :src="selectedArticle.image_url" alt="">
                <div class="article-content" v-html="selectedContent"></div>
                <button v-if="selectedArticle.extraction_status === 'failed'" class="quiet-button" type="button" :disabled="retryingArticleId === selectedArticle.id" @click="retryArticleExtraction(selectedArticle)">
                    {{ retryingArticleId === selectedArticle.id ? 'Retrying…' : 'Retry full article' }}
                </button>
                <a class="source-link" :href="selectedArticle.url" target="_blank" rel="noreferrer">Read the original article ↗</a>
            </article>
            <p v-else-if="loading" class="empty-state">Loading your feeds…</p>
            <p v-else-if="articles.length === 0" class="empty-state">No articles in this view. Refresh your feeds or save a page to Sinora.</p>
            <ul v-else class="article-list">
                <li v-for="article in articles" :key="article.id" class="article-card" :class="{ 'is-read': article.is_read }">
                    <div>
                        <p class="article-source">{{ article.feed?.title }}</p>
                        <h3><button class="article-title" type="button" @click="openArticle(article)">{{ article.title }}</button></h3>
                        <p class="article-meta">{{ article.author || 'Unknown author' }}</p>
                        <div class="article-actions">
                            <button class="quiet-button" type="button" @click="updateState(article, { is_read: !article.is_read })">
                                {{ article.is_read ? 'Mark unread' : 'Mark read' }}
                            </button>
                            <button class="quiet-button" type="button" @click="updateState(article, { is_saved: !article.is_saved })">
                                {{ article.is_saved ? 'Unsave' : 'Save' }}
                            </button>
                            <button class="quiet-button" type="button" :disabled="removingDownloadId === article.id" @click="article.downloaded_at ? removeDownload(article) : download(article)">
                                {{ removingDownloadId === article.id ? 'Removing…' : (article.downloaded_at ? 'Remove download' : 'Download') }}
                            </button>
                        </div>
                    </div>
                    <img v-if="article.image_url" :src="article.image_url" alt="">
                </li>
            </ul>
        </section>
    </main>
</template>
