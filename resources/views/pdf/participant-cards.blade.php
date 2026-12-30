<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8" />
    <title>Kartu Peserta Ujian</title>
    <style>
        @page { margin: 24px 30px; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 11px; color: #111827; }
        .card { border: 2px solid #1e3a8a; border-radius: 8px; padding: 14px 18px; margin-bottom: 14px; page-break-inside: avoid; }
        .header { border-bottom: 1px solid #1e3a8a; padding-bottom: 6px; margin-bottom: 10px; text-align: center; }
        .header .main { font-size: 12px; font-weight: bold; letter-spacing: .5px; }
        .header .sub { font-size: 10px; font-weight: bold; }
        .title { font-size: 13px; font-weight: bold; margin-top: 4px; }
        table.identity { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
        table.identity td { padding: 3px 4px; vertical-align: top; }
        table.identity .label { width: 80px; color: #374151; }
        .token-box { border: 2px dashed #1e3a8a; border-radius: 6px; padding: 8px; text-align: center; margin: 8px 0; }
        .token-label { font-size: 9px; color: #374151; text-transform: uppercase; letter-spacing: .6px; }
        .token { font-family: "DejaVu Sans Mono", monospace; font-size: 24px; font-weight: bold; letter-spacing: 6px; color: #1e3a8a; }
        .schedule { width: 100%; border-collapse: collapse; margin-top: 6px; }
        .schedule td { padding: 3px 4px; }
        .schedule .label { width: 110px; color: #374151; }
        .note { margin-top: 8px; font-size: 8.5px; color: #4b5563; }
    </style>
</head>
<body>
    @forelse ($enrollments as $enrollment)
        <div class="card">
            <div class="header">
                <div class="main">PEMERINTAH KOTA PADANG</div>
                <div class="sub">BADAN KEPEGAWAIAN DAN PENGEMBANGAN SUMBER DAYA MANUSIA</div>
                <div class="title">KARTU PESERTA UJIAN</div>
            </div>

            <table class="identity">
                <tr>
                    <td class="label">Nama</td>
                    <td><strong>{{ $enrollment->participant->name }}</strong></td>
                </tr>
                <tr>
                    <td class="label">NIP</td>
                    <td><strong>{{ $enrollment->participant->nip }}</strong></td>
                </tr>
                <tr>
                    <td class="label">Ujian</td>
                    <td>{{ $session->exam->name }}</td>
                </tr>
                <tr>
                    <td class="label">Sesi</td>
                    <td>{{ $session->name }}</td>
                </tr>
            </table>

            <div class="token-box">
                <div class="token-label">Token Peserta</div>
                <div class="token">{{ $enrollment->token }}</div>
            </div>

            <table class="schedule">
                <tr>
                    <td class="label">Jadwal sesi</td>
                    <td>{{ $session->opens_at->format('d M Y H:i') }} – {{ $session->closes_at->format('d M Y H:i') }} WIB</td>
                </tr>
                <tr>
                    <td class="label">Durasi ujian</td>
                    <td>{{ $session->exam->duration_minutes }} menit</td>
                </tr>
            </table>

            <div class="note">
                Simpan kartu ini dan jangan bagikan token Anda kepada orang lain. Login memerlukan NIP, token, dan PIN sesi yang diumumkan pengawas.
            </div>
        </div>
    @empty
        <p>Belum ada peserta pada sesi ini.</p>
    @endforelse
</body>
</html>
