<div>
    <x-page-header title="Penandatangan" subtitle="Nama, NIP, dan tanda tangan yang dicetak pada formulir RPL prodi ini.">
        <x-slot:actions>
            <x-prodi-switcher :options="$prodiOptions" :selected="$prodiId" />
        </x-slot:actions>
    </x-page-header>

    @if ($pesan)
        <div class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ $pesan }}</div>
    @endif

    @if ($prodi)
        @php
            $input = 'block w-full rounded-lg border-0 px-3.5 py-2.5 text-sm text-slate-900 ring-1 ring-inset ring-slate-300 focus:ring-2 focus:ring-inset focus:ring-indigo-600';
            $kartu = [
                'koprodi' => ['judul' => 'Koordinator Program Studi', 'untuk' => 'Form 6, Form 7, dan Form 8', 'file' => 'fileKoprodi', 'nama' => 'koprodi_nama', 'nip' => 'koprodi_nip'],
                'kajur' => ['judul' => 'Ketua Jurusan', 'untuk' => 'Form 9 dan Form 10 (rekapitulasi)', 'file' => 'fileKajur', 'nama' => 'kajur_nama', 'nip' => 'kajur_nip'],
            ];
        @endphp
        <form wire:submit="simpan" class="space-y-6">
            <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                @foreach ($kartu as $jenis => $k)
                    <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                        <h2 class="font-semibold text-slate-900">{{ $k['judul'] }}</h2>
                        <p class="mb-4 text-sm text-slate-500">Ditandatangankan pada {{ $k['untuk'] }}.</p>

                        <div class="space-y-4">
                            @if ($jenis === 'kajur')
                                <div>
                                    <label class="mb-1.5 block text-sm font-medium text-slate-700">Nama Jurusan</label>
                                    <input wire:model="jurusan_nama" type="text" placeholder="mis. Akuntansi" class="{{ $input }}">
                                    <p class="mt-1 text-xs text-slate-500">Dicetak: "Ketua Jurusan {{ $jurusan_nama ?: '…' }}".</p>
                                    @error('jurusan_nama') <p class="mt-1 text-sm text-rose-600">{{ $message }}</p> @enderror
                                </div>
                            @endif
                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-slate-700">Nama lengkap & gelar</label>
                                <input wire:model="{{ $k['nama'] }}" type="text" class="{{ $input }}">
                                @error($k['nama']) <p class="mt-1 text-sm text-rose-600">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-slate-700">NIP</label>
                                <input wire:model="{{ $k['nip'] }}" type="text" class="{{ $input }}">
                                @error($k['nip']) <p class="mt-1 text-sm text-rose-600">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-slate-700">Tanda tangan</label>
                                @php $file = $this->{$k['file']}; @endphp
                                <div class="mb-2 flex items-center gap-3">
                                    @if ($file && method_exists($file, 'isPreviewable') && $file->isPreviewable() && ! $errors->has($k['file']))
                                        <img src="{{ $file->temporaryUrl() }}" alt="Pratinjau" class="h-16 max-w-[12rem] rounded-lg bg-white object-contain p-1 ring-1 ring-slate-200">
                                        <span class="text-xs text-amber-700">Belum disimpan</span>
                                    @elseif ($prodi->{$jenis.'_ttd'})
                                        <img src="{{ route('admin-prodi.penandatangan.ttd', [$prodi, $jenis]) }}?v={{ md5($prodi->{$jenis.'_ttd'}) }}" alt="TTD" class="h-16 max-w-[12rem] rounded-lg bg-white object-contain p-1 ring-1 ring-slate-200">
                                        <button type="button" wire:click="hapusTtd('{{ $jenis }}')" wire:confirm="Hapus tanda tangan ini?" class="text-sm font-medium text-rose-600 hover:text-rose-700">Hapus</button>
                                    @else
                                        <x-badge color="rose">Belum ada</x-badge>
                                    @endif
                                </div>
                                <input wire:model="{{ $k['file'] }}" type="file" accept="image/png,image/jpeg" class="block w-full text-sm text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-indigo-50 file:px-3 file:py-2 file:text-sm file:font-semibold file:text-indigo-700 hover:file:bg-indigo-100">
                                <p class="mt-1 text-xs text-slate-500">PNG atau JPG, maks. 2 MB, latar putih/transparan.</p>
                                @error($k['file']) <p class="mt-1 text-sm text-rose-600">{{ $message }}</p> @enderror
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="flex justify-end">
                <button type="submit" wire:loading.attr="disabled" class="rounded-lg bg-indigo-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500 disabled:opacity-50">Simpan</button>
            </div>
        </form>
    @endif
</div>
