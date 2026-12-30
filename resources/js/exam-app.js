export function examApp(config) {
    return {
        config,
        questions: [],
        currentIndex: 0,
        csrf: '',
        timeLeft: 0,
        clockOffset: 0,
        deadlineMs: 0,
        fontStep: 0,
        queue: {},
        inFlight: {},
        flushing: false,
        retryTimer: null,
        autoRetryTimer: null,
        retryDelay: 1500,
        submitted: false,
        submitting: false,
        expired: false,
        fatalMessage: null,
        lastError: '',
        showReviewModal: false,
        showSubmitModal: false,
        tabLogAt: 0,

        init() {
            this.csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

            try {
                const storedFont = parseInt(localStorage.getItem(this.config.storage_key + ':font') || '0', 10);
                this.fontStep = [0, 1, 2].includes(storedFont) ? storedFont : 0;
            } catch (error) {
                this.fontStep = 0;
            }

            this.applyServerTime(this.config.server_now, this.config.remaining_seconds);

            this.questions = (this.config.questions || []).map((question) => ({
                id: question.id,
                position: question.position,
                body: question.body,
                image_url: question.image_url,
                options: question.options,
                selectedKey: question.selected_key,
                isFlagged: question.is_flagged,
                revision: question.revision,
                saveState: question.selected_key ? 'saved' : 'idle',
            }));

            this.loadQueue();
            this.tickTimer();

            setInterval(() => this.tickTimer(), 250);
            setInterval(() => this.syncStatus(), 20000);

            window.addEventListener('online', () => this.handleOnline());
            window.addEventListener('offline', () => this.handleOffline());
            window.addEventListener('beforeunload', (event) => this.handleBeforeUnload(event));
            document.addEventListener('visibilitychange', () => this.handleVisibilityChange());

            this.flushQueue();
        },

        get currentQuestion() {
            return this.questions[this.currentIndex] || null;
        },

        get answeredCount() {
            return this.questions.filter((question) => question.selectedKey !== null).length;
        },

        get flaggedCount() {
            return this.questions.filter((question) => question.isFlagged).length;
        },

        get unansweredCount() {
            return this.questions.length - this.answeredCount;
        },

        get pendingCount() {
            return Object.keys(this.queue).length;
        },

        get fontScale() {
            return [1, 1.15, 1.3][this.fontStep] || 1;
        },

        get warningText() {
            if (this.timeLeft <= 0 || this.submitted) {
                return null;
            }

            if (this.timeLeft <= 60) {
                return 'Waktu tersisa 1 menit atau kurang.';
            }

            if (this.timeLeft <= 600) {
                return 'Waktu tersisa 10 menit atau kurang.';
            }

            return null;
        },

        get timerClass() {
            if (this.timeLeft <= 60) {
                return 'is-critical';
            }

            if (this.timeLeft <= 600) {
                return 'is-warning';
            }

            return '';
        },

        get saveBanner() {
            const question = this.currentQuestion;

            if (!question) {
                return '';
            }

            return this.saveLabel(question);
        },

        applyServerTime(serverNowIso, remainingSeconds) {
            const serverNowMs = Date.parse(serverNowIso);
            const remaining = Number(remainingSeconds);

            if (!Number.isFinite(serverNowMs) || !Number.isFinite(remaining)) {
                return;
            }

            this.clockOffset = serverNowMs - Date.now();
            this.deadlineMs = serverNowMs + Math.max(0, remaining) * 1000;
            this.timeLeft = Math.max(0, Math.ceil(remaining));
        },

        tickTimer() {
            if (this.submitted) {
                return;
            }

            const serverNow = Date.now() + this.clockOffset;
            const remaining = Math.max(0, Math.ceil((this.deadlineMs - serverNow) / 1000));
            this.timeLeft = remaining;

            if (remaining <= 0 && !this.expired) {
                this.expired = true;
                this.submitExam('auto');
            }
        },

        formatTime(seconds) {
            const safe = Math.max(0, Number(seconds) || 0);
            const hours = String(Math.floor(safe / 3600)).padStart(2, '0');
            const minutes = String(Math.floor((safe % 3600) / 60)).padStart(2, '0');
            const secs = String(safe % 60).padStart(2, '0');

            return `${hours}:${minutes}:${secs}`;
        },

        goTo(index) {
            if (index >= 0 && index < this.questions.length) {
                this.currentIndex = index;
            }
        },

        prev() {
            this.goTo(this.currentIndex - 1);
        },

        next() {
            this.goTo(this.currentIndex + 1);
        },

        isLocked() {
            return this.expired || this.submitting || this.submitted || this.fatalMessage !== null;
        },

        saveLabel(question) {
            if (!question) {
                return '';
            }

            if (question.saveState === 'saving') {
                return 'Menyimpan...';
            }

            if (question.saveState === 'saved') {
                return 'Tersimpan';
            }

            if (question.saveState === 'failed') {
                return 'Gagal menyimpan';
            }

            return 'Belum dijawab';
        },

        saveClass(question) {
            if (!question) {
                return '';
            }

            return `exam-save-${question.saveState}`;
        },

        gridIcon(question) {
            if (question.selectedKey === null && !question.isFlagged) {
                return '○';
            }

            if (question.isFlagged) {
                return '⚑';
            }

            return '✓';
        },

        gridClass(question, index) {
            return {
                'is-current': index === this.currentIndex,
                'is-flagged': question.isFlagged,
                'is-answered': question.selectedKey !== null && !question.isFlagged,
                'is-empty': question.selectedKey === null && !question.isFlagged,
            };
        },

        gridLabel(question, index) {
            const parts = [`Nomor ${index + 1}`];

            if (question.selectedKey !== null) {
                parts.push('terjawab');
            } else {
                parts.push('kosong');
            }

            if (question.isFlagged) {
                parts.push('ragu-ragu');
            }

            return parts.join(', ');
        },

        increaseFont() {
            if (this.fontStep < 2) {
                this.fontStep += 1;
                this.storeFont();
            }
        },

        decreaseFont() {
            if (this.fontStep > 0) {
                this.fontStep -= 1;
                this.storeFont();
            }
        },

        storeFont() {
            try {
                localStorage.setItem(this.config.storage_key + ':font', String(this.fontStep));
            } catch (error) {
                // Ignore storage quota errors.
            }
        },

        loadQueue() {
            let stored = {};

            try {
                stored = JSON.parse(localStorage.getItem(this.config.storage_key + ':queue') || '{}') || {};
            } catch (error) {
                stored = {};
            }

            const queue = {};

            for (const [key, entry] of Object.entries(stored)) {
                if (!entry || typeof entry !== 'object') {
                    continue;
                }

                const question = this.questions.find((item) => String(item.id) === String(entry.question_id));
                const revision = Number(entry.revision);

                if (!question || !Number.isFinite(revision) || revision <= question.revision) {
                    continue;
                }

                queue[String(question.id)] = {
                    question_id: question.id,
                    option_key: entry.option_key ?? null,
                    revision,
                };

                question.revision = revision;
                question.selectedKey = entry.option_key ?? null;
                question.saveState = navigator.onLine === false ? 'failed' : 'saving';
            }

            this.queue = queue;
            this.persistQueue();
        },

        persistQueue() {
            try {
                if (Object.keys(this.queue).length === 0) {
                    localStorage.removeItem(this.config.storage_key + ':queue');
                } else {
                    localStorage.setItem(this.config.storage_key + ':queue', JSON.stringify(this.queue));
                }
            } catch (error) {
                // Ignore storage quota errors.
            }
        },

        removeQueue(questionId) {
            const next = { ...this.queue };
            delete next[String(questionId)];
            this.queue = next;
            this.persistQueue();
        },

        clearQueue() {
            this.queue = {};
            this.persistQueue();
        },

        enqueue(question, optionKey) {
            question.revision += 1;
            question.selectedKey = optionKey;
            question.saveState = navigator.onLine === false ? 'failed' : 'saving';

            this.queue = {
                ...this.queue,
                [String(question.id)]: {
                    question_id: question.id,
                    option_key: optionKey,
                    revision: question.revision,
                },
            };

            this.persistQueue();
            this.flushQueue();
        },

        selectAnswer(question, optionKey) {
            if (this.isLocked() || question.selectedKey === optionKey) {
                return;
            }

            this.enqueue(question, optionKey);
        },

        clearAnswer(question) {
            if (this.isLocked() || question.selectedKey === null) {
                return;
            }

            this.enqueue(question, null);
        },

        async toggleFlag(question) {
            if (this.isLocked()) {
                return;
            }

            const previous = question.isFlagged;
            const next = !previous;
            question.isFlagged = next;

            try {
                const response = await this.postJson(this.config.endpoints.flag, {
                    question_id: question.id,
                    is_flagged: next,
                });

                if (response.status === 200) {
                    question.isFlagged = Boolean(response.data?.is_flagged);
                    return;
                }

                question.isFlagged = previous;

                if (response.status === 409) {
                    this.handleRejection(response.data || {});
                    return;
                }

                this.lastError = response.data?.message || 'Gagal menyimpan tanda ragu-ragu.';
            } catch (error) {
                question.isFlagged = previous;
                this.lastError = 'Gagal menyimpan tanda ragu-ragu karena koneksi.';
            }
        },

        async postJson(url, payload, timeoutMs = 10000, keepalive = false) {
            const controller = new AbortController();
            const timer = setTimeout(() => controller.abort(), timeoutMs);

            try {
                const response = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': this.csrf,
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify(payload),
                    signal: controller.signal,
                    keepalive,
                });

                const text = await response.text();
                let data = null;

                try {
                    data = text ? JSON.parse(text) : null;
                } catch (error) {
                    data = null;
                }

                return { status: response.status, data };
            } finally {
                clearTimeout(timer);
            }
        },

        flushQueue() {
            if (this.flushing || this.submitted || this.fatalMessage !== null) {
                return;
            }

            if (this.expired) {
                return;
            }

            const ids = Object.keys(this.queue).filter((id) => !this.inFlight[id]);

            if (ids.length === 0) {
                return;
            }

            this.flushing = true;

            (async () => {
                let failed = false;

                try {
                    for (const id of ids) {
                        const entry = this.queue[id];

                        if (!entry) {
                            continue;
                        }

                        if (navigator.onLine === false) {
                            this.markPendingFailed();
                            failed = true;
                            break;
                        }

                        const question = this.questions.find((item) => String(item.id) === String(id));

                        if (!question) {
                            this.removeQueue(id);
                            continue;
                        }

                        this.inFlight[id] = true;
                        question.saveState = 'saving';

                        let response;

                        try {
                            response = await this.postJson(this.config.endpoints.answer, {
                                question_id: question.id,
                                option_key: entry.option_key,
                                revision: entry.revision,
                            }, 8000);
                        } catch (error) {
                            delete this.inFlight[id];
                            this.handleNetworkFailure(question);
                            failed = true;
                            break;
                        }

                        delete this.inFlight[id];

                        if (response.status === 200) {
                            const data = response.data || {};

                            if (data.submitted) {
                                this.redirectToResult(data.redirect);
                                return;
                            }

                            if (this.queue[id] && this.queue[id].revision === entry.revision) {
                                this.removeQueue(id);
                            }

                            if (Number(data.revision) >= question.revision) {
                                question.revision = Number(data.revision);
                                question.selectedKey = data.selected_option_key ?? null;
                            }

                            if (this.queue[id]) {
                                question.saveState = navigator.onLine === false ? 'failed' : 'saving';
                            } else {
                                question.saveState = 'saved';
                            }

                            this.applyTimerFromResponse(data);
                            this.lastError = '';
                            this.retryDelay = 1500;
                        } else if (response.status === 409) {
                            this.handleRejection(response.data || {});
                            return;
                        } else if (response.status === 422) {
                            if (this.queue[id] && this.queue[id].revision === entry.revision) {
                                this.removeQueue(id);
                            }

                            question.saveState = 'failed';
                            this.lastError = response.data?.message || 'Jawaban ditolak oleh server.';
                        } else {
                            this.handleNetworkFailure(question);
                            failed = true;
                            break;
                        }
                    }
                } finally {
                    this.flushing = false;

                    if (this.submitted || this.expired || this.fatalMessage !== null) {
                        return;
                    }

                    if (Object.keys(this.queue).length > 0) {
                        if (navigator.onLine === false) {
                            this.markPendingFailed();
                        } else if (failed) {
                            this.scheduleRetry();
                        } else {
                            this.scheduleRetry(250);
                        }
                    }
                }
            })();
        },

        handleRejection(data) {
            if (data.reason === 'submitted' || data.submitted) {
                this.redirectToResult(data.redirect);

                return;
            }

            if (data.reason === 'deadline_passed') {
                this.clearQueue();
                this.expired = true;
                this.submitExam('auto');

                return;
            }

            this.handleFatal(data.message || 'Sesi Anda telah berakhir. Silakan login kembali.');
        },

        handleNetworkFailure(question) {
            question.saveState = 'failed';
            this.lastError = 'Koneksi terputus. Jawaban disimpan sementara di browser dan akan dikirim ulang.';
            this.scheduleRetry();
        },

        scheduleRetry(delay = null) {
            if (this.retryTimer !== null) {
                return;
            }

            const wait = delay ?? this.retryDelay;
            this.retryDelay = Math.min(this.retryDelay * 2, 10000);

            this.retryTimer = window.setTimeout(() => {
                this.retryTimer = null;
                this.flushQueue();
            }, wait);
        },

        markPendingFailed() {
            for (const id of Object.keys(this.queue)) {
                const question = this.questions.find((item) => String(item.id) === String(id));

                if (question) {
                    question.saveState = 'failed';
                }
            }

            this.lastError = 'Tidak ada koneksi. Jawaban disimpan sementara di browser dan akan dikirim ulang.';
        },

        handleOnline() {
            this.lastError = '';
            this.retryDelay = 1500;

            for (const id of Object.keys(this.queue)) {
                const question = this.questions.find((item) => String(item.id) === String(id));

                if (question) {
                    question.saveState = 'saving';
                }
            }

            this.flushQueue();
            this.syncStatus();
        },

        handleOffline() {
            this.markPendingFailed();
        },

        applyTimerFromResponse(data) {
            if (data && data.server_now !== undefined && data.remaining_seconds !== undefined) {
                this.applyServerTime(data.server_now, data.remaining_seconds);

                if (this.timeLeft <= 0 && !this.expired) {
                    this.expired = true;
                    this.submitExam('auto');
                }
            }
        },

        async syncStatus() {
            if (this.submitted || this.fatalMessage !== null || navigator.onLine === false) {
                return;
            }

            try {
                const controller = new AbortController();
                const timer = setTimeout(() => controller.abort(), 8000);

                try {
                    const response = await fetch(this.config.endpoints.status, {
                        method: 'GET',
                        headers: { 'Accept': 'application/json' },
                        credentials: 'same-origin',
                        signal: controller.signal,
                    });

                    const data = await response.json().catch(() => null);

                    if (response.status === 200 && data) {
                        if (data.submitted || data.redirect) {
                            this.redirectToResult(data.redirect);
                            return;
                        }

                        this.applyTimerFromResponse(data);
                    } else if (response.status === 409) {
                        this.handleFatal(data?.message || 'Sesi Anda telah berakhir. Silakan login kembali.');
                    }
                } finally {
                    clearTimeout(timer);
                }
            } catch (error) {
                // Network hiccup: the offline queue and timer continue locally.
            }
        },

        async submitExam(trigger = 'manual') {
            if (this.submitted || this.submitting || this.fatalMessage !== null) {
                return;
            }

            if (trigger === 'manual' && Object.keys(this.queue).length > 0) {
                this.lastError = 'Masih ada jawaban yang belum tersimpan. Periksa koneksi Anda sebelum submit.';

                return;
            }

            this.submitting = true;
            this.lastError = '';

            let response;

            try {
                response = await this.postJson(this.config.endpoints.submit, { trigger });
            } catch (error) {
                this.submitting = false;

                if (trigger === 'auto') {
                    this.scheduleAutoSubmitRetry();
                } else {
                    this.lastError = 'Submit gagal karena koneksi. Silakan coba lagi.';
                }

                return;
            }

            if (response.status === 200 && response.data?.redirect) {
                this.redirectToResult(response.data.redirect);

                return;
            }

            if (response.status === 409) {
                const data = response.data || {};

                if (data.redirect) {
                    this.redirectToResult(data.redirect);
                    return;
                }

                if (data.not_due && data.remaining_seconds !== undefined) {
                    this.applyServerTime(data.server_now || new Date().toISOString(), data.remaining_seconds);
                    this.expired = this.timeLeft <= 0;
                    this.submitting = false;
                    return;
                }

                this.submitting = false;
                this.handleFatal(data.message || 'Sesi Anda telah berakhir. Silakan login kembali.');

                return;
            }

            this.submitting = false;

            if (trigger === 'auto') {
                this.scheduleAutoSubmitRetry();
            } else {
                this.lastError = 'Submit gagal. Silakan coba lagi atau hubungi pengawas.';
            }
        },

        scheduleAutoSubmitRetry() {
            if (this.autoRetryTimer !== null || this.submitted) {
                return;
            }

            if (this.expired) {
                this.lastError = 'Waktu habis. Mengirim submit otomatis...';
            }

            this.autoRetryTimer = window.setTimeout(() => {
                this.autoRetryTimer = null;

                if (!this.submitted) {
                    this.submitExam('auto');
                }
            }, 3000);
        },

        redirectToResult(url) {
            this.submitted = true;
            this.clearQueue();
            window.location.assign(url || this.config.endpoints.result);
        },

        handleFatal(message) {
            this.fatalMessage = message;
            this.clearQueue();
        },

        handleBeforeUnload(event) {
            if (this.submitted || this.fatalMessage !== null) {
                return;
            }

            if (Object.keys(this.queue).length > 0) {
                event.preventDefault();
                event.returnValue = '';
            }
        },

        handleVisibilityChange() {
            if (!document.hidden || this.submitted || this.expired || this.fatalMessage !== null) {
                return;
            }

            const now = Date.now();

            if (now - this.tabLogAt < 1000) {
                return;
            }

            this.tabLogAt = now;
            const question = this.currentQuestion;

            this.postJson(this.config.endpoints.log, {
                event: 'tab_switch',
                question_id: question?.id ?? null,
                position: question?.position ?? null,
            }, 5000, true).catch(() => {});
        },
    };
}
