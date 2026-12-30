<div style="display:flex;flex-direction:column;gap:1rem;">
    <x-filament::section>
        <div style="display:flex;flex-direction:column;gap:1rem;">
            <div>
                <p style="font-weight:600;margin-bottom:.35rem;">Unggah file Excel soal</p>
                <p style="font-size:.875rem;opacity:.75;">
                    Kolom wajib: <strong>kategori, tingkat, pertanyaan, opsi_a, opsi_b, opsi_c, opsi_d, opsi_e, kunci</strong>.
                    Kategori harus sudah terdaftar. Nilai tingkat: mudah, sedang, atau sulit. Kunci: A–E.
                </p>
            </div>

            <div style="display:flex;gap:.75rem;align-items:center;flex-wrap:wrap;">
                <x-filament::button color="gray" tag="a" href="{{ route('admin.downloads.question-template') }}">
                    Unduh template soal
                </x-filament::button>
                <input type="file" wire:model="file" accept=".xlsx" />
            </div>

            <div wire:loading wire:target="file" style="font-size:.875rem;">Membaca file...</div>
            @error('file')
                <p style="color:#b91c1c;font-size:.875rem;">{{ $message }}</p>
            @enderror
        </div>
    </x-filament::section>

    @if ($preview !== null)
        <x-filament::section>
            @if ($preview['error'])
                <p style="color:#b91c1c;font-weight:600;">{{ $preview['error'] }}</p>
            @else
                @php
                    $labels = [
                        'valid' => ['Siap dibuat', '#166534', '#dcfce7'],
                        'duplicate' => ['Duplikat', '#6b21a8', '#f3e8ff'],
                        'failed' => ['Gagal', '#991b1b', '#fee2e2'],
                    ];
                @endphp

                <div style="display:flex;gap:.75rem;flex-wrap:wrap;margin-bottom:1rem;">
                    <span style="font-weight:600;">Total baris: {{ $preview['summary']['total'] }}</span>
                    <span>Valid: {{ $preview['summary']['valid'] }}</span>
                    <span>Duplikat: {{ $preview['summary']['duplicate'] }}</span>
                    <span>Gagal: {{ $preview['summary']['failed'] }}</span>
                </div>

                <div style="overflow-x:auto;">
                    <table style="width:100%;border-collapse:collapse;font-size:.875rem;">
                        <thead>
                            <tr style="text-align:left;border-bottom:1px solid rgba(120,120,120,.35);">
                                <th style="padding:.5rem;">Baris</th>
                                <th style="padding:.5rem;">Kategori</th>
                                <th style="padding:.5rem;">Tingkat</th>
                                <th style="padding:.5rem;">Pertanyaan</th>
                                <th style="padding:.5rem;">Status</th>
                                <th style="padding:.5rem;">Keterangan</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($preview['rows'] as $row)
                                @php
                                    $badge = $labels[$row['status']] ?? $labels['failed'];
                                    $difficulty = \App\Enums\QuestionDifficulty::tryFrom((string) ($row['difficulty'] ?? ''));
                                @endphp
                                <tr style="border-bottom:1px solid rgba(120,120,120,.18);vertical-align:top;">
                                    <td style="padding:.5rem;">{{ $row['row'] }}</td>
                                    <td style="padding:.5rem;">{{ $row['category_name'] ?? '-' }}</td>
                                    <td style="padding:.5rem;">{{ $difficulty?->label() ?? '-' }}</td>
                                    <td style="padding:.5rem;">{{ $row['body'] ? \Illuminate\Support\Str::limit(strip_tags($row['body']), 90) : '-' }}</td>
                                    <td style="padding:.5rem;">
                                        <span style="display:inline-block;padding:.15rem .5rem;border-radius:999px;font-size:.75rem;font-weight:600;color:{{ $badge[1] }};background:{{ $badge[2] }};">
                                            {{ $badge[0] }}
                                        </span>
                                    </td>
                                    <td style="padding:.5rem;">{{ $row['reason'] ?? 'Siap dibuat.' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($preview['summary']['valid'] > 0)
                    <div style="margin-top:1rem;">
                        <x-filament::button wire:click="confirmImport" wire:loading.attr="disabled" wire:target="confirmImport">
                            Konfirmasi impor
                        </x-filament::button>
                    </div>
                @endif
            @endif
        </x-filament::section>
    @endif
</div>
