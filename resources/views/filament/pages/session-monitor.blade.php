<x-filament-panels::page>
    <x-filament::section>
        <div style="display:flex;flex-wrap:wrap;gap:1rem;align-items:flex-end;justify-content:space-between;">
            <label style="display:flex;flex-direction:column;gap:.35rem;font-size:.85rem;font-weight:600;min-width:min(100%,22rem);">
                Pilih sesi
                <select wire:model.live="sessionId" style="padding:.5rem .6rem;border-radius:.5rem;border:1px solid rgba(120,120,120,.4);background:transparent;">
                    @forelse ($sessions as $item)
                        <option wire:key="session-option-{{ $item->id }}" value="{{ $item->id }}">
                            {{ $item->exam->name }} — {{ $item->name }} ({{ $item->status->label() }})
                        </option>
                    @empty
                        <option value="">Belum ada sesi</option>
                    @endforelse
                </select>
            </label>

            @if ($session)
                <div style="font-size:.875rem;line-height:1.6;">
                    <div><strong>PIN sesi:</strong> <span style="font-family:monospace;font-size:1.15rem;font-weight:700;letter-spacing:.12em;">{{ $session->pin }}</span></div>
                    <div><strong>Jadwal:</strong> {{ $session->opens_at->format('d M Y H:i') }} – {{ $session->closes_at->format('H:i') }} WIB</div>
                </div>
            @endif
        </div>
    </x-filament::section>

    @if ($session && $dashboard)
        <div wire:poll.5s>
            <x-filament::section>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(8.5rem,1fr));gap:.75rem;">
                    <div style="border:1px solid rgba(120,120,120,.25);border-radius:.75rem;padding:.75rem;">
                        <div style="font-size:.75rem;opacity:.7;">Total peserta</div>
                        <div style="font-size:1.5rem;font-weight:800;">{{ $dashboard['summary']['total'] }}</div>
                    </div>
                    <div style="border:1px solid rgba(120,120,120,.25);border-radius:.75rem;padding:.75rem;">
                        <div style="font-size:.75rem;opacity:.7;">Belum login</div>
                        <div style="font-size:1.5rem;font-weight:800;">{{ $dashboard['summary']['not_logged_in'] }}</div>
                    </div>
                    <div style="border:1px solid rgba(120,120,120,.25);border-radius:.75rem;padding:.75rem;">
                        <div style="font-size:.75rem;opacity:.7;">Sudah login, belum mulai</div>
                        <div style="font-size:1.5rem;font-weight:800;">{{ $dashboard['summary']['logged_in_not_started'] }}</div>
                    </div>
                    <div style="border:1px solid rgba(120,120,120,.25);border-radius:.75rem;padding:.75rem;">
                        <div style="font-size:.75rem;opacity:.7;">Sedang mengerjakan</div>
                        <div style="font-size:1.5rem;font-weight:800;">{{ $dashboard['summary']['in_progress'] }}</div>
                    </div>
                    <div style="border:1px solid rgba(120,120,120,.25);border-radius:.75rem;padding:.75rem;">
                        <div style="font-size:.75rem;opacity:.7;">Selesai</div>
                        <div style="font-size:1.5rem;font-weight:800;">{{ $dashboard['summary']['submitted'] }}</div>
                    </div>
                </div>
            </x-filament::section>

            <x-filament::section>
                @if (empty($dashboard['rows']))
                    <p style="font-size:.9rem;opacity:.75;">Belum ada peserta yang didaftarkan ke sesi ini.</p>
                @else
                    <div style="overflow-x:auto;">
                        <table style="width:100%;border-collapse:collapse;font-size:.85rem;">
                            <thead>
                                <tr style="text-align:left;border-bottom:1px solid rgba(120,120,120,.35);">
                                    <th style="padding:.5rem;">NIP</th>
                                    <th style="padding:.5rem;">Nama</th>
                                    <th style="padding:.5rem;">Status</th>
                                    <th style="padding:.5rem;">Terjawab</th>
                                    <th style="padding:.5rem;">Sisa waktu</th>
                                    <th style="padding:.5rem;">Live score</th>
                                    <th style="padding:.5rem;">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($dashboard['rows'] as $row)
                                    @php
                                        $statusStyle = match ($row['state']) {
                                            'in_progress' => 'color:#1e40af;background:#dbeafe;',
                                            'submitted' => 'color:#166534;background:#dcfce7;',
                                            'logged_in_not_started' => 'color:#92400e;background:#fef3c7;',
                                            default => 'color:#334155;background:#e2e8f0;',
                                        };
                                    @endphp
                                    <tr wire:key="monitor-row-{{ $row['enrollment_id'] }}" style="border-bottom:1px solid rgba(120,120,120,.16);vertical-align:middle;">
                                        <td style="padding:.5rem;font-family:monospace;">{{ $row['nip'] }}</td>
                                        <td style="padding:.5rem;">{{ $row['name'] }}</td>
                                        <td style="padding:.5rem;">
                                            <span style="display:inline-block;padding:.15rem .5rem;border-radius:999px;font-size:.75rem;font-weight:700;{{ $statusStyle }}">
                                                {{ $row['state_label'] }}
                                            </span>
                                        </td>
                                        <td style="padding:.5rem;">{{ $row['answered_count'] }} / {{ $row['question_count'] }}</td>
                                        <td style="padding:.5rem;font-variant-numeric:tabular-nums;">{{ $this->formatRemaining($row['remaining_seconds']) }}</td>
                                        <td style="padding:.5rem;font-weight:700;">
                                            {{ $row['score'] !== null ? number_format((float) $row['score'], 2, ',', '.') : '-' }}
                                        </td>
                                        <td style="padding:.5rem;">
                                            <div style="display:flex;flex-wrap:wrap;gap:.35rem;">
                                                @if ($row['device_id'] !== null && $row['state'] !== 'submitted')
                                                    <button type="button" wire:click="openReset({{ $row['enrollment_id'] }})" style="padding:.3rem .55rem;border-radius:.45rem;border:1px solid #f59e0b;background:#fffbeb;color:#92400e;font-size:.75rem;font-weight:600;cursor:pointer;">
                                                        Reset perangkat
                                                    </button>
                                                @endif
                                                @if ($row['state'] === 'in_progress')
                                                    <button type="button" wire:click="openExtend({{ $row['enrollment_id'] }})" style="padding:.3rem .55rem;border-radius:.45rem;border:1px solid #2563eb;background:#eff6ff;color:#1e40af;font-size:.75rem;font-weight:600;cursor:pointer;">
                                                        Tambah waktu
                                                    </button>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-filament::section>
        </div>
    @else
        <x-filament::section>
            <p style="font-size:.9rem;opacity:.75;">Pilih sesi untuk melihat dashboard pengawasan.</p>
        </x-filament::section>
    @endif

    @if ($actionType !== '' && $actionEnrollment)
        <div style="position:fixed;inset:0;z-index:50;background:rgba(15,23,42,.55);display:flex;align-items:center;justify-content:center;padding:1rem;" wire:click.self="closeActionModal">
            <div style="width:100%;max-width:30rem;background:white;border-radius:1rem;padding:1.25rem;color:#0f172a;box-shadow:0 20px 50px rgba(15,23,42,.3);">
                @if ($actionType === 'reset')
                    <h2 style="font-size:1.1rem;font-weight:700;margin-bottom:.35rem;">Reset Perangkat</h2>
                    <p style="font-size:.875rem;opacity:.8;margin-bottom:.75rem;">
                        Peserta <strong>{{ $actionEnrollment->participant->name }}</strong> ({{ $actionEnrollment->participant->nip }}) akan dikeluarkan dari perangkat saat ini dan dapat login di perangkat baru.
                    </p>
                    <label style="display:flex;flex-direction:column;gap:.3rem;font-size:.85rem;font-weight:600;">
                        Alasan (opsional)
                        <textarea wire:model="reason" rows="3" style="padding:.5rem;border-radius:.5rem;border:1px solid rgba(120,120,120,.4);background:white;color:#0f172a;"></textarea>
                    </label>
                    @error('action') <p style="margin-top:.5rem;color:#b91c1c;font-size:.85rem;">{{ $message }}</p> @enderror
                    <div style="display:flex;justify-content:flex-end;gap:.5rem;margin-top:1rem;">
                        <button type="button" wire:click="closeActionModal" style="padding:.5rem .8rem;border-radius:.5rem;border:1px solid #cbd5e1;background:white;font-weight:600;cursor:pointer;">Batal</button>
                        <button type="button" wire:click="confirmReset" wire:loading.attr="disabled" style="padding:.5rem .8rem;border-radius:.5rem;border:1px solid #b45309;background:#d97706;color:white;font-weight:600;cursor:pointer;">Reset Perangkat</button>
                    </div>
                @else
                    <h2 style="font-size:1.1rem;font-weight:700;margin-bottom:.35rem;">Tambah Waktu</h2>
                    <p style="font-size:.875rem;opacity:.8;margin-bottom:.75rem;">
                        Peserta <strong>{{ $actionEnrollment->participant->name }}</strong> ({{ $actionEnrollment->participant->nip }}).
                    </p>
                    <label style="display:flex;flex-direction:column;gap:.3rem;font-size:.85rem;font-weight:600;margin-bottom:.65rem;">
                        Tambahan waktu (menit)
                        <input type="number" min="1" max="{{ config('exam.max_extra_minutes') }}" wire:model="minutes" style="padding:.5rem;border-radius:.5rem;border:1px solid rgba(120,120,120,.4);background:white;color:#0f172a;" />
                    </label>
                    @error('minutes') <p style="color:#b91c1c;font-size:.85rem;margin-bottom:.5rem;">{{ $message }}</p> @enderror
                    <label style="display:flex;flex-direction:column;gap:.3rem;font-size:.85rem;font-weight:600;">
                        Alasan (wajib)
                        <textarea wire:model="reason" rows="3" style="padding:.5rem;border-radius:.5rem;border:1px solid rgba(120,120,120,.4);background:white;color:#0f172a;"></textarea>
                    </label>
                    @error('reason') <p style="color:#b91c1c;font-size:.85rem;margin-top:.35rem;">{{ $message }}</p> @enderror
                    @error('action') <p style="color:#b91c1c;font-size:.85rem;margin-top:.35rem;">{{ $message }}</p> @enderror
                    <div style="display:flex;justify-content:flex-end;gap:.5rem;margin-top:1rem;">
                        <button type="button" wire:click="closeActionModal" style="padding:.5rem .8rem;border-radius:.5rem;border:1px solid #cbd5e1;background:white;font-weight:600;cursor:pointer;">Batal</button>
                        <button type="button" wire:click="confirmExtend" wire:loading.attr="disabled" style="padding:.5rem .8rem;border-radius:.5rem;border:1px solid #1d4ed8;background:#2563eb;color:white;font-weight:600;cursor:pointer;">Simpan Tambahan Waktu</button>
                    </div>
                @endif
            </div>
        </div>
    @endif
</x-filament-panels::page>
