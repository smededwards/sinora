import test from 'node:test';
import assert from 'node:assert/strict';
import { enqueueCapture, flushCaptureQueue, readCaptureQueue } from '../../resources/js/captureQueue.js';

/**
 * Create the smallest storage double needed by the queue reader.
 *
 * @param {string|null} value The stored JSON value.
 * @returns {Storage} A local-storage-compatible test double.
 */
function storageWith(value) {
    return {
        getItem: () => value,
    };
}

test('malformed stored capture data is treated as an empty queue', () => {
    assert.deepEqual(readCaptureQueue(storageWith('{invalid')), []);
    assert.deepEqual(readCaptureQueue(storageWith('{"unexpected":true}')), []);
});

test('enqueueCapture suppresses duplicate shared URLs while preserving order', () => {
    const first = enqueueCapture([], 'https://example.test/one', 'One');
    const second = enqueueCapture(first, 'https://example.test/two', 'Two');
    const duplicate = enqueueCapture(second, 'https://example.test/one', 'Updated title');

    assert.deepEqual(duplicate, [
        { url: 'https://example.test/one', title: 'One' },
        { url: 'https://example.test/two', title: 'Two' },
    ]);
});

test('flushCaptureQueue sends in order and retains failures for reconnect', async () => {
    const queue = [
        { url: 'https://example.test/one', title: 'One' },
        { url: 'https://example.test/two', title: 'Two' },
        { url: 'https://example.test/three', title: 'Three' },
    ];
    const sent = [];
    const result = await flushCaptureQueue(queue, async (capture) => {
        sent.push(capture.url);
        if (capture.url === 'https://example.test/two') {
            throw new Error('offline');
        }
    });

    assert.deepEqual(sent, ['https://example.test/one', 'https://example.test/two']);
    assert.deepEqual(result.remaining, [queue[1], queue[2]]);
    assert.equal(result.error.message, 'offline');
});

test('flushCaptureQueue safely handles an empty queue', async () => {
    let sendCount = 0;
    const result = await flushCaptureQueue([], async () => {
        sendCount += 1;
    });

    assert.equal(sendCount, 0);
    assert.deepEqual(result.remaining, []);
    assert.equal(result.error, null);
});
