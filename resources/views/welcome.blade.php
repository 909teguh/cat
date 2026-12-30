<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>{{ config('app.name') }}</title>
    @vite(['resources/css/app.css'])
</head>
<body class="flex min-h-screen items-center justify-center bg-slate-100 px-4 py-10 text-slate-900 antialiased">
    <main class="w-full max-w-xl rounded-2xl bg-white p-8 text-center shadow-xl ring-1 ring-slate-200">
        <img src="{{ asset('images/lambang.png') }}" alt="Lambang Kota Padang" class="mx-auto mb-4 h-24 w-auto" />
        <p class="text-sm font-semibold uppercase tracking-wide text-blue-700">BKPSDM Kota Padang</p>
        <h1 class="mt-2 text-3xl font-bold text-slate-900">Computer Assisted Test Kota Padang</h1>
        <p class="mt-3 text-slate-600">Aplikasi ujian berbasis komputer Pemerintah Kota Padang.</p>

        <div class="mt-8 flex flex-col gap-3 sm:flex-row sm:justify-center">
            <a href="{{ route('participant.login') }}" class="rounded-lg bg-blue-700 px-6 py-3 font-semibold text-white hover:bg-blue-800">
                Masuk Peserta
            </a>
            <a href="{{ route('filament.admin.auth.login') }}" class="rounded-lg border border-slate-300 bg-white px-6 py-3 font-semibold text-slate-700 hover:bg-slate-50">
                Panel Petugas
            </a>
        </div>
    </main>
</body>
</html>
