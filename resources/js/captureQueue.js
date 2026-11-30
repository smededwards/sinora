const defaultStorageKey = 'sinora_capture_queue';

/**
 * Read pending captures from browser storage without trusting stored data.
 *
 * @param {Storage} storage The browser storage adapter.
 * @param {string} storageKey The storage key containing pending captures.
 * @returns {Array<{url: string, title: string|null}>} Pending captures.
 */
export function readCaptureQueue(storage, storageKey = defaultStorageKey) {
    try {
        const queue = JSON.parse(storage.getItem(storageKey) || '[]');

        return Array.isArray(queue) ? queue : [];
    } catch {
        return [];
    }
}

/**
 * Add a capture unless the same URL is already pending.
 *
 * @param {Array<{url: string, title: string|null}>} queue Pending captures.
 * @param {string} url The page URL to save.
 * @param {string|null} title The optional page title.
 * @returns {Array<{url: string, title: string|null}>} The updated queue.
 */
export function enqueueCapture(queue, url, title = null) {
    if (queue.some((capture) => capture.url === url)) {
        return queue;
    }

    return [...queue, { url, title }];
}

/**
 * Send queued captures in insertion order until one request fails.
 *
 * @param {Array<{url: string, title: string|null}>} queue Pending captures.
 * @param {(capture: {url: string, title: string|null}) => Promise<void>} sendCapture Capture sender.
 * @returns {Promise<{remaining: Array<{url: string, title: string|null}>, error: Error|null}>} Flush result.
 */
export async function flushCaptureQueue(queue, sendCapture) {
    const remaining = [...queue];

    while (remaining.length > 0) {
        try {
            await sendCapture(remaining[0]);
            remaining.shift();
        } catch (error) {
            return { remaining, error };
        }
    }

    return { remaining, error: null };
}
