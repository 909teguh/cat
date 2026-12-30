<x-filament-panels::page>
    @if ($session)
        <x-filament::section>
            <div style="display:flex;flex-wrap:wrap;gap:1rem;align-items:flex-end;justify-content:space-between;">
                <div>
                    <h2 style="font-size:1rem;font-weight:700;">{{ $session->exam->name }} — {{ $session->name }}</h2>
                    <p style="font-size:.85rem;opacity:.75;margin-top:.25rem;">
                        Status: {{ $session->status->label() }} · {{ $enrollments->total() }} peserta terdaftar
                    </p>
                </div>

                <div style="display:flex;flex-wrap:wrap;gap:.5rem;">
                    <x-filament::button color="gray" tag="a" href="{{ \App\Filament\Resources\ExamSessions\ExamSessionResource::getUrl('index') }}">
                        Kembali ke Sesi Ujian
                    </x-filament::button>
                    <x-filament::button color="gray" tag="a" href="{{ \App\Filament\Pages\SessionMonitor::getUrl(['session' => $session->id]) }}">
                        Buka dashboard sesi
                    </x-filament::button>
                    <x-filament::button tag="a" href="{{ route('admin.downloads.session-cards', ['session' => $session->id]) }}">
                        Cetak semua kartu (PDF)
                    </x-filament::button>
                </div>
            </div>
        </x-filament::section>

        <x-filament::section>
            <div style="display:flex;flex-wrap:wrap;gap:1rem;align-items:flex-start;justify-content:space-between;margin-bottom:.75rem;">
                <div>
                    <h2 style="font-size:1rem;font-weight:700;margin-bottom:.35rem;">Tambah Peserta ke Sesi</h2>
                    <p style="font-size:.85rem;opacity:.75;">Token unik dibuat otomatis untuk setiap peserta baru pada sesi ini.</p>
                </div>
                <label style="display:flex;flex-direction:column;gap:.3rem;font-size:.8rem;font-weight:600;min-width:min(100%,16rem);">
                    Filter peserta
                    <x-filament::input.wrapper>
                        <x-filament::input
                            type="search"
                            wire:model.live.debounce.300ms="participantFilter"
                            placeholder="Cari NIP atau nama..."
                        />
                    </x-filament::input.wrapper>
                </label>
            </div>

            @error('participants')
                <p style="color:#b91c1c;font-size:.85rem;margin-bottom:.5rem;">{{ $message }}</p>
            @enderror

            @if ($availableParticipants->isEmpty())
                <p style="font-size:.9rem;opacity:.75;">
                    {{ trim($participantFilter) !== '' ? 'Tidak ada peserta yang cocok dengan filter.' : 'Tidak ada peserta baru yang bisa ditambahkan.' }}
                </p>
            @else
                <div style="overflow-x:auto;">
                    <table style="width:100%;border-collapse:collapse;font-size:.85rem;">
                        <thead>
                            <tr style="text-align:left;border-bottom:1px solid rgba(120,120,120,.35);">
                                <th style="padding:.5rem;">NIP</th>
                                <th style="padding:.5rem;">Nama</th>
                                <th style="padding:.5rem;text-align:right;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($availableParticipants as $participant)
                                <tr wire:key="available-participant-{{ $participant->id }}" style="border-bottom:1px solid rgba(120,120,120,.16);">
                                    <td style="padding:.5rem;font-family:monospace;">{{ $participant->nip }}</td>
                                    <td style="padding:.5rem;">{{ $participant->name }}</td>
                                    <td style="padding:.5rem;text-align:right;">
                                        <x-filament::button
                                            color="success"
                                            size="sm"
                                            wire:click="addParticipant({{ $participant->id }})"
                                            wire:target="addParticipant({{ $participant->id }})"
                                        >
                                            Tambahkan
                                        </x-filament::button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($availableParticipants->hasPages())
                    <div style="display:flex;flex-wrap:wrap;gap:.75rem;align-items:center;justify-content:space-between;margin-top:.75rem;">
                        <span style="font-size:.8rem;opacity:.75;">
                            Menampilkan {{ $availableParticipants->firstItem() }}–{{ $availableParticipants->lastItem() }}
                            dari {{ $availableParticipants->total() }} peserta
                        </span>
                        <div style="display:flex;gap:.5rem;align-items:center;">
                            <x-filament::button
                                color="gray"
                                size="sm"
                                wire:click="previousAvailablePage"
                                :disabled="$availableParticipants->onFirstPage()"
                            >
                                Sebelumnya
                            </x-filament::button>
                            <span style="font-size:.8rem;">
                                Halaman {{ $availableParticipants->currentPage() }} / {{ $availableParticipants->lastPage() }}
                            </span>
                            <x-filament::button
                                color="gray"
                                size="sm"
                                wire:click="nextAvailablePage"
                                :disabled="! $availableParticipants->hasMorePages()"
                            >
                                Berikutnya
                            </x-filament::button>
                        </div>
                    </div>
                @endif
            @endif
        </x-filament::section>

        <x-filament::section>
            <h2 style="font-size:1rem;font-weight:700;margin-bottom:.75rem;">Daftar Peserta Sesi ({{ $enrollments->total() }})</h2>

            @if ($enrollments->isEmpty())
                <p style="font-size:.9rem;opacity:.75;">Belum ada peserta pada sesi ini.</p>
            @else
                <div style="overflow-x:auto;">
                    <table style="width:100%;border-collapse:collapse;font-size:.85rem;">
                        <thead>
                            <tr style="text-align:left;border-bottom:1px solid rgba(120,120,120,.35);">
                                <th style="padding:.5rem;">NIP</th>
                                <th style="padding:.5rem;">Nama</th>
                                <th style="padding:.5rem;">Token</th>
                                <th style="padding:.5rem;">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($enrollments as $enrollment)
                                <tr wire:key="session-participant-{{ $enrollment->id }}" style="border-bottom:1px solid rgba(120,120,120,.16);">
                                    <td style="padding:.5rem;font-family:monospace;">{{ $enrollment->participant->nip }}</td>
                                    <td style="padding:.5rem;">{{ $enrollment->participant->name }}</td>
                                    <td style="padding:.5rem;font-family:monospace;font-weight:700;letter-spacing:.08em;">{{ $enrollment->token }}</td>
                                    <td style="padding:.5rem;">{{ $enrollment->status->label() }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($enrollments->hasPages())
                    <div style="display:flex;flex-wrap:wrap;gap:.75rem;align-items:center;justify-content:space-between;margin-top:.75rem;">
                        <span style="font-size:.8rem;opacity:.75;">
                            Menampilkan {{ $enrollments->firstItem() }}–{{ $enrollments->lastItem() }}
                            dari {{ $enrollments->total() }} peserta
                        </span>
                        <div style="display:flex;gap:.5rem;align-items:center;">
                            <x-filament::button
                                color="gray"
                                size="sm"
                                wire:click="previousEnrolledPage"
                                :disabled="$enrollments->onFirstPage()"
                            >
                                Sebelumnya
                            </x-filament::button>
                            <span style="font-size:.8rem;">
                                Halaman {{ $enrollments->currentPage() }} / {{ $enrollments->lastPage() }}
                            </span>
                            <x-filament::button
                                color="gray"
                                size="sm"
                                wire:click="nextEnrolledPage"
                                :disabled="! $enrollments->hasMorePages()"
                            >
                                Berikutnya
                            </x-filament::button>
                        </div>
                    </div>
                @endif
            @endif
        </x-filament::section>
    @else
        <x-filament::section>
            <p style="font-size:.9rem;opacity:.75;margin-bottom:.75rem;">
                Pilih sesi terlebih dahulu dari menu Sesi Ujian, lalu klik tombol Peserta &amp; Kartu pada sesi yang diinginkan.
            </p>
            <x-filament::button tag="a" href="{{ \App\Filament\Resources\ExamSessions\ExamSessionResource::getUrl('index') }}">
                Buka Sesi Ujian
            </x-filament::button>
        </x-filament::section>
    @endif
</x-filament-panels::page>
