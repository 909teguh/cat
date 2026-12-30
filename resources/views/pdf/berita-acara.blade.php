<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8" />
    <title>{{ config('exam.berita_acara.title') }}</title>
    <style>
        @page { margin: 28px 32px; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 10px; color: #111827; line-height: 1.45; }
        .center { text-align: center; }
        .kop { width: 100%; border-collapse: collapse; border-bottom: 2px solid #111827; margin-bottom: 14px; }
        .kop td { vertical-align: middle; padding: 0 0 8px; }
        .kop-logo { width: 20%; text-align: center; }
        .kop-logo img { width: 78px; height: auto; }
        .kop-text { width: 80%; text-align: center; }
        .kop-main { font-size: 14px; font-weight: bold; letter-spacing: .5px; }
        .kop-sub { font-size: 20px; font-weight: bold; letter-spacing: .3px; line-height: 1.25; }
        .kop-address { font-size: 8.5px; margin-top: 2px; }
        .title { font-size: 12px; font-weight: bold; margin: 14px 0 4px; text-decoration: underline; }
        .meta { margin: 10px 0 14px; }
        .meta td { padding: 2px 6px 2px 0; vertical-align: top; }
        .summary { width: 100%; border-collapse: collapse; margin: 10px 0 14px; }
        .summary td { width: 25%; border: 1px solid #9ca3af; padding: 6px; text-align: center; }
        .summary .label { font-size: 8px; color: #4b5563; text-transform: uppercase; }
        .summary .value { font-size: 14px; font-weight: bold; }
        table.data { width: 100%; border-collapse: collapse; margin-top: 8px; }
        table.data th, table.data td { border: 1px solid #9ca3af; padding: 4px 5px; vertical-align: top; }
        table.data th { background: #e5e7eb; font-size: 8.5px; text-align: left; }
        table.data td { font-size: 8.5px; }
        .right { text-align: right; }
        .center-cell { text-align: center; }
        .signatures { width: 100%; margin-top: 28px; border-collapse: collapse; }
        .signatures td { width: 50%; text-align: center; vertical-align: top; padding: 0 12px; }
        .signature-space { height: 62px; }
        .signature-name { font-weight: bold; text-decoration: underline; }
        .small { font-size: 8px; color: #4b5563; }
    </style>
</head>
<body>
    @php
        $config = config('exam.berita_acara');
        $rows = $result['rows'];
        $scores = array_map(fn (array $row): float => (float) $row['score'], $rows);
        $highest = $scores === [] ? 0 : max($scores);
        $average = $scores === [] ? 0 : array_sum($scores) / count($scores);
        $notSubmitted = max(0, $result['total_enrolled'] - $result['submitted']);
        $logoPath = public_path('images/lambang.png');
        $logoData = is_file($logoPath) ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($logoPath)) : null;
    @endphp

    <table class="kop">
        <tr>
            <td class="kop-logo">
                @if ($logoData !== null)
                    <img src="{{ $logoData }}" alt="Lambang Kota Padang" />
                @endif
            </td>
            <td class="kop-text">
                <div class="kop-main">{{ $config['header'] }}</div>
                <div class="kop-sub">{{ $config['subheader'] }}</div>
                <div class="kop-address">{{ $config['address'] }}</div>
            </td>
        </tr>
    </table>

    <div class="center">
        <div class="title">{{ $config['title'] }}</div>
        <div>Nomor: ................................................</div>
    </div>

    <table class="meta">
        <tr>
            <td><strong>Ujian</strong></td>
            <td>: {{ $session->exam->name }}</td>
        </tr>
        <tr>
            <td><strong>Sesi</strong></td>
            <td>: {{ $session->name }}</td>
        </tr>
        <tr>
            <td><strong>Jadwal</strong></td>
            <td>: {{ $session->opens_at->format('d M Y H:i') }} – {{ $session->closes_at->format('d M Y H:i') }} WIB</td>
        </tr>
        <tr>
            <td><strong>Jenis ujian</strong></td>
            <td>: {{ $session->exam->examType?->name ?? '-' }}</td>
        </tr>
    </table>

    <table class="summary">
        <tr>
            <td><div class="label">Peserta terdaftar</div><div class="value">{{ $result['total_enrolled'] }}</div></td>
            <td><div class="label">Sudah submit</div><div class="value">{{ $result['submitted'] }}</div></td>
            <td><div class="label">Belum submit</div><div class="value">{{ $notSubmitted }}</div></td>
            <td><div class="label">Nilai tertinggi</div><div class="value">{{ number_format($highest, 2, ',', '.') }}</div></td>
        </tr>
    </table>

    <p style="margin:0 0 4px;">
        Nilai rata-rata peserta yang sudah submit: <strong>{{ number_format($average, 2, ',', '.') }}</strong>.
        Daftar berikut diurutkan berdasarkan peringkat (skor tertinggi, waktu submit paling awal, lalu NIP).
    </p>

    <table class="data">
        <thead>
            <tr>
                <th class="center-cell">No</th>
                <th class="center-cell">Peringkat</th>
                <th>NIP</th>
                <th>Nama Peserta</th>
                <th class="right">Skor</th>
                <th class="center-cell">Status</th>
                <th>Waktu Submit</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    <td class="center-cell">{{ $loop->iteration }}</td>
                    <td class="center-cell">{{ $row['rank'] }}</td>
                    <td>{{ $row['nip'] }}</td>
                    <td>{{ $row['name'] }}</td>
                    <td class="right">{{ number_format((float) $row['score'], 2, ',', '.') }}</td>
                    <td class="center-cell">{{ $row['passed'] ? 'Lulus' : 'Tidak lulus' }}</td>
                    <td>{{ $row['submitted_at']?->format('d M Y H:i') ?? '-' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="center-cell">Belum ada peserta yang menyelesaikan ujian.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <p class="small" style="margin-top:10px;">
        Dicetak pada {{ $generatedAt->format('d M Y H:i') }} WIB. Status lulus dihitung berdasarkan passing grade ujian.
    </p>

    <table class="signatures">
        <tr>
            @foreach ($config['signatures'] as $signature)
                <td>
                    <div>{{ $signature['label'] ?? '' }}</div>
                    <div class="signature-space"></div>
                    <div class="signature-name">{{ filled($signature['name'] ?? null) ? $signature['name'] : '........................................' }}</div>
                    @if (filled($signature['nip'] ?? null))
                        <div>NIP. {{ $signature['nip'] }}</div>
                    @endif
                </td>
            @endforeach
        </tr>
    </table>
</body>
</html>
