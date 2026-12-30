<x-filament-panels::page>
    <x-filament::section>
        <div style="display:flex;flex-wrap:wrap;gap:1rem;align-items:flex-end;">
            <label style="display:flex;flex-direction:column;gap:.35rem;font-size:.85rem;font-weight:600;min-width:min(100%,20rem);">
                Ujian
                <select wire:model.live="examId" style="padding:.5rem .6rem;border-radius:.5rem;border:1px solid rgba(120,120,120,.4);background:transparent;">
                    @forelse ($exams as $item)
                        <option wire:key="exam-option-{{ $item->id }}" value="{{ $item->id }}">{{ $item->name }}</option>
                    @empty
                        <option value="">Belum ada ujian</option>
                    @endforelse
                </select>
            </label>

            <label style="display:flex;flex-direction:column;gap:.35rem;font-size:.85rem;font-weight:600;min-width:min(100%,20rem);">
                Sesi
                <select wire:model.live="sessionId" style="padding:.5rem .6rem;border-radius:.5rem;border:1px solid rgba(120,120,120,.4);background:transparent;">
                    <option value="0">Semua sesi (rekap ujian)</option>
                    @foreach ($sessions as $item)
                        <option wire:key="result-session-option-{{ $item->id }}" value="{{ $item->id }}">{{ $item->name }}</option>
                    @endforeach
                </select>
            </label>

            @if ($exam && $result)
                <div style="display:flex;flex-wrap:wrap;gap:.5rem;">
                    <a href="{{ route('admin.downloads.results', ['exam' => $exam->id, 'session' => $sessionId]) }}" style="display:inline-flex;align-items:center;padding:.5rem .8rem;border-radius:.5rem;background:#047857;color:white;font-size:.85rem;font-weight:600;text-decoration:none;">
                        Ekspor Excel
                    </a>
                    @if ($sessionId > 0)
                        <a href="{{ route('admin.downloads.berita-acara', ['session' => $sessionId]) }}" style="display:inline-flex;align-items:center;padding:.5rem .8rem;border-radius:.5rem;background:#b91c1c;color:white;font-size:.85rem;font-weight:600;text-decoration:none;">
                            Berita Acara PDF
                        </a>
                    @endif
                </div>
            @endif
        </div>
    </x-filament::section>

    @if ($exam && $result)
        <x-filament::section>
            <div style="display:flex;flex-wrap:wrap;gap:1.25rem;margin-bottom:1rem;font-size:.875rem;">
                <span><strong>Terdaftar:</strong> {{ $result['total_enrolled'] }}</span>
                <span><strong>Sudah submit:</strong> {{ $result['submitted'] }}</span>
                <span><strong>Belum submit:</strong> {{ $result['total_enrolled'] - $result['submitted'] }}</span>
                @if ($sessionId === 0)
                    <span style="color:#92400e;font-weight:600;">Mode rekap gabungan seluruh sesi</span>
                @endif
            </div>

            @if (empty($result['rows']))
                <p style="font-size:.9rem;opacity:.75;">Belum ada peserta yang menyelesaikan ujian.</p>
            @else
                <div style="overflow-x:auto;">
                    <table style="width:100%;border-collapse:collapse;font-size:.85rem;">
                        <thead>
                            <tr style="text-align:left;border-bottom:1px solid rgba(120,120,120,.35);">
                                <th style="padding:.5rem;">Peringkat</th>
                                <th style="padding:.5rem;">NIP</th>
                                <th style="padding:.5rem;">Nama</th>
                                @if ($sessionId === 0)
                                    <th style="padding:.5rem;">Sesi</th>
                                @endif
                                <th style="padding:.5rem;">Skor total</th>
                                @foreach ($result['categories'] as $category)
                                    <th style="padding:.5rem;">{{ $category['name'] }}</th>
                                @endforeach
                                <th style="padding:.5rem;">Status</th>
                                <th style="padding:.5rem;">Waktu submit</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($result['rows'] as $row)
                                <tr wire:key="result-row-{{ $row['enrollment_id'] }}" style="border-bottom:1px solid rgba(120,120,120,.16);">
                                    <td style="padding:.5rem;font-weight:700;">{{ $row['rank'] }}</td>
                                    <td style="padding:.5rem;font-family:monospace;">{{ $row['nip'] }}</td>
                                    <td style="padding:.5rem;">{{ $row['name'] }}</td>
                                    @if ($sessionId === 0)
                                        <td style="padding:.5rem;">{{ $row['session_name'] }}</td>
                                    @endif
                                    <td style="padding:.5rem;font-weight:700;">{{ number_format((float) $row['score'], 2, ',', '.') }}</td>
                                    @foreach ($result['categories'] as $category)
                                        <td style="padding:.5rem;">{{ number_format((float) ($row['category_scores'][$category['id']] ?? 0), 2, ',', '.') }}</td>
                                    @endforeach
                                    <td style="padding:.5rem;">
                                        <span style="display:inline-block;padding:.15rem .5rem;border-radius:999px;font-size:.75rem;font-weight:700;{{ $row['passed'] ? 'color:#166534;background:#dcfce7;' : 'color:#991b1b;background:#fee2e2;' }}">
                                            {{ $row['passed'] ? 'Lulus' : 'Tidak lulus' }}
                                        </span>
                                    </td>
                                    <td style="padding:.5rem;">{{ $row['submitted_at']?->format('d M Y H:i') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>
    @else
        <x-filament::section>
            <p style="font-size:.9rem;opacity:.75;">Pilih ujian untuk melihat hasil.</p>
        </x-filament::section>
    @endif
</x-filament-panels::page>
