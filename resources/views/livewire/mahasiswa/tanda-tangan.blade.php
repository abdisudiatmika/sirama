<div>
    <x-page-header title="Tanda Tangan" subtitle="Tanda tangan Anda dicetak pada Form 3 (Pernyataan), Form 4 (Daftar Riwayat Hidup), dan Form 5 (Asesmen Mandiri)." />

    @if ($pesan)
        <div class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ $pesan }}</div>
    @endif

    <div class="max-w-2xl rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        <h2 class="font-semibold text-slate-900">Tanda tangan saya</h2>

        <div class="mt-4 flex items-center gap-4">
            @if ($fileTtd && method_exists($fileTtd, 'isPreviewable') && $fileTtd->isPreviewable() && ! $errors->has('fileTtd'))
                <img src="{{ $fileTtd->temporaryUrl() }}" alt="Pratinjau" class="h-24 max-w-[16rem] rounded-lg bg-white object-contain p-2 ring-1 ring-slate-200">
                <span class="text-sm text-amber-700">Belum disimpan</span>
            @elseif ($mahasiswa->tanda_tangan)
                <img src="{{ route('mahasiswa.ttd') }}?v={{ md5($mahasiswa->tanda_tangan) }}" alt="Tanda tangan saya" class="h-24 max-w-[16rem] rounded-lg bg-white object-contain p-2 ring-1 ring-slate-200">
                <button type="button" wire:click="hapus" wire:confirm="Hapus tanda tangan Anda?" class="text-sm font-medium text-rose-600 hover:text-rose-700">Hapus</button>
            @else
                <x-badge color="amber">Belum ada tanda tangan</x-badge>
            @endif
        </div>

        <form wire:submit="simpan" class="mt-5 space-y-3">
            <div>
                <label class="mb-1.5 block text-sm font-medium text-slate-700">{{ $mahasiswa->tanda_tangan ? 'Ganti tanda tangan' : 'Unggah tanda tangan' }}</label>
                <input wire:model="fileTtd" type="file" accept="image/png,image/jpeg" class="block w-full text-sm text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-indigo-50 file:px-3 file:py-2 file:text-sm file:font-semibold file:text-indigo-700 hover:file:bg-indigo-100">
                <p class="mt-1 text-xs text-slate-500">Tanda tangani kertas putih dengan tinta hitam/biru, foto atau pindai, lalu potong rapat. PNG atau JPG, maks. 2 MB.</p>
                @error('fileTtd') <p class="mt-1 text-sm text-rose-600">{{ $message }}</p> @enderror
                <div wire:loading wire:target="fileTtd" class="mt-1 text-xs text-slate-500">Mengunggah…</div>
            </div>
            <button type="submit" wire:loading.attr="disabled" @disabled(! $fileTtd) class="rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500 disabled:cursor-not-allowed disabled:opacity-50">Simpan</button>
        </form>
    </div>
</div>
