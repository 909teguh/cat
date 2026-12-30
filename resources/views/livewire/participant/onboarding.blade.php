<div class="mx-auto max-w-4xl px-4 py-8">
    <header class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div>
            <p class="text-sm font-semibold uppercase tracking-wide text-blue-700">BKPSDM Kota Padang</p>
            <h1 class="text-2xl font-bold text-slate-900">{{ $enrollment->examSession->exam->name }}</h1>
            <p class="text-sm text-slate-600">Sesi: {{ $enrollment->examSession->name }}</p>
        </div>
        <form method="POST" action="{{ route('participant.logout') }}">
            @csrf
            <button type="submit" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">
                Keluar
            </button>
        </form>
    </header>

    <ol class="mb-6 grid grid-cols-3 gap-2 text-center text-xs font-semibold sm:text-sm" aria-label="Langkah persiapan">
        <li class="rounded-lg px-2 py-3 {{ $step === 1 ? 'bg-blue-700 text-white' : 'bg-white text-slate-600 ring-1 ring-slate-200' }}">1. Konfirmasi data</li>
        <li class="rounded-lg px-2 py-3 {{ $step === 2 ? 'bg-blue-700 text-white' : 'bg-white text-slate-600 ring-1 ring-slate-200' }}">2. Tata tertib &amp; simulasi</li>
        <li class="rounded-lg px-2 py-3 {{ $step === 3 ? 'bg-blue-700 text-white' : 'bg-white text-slate-600 ring-1 ring-slate-200' }}">3. Mulai ujian</li>
    </ol>

    <div class="rounded-2xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
        @if ($step === 1)
            <h2 class="text-xl font-bold text-slate-900">Konfirmasi Data Diri</h2>
            <p class="mt-1 text-sm text-slate-600">Pastikan data berikut sesuai dengan identitas Anda.</p>

            <dl class="mt-5 grid gap-4 rounded-xl bg-slate-50 p-4 sm:grid-cols-2">
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">NIP</dt>
                    <dd class="mt-1 font-mono text-lg font-semibold text-slate-900">{{ $enrollment->participant->nip }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Nama</dt>
                    <dd class="mt-1 text-lg font-semibold text-slate-900">{{ $enrollment->participant->name }}</dd>
                </div>
            </dl>

            <label class="mt-5 flex items-start gap-3 text-sm text-slate-700">
                <input type="checkbox" wire:model="identityConfirmed" class="mt-1 h-4 w-4 rounded border-slate-300" />
                <span>Saya menyatakan data diri di atas sudah benar dan saya adalah peserta yang berhak mengikuti ujian ini.</span>
            </label>
            @error('identity') <p class="mt-2 text-sm text-red-700">{{ $message }}</p> @enderror

            <div class="mt-6 flex justify-end">
                <button type="button" wire:click="confirmIdentity" class="rounded-lg bg-blue-700 px-5 py-2.5 font-semibold text-white hover:bg-blue-800">
                    Lanjutkan
                </button>
            </div>
        @elseif ($step === 2)
            <h2 class="text-xl font-bold text-slate-900">Tata Tertib dan Simulasi</h2>
            <p class="mt-1 text-sm text-slate-600">Baca tata tertib berikut dan coba satu soal simulasi. Simulasi tidak dinilai.</p>

            <ul class="mt-4 list-disc space-y-2 pl-5 text-sm text-slate-700">
                <li>Ujian dikerjakan di perangkat yang terdaftar. Perpindahan perangkat harus melalui pengawas.</li>
                <li>Waktu berjalan sejak ujian dimulai. Batas waktu dihitung oleh server.</li>
                <li>Setiap jawaban langsung disimpan. Jika koneksi terputus, jawaban diantrekan dan dikirim ulang saat koneksi kembali.</li>
                <li>Jangan menutup atau memuat ulang halaman sebelum ujian selesai.</li>
                <li>Perpindahan tab atau jendela dicatat oleh sistem.</li>
                <li>Setelah disubmit, jawaban tidak dapat diubah.</li>
            </ul>

            <fieldset class="mt-6 rounded-xl border border-slate-200 p-4">
                <legend class="px-1 text-sm font-semibold text-slate-800">Simulasi singkat (tidak dinilai)</legend>
                <p class="text-sm text-slate-700">Jika 2 + 2 = 4, maka 4 + 1 = ...</p>
                <div class="mt-3 grid gap-2 sm:grid-cols-5">
                    @foreach (['A' => '3', 'B' => '4', 'C' => '5', 'D' => '6', 'E' => '7'] as $key => $label)
                        <label wire:key="simulation-{{ $key }}" class="flex cursor-pointer items-center gap-2 rounded-lg border px-3 py-2 text-sm {{ $simulationChoice === $key ? 'border-blue-600 bg-blue-50' : 'border-slate-200' }}">
                            <input type="radio" wire:model="simulationChoice" value="{{ $key }}" class="h-4 w-4" />
                            <span class="font-semibold">{{ $key }}.</span> {{ $label }}
                        </label>
                    @endforeach
                </div>
                @error('simulationChoice') <p class="mt-2 text-sm text-red-700">{{ $message }}</p> @enderror
            </fieldset>

            <div class="mt-6 flex justify-end">
                <button type="button" wire:click="completeRules" class="rounded-lg bg-blue-700 px-5 py-2.5 font-semibold text-white hover:bg-blue-800">
                    Selesaikan tata tertib dan simulasi
                </button>
            </div>
        @else
            <h2 class="text-xl font-bold text-slate-900">Siap Memulai Ujian</h2>
            <p class="mt-1 text-sm text-slate-600">Periksa ringkasan berikut. Waktu ujian mulai berjalan setelah Anda menekan tombol mulai.</p>

            <dl class="mt-5 grid gap-3 rounded-xl bg-slate-50 p-4 text-sm sm:grid-cols-2">
                <div><dt class="text-slate-500">Peserta</dt><dd class="font-semibold">{{ $enrollment->participant->name }}</dd></div>
                <div><dt class="text-slate-500">NIP</dt><dd class="font-mono font-semibold">{{ $enrollment->participant->nip }}</dd></div>
                <div><dt class="text-slate-500">Ujian</dt><dd class="font-semibold">{{ $enrollment->examSession->exam->name }}</dd></div>
                <div><dt class="text-slate-500">Durasi</dt><dd class="font-semibold">{{ $enrollment->examSession->exam->duration_minutes }} menit</dd></div>
                <div><dt class="text-slate-500">Sesi</dt><dd class="font-semibold">{{ $enrollment->examSession->name }}</dd></div>
                <div><dt class="text-slate-500">Batas login sesi</dt><dd class="font-semibold">{{ $enrollment->examSession->closes_at->format('d M Y H:i') }} WIB</dd></div>
            </dl>

            @error('exam') <p class="mt-3 rounded-lg bg-red-50 p-3 text-sm text-red-800">{{ $message }}</p> @enderror

            <div class="mt-6 flex justify-end">
                <button type="button" wire:click="start" wire:loading.attr="disabled" wire:target="start" class="rounded-lg bg-emerald-700 px-6 py-3 text-base font-semibold text-white hover:bg-emerald-800 disabled:opacity-60">
                    <span wire:loading.remove wire:target="start">Mulai Ujian</span>
                    <span wire:loading wire:target="start">Menyiapkan paket soal...</span>
                </button>
            </div>
        @endif
    </div>
</div>
