<div class="mx-auto max-w-3xl px-4 py-8">
    <header class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div>
            <p class="text-sm font-semibold uppercase tracking-wide text-blue-700">BKPSDM Kota Padang</p>
            <h1 class="text-2xl font-bold text-slate-900">Hasil Ujian</h1>
            <p class="text-sm text-slate-600">{{ $enrollment->examSession->exam->name }} · {{ $enrollment->examSession->name }}</p>
        </div>
        <form method="POST" action="{{ route('participant.logout') }}">
            @csrf
            <button type="submit" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">
                Keluar
            </button>
        </form>
    </header>

    <section class="rounded-2xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
        <p class="text-sm text-slate-500">Peserta</p>
        <p class="text-lg font-semibold text-slate-900">{{ $enrollment->participant->name }}</p>
        <p class="font-mono text-sm text-slate-600">{{ $enrollment->participant->nip }}</p>

        <div class="mt-6 rounded-xl bg-blue-50 p-5 text-center">
            <p class="text-sm font-medium text-blue-800">Skor Total</p>
            <p class="mt-1 text-5xl font-bold text-blue-900">{{ number_format((float) $enrollment->score, 2, ',', '.') }}</p>
            @if ($showPassStatus && $enrollment->passed !== null)
                <p class="mt-2 text-sm font-semibold {{ $enrollment->passed ? 'text-emerald-700' : 'text-red-700' }}">
                    {{ $enrollment->passed ? 'Lulus' : 'Tidak lulus' }}
                </p>
            @endif
        </div>

        <h2 class="mt-6 text-lg font-bold text-slate-900">Skor per Kategori</h2>
        @if (empty($enrollment->category_scores))
            <p class="mt-2 text-sm text-slate-600">Tidak ada rincian kategori.</p>
        @else
            <div class="mt-3 overflow-x-auto">
                <table class="w-full border-collapse text-left text-sm">
                    <thead>
                        <tr class="border-b border-slate-200 text-slate-500">
                            <th class="py-2 pr-4 font-semibold">Kategori</th>
                            <th class="py-2 text-right font-semibold">Skor</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($enrollment->category_scores as $category)
                            <tr class="border-b border-slate-100">
                                <td class="py-2 pr-4 text-slate-800">{{ $category['category_name'] ?? '-' }}</td>
                                <td class="py-2 text-right font-semibold text-slate-900">{{ number_format((float) ($category['score'] ?? 0), 2, ',', '.') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <p class="mt-6 text-xs text-slate-500">
            Disubmit pada {{ $enrollment->submitted_at?->format('d M Y H:i') }} WIB. Kunci jawaban tidak ditampilkan.
        </p>
    </section>
</div>
