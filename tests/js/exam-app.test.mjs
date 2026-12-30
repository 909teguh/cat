import test from 'node:test';
import assert from 'node:assert/strict';
import { examApp } from '../../resources/js/exam-app.js';

function makeStorage(initial = {}) {
    const store = new Map(Object.entries(initial));

    return {
        getItem: (key) => (store.has(key) ? store.get(key) : null),
        setItem: (key, value) => store.set(key, String(value)),
        removeItem: (key) => store.delete(key),
        dump: () => Object.fromEntries(store.entries()),
    };
}

function setupApp({ queued = null, fetchImpl = null, online = true } = {}) {
    const storageKey = 'cat-exam-1';
    const storage = makeStorage(
        queued ? { [storageKey + ':queue']: JSON.stringify(queued) } : {},
    );

    globalThis.localStorage = storage;

    Object.defineProperty(globalThis, 'navigator', {
        value: { onLine: online },
        configurable: true,
    });

    const redirects = [];
    globalThis.window = {
        setTimeout: (callback, ms) => setTimeout(callback, ms),
        location: { assign: (url) => redirects.push(url) },
    };
    globalThis.document = {
        hidden: false,
        querySelector: () => ({ getAttribute: () => 'csrf-token' }),
    };

    const requests = [];
    globalThis.fetch = async (url, options = {}) => {
        const body = options.body ? JSON.parse(options.body) : null;
        requests.push({ url, body, options });

        if (fetchImpl) {
            return fetchImpl(url, body, options);
        }

        return jsonResponse(200, {
            accepted: true,
            stale: false,
            selected_option_key: body?.option_key ?? null,
            revision: body?.revision ?? 0,
            remaining_seconds: 600,
            server_now: new Date().toISOString(),
            submitted: false,
        });
    };

    const config = {
        enrollment_id: 1,
        storage_key: storageKey,
        server_now: new Date().toISOString(),
        remaining_seconds: 600,
        deadline_at: new Date(Date.now() + 600000).toISOString(),
        questions: [
            {
                id: 11,
                position: 1,
                body: '<p>Soal 1</p>',
                image_url: null,
                options: [
                    { key: 'A', body: 'A' },
                    { key: 'B', body: 'B' },
                    { key: 'C', body: 'C' },
                ],
                selected_key: 'A',
                is_flagged: false,
                revision: 1,
            },
            {
                id: 12,
                position: 2,
                body: '<p>Soal 2</p>',
                image_url: null,
                options: [
                    { key: 'A', body: 'A' },
                    { key: 'B', body: 'B' },
                ],
                selected_key: null,
                is_flagged: false,
                revision: 0,
            },
        ],
        endpoints: {
            answer: '/peserta/ujian/jawaban',
            flag: '/peserta/ujian/ragu',
            log: '/peserta/ujian/log',
            status: '/peserta/ujian/status',
            submit: '/peserta/ujian/submit',
            result: '/peserta/hasil',
            login: '/peserta/login',
        },
    };

    const app = examApp(config);
    app.csrf = 'csrf-token';
    app.questions = config.questions.map((q) => ({
        ...q,
        selectedKey: q.selected_key,
        isFlagged: q.is_flagged,
        revision: q.revision,
        saveState: q.selected_key ? 'saved' : 'idle',
    }));
    app.applyServerTime(config.server_now, config.remaining_seconds);
    app.loadQueue();

    return { app, storage, requests, redirects, storageKey };
}

function jsonResponse(status, data) {
    return {
        status,
        text: async () => JSON.stringify(data),
        json: async () => data,
    };
}

const wait = (ms = 20) => new Promise((resolve) => setTimeout(resolve, ms));

test('loadQueue restores only newer pending revisions and marks them saving', () => {
    const { app } = setupApp({
        queued: {
            11: { question_id: 11, option_key: 'B', revision: 2 },
            12: { question_id: 12, option_key: 'B', revision: 0 },
        },
    });

    assert.equal(app.questions[0].selectedKey, 'B');
    assert.equal(app.questions[0].revision, 2);
    assert.equal(app.questions[0].saveState, 'saving');
    assert.equal(app.pendingCount, 1);
    assert.equal(app.questions[1].selectedKey, null);
});

test('selecting answers while offline coalesces the queue to the latest revision and flushes on reconnect', async () => {
    const { app, requests, storageKey, storage } = setupApp({ online: false });
    const question = app.questions[1];

    app.selectAnswer(question, 'A');
    app.selectAnswer(question, 'B');

    assert.equal(question.revision, 2);
    assert.equal(question.selectedKey, 'B');
    assert.equal(question.saveState, 'failed');
    assert.equal(app.pendingCount, 1);
    assert.equal(requests.length, 0);

    const queued = JSON.parse(storage.getItem(storageKey + ':queue'));
    assert.equal(queued['12'].revision, 2);
    assert.equal(queued['12'].option_key, 'B');

    globalThis.navigator.onLine = true;
    app.handleOnline();
    await wait();

    const answerRequests = requests.filter((request) => request.url === '/peserta/ujian/jawaban');
    assert.equal(answerRequests.length, 1);
    assert.equal(answerRequests[0].body.revision, 2);
    assert.equal(answerRequests[0].body.option_key, 'B');
    assert.equal(app.pendingCount, 0);
    assert.equal(app.questions[1].saveState, 'saved');
    assert.equal(storage.getItem(storageKey + ':queue'), null);
});

test('stale response is reconciled with server canonical answer and revision', async () => {
    const { app } = setupApp({
        fetchImpl: async () => jsonResponse(200, {
            accepted: false,
            stale: true,
            selected_option_key: 'C',
            revision: 5,
            remaining_seconds: 590,
            server_now: new Date().toISOString(),
            submitted: false,
        }),
    });

    app.selectAnswer(app.questions[1], 'A');
    await wait();

    assert.equal(app.questions[1].selectedKey, 'C');
    assert.equal(app.questions[1].revision, 5);
    assert.equal(app.questions[1].saveState, 'saved');
    assert.equal(app.pendingCount, 0);
    assert.equal(app.timeLeft <= 590, true);
});

test('newer local selection is not removed when an older in-flight response arrives', async () => {
    let resolveFirst;
    const firstResponse = new Promise((resolve) => {
        resolveFirst = resolve;
    });
    let callCount = 0;

    const { app, requests } = setupApp({
        fetchImpl: async (url, body) => {
            callCount++;

            if (callCount === 1) {
                return firstResponse;
            }

            return jsonResponse(200, {
                accepted: true,
                stale: false,
                selected_option_key: body.option_key,
                revision: body.revision,
                remaining_seconds: 595,
                server_now: new Date().toISOString(),
                submitted: false,
            });
        },
    });

    const question = app.questions[1];
    app.selectAnswer(question, 'A');
    await wait(5);
    app.selectAnswer(question, 'B');

    assert.equal(question.revision, 2);
    assert.equal(app.pendingCount, 1);

    resolveFirst(jsonResponse(200, {
        accepted: true,
        stale: false,
        selected_option_key: 'A',
        revision: 1,
        remaining_seconds: 595,
        server_now: new Date().toISOString(),
        submitted: false,
    }));
    await wait(350);

    const answerRequests = requests.filter((request) => request.url === '/peserta/ujian/jawaban');
    assert.equal(answerRequests.length, 2);
    assert.equal(answerRequests[1].body.revision, 2);
    assert.equal(answerRequests[1].body.option_key, 'B');
    assert.equal(question.selectedKey, 'B');
    assert.equal(question.revision, 2);
    assert.equal(app.pendingCount, 0);
    assert.equal(question.saveState, 'saved');
});

test('network failure keeps queued answer and manual submit is blocked until queue is saved', async () => {
    const { app } = setupApp({
        fetchImpl: async () => {
            throw new Error('offline');
        },
    });

    app.selectAnswer(app.questions[1], 'A');
    await wait();

    assert.equal(app.pendingCount, 1);
    assert.equal(app.questions[1].saveState, 'failed');
    assert.match(app.lastError, /Koneksi terputus/);

    await app.submitExam('manual');

    assert.equal(app.submitting, false);
    assert.match(app.lastError, /belum tersimpan/);

    if (app.retryTimer) {
        clearTimeout(app.retryTimer);
        app.retryTimer = null;
    }
});

test('deadline answer rejection switches to auto submit and redirects on success', async () => {
    const { app, redirects, requests } = setupApp({
        fetchImpl: async (url) => {
            if (url === '/peserta/ujian/jawaban') {
                return jsonResponse(409, {
                    message: 'Waktu ujian sudah berakhir.',
                    reason: 'deadline_passed',
                    submitted: false,
                });
            }

            if (url === '/peserta/ujian/submit') {
                return jsonResponse(200, { redirect: '/peserta/hasil' });
            }

            return jsonResponse(200, {});
        },
    });

    app.selectAnswer(app.questions[1], 'A');
    await wait(40);

    assert.equal(app.expired, true);
    assert.equal(app.pendingCount, 0);
    assert.ok(requests.some((request) => request.url === '/peserta/ujian/submit' && request.body.trigger === 'auto'));
    assert.deepEqual(redirects, ['/peserta/hasil']);
    assert.equal(app.submitted, true);
});
