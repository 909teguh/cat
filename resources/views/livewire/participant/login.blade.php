<div class="flex min-h-screen items-center justify-center px-4 py-10">
    <div class="w-full max-w-md rounded-2xl bg-white p-8 shadow-xl ring-1 ring-slate-200">
        <div class="mb-6 text-center">
            <p class="text-sm font-semibold uppercase tracking-wide text-blue-700">BKPSDM Kota Padang</p>
            <h1 class="mt-1 text-2xl font-bold text-slate-900">Masuk Peserta Ujian</h1>
            <p class="mt-2 text-sm text-slate-600">Gunakan NIP, token, dan PIN sesi dari kartu peserta Anda.</p>
        </div>

        @if (session('status'))
            <div class="mb-4 rounded-lg bg-emerald-50 p-3 text-sm text-emerald-800" role="status">
                {{ session('status') }}
            </div>
        @endif

        @error('login')
            <div class="mb-4 rounded-lg bg-red-50 p-3 text-sm text-red-800" role="alert">
                {{ $message }}
            </div>
        @enderror

        <form wire:submit="submit" class="flex flex-col gap-4" novalidate>
            <div>
                <label for="nip" class="mb-1 block text-sm font-medium text-slate-800">NIP</label>
                <input
                    id="nip"
                    type="text"
                    inputmode="numeric"
                    autocomplete="username"
                    wire:model="nip"
                    class="w-full rounded-lg border border-slate-300 px-3 py-2 text-base tracking-wide focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-200"
                    placeholder="18 digit NIP"
                    autofocus
                />
                @error('nip') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="token" class="mb-1 block text-sm font-medium text-slate-800">Token</label>
                <input
                    id="token"
                    type="text"
                    autocomplete="off"
                    wire:model="token"
                    class="w-full rounded-lg border border-slate-300 px-3 py-2 text-base uppercase tracking-widest focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-200"
                    placeholder="Contoh: ABCD2345"
                />
                @error('token') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="pin" class="mb-1 block text-sm font-medium text-slate-800">PIN Sesi</label>
                <input
                    id="pin"
                    type="password"
                    inputmode="numeric"
                    autocomplete="off"
                    wire:model="pin"
                    class="w-full rounded-lg border border-slate-300 px-3 py-2 text-base tracking-widest focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-200"
                    placeholder="6 digit PIN"
                />
                @error('pin') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
            </div>

            <button
                type="submit"
                class="mt-2 w-full rounded-lg bg-blue-700 px-4 py-3 text-base font-semibold text-white hover:bg-blue-800 focus:outline-none focus:ring-2 focus:ring-blue-400 disabled:opacity-60"
                wire:loading.attr="disabled"
                wire:target="submit"
            >
                <span wire:loading.remove wire:target="submit">Masuk</span>
                <span wire:loading wire:target="submit">Memeriksa...</span>
            </button>
        </form>

        <p class="mt-6 text-center text-xs text-slate-500">
            Petugas dapat masuk melalui <a href="{{ route('filament.admin.auth.login') }}" class="font-medium text-blue-700 underline">panel petugas</a>.
        </p>
    </div>
</div>
