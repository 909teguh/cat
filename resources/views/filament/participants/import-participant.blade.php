<div style="display:flex;flex-direction:column;gap:1rem;">
    <x-filament::section>
        <div style="display:flex;flex-direction:column;gap:1rem;">
            <div>
                <p style="font-weight:600;margin-bottom:.35rem;">Unggah file Excel peserta</p>
                <p style="font-size:.875rem;opacity:.75;">
                    Kolom wajib: <strong>NIP</strong> dan <strong>Nama</strong>. NIP harus berupa sel teks 18 digit.
                    Gunakan template agar format NIP tidak berubah.
                </p>
            </div>

            <div style="display:flex;gap:.75rem;align-items:center;flex-wrap:wrap;">
                <a href="{{ route('admin.downloads.participant-template') }}" class="fi-btn fi-btn-color-gray fi-size-md" style="text-decoration:none;">
                    Unduh template peserta
                </a>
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
                        'valid' => ['Peserta baru', '#166534', '#dcfce7'],
                        'name_change' => ['Ganti nama', '#92400e', '#fef3c7'],
                        'unchanged' => ['Sudah terdaftar', '#334155', '#e2e8f0'],
                        'duplicate' => ['Duplikat', '#6b21a8', '#f3e8ff'],
                        'failed' => ['Gagal', '#991b1b', '#fee2e2'],
                    ];
                @endphp

                <div style="display:flex;gap:.75rem;flex-wrap:wrap;margin-bottom:1rem;">
                    <span style="font-weight:600;">Total baris: {{ $preview['summary']['total'] }}</span>
                    <span>Peserta baru: {{ $preview['summary']['valid'] }}</span>
                    <span>Ganti nama: {{ $preview['summary']['name_change'] }}</span>
                    <span>Sudah ada: {{ $preview['summary']['unchanged'] }}</span>
                    <span>Duplikat: {{ $preview['summary']['duplicate'] }}</span>
                    <span>Gagal: {{ $preview['summary']['failed'] }}</span>
                </div>

                @if ($preview['summary']['name_change'] > 0)
                    <label style="display:flex;gap:.5rem;align-items:center;margin-bottom:1rem;font-size:.9rem;">
                        <input type="checkbox" wire:model.live="applyNameChanges" />
                        Terapkan perubahan nama untuk NIP yang sudah terdaftar
                    </label>
                @endif

                <div style="overflow-x:auto;">
                    <table style="width:100%;border-collapse:collapse;font-size:.875rem;">
                        <thead>
                            <tr style="text-align:left;border-bottom:1px solid rgba(120,120,120,.35);">
                                <th style="padding:.5rem;">Baris</th>
                                <th style="padding:.5rem;">NIP</th>
                                <th style="padding:.5rem;">Nama</th>
                                <th style="padding:.5rem;">Status</th>
                                <th style="padding:.5rem;">Keterangan</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($preview['rows'] as $row)
                                @php($badge = $labels[$row['status']] ?? $labels['failed'])
                                <tr style="border-bottom:1px solid rgba(120,120,120,.18);vertical-align:top;">
                                    <td style="padding:.5rem;">{{ $row['row'] }}</td>
                                    <td style="padding:.5rem;font-family:monospace;">{{ $row['nip'] ?? '-' }}</td>
                                    <td style="padding:.5rem;">{{ $row['name'] ?? '-' }}</td>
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

                @if ($preview['summary']['valid'] > 0 || ($applyNameChanges && $preview['summary']['name_change'] > 0))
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
