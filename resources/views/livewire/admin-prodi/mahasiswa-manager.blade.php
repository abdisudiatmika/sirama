<div>
    <x-page-header title="Mahasiswa" subtitle="Kelola akun mahasiswa RPL, skema yang diikuti, dan penugasan asesor.">
        <x-slot:actions>
            <x-prodi-switcher :options="$prodiOptions" :selected="$prodiId" />
            <button wire:click="bukaGantiNim" class="inline-flex items-center gap-2 rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 hover:bg-slate-50">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M7.5 21L3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5" /></svg>
                Ubah NIM / Jenjang Massal
            </button>
            <button wire:click="tambah" class="inline-flex items-center gap-2 rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                </svg>
                Tambah Mahasiswa
            </button>
        </x-slot:actions>
    </x-page-header>

    @if ($pesanNim)
        <div class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ $pesanNim }}</div>
    @endif

    @if ($generatedPassword)
        <div class="mb-6 flex items-start justify-between gap-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3.5 text-sm text-amber-900">
            <div>
                <p class="font-medium">Password awal untuk <span class="font-mono">{{ $generatedFor }}</span>:</p>
                <p class="mt-1 select-all rounded-lg bg-white px-3 py-1.5 font-mono text-base font-semibold tracking-wide text-amber-800 ring-1 ring-amber-200">{{ $generatedPassword }}</p>
                <p class="mt-1.5 text-xs text-amber-700">Catat & sampaikan ke pemilik akun sekarang — password ini tidak akan ditampilkan lagi.</p>
            </div>
            <button wire:click="tutupInfoPassword" class="text-amber-500 hover:text-amber-700">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
        </div>
    @endif

    <div class="mb-4 space-y-3">
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-6">
            <input wire:model.live.debounce.400ms="search" type="text" placeholder="Cari nama atau NIM..." class="w-full rounded-lg border-0 px-3 py-2.5 text-sm text-slate-900 ring-1 ring-inset ring-slate-300 focus:ring-2 focus:ring-inset focus:ring-indigo-600 lg:col-span-1">
            <select wire:model.live="filterSkemaId" class="rounded-lg border-0 px-3 py-2.5 text-sm text-slate-900 ring-1 ring-inset ring-slate-300 focus:ring-2 focus:ring-inset focus:ring-indigo-600">
                <option value="">Semua Skema</option>
                @foreach ($filterSkemaOptions as $skema)
                    <option value="{{ $skema->id }}">{{ $skema->nama }}{{ $skema->is_aktif ? '' : ' (nonaktif)' }}</option>
                @endforeach
            </select>
            <select wire:model.live="filterAngkatan" class="rounded-lg border-0 px-3 py-2.5 text-sm text-slate-900 ring-1 ring-inset ring-slate-300 focus:ring-2 focus:ring-inset focus:ring-indigo-600">
                <option value="">Semua Angkatan</option>
                @foreach ($angkatanOptions as $tahun)
                    <option value="{{ $tahun }}">{{ $tahun }}</option>
                @endforeach
            </select>
            <select wire:model.live="filterStatus" class="rounded-lg border-0 px-3 py-2.5 text-sm text-slate-900 ring-1 ring-inset ring-slate-300 focus:ring-2 focus:ring-inset focus:ring-indigo-600">
                <option value="">Semua Status Berkas</option>
                <option value="draft">Draft</option>
                <option value="diajukan">Diajukan</option>
                <option value="sedang_dinilai">Sedang Dinilai</option>
                <option value="selesai_dinilai">Selesai Dinilai</option>
                <option value="dikembalikan">Dikembalikan</option>
            </select>
            <select wire:model.live="filterAsesor" class="rounded-lg border-0 px-3 py-2.5 text-sm text-slate-900 ring-1 ring-inset ring-slate-300 focus:ring-2 focus:ring-inset focus:ring-indigo-600">
                <option value="">Semua Asesor</option>
                <option value="lengkap">Asesor lengkap (3/3)</option>
                <option value="kurang">Asesor belum lengkap</option>
                <option value="belum">Belum ada asesor</option>
            </select>
            <select wire:model.live="filterAkses" class="rounded-lg border-0 px-3 py-2.5 text-sm text-slate-900 ring-1 ring-inset ring-slate-300 focus:ring-2 focus:ring-inset focus:ring-indigo-600">
                <option value="">Semua Akses</option>
                <option value="aktif">Aktif</option>
                <option value="terkunci">Terkunci</option>
            </select>
        </div>
        <div class="flex items-center gap-3 text-sm text-slate-600">
            <span><span class="font-semibold text-slate-900">{{ $mahasiswaList->total() }}</span> mahasiswa</span>
            @if ($adaFilter)
                <button wire:click="resetFilter" class="font-medium text-indigo-600 hover:text-indigo-500">Hapus filter</button>
            @endif
        </div>
    </div>

    <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50 text-xs font-medium uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-6 py-3">NIM</th>
                        <th class="px-6 py-3">Nama</th>
                        <th class="px-6 py-3">Skema</th>
                        <th class="px-6 py-3">Asesor</th>
                        <th class="px-6 py-3">Status Berkas</th>
                        <th class="px-6 py-3">Akses</th>
                        <th class="px-6 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @php
                        $statusLabel = [
                            'draft' => ['Draft', 'slate'],
                            'diajukan' => ['Diajukan', 'indigo'],
                            'sedang_dinilai' => ['Sedang Dinilai', 'amber'],
                            'selesai_dinilai' => ['Selesai Dinilai', 'emerald'],
                            'dikembalikan' => ['Dikembalikan', 'rose'],
                        ];
                    @endphp
                    @forelse ($mahasiswaList as $mhs)
                        <tr class="hover:bg-slate-50">
                            <td class="px-6 py-3 font-mono text-slate-600">{{ $mhs->nim }}</td>
                            <td class="px-6 py-3">
                                <button wire:click="bukaPanel({{ $mhs->id }})" class="text-left font-medium text-slate-900 hover:text-indigo-600 hover:underline">{{ $mhs->user->name }}</button>
                            </td>
                            <td class="px-6 py-3 text-slate-600">{{ $mhs->skema->nama ?? '—' }}</td>
                            <td class="px-6 py-3">
                                <button wire:click="kelolaAsesor({{ $mhs->id }})" class="font-medium text-indigo-600 hover:text-indigo-500">
                                    {{ $mhs->penugasanAsesor->count() }}/3 ditugaskan
                                </button>
                            </td>
                            <td class="px-6 py-3">
                                <x-badge :color="$statusLabel[$mhs->status_berkas][1]">{{ $statusLabel[$mhs->status_berkas][0] }}</x-badge>
                            </td>
                            <td class="px-6 py-3">
                                <button wire:click="toggleLock({{ $mhs->id }})">
                                    <x-badge :color="$mhs->user->is_locked ? 'rose' : 'emerald'">{{ $mhs->user->is_locked ? 'Terkunci' : 'Aktif' }}</x-badge>
                                </button>
                            </td>
                            <td class="px-6 py-3">
                                <div class="flex justify-end gap-3">
                                    @if (in_array($mhs->status_berkas, ['draft', 'dikembalikan']))
                                        <button
                                            wire:click="paksaKirimKeAsesor({{ $mhs->id }})"
                                            wire:confirm="Kirim berkas ini ke asesor sekarang? Kelengkapan data (Form 1-6) TIDAK akan divalidasi ulang — pastikan sudah sesuai secara manual."
                                            class="font-medium text-emerald-600 hover:text-emerald-700"
                                        >Kirim ke Asesor</button>
                                    @endif
                                    @if (in_array($mhs->status_berkas, ['diajukan', 'sedang_dinilai', 'selesai_dinilai']))
                                        <button wire:click="bukaPengembalian({{ $mhs->id }})" class="font-medium text-amber-600 hover:text-amber-700">Kembalikan Berkas</button>
                                    @endif
                                    <button wire:click="resetPassword({{ $mhs->id }})" wire:confirm="Buat password baru untuk akun ini?" class="font-medium text-slate-600 hover:text-slate-800">Reset Password</button>
                                    <button wire:click="edit({{ $mhs->id }})" class="font-medium text-indigo-600 hover:text-indigo-500">Ubah</button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-6 py-8 text-center text-slate-400">{{ $adaFilter ? 'Tidak ada mahasiswa yang cocok dengan filter.' : 'Belum ada mahasiswa untuk prodi ini.' }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <x-paginasi :paginator="$mahasiswaList" />
    </div>

    <x-modal :show="$showModal" :title="$editingId ? 'Ubah Mahasiswa' : 'Tambah Mahasiswa'" max-width="xl">
        <form wire:submit="simpan" class="space-y-4">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label class="mb-1.5 block text-sm font-medium text-slate-700">Nama Lengkap</label>
                    <input wire:model="name" type="text" class="block w-full rounded-lg border-0 px-3.5 py-2.5 text-sm text-slate-900 ring-1 ring-inset ring-slate-300 focus:ring-2 focus:ring-inset focus:ring-indigo-600">
                    @error('name') <p class="mt-1.5 text-sm text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="mb-1.5 block text-sm font-medium text-slate-700">NIM</label>
                    <input wire:model="nim" type="text" class="block w-full rounded-lg border-0 px-3.5 py-2.5 text-sm text-slate-900 ring-1 ring-inset ring-slate-300 focus:ring-2 focus:ring-inset focus:ring-indigo-600">
                    @error('nim') <p class="mt-1.5 text-sm text-rose-600">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label class="mb-1.5 block text-sm font-medium text-slate-700">Username</label>
                    <input wire:model="username" type="text" class="block w-full rounded-lg border-0 px-3.5 py-2.5 text-sm text-slate-900 ring-1 ring-inset ring-slate-300 focus:ring-2 focus:ring-inset focus:ring-indigo-600">
                    @error('username') <p class="mt-1.5 text-sm text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="mb-1.5 block text-sm font-medium text-slate-700">Email</label>
                    <input wire:model="email" type="email" class="block w-full rounded-lg border-0 px-3.5 py-2.5 text-sm text-slate-900 ring-1 ring-inset ring-slate-300 focus:ring-2 focus:ring-inset focus:ring-indigo-600">
                    @error('email') <p class="mt-1.5 text-sm text-rose-600">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label class="mb-1.5 block text-sm font-medium text-slate-700">Tahun Masuk</label>
                    <input wire:model="tahun_masuk" type="number" class="block w-full rounded-lg border-0 px-3.5 py-2.5 text-sm text-slate-900 ring-1 ring-inset ring-slate-300 focus:ring-2 focus:ring-inset focus:ring-indigo-600">
                    @error('tahun_masuk') <p class="mt-1.5 text-sm text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="mb-1.5 block text-sm font-medium text-slate-700">Skema</label>
                    <select wire:model="skema_id" class="block w-full rounded-lg border-0 px-3.5 py-2.5 text-sm text-slate-900 ring-1 ring-inset ring-slate-300 focus:ring-2 focus:ring-inset focus:ring-indigo-600">
                        <option value="">— Pilih skema —</option>
                        @foreach ($skemaOptions as $skema)
                            <option value="{{ $skema->id }}">{{ $skema->nama }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            @if ($editingId)
                <div>
                    <label class="mb-1.5 block text-sm font-medium text-slate-700">Jenjang Pendidikan Terakhir</label>
                    @if ($adaPendidikan)
                        <select wire:model="jenjangPendidikan" class="block w-full rounded-lg border-0 px-3.5 py-2.5 text-sm text-slate-900 ring-1 ring-inset ring-slate-300 focus:ring-2 focus:ring-inset focus:ring-indigo-600 sm:w-72">
                            <option value="">— Belum ditentukan —</option>
                            @foreach (\App\Models\PendidikanTerakhir::JENJANG as $j)
                                <option value="{{ $j }}">{{ $j }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-xs text-slate-500">Dicetak di Form 6, 7, 8 dan rekap. Bila kosong, sistem memakai isian Program/perguruan tinggi di Form 1.</p>
                    @else
                        <p class="text-sm text-slate-500">Mahasiswa belum mengisi data pendidikan di Form 1.</p>
                    @endif
                </div>
            @endif

            @unless ($editingId)
                <p class="text-xs text-slate-500">Password awal akan dibuat otomatis dan ditampilkan setelah akun disimpan.</p>
            @endunless

            <div class="flex justify-end gap-3 pt-2">
                <button type="button" wire:click="closeModal" class="rounded-lg px-4 py-2.5 text-sm font-semibold text-slate-600 hover:bg-slate-100">Batal</button>
                <button type="submit" class="rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500">Simpan</button>
            </div>
        </form>
    </x-modal>

    <x-modal :show="$showAsesorModal" title="Penugasan Asesor" max-width="xl" onclose="closeAsesorModal">
        <div class="space-y-4">
            <p class="text-sm text-slate-500">Pilih hingga 3 asesor untuk menilai berkas RPL mahasiswa ini.</p>

            <input wire:model.live.debounce.300ms="asesorSearch" type="text" placeholder="Cari asesor..." class="w-full rounded-lg border-0 px-3.5 py-2.5 text-sm text-slate-900 ring-1 ring-inset ring-slate-300 focus:ring-2 focus:ring-inset focus:ring-indigo-600">

            @for ($urutan = 1; $urutan <= 3; $urutan++)
                <div>
                    <label class="mb-1.5 block text-sm font-medium text-slate-700">Asesor {{ $urutan }}</label>
                    <select wire:model="slotAsesor.{{ $urutan }}" class="block w-full rounded-lg border-0 px-3.5 py-2.5 text-sm text-slate-900 ring-1 ring-inset ring-slate-300 focus:ring-2 focus:ring-inset focus:ring-indigo-600">
                        <option value="">— Tidak ditugaskan —</option>
                        @foreach ($asesorOptions as $asesor)
                            <option value="{{ $asesor->id }}">{{ $asesor->user->name }} @if($asesor->bidang_keahlian) ({{ $asesor->bidang_keahlian }}) @endif</option>
                        @endforeach
                    </select>
                </div>
            @endfor

            <div class="flex justify-end gap-3 pt-2">
                <button type="button" wire:click="closeAsesorModal" class="rounded-lg px-4 py-2.5 text-sm font-semibold text-slate-600 hover:bg-slate-100">Batal</button>
                <button wire:click="simpanAsesor" class="rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500">Simpan Penugasan</button>
            </div>
        </div>
    </x-modal>

    <x-modal :show="$showPengembalianModal" title="Kembalikan Berkas ke Mahasiswa" max-width="xl" onclose="closePengembalianModal">
        <div class="space-y-4">
            <p class="text-sm text-slate-500">Berkas akan dibuka kembali untuk diedit mahasiswa. Alasan ini akan tercatat dan ditampilkan kepada mahasiswa.</p>

            <div>
                <label class="mb-1.5 block text-sm font-medium text-slate-700">Alasan Pengembalian</label>
                <textarea wire:model="alasanPengembalian" rows="4" class="block w-full rounded-lg border-0 px-3.5 py-2.5 text-sm text-slate-900 ring-1 ring-inset ring-slate-300 focus:ring-2 focus:ring-inset focus:ring-indigo-600" placeholder="Contoh: Bukti pengalaman kerja untuk MK Akuntansi Keuangan 1 belum sesuai, mohon lampirkan surat keterangan kerja yang valid."></textarea>
                @error('alasanPengembalian') <p class="mt-1.5 text-sm text-rose-600">{{ $message }}</p> @enderror
            </div>

            <div class="flex justify-end gap-3 pt-2">
                <button type="button" wire:click="closePengembalianModal" class="rounded-lg px-4 py-2.5 text-sm font-semibold text-slate-600 hover:bg-slate-100">Batal</button>
                <button wire:click="simpanPengembalian" wire:confirm="Berkas akan dibuka kembali untuk mahasiswa edit. Lanjutkan?" class="rounded-lg bg-amber-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-amber-500">Kembalikan Berkas</button>
            </div>
        </div>
    </x-modal>

    @if ($panelMahasiswa)
        <x-slide-over :show="true" :title="$panelMahasiswa->user->name" :subtitle="'NIM '.$panelMahasiswa->nim.' · '.($panelMahasiswa->skema->nama ?? 'Belum ada skema')">
            <div class="mb-6 flex items-center gap-2">
                <span class="text-sm text-slate-500">Status berkas</span>
                <x-badge :color="$statusLabel[$panelMahasiswa->status_berkas][1]">{{ $statusLabel[$panelMahasiswa->status_berkas][0] }}</x-badge>
            </div>

            <h4 class="mb-3 text-xs font-semibold uppercase tracking-wide text-slate-500">Tanda Tangan Mahasiswa <span class="font-normal normal-case text-slate-400">(dicetak di Form 5)</span></h4>
            <div class="mb-6 rounded-xl border border-slate-200 px-4 py-3">
                <div class="flex flex-wrap items-center gap-3">
                    @if ($fileTtdMhs && method_exists($fileTtdMhs, 'isPreviewable') && $fileTtdMhs->isPreviewable() && ! $errors->has('fileTtdMhs'))
                        <img src="{{ $fileTtdMhs->temporaryUrl() }}" alt="Pratinjau" class="h-14 max-w-[10rem] rounded bg-white object-contain p-1 ring-1 ring-slate-200">
                        <span class="text-xs text-amber-700">Belum disimpan</span>
                    @elseif ($panelMahasiswa->tanda_tangan)
                        <img src="{{ route('admin-prodi.mahasiswa.ttd', $panelMahasiswa) }}?v={{ md5($panelMahasiswa->tanda_tangan) }}" alt="TTD {{ $panelMahasiswa->user->name }}" class="h-14 max-w-[10rem] rounded bg-white object-contain p-1 ring-1 ring-slate-200">
                        <button type="button" wire:click="hapusTtdMahasiswa" wire:confirm="Hapus tanda tangan {{ $panelMahasiswa->user->name }}?" class="text-xs font-medium text-rose-600 hover:text-rose-700">Hapus</button>
                    @else
                        <x-badge color="amber">Belum ada tanda tangan</x-badge>
                    @endif
                </div>
                <form wire:submit="simpanTtdMahasiswa" class="mt-3 flex items-center gap-2">
                    <input type="file" wire:model="fileTtdMhs" accept="image/png,image/jpeg" class="block w-full min-w-0 flex-1 text-xs text-slate-600 file:mr-2 file:rounded-lg file:border-0 file:bg-slate-100 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-slate-700 hover:file:bg-slate-200">
                    <button type="submit" wire:loading.attr="disabled" wire:target="fileTtdMhs,simpanTtdMahasiswa" class="flex-shrink-0 rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500 disabled:cursor-not-allowed disabled:opacity-50">{{ $panelMahasiswa->tanda_tangan ? 'Ganti' : 'Simpan' }}</button>
                </form>
                <p class="mt-1 text-xs text-slate-500">PNG atau JPG, maks. 2 MB. Mahasiswa juga bisa mengunggah sendiri di menu Tanda Tangan.</p>
                <div wire:loading wire:target="fileTtdMhs" class="mt-1 text-xs text-slate-500">Mengunggah…</div>
                @error('fileTtdMhs') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                @if ($pesanTtdMhs) <p class="mt-1 text-xs text-emerald-700">{{ $pesanTtdMhs }}</p> @endif
            </div>

            <h4 class="mb-3 text-xs font-semibold uppercase tracking-wide text-slate-500">Formulir RPL</h4>
            <ul class="divide-y divide-slate-100 rounded-xl border border-slate-200">
                @foreach ($panelFormulir as $form)
                    @php $ada = $form['unduhan'] || $form['link']; @endphp
                    <li class="flex items-center gap-3 px-4 py-3">
                        <span class="flex h-8 w-8 flex-shrink-0 items-center justify-center rounded-lg text-sm font-semibold {{ $ada ? 'bg-indigo-50 text-indigo-700' : 'bg-slate-100 text-slate-400' }}">{{ $form['nomor'] }}</span>
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-medium {{ $ada ? 'text-slate-900' : 'text-slate-400' }}">Form {{ $form['nomor'] }} — {{ $form['judul'] }}</p>
                            @if ($form['catatan'])
                                <p class="text-xs {{ $ada ? 'text-amber-600' : 'text-slate-400' }}">{{ $form['catatan'] }}</p>
                            @endif
                        </div>
                        <div class="flex max-w-[10rem] flex-shrink-0 flex-wrap justify-end gap-1.5">
                        @if ($form['link'])
                            <a href="{{ $form['link'] }}" target="_blank" rel="noopener noreferrer" title="Dokumen bertanda tangan yang dikirim mahasiswa" class="inline-flex flex-shrink-0 items-center gap-1.5 rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500">
                                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 6H5.25A2.25 2.25 0 003 8.25v10.5A2.25 2.25 0 005.25 21h10.5A2.25 2.25 0 0018 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25" />
                                </svg>
                                Buka
                            </a>
                        @endif
                        @foreach ($form['unduhan'] as $unduh)
                            <a href="{{ $unduh['url'] }}" class="inline-flex flex-shrink-0 items-center gap-1.5 whitespace-nowrap rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3" />
                                </svg>
                                {{ $unduh['label'] }}
                            </a>
                        @endforeach
                        </div>
                    </li>
                @endforeach
            </ul>

            @php $pengajuanPanel = $panelMahasiswa->pengajuanDirekognisi(); $jumlahMk = $pengajuanPanel->count(); @endphp
            <h4 class="mb-3 mt-6 text-xs font-semibold uppercase tracking-wide text-slate-500">Input Nilai Asesor</h4>
            <div class="rounded-xl border border-slate-200 px-4 py-3">
                <div class="flex flex-wrap gap-1.5">
                    @foreach ([1, 2, 3] as $urutan)
                        @php
                            $penugasan = $panelMahasiswa->penugasanAsesor->firstWhere('urutan', $urutan);
                            $terisi = $penugasan ? $pengajuanPanel->filter(fn ($p) => $p->penilaian->contains('asesor_id', $penugasan->asesor_id))->count() : 0;
                        @endphp
                        <x-badge :color="! $penugasan ? 'slate' : ($jumlahMk && $terisi === $jumlahMk ? 'emerald' : 'amber')">
                            Asesor {{ $urutan }}: {{ $penugasan ? $terisi.'/'.$jumlahMk : 'belum ditugaskan' }}
                        </x-badge>
                    @endforeach
                </div>
                <p class="mt-2 text-xs text-slate-500">Unduh template (sudah berisi nilai yang ada), isi kolom Asesor 1–3 dengan nilai 0–100, lalu impor. Nilai langsung tersimpan; sel kosong tidak mengubah nilai yang sudah ada.</p>

                <div class="mt-3 flex flex-wrap items-center gap-2">
                    <a href="{{ route('admin-prodi.mahasiswa.template-nilai', $panelMahasiswa) }}" class="inline-flex flex-shrink-0 items-center gap-1.5 whitespace-nowrap rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3" />
                        </svg>
                        Unduh Template Excel
                    </a>
                </div>

                <form wire:submit="imporNilai" class="mt-3 flex flex-wrap items-center gap-2">
                    <input type="file" wire:model="fileNilai" accept=".xlsx" class="block w-full min-w-0 flex-1 text-xs text-slate-600 file:mr-2 file:rounded-lg file:border-0 file:bg-slate-100 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-slate-700 hover:file:bg-slate-200">
                    <button type="submit" wire:loading.attr="disabled" wire:target="fileNilai,imporNilai" class="inline-flex flex-shrink-0 items-center gap-1.5 rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500 disabled:opacity-50">
                        <span wire:loading.remove wire:target="imporNilai">Impor Nilai</span>
                        <span wire:loading wire:target="imporNilai">Mengimpor…</span>
                    </button>
                </form>
                @error('fileNilai') <p class="mt-2 text-xs text-rose-600">{{ $message }}</p> @enderror

                @if ($hasilImporNilai)
                    @if ($hasilImporNilai['galat'])
                        <div class="mt-3 rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-xs text-rose-700">
                            <p class="font-semibold">Tidak ada nilai yang disimpan. Perbaiki file lalu impor lagi:</p>
                            <ul class="mt-1 list-disc space-y-0.5 pl-4">
                                @foreach (array_slice($hasilImporNilai['galat'], 0, 10) as $g)
                                    <li>{{ $g }}</li>
                                @endforeach
                            </ul>
                            @if (count($hasilImporNilai['galat']) > 10)
                                <p class="mt-1">… dan {{ count($hasilImporNilai['galat']) - 10 }} masalah lain.</p>
                            @endif
                        </div>
                    @else
                        <div class="mt-3 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs text-emerald-700">
                            {{ $hasilImporNilai['tersimpan'] }} nilai diproses, {{ $hasilImporNilai['berubah'] }} di antaranya baru atau berubah.
                        </div>
                    @endif
                @endif
            </div>

            @php $jumlahDiakui = $panelMahasiswa->hasilPleno->where('status', 'Direkognisi')->count(); @endphp
            <h4 class="mb-3 mt-6 text-xs font-semibold uppercase tracking-wide text-slate-500">Unggah SIAKAD</h4>
            <div class="flex items-center gap-3 rounded-xl border border-slate-200 px-4 py-3">
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-medium text-slate-900">Mata Kuliah RPL (format SIAKAD)</p>
                    <p class="text-xs {{ $jumlahDiakui ? 'text-slate-500' : 'text-amber-600' }}">
                        {{ $jumlahDiakui ? $jumlahDiakui.' mata kuliah berstatus Direkognisi' : 'Belum ada mata kuliah berstatus Direkognisi (hasil pleno), file hanya berisi judul kolom' }}
                    </p>
                </div>
                <a href="{{ route('admin-prodi.mahasiswa.siakad', $panelMahasiswa) }}" class="inline-flex flex-shrink-0 items-center gap-1.5 whitespace-nowrap rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3" />
                    </svg>
                    Excel
                </a>
            </div>

            <x-slot:footer>
                <a href="{{ route('admin-prodi.mahasiswa.dokumen-zip', $panelMahasiswa) }}" class="flex w-full items-center justify-center gap-2 rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3" />
                    </svg>
                    Unduh Semua (.zip)
                </a>
                <p class="mt-2 text-center text-xs text-slate-400">Berisi semua formulir yang tersedia, plus daftar link dokumen mahasiswa.</p>
            </x-slot:footer>
        </x-slide-over>
    @endif

    <x-modal :show="$showNimModal" title="Ubah NIM & Jenjang Pendidikan Massal" max-width="3xl">
        <div class="space-y-4">
            <ol class="list-decimal space-y-1 pl-5 text-sm text-slate-600">
                <li>Unduh template: berisi semua mahasiswa prodi ini, yang masih ber-NIM <span class="font-mono">LEGACY-</span> di atas.</li>
                <li>Isi <b>NIM Baru</b> dan/atau <b>Jenjang Baru</b> (SMA/SMK, D1, D2, D3, D4, S1, S2) hanya untuk yang diubah. Yang kosong tidak diubah. Kolom <i>Jenjang Sekarang</i> bertanda "(perkiraan)" belum pernah dipastikan.</li>
                <li>Unggah file, periksa daftarnya, lalu simpan. Untuk satu mahasiswa saja, bisa juga lewat tombol <b>Ubah</b>.</li>
            </ol>

            <a href="{{ route('admin-prodi.mahasiswa.template-nim', ['prodi' => $prodiId]) }}" class="inline-flex items-center gap-2 rounded-lg bg-white px-4 py-2 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 hover:bg-slate-50">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3" /></svg>
                Unduh Template Excel
            </a>

            <form wire:submit="periksaNim" class="flex flex-wrap items-start gap-3">
                <div class="min-w-0 flex-1">
                    <input wire:model="fileNim" type="file" accept=".xlsx" class="block w-full text-sm text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-indigo-50 file:px-3 file:py-2 file:text-sm file:font-semibold file:text-indigo-700 hover:file:bg-indigo-100">
                    @error('fileNim') <p class="mt-1 text-sm text-rose-600">{{ $message }}</p> @enderror
                </div>
                <button type="submit" wire:loading.attr="disabled" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500 disabled:opacity-50">Periksa File</button>
            </form>

            @if ($cekNim)
                @if ($cekNim['galat'])
                    <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
                        <p class="font-semibold">File belum bisa disimpan, perbaiki dulu:</p>
                        <ul class="mt-1 list-disc pl-5">
                            @foreach ($cekNim['galat'] as $g)
                                <li>{{ $g }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if ($cekNim['rencana'])
                    <div>
                        <p class="mb-2 text-sm text-slate-600"><b>{{ count($cekNim['rencana']) }}</b> mahasiswa akan diubah{{ $cekNim['dilewati'] ? ' · '.$cekNim['dilewati'].' baris tidak diubah' : '' }}.</p>
                        <div class="max-h-64 overflow-y-auto rounded-lg border border-slate-200">
                            <table class="w-full text-left text-sm">
                                <thead class="sticky top-0 bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="px-3 py-2">Nama</th><th class="px-3 py-2">NIM Sekarang</th><th class="px-3 py-2">NIM Baru</th><th class="px-3 py-2">Jenjang</th></tr></thead>
                                <tbody class="divide-y divide-slate-100">
                                    @foreach ($cekNim['rencana'] as $r)
                                        <tr>
                                            <td class="px-3 py-1.5">{{ $r['nama'] }}</td>
                                            <td class="px-3 py-1.5 font-mono text-slate-500">{{ $r['lama'] }}</td>
                                            <td class="px-3 py-1.5 font-mono font-semibold text-slate-900">{{ $r['baru'] !== $r['lama'] ? $r['baru'] : '—' }}</td>
                                            <td class="px-3 py-1.5">@if ($r['jenjang_baru'] ?? null)<span class="text-slate-400">{{ $r['jenjang_lama'] ?: 'kosong' }} →</span> <b>{{ $r['jenjang_baru'] }}</b>@else — @endif</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @elseif (! $cekNim['galat'])
                    <p class="text-sm text-slate-500">Tidak ada NIM atau jenjang baru yang diisi di file ini.</p>
                @endif
            @endif

            <div class="flex justify-end gap-3 pt-2">
                <button type="button" wire:click="tutupGantiNim" class="rounded-lg px-4 py-2.5 text-sm font-semibold text-slate-600 hover:bg-slate-100">Tutup</button>
                @if ($cekNim && $cekNim['rencana'] && ! $cekNim['galat'])
                    <button type="button" wire:click="simpanNim" wire:confirm="Simpan perubahan untuk {{ count($cekNim['rencana']) }} mahasiswa sekarang?" class="rounded-lg bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-emerald-500">Simpan Perubahan</button>
                @endif
            </div>
        </div>
    </x-modal>
</div>
