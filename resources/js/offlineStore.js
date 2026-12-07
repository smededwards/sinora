const databaseName = 'sinora-reader';
const storeName = 'downloaded-articles';
const databaseVersion = 1;

/**
 * Return the native Android store when the WebView bridge is available.
 *
 * @returns {Object|null} The native store bridge or null in a regular browser.
 */
function nativeStore() {
    return window.SinoraNativeStore || null;
}

/**
 * Open the local article database and create its store when needed.
 *
 * @returns {Promise<IDBDatabase>} The opened local article database.
 */
function openDatabase() {
    return new Promise((resolve, reject) => {
        const request = window.indexedDB.open(databaseName, databaseVersion);
        request.onerror = () => reject(request.error);
        request.onsuccess = () => resolve(request.result);
        request.onupgradeneeded = () => {
            request.result.createObjectStore(storeName, { keyPath: 'offline_key' });
        };
    });
}

/**
 * Convert an API article into a stable local database record.
 *
 * @param {Object} article The article returned by the Sinora API.
 * @returns {Object} The article with a feed-scoped offline key.
 */
function localArticle(article) {
    return {
        ...article,
        offline_key: `${article.feed_id}:${article.guid}`,
        stored_at: new Date().toISOString(),
    };
}

/**
 * Store an article's content and optional featured image for offline reading.
 *
 * @param {Object} article The article to store locally.
 * @returns {Promise<void>} Resolves after the article is stored.
 */
export async function saveOfflineArticle(article) {
    const native = nativeStore();
    if (native) {
        native.saveArticle(JSON.stringify(localArticle(article)));
        return;
    }

    const database = await openDatabase();

    await new Promise((resolve, reject) => {
        const transaction = database.transaction(storeName, 'readwrite');
        transaction.objectStore(storeName).put(localArticle(article));
        transaction.onerror = () => reject(transaction.error);
        transaction.oncomplete = () => resolve();
    });
    database.close();
}

/**
 * Return locally downloaded articles in reading order.
 *
 * @returns {Promise<Array<Object>>} Articles stored for offline reading.
 */
export async function listOfflineArticles() {
    const native = nativeStore();
    if (native) {
        return JSON.parse(native.listArticles());
    }

    const database = await openDatabase();

    const articles = await new Promise((resolve, reject) => {
        const transaction = database.transaction(storeName, 'readonly');
        const request = transaction.objectStore(storeName).getAll();
        request.onerror = () => reject(request.error);
        request.onsuccess = () => resolve(request.result);
    });
    database.close();

    return articles.sort((left, right) => (right.published_at || '').localeCompare(left.published_at || ''));
}

/**
 * Remove one article from the local offline store.
 *
 * @param {Object} article The article to remove.
 * @returns {Promise<void>} Resolves after the article is removed.
 */
export async function removeOfflineArticle(article) {
    const native = nativeStore();
    if (native) {
        native.removeArticle(`${article.feed_id}:${article.guid}`);
        return;
    }

    const database = await openDatabase();

    await new Promise((resolve, reject) => {
        const transaction = database.transaction(storeName, 'readwrite');
        transaction.objectStore(storeName).delete(`${article.feed_id}:${article.guid}`);
        transaction.onerror = () => reject(transaction.error);
        transaction.oncomplete = () => resolve();
    });
    database.close();
}

/**
 * Remove every article from local offline storage.
 *
 * @returns {Promise<void>} Resolves after local offline storage is empty.
 */
export async function clearOfflineArticles() {
    const native = nativeStore();
    if (native) {
        native.clearArticles();
        return;
    }

    const database = await openDatabase();

    await new Promise((resolve, reject) => {
        const transaction = database.transaction(storeName, 'readwrite');
        transaction.objectStore(storeName).clear();
        transaction.onerror = () => reject(transaction.error);
        transaction.oncomplete = () => resolve();
    });
    database.close();
}
