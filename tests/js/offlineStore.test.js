import assert from 'node:assert/strict';
import test from 'node:test';

/**
 * Verify the JavaScript-to-native contract used by the Android Room adapter.
 */
test('offline store uses the native bridge for article persistence', async () => {
    const saved = [];
    const removed = [];
    const article = {
        feed_id: 7,
        guid: 'native-one',
        title: 'Native article',
        published_at: '2026-11-30T12:00:00Z',
    };

    globalThis.window = {
        SinoraNativeStore: {
            saveArticle(payload) {
                saved.push(JSON.parse(payload));
            },
            listArticles() {
                return JSON.stringify(saved);
            },
            removeArticle(offlineKey) {
                removed.push(offlineKey);
            },
        },
    };

    const { listOfflineArticles, removeOfflineArticle, saveOfflineArticle } = await import(
        `../../resources/js/offlineStore.js?native-test=${Date.now()}`
    );

    await saveOfflineArticle(article);

    assert.equal(saved[0].offline_key, '7:native-one');
    assert.equal(saved[0].title, 'Native article');
    assert.deepEqual(await listOfflineArticles(), saved);

    await removeOfflineArticle(article);

    assert.deepEqual(removed, ['7:native-one']);
    delete globalThis.window;
});
