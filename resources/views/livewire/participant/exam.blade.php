<div
    class="exam-shell"
    x-data="examApp(@js($payload))"
    x-init="init()"
>
    <header class="exam-header">
        <div class="exam-header-info">
            <p class="exam-eyebrow">BKPSDM Kota Padang</p>
            <h1 class="exam-title">{{ $enrollment->examSession->exam->name }}</h1>
            <p class="exam-subtitle">{{ $enrollment->participant->name }} · {{ $enrollment->participant->nip }}</p>
        </div>

        <div class="exam-timer" :class="timerClass" role="timer" aria-label="Sisa waktu ujian">
            <span class="exam-timer-label">Sisa waktu</span>
            <span class="exam-timer-value" x-text="formatTime(timeLeft)"></span>
        </div>

        <div class="exam-header-actions">
            <div class="exam-font-controls" aria-label="Ukuran teks">
                <button type="button" class="exam-btn exam-btn-small" @click="decreaseFont()" :disabled="fontStep === 0" aria-label="Perkecil teks">A−</button>
                <button type="button" class="exam-btn exam-btn-small" @click="increaseFont()" :disabled="fontStep === 2" aria-label="Perbesar teks">A+</button>
            </div>
            <form method="POST" action="{{ route('participant.logout') }}">
                @csrf
                <button type="submit" class="exam-btn exam-btn-small">Keluar</button>
            </form>
        </div>
    </header>

    <div class="exam-warning" x-show="warningText" x-text="warningText" role="alert" x-cloak></div>
    <div class="exam-error" x-show="lastError" x-text="lastError" role="status" x-cloak></div>
    <div class="exam-expired" x-show="expired && !submitting" role="alert" x-cloak>
        Waktu ujian habis. Sistem sedang mengirim jawaban Anda...
    </div>

    <div class="exam-layout">
        <main class="exam-main" aria-live="off">
            <template x-if="questions.length === 0">
                <div class="exam-card">
                    <p>Paket soal belum tersedia. Hubungi pengawas.</p>
                </div>
            </template>

            <template x-for="(q, index) in questions" :key="q.id">
                <section class="exam-card" x-show="index === currentIndex" x-cloak>
                    <div class="exam-question-head">
                        <span class="exam-question-number">Soal <span x-text="index + 1"></span> dari <span x-text="questions.length"></span></span>
                        <span class="exam-save" :class="saveClass(q)" aria-live="polite" x-text="saveLabel(q)"></span>
                    </div>

                    <div class="exam-question-body" :style="`font-size: ${fontScale}rem`" x-html="q.body"></div>

                    <template x-if="q.image_url">
                        <img :src="q.image_url" alt="Gambar soal" class="exam-question-image" />
                    </template>

                    <div class="exam-options" role="radiogroup" :aria-label="`Pilihan jawaban soal ${index + 1}`">
                        <template x-for="option in q.options" :key="q.id + option.key">
                            <button
                                type="button"
                                class="exam-option"
                                :class="{ 'is-selected': q.selectedKey === option.key }"
                                @click="selectAnswer(q, option.key)"
                                :aria-pressed="q.selectedKey === option.key ? 'true' : 'false'"
                                :disabled="isLocked()"
                                :style="`font-size: ${fontScale}rem`"
                            >
                                <span class="exam-option-key" x-text="option.key"></span>
                                <span class="exam-option-body" x-text="option.body"></span>
                            </button>
                        </template>
                    </div>

                    <div class="exam-controls">
                        <button type="button" class="exam-btn" @click="prev()" :disabled="index === 0">Sebelumnya</button>
                        <button
                            type="button"
                            class="exam-btn"
                            :class="{ 'is-flagged': q.isFlagged }"
                            @click="toggleFlag(q)"
                            :aria-pressed="q.isFlagged ? 'true' : 'false'"
                            :disabled="isLocked()"
                        >
                            <span x-text="q.isFlagged ? '⚑ Batalkan ragu-ragu' : '⚑ Ragu-ragu'"></span>
                        </button>
                        <button type="button" class="exam-btn" x-show="q.selectedKey !== null" @click="clearAnswer(q)" :disabled="isLocked()">Kosongkan jawaban</button>
                        <button type="button" class="exam-btn exam-btn-primary" @click="next()" :disabled="index === questions.length - 1">Berikutnya</button>
                    </div>
                </section>
            </template>
        </main>

        <aside class="exam-sidebar">
            <div class="exam-card exam-sidebar-card">
                <h2 class="exam-sidebar-title">Nomor Soal</h2>
                <div class="exam-grid">
                    <template x-for="(q, index) in questions" :key="'nav-' + q.id">
                        <button
                            type="button"
                            class="exam-grid-btn"
                            :class="gridClass(q, index)"
                            @click="goTo(index)"
                            :aria-label="gridLabel(q, index)"
                            :title="gridLabel(q, index)"
                        >
                            <span x-text="index + 1"></span>
                            <span class="exam-grid-icon" aria-hidden="true" x-text="gridIcon(q)"></span>
                        </button>
                    </template>
                </div>

                <ul class="exam-legend">
                    <li><span class="exam-legend-chip is-answered">✓</span> Terjawab</li>
                    <li><span class="exam-legend-chip is-flagged">⚑</span> Ragu-ragu</li>
                    <li><span class="exam-legend-chip is-empty">○</span> Kosong</li>
                </ul>

                <dl class="exam-summary">
                    <div><dt>Terjawab</dt><dd x-text="answeredCount"></dd></div>
                    <div><dt>Ragu-ragu</dt><dd x-text="flaggedCount"></dd></div>
                    <div><dt>Kosong</dt><dd x-text="unansweredCount"></dd></div>
                </dl>

                <div class="exam-sidebar-actions">
                    <button type="button" class="exam-btn" @click="showReviewModal = true">Tinjau jawaban</button>
                    <button type="button" class="exam-btn exam-btn-submit" @click="showSubmitModal = true" :disabled="expired || submitting">Submit ujian</button>
                </div>

                <p class="exam-queue-note" x-show="pendingCount > 0" x-cloak>
                    Antrean jawaban belum terkirim: <strong x-text="pendingCount"></strong>
                </p>
            </div>
        </aside>
    </div>

    <div class="exam-modal-backdrop" x-show="showReviewModal" x-cloak @keydown.escape.window="showReviewModal = false">
        <div class="exam-modal" role="dialog" aria-modal="true" aria-labelledby="review-title">
            <div class="exam-modal-head">
                <h2 id="review-title" class="exam-sidebar-title">Tinjau Jawaban</h2>
                <button type="button" class="exam-btn exam-btn-small" @click="showReviewModal = false" aria-label="Tutup tinjauan">Tutup</button>
            </div>
            <p class="exam-modal-text">
                Terjawab <strong x-text="answeredCount"></strong>, kosong <strong x-text="unansweredCount"></strong>, ragu-ragu <strong x-text="flaggedCount"></strong>.
                Klik nomor untuk menuju soal.
            </p>
            <div class="exam-grid">
                <template x-for="(q, index) in questions" :key="'review-' + q.id">
                    <button
                        type="button"
                        class="exam-grid-btn"
                        :class="gridClass(q, index)"
                        @click="goTo(index); showReviewModal = false"
                        :aria-label="gridLabel(q, index)"
                    >
                        <span x-text="index + 1"></span>
                        <span class="exam-grid-icon" aria-hidden="true" x-text="gridIcon(q)"></span>
                    </button>
                </template>
            </div>
        </div>
    </div>

    <div class="exam-modal-backdrop" x-show="showSubmitModal" x-cloak @keydown.escape.window="showSubmitModal = false">
        <div class="exam-modal" role="dialog" aria-modal="true" aria-labelledby="submit-title">
            <div class="exam-modal-head">
                <h2 id="submit-title" class="exam-sidebar-title">Konfirmasi Submit</h2>
                <button type="button" class="exam-btn exam-btn-small" @click="showSubmitModal = false" aria-label="Tutup konfirmasi">Tutup</button>
            </div>
            <p class="exam-modal-text">Setelah disubmit, jawaban tidak dapat diubah lagi.</p>
            <dl class="exam-summary exam-summary-modal">
                <div><dt>Soal kosong</dt><dd x-text="unansweredCount"></dd></div>
                <div><dt>Ragu-ragu</dt><dd x-text="flaggedCount"></dd></div>
                <div><dt>Terjawab</dt><dd x-text="answeredCount"></dd></div>
            </dl>
            <p class="exam-error exam-error-inline" x-show="pendingCount > 0" x-cloak>
                Masih ada <strong x-text="pendingCount"></strong> jawaban yang belum tersimpan ke server. Periksa koneksi Anda.
            </p>
            <div class="exam-modal-actions">
                <button type="button" class="exam-btn" @click="showSubmitModal = false">Kembali</button>
                <button
                    type="button"
                    class="exam-btn exam-btn-submit"
                    @click="submitExam('manual')"
                    :disabled="submitting || pendingCount > 0 || expired"
                >
                    <span x-text="submitting ? 'Mengirim...' : 'Submit Sekarang'"></span>
                </button>
            </div>
        </div>
    </div>

    <div class="exam-fatal" x-show="fatalMessage !== null" x-cloak role="alertdialog" aria-modal="true">
        <div class="exam-modal">
            <h2 class="exam-sidebar-title">Sesi Berakhir</h2>
            <p class="exam-modal-text" x-text="fatalMessage"></p>
            <div class="exam-modal-actions">
                <a class="exam-btn exam-btn-primary" :href="config.endpoints.login">Login Kembali</a>
            </div>
        </div>
    </div>
</div>
