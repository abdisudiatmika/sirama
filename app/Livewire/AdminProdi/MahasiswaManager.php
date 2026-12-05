<?php

namespace App\Livewire\AdminProdi;

use App\Livewire\Concerns\InteractsWithProdiContext;
use App\Livewire\Concerns\WithBarisPerHalaman;
use App\Livewire\Mahasiswa\TandaTangan;
use App\Models\Asesor;
use App\Models\Mahasiswa;
use App\Models\PendidikanTerakhir;
use App\Models\PengembalianBerkas;
use App\Models\PenugasanAsesor;
use App\Models\Skema;
use App\Models\User;
use App\Services\Dokumen\DokumenMahasiswaService;
use App\Services\NilaiAdminService;
use App\Services\NimMassalService;
use App\Services\TandaTanganAsesorService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Mahasiswa')]
class MahasiswaManager extends Component
{
    use InteractsWithProdiContext, WithBarisPerHalaman, WithFileUploads, WithPagination;

    public bool $showModal = false;

    public ?int $editingId = null;

    public string $name = '';

    public string $username = '';

    public string $email = '';

    public string $nim = '';

    public int $tahun_masuk;

    public ?int $skema_id = null;

    /** Previous education level, editable only once the student has entered Form 1's education. */
    public ?string $jenjangPendidikan = null;

    public bool $adaPendidikan = false;

    public string $search = '';

    public ?int $filterSkemaId = null;

    public ?int $filterAngkatan = null;

    public string $filterStatus = '';

    /** '' | lengkap (3 asesor) | kurang (1–2) | belum (none) */
    public string $filterAsesor = '';

    /** '' | aktif | terkunci */
    public string $filterAkses = '';

    public ?string $generatedPassword = null;

    public ?string $generatedFor = null;

    // Penugasan asesor
    public bool $showAsesorModal = false;

    public ?int $asesorMahasiswaId = null;

    public string $asesorSearch = '';

    /** @var array<int,int|null> urutan(1..3) => asesor_id */
    public array $slotAsesor = [1 => null, 2 => null, 3 => null];

    // Kembalikan berkas
    public bool $showPengembalianModal = false;

    public ?int $pengembalianMahasiswaId = null;

    public string $alasanPengembalian = '';

    // Panel dokumen
    public ?int $panelMahasiswaId = null;

    public function mount(): void
    {
        $this->tahun_masuk = (int) now()->year;
    }

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'username' => ['required', 'string', 'max:50', 'unique:users,username,'.$this->editingId],
            'email' => ['required', 'email', 'max:150', 'unique:users,email,'.$this->editingId],
            'nim' => ['required', 'string', 'max:30', 'unique:mahasiswa,nim,'.$this->editingId],
            'tahun_masuk' => ['required', 'integer', 'min:2000', 'max:2100'],
            'skema_id' => ['nullable', 'exists:skema,id'],
        ];
    }

    public function updating(string $property): void
    {
        if ($property === 'search' || str_starts_with($property, 'filter')) {
            $this->resetPage();
        }
    }

    public function updatedProdiId(): void
    {
        if (! $this->prodiOptions()->pluck('id')->contains($this->prodiId)) {
            abort(403);
        }

        // Another prodi has other schemes, so its filters start over.
        $this->resetFilter();
    }

    public function resetFilter(): void
    {
        $this->reset(['search', 'filterSkemaId', 'filterAngkatan', 'filterStatus', 'filterAsesor', 'filterAkses']);
        $this->resetPage();
    }

    public function tambah(): void
    {
        $this->resetForm();
        $this->showModal = true;
    }

    public function edit(int $id): void
    {
        $mhs = Mahasiswa::with('user')->findOrFail($id);
        $this->assertProdiAuthorized($mhs->prodi_id);

        $this->editingId = $mhs->id;
        $this->name = $mhs->user->name;
        $this->username = $mhs->user->username;
        $this->email = $mhs->user->email;
        $this->nim = $mhs->nim;
        $this->tahun_masuk = $mhs->tahun_masuk;
        $this->skema_id = $mhs->skema_id;
        $this->adaPendidikan = (bool) $mhs->pendidikanTerakhir;
        $this->jenjangPendidikan = $mhs->pendidikanTerakhir?->jenjang;
        $this->showModal = true;
    }

    public function simpan(): void
    {
        $data = $this->validate();

        if ($this->editingId) {
            $mhs = Mahasiswa::findOrFail($this->editingId);
            $mhs->user->update([
                'name' => $data['name'],
                'username' => $data['username'],
                'email' => $data['email'],
            ]);
            $mhs->update([
                'nim' => $data['nim'],
                'tahun_masuk' => $data['tahun_masuk'],
                'skema_id' => $data['skema_id'],
            ]);
            if ($mhs->pendidikanTerakhir && $this->jenjangPendidikan !== $mhs->pendidikanTerakhir->jenjang) {
                abort_unless($this->jenjangPendidikan === null || in_array($this->jenjangPendidikan, PendidikanTerakhir::JENJANG, true), 422);
                $mhs->pendidikanTerakhir->update(['jenjang' => $this->jenjangPendidikan ?: null]);
            }
            session()->flash('success', 'Data mahasiswa berhasil diperbarui.');
            $this->closeModal();

            return;
        }

        $password = Str::password(12);
        $user = User::create([
            'name' => $data['name'],
            'username' => $data['username'],
            'email' => $data['email'],
            'password' => Hash::make($password),
        ]);
        $user->assignRole('mahasiswa');

        Mahasiswa::create([
            'user_id' => $user->id,
            'prodi_id' => $this->prodiId,
            'skema_id' => $data['skema_id'],
            'nim' => $data['nim'],
            'tahun_masuk' => $data['tahun_masuk'],
            'status_berkas' => 'draft',
        ]);

        $this->generatedPassword = $password;
        $this->generatedFor = $user->username;
        $this->showModal = false;
        $this->resetForm();
    }

    public function toggleLock(int $id): void
    {
        $mhs = Mahasiswa::with('user')->findOrFail($id);
        $this->assertProdiAuthorized($mhs->prodi_id);
        $mhs->user->update(['is_locked' => ! $mhs->user->is_locked]);
        session()->flash('success', $mhs->user->is_locked ? 'Akses mahasiswa dikunci.' : 'Akses mahasiswa dibuka kembali.');
    }

    public function resetPassword(int $id): void
    {
        $mhs = Mahasiswa::with('user')->findOrFail($id);
        $this->assertProdiAuthorized($mhs->prodi_id);
        $password = Str::password(12);
        $mhs->user->update(['password' => Hash::make($password)]);

        $this->generatedPassword = $password;
        $this->generatedFor = $mhs->user->username;
    }

    public function closeModal(): void
    {
        $this->showModal = false;
        $this->resetForm();
    }

    public function tutupInfoPassword(): void
    {
        $this->generatedPassword = null;
        $this->generatedFor = null;
    }

    private function resetForm(): void
    {
        $this->reset(['editingId', 'name', 'username', 'email', 'nim', 'skema_id', 'jenjangPendidikan', 'adaPendidikan']);
        $this->tahun_masuk = (int) now()->year;
        $this->resetErrorBag();
    }

    // --- Penugasan Asesor ---

    public function kelolaAsesor(int $mahasiswaId): void
    {
        $mhs = Mahasiswa::findOrFail($mahasiswaId);
        $this->assertProdiAuthorized($mhs->prodi_id);

        $this->asesorMahasiswaId = $mahasiswaId;
        $this->slotAsesor = [1 => null, 2 => null, 3 => null];

        foreach ($mhs->penugasanAsesor as $penugasan) {
            $this->slotAsesor[$penugasan->urutan] = $penugasan->asesor_id;
        }

        $this->showAsesorModal = true;
    }

    public function simpanAsesor(): void
    {
        $mhs = Mahasiswa::findOrFail($this->asesorMahasiswaId);
        $this->assertProdiAuthorized($mhs->prodi_id);

        $terpilih = array_filter($this->slotAsesor);

        if (count($terpilih) !== count(array_unique($terpilih))) {
            session()->flash('error', 'Satu asesor tidak boleh dipilih lebih dari sekali untuk mahasiswa yang sama.');

            return;
        }

        foreach ($this->slotAsesor as $urutan => $asesorId) {
            if ($asesorId) {
                PenugasanAsesor::updateOrCreate(
                    ['mahasiswa_id' => $mhs->id, 'urutan' => $urutan],
                    ['asesor_id' => $asesorId, 'assigned_at' => now()]
                );
            } else {
                PenugasanAsesor::where('mahasiswa_id', $mhs->id)->where('urutan', $urutan)->delete();
            }
        }

        session()->flash('success', 'Penugasan asesor berhasil disimpan.');
        $this->closeAsesorModal();
    }

    public function closeAsesorModal(): void
    {
        $this->showAsesorModal = false;
        $this->asesorMahasiswaId = null;
        $this->asesorSearch = '';
        $this->slotAsesor = [1 => null, 2 => null, 3 => null];
    }

    // --- Kirim Paksa ke Asesor ---

    public function paksaKirimKeAsesor(int $mahasiswaId): void
    {
        $mhs = Mahasiswa::with('pengajuanMk', 'penugasanAsesor')->findOrFail($mahasiswaId);
        $this->assertProdiAuthorized($mhs->prodi_id);

        if (! in_array($mhs->status_berkas, ['draft', 'dikembalikan'])) {
            session()->flash('error', 'Berkas ini sudah diajukan.');

            return;
        }

        if ($mhs->pengajuanDirekognisi()->isEmpty()) {
            session()->flash('error', 'Mahasiswa belum mengajukan matakuliah apa pun, tidak ada yang bisa dinilai.');

            return;
        }

        if ($mhs->penugasanAsesor->isEmpty()) {
            session()->flash('error', 'Tugaskan minimal 1 asesor terlebih dahulu sebelum mengirim berkas.');

            return;
        }

        $mhs->update(['status_berkas' => 'diajukan']);

        session()->flash('success', 'Berkas dikirim ke asesor tanpa menunggu mahasiswa submit. Kelengkapan data (mis. Form 6) tidak divalidasi ulang — pastikan sudah sesuai secara manual.');
    }

    // --- Kembalikan Berkas ---

    public function bukaPengembalian(int $mahasiswaId): void
    {
        $mhs = Mahasiswa::findOrFail($mahasiswaId);
        $this->assertProdiAuthorized($mhs->prodi_id);

        if (! in_array($mhs->status_berkas, ['diajukan', 'sedang_dinilai', 'selesai_dinilai'])) {
            session()->flash('error', 'Hanya berkas yang sudah diajukan yang bisa dikembalikan.');

            return;
        }

        $this->pengembalianMahasiswaId = $mahasiswaId;
        $this->alasanPengembalian = '';
        $this->showPengembalianModal = true;
    }

    public function simpanPengembalian(): void
    {
        $this->validate([
            'alasanPengembalian' => ['required', 'string', 'min:10'],
        ], [
            'alasanPengembalian.required' => 'Alasan pengembalian wajib diisi.',
            'alasanPengembalian.min' => 'Jelaskan alasan pengembalian lebih rinci (minimal 10 karakter).',
        ]);

        $mhs = Mahasiswa::findOrFail($this->pengembalianMahasiswaId);
        $this->assertProdiAuthorized($mhs->prodi_id);

        PengembalianBerkas::create([
            'mahasiswa_id' => $mhs->id,
            'alasan' => $this->alasanPengembalian,
            'dikembalikan_oleh' => Auth::id(),
        ]);

        $mhs->update(['status_berkas' => 'dikembalikan']);

        session()->flash('success', 'Berkas dikembalikan ke mahasiswa untuk diperbaiki.');
        $this->closePengembalianModal();
    }

    public function closePengembalianModal(): void
    {
        $this->showPengembalianModal = false;
        $this->pengembalianMahasiswaId = null;
        $this->alasanPengembalian = '';
        $this->resetErrorBag();
    }

    // --- Panel Dokumen ---

    public function bukaPanel(int $mahasiswaId): void
    {
        $mhs = Mahasiswa::findOrFail($mahasiswaId);
        $this->assertProdiAuthorized($mhs->prodi_id);

        $this->panelMahasiswaId = $mahasiswaId;
        $this->reset('fileNilai', 'hasilImporNilai', 'fileTtdMhs', 'pesanTtdMhs');
        $this->resetErrorBag();
    }

    public function closePanel(): void
    {
        $this->panelMahasiswaId = null;
        $this->reset('fileNilai', 'hasilImporNilai', 'fileTtdMhs', 'pesanTtdMhs');
        $this->resetErrorBag();
    }

    // --- Tanda tangan mahasiswa (diunggah admin atas nama mahasiswa) ---

    public $fileTtdMhs = null;

    public ?string $pesanTtdMhs = null;

    private function mahasiswaPanel(): Mahasiswa
    {
        $mhs = Mahasiswa::findOrFail($this->panelMahasiswaId);
        $this->assertProdiAuthorized($mhs->prodi_id);

        return $mhs;
    }

    public function updatedFileTtdMhs(): void
    {
        $this->pesanTtdMhs = null;
        $this->validateOnly('fileTtdMhs', ['fileTtdMhs' => TandaTanganAsesorService::ATURAN], [], ['fileTtdMhs' => 'file tanda tangan']);
    }

    public function simpanTtdMahasiswa(TandaTanganAsesorService $ttd): void
    {
        $this->validate(['fileTtdMhs' => TandaTanganAsesorService::ATURAN], [], ['fileTtdMhs' => 'file tanda tangan']);
        $ttd->simpan($this->mahasiswaPanel(), $this->fileTtdMhs, TandaTangan::FOLDER);

        $this->reset('fileTtdMhs');
        $this->pesanTtdMhs = 'Tanda tangan disimpan dan akan tercetak di Form 5.';
    }

    public function hapusTtdMahasiswa(TandaTanganAsesorService $ttd): void
    {
        $ttd->hapus($this->mahasiswaPanel());
        $this->reset('fileTtdMhs');
        $this->pesanTtdMhs = 'Tanda tangan dihapus.';
    }

    // --- Input nilai asesor oleh admin (Excel) ---

    /** @var TemporaryUploadedFile|null */
    public $fileNilai = null;

    /** @var array{tersimpan:int,berubah:int,galat:list<string>}|null */
    public ?array $hasilImporNilai = null;

    public function imporNilai(NilaiAdminService $nilai): void
    {
        $this->validate(
            ['fileNilai' => ['required', 'file', 'mimes:xlsx', 'max:5120']],
            ['fileNilai.required' => 'Pilih file Excel nilai terlebih dahulu.', 'fileNilai.mimes' => 'Gunakan file .xlsx dari template nilai.'],
        );

        $mhs = Mahasiswa::findOrFail($this->panelMahasiswaId);
        $this->assertProdiAuthorized($mhs->prodi_id);

        $this->hasilImporNilai = $nilai->impor($mhs, $this->fileNilai->getRealPath(), Auth::id());
        $this->reset('fileNilai');
    }

    // ================= Ganti NIM massal =================

    public bool $showNimModal = false;

    public $fileNim = null;

    /** @var array{rencana: list<array{id:int,lama:string,baru:string,nama:string}>, galat: list<string>, dilewati: int}|null */
    public ?array $cekNim = null;

    public ?string $pesanNim = null;

    public function bukaGantiNim(): void
    {
        $this->reset(['fileNim', 'cekNim', 'pesanNim']);
        $this->resetErrorBag();
        $this->showNimModal = true;
    }

    public function tutupGantiNim(): void
    {
        $this->reset(['showNimModal', 'fileNim', 'cekNim']);
    }

    public function periksaNim(NimMassalService $nim): void
    {
        $this->validate(
            ['fileNim' => ['required', 'file', 'mimes:xlsx', 'max:5120']],
            ['fileNim.required' => 'Pilih file Excel terlebih dahulu.', 'fileNim.mimes' => 'Gunakan file .xlsx dari template.'],
        );
        $this->assertProdiAuthorized($this->prodiId);

        $this->cekNim = $nim->periksa($this->prodiId, $this->fileNim->getRealPath());
        $this->pesanNim = null;
    }

    public function simpanNim(NimMassalService $nim): void
    {
        $this->assertProdiAuthorized($this->prodiId);
        if (! $this->cekNim || $this->cekNim['galat'] || ! $this->cekNim['rencana']) {
            return;
        }

        // Re-check the uploaded file at save time, in case numbers changed since the preview.
        $ulang = $nim->periksa($this->prodiId, $this->fileNim->getRealPath());
        if ($ulang['galat']) {
            $this->cekNim = $ulang;

            return;
        }

        $jumlah = $nim->simpan($ulang['rencana']);
        $this->reset(['showNimModal', 'fileNim', 'cekNim']);
        $this->pesanNim = "Data {$jumlah} mahasiswa berhasil diperbarui.";
    }

    public function render()
    {
        $dokumen = app(DokumenMahasiswaService::class);

        $panelMahasiswa = $this->panelMahasiswaId
            ? Mahasiswa::with(['user', 'skema', 'biodata', 'hasilPleno', 'penugasanAsesor', 'pengajuanMk.penilaian'])->find($this->panelMahasiswaId)
            : null;

        $mahasiswaList = Mahasiswa::where('prodi_id', $this->prodiId)
            ->with(['user', 'skema', 'penugasanAsesor.asesor.user'])
            // Grouped so the name/NIM match never escapes the prodi filter.
            ->when($this->search, fn ($q) => $q->where(fn ($w) => $w
                ->whereHas('user', fn ($uq) => $uq->where('name', 'like', "%{$this->search}%"))
                ->orWhere('nim', 'like', "%{$this->search}%")))
            ->when($this->filterSkemaId, fn ($q) => $q->where('skema_id', $this->filterSkemaId))
            ->when($this->filterAngkatan, fn ($q) => $q->where('tahun_masuk', $this->filterAngkatan))
            ->when($this->filterStatus, fn ($q) => $q->where('status_berkas', $this->filterStatus))
            ->when($this->filterAsesor === 'lengkap', fn ($q) => $q->has('penugasanAsesor', '>=', 3))
            ->when($this->filterAsesor === 'kurang', fn ($q) => $q->has('penugasanAsesor', '>=', 1)->has('penugasanAsesor', '<', 3))
            ->when($this->filterAsesor === 'belum', fn ($q) => $q->doesntHave('penugasanAsesor'))
            ->when($this->filterAkses, fn ($q) => $q->whereHas('user', fn ($uq) => $uq->where('is_locked', $this->filterAkses === 'terkunci')))
            ->orderByDesc('tahun_masuk')
            ->orderBy('nim')
            ->paginate($this->barisPerHalaman());

        $skemaOptions = Skema::where('prodi_id', $this->prodiId)->where('is_aktif', true)->orderBy('nama')->get();
        $filterSkemaOptions = Skema::where('prodi_id', $this->prodiId)->orderBy('nama')->get();
        $angkatanOptions = Mahasiswa::where('prodi_id', $this->prodiId)->distinct()->orderByDesc('tahun_masuk')->pluck('tahun_masuk');

        $asesorOptions = Asesor::with('user')
            ->where('is_aktif', true)
            ->when($this->asesorSearch, fn ($q) => $q->whereHas('user', fn ($uq) => $uq->where('name', 'like', "%{$this->asesorSearch}%")))
            ->join('users', 'users.id', '=', 'asesor.user_id')
            ->orderBy('users.name')
            ->select('asesor.*')
            ->limit(50)
            ->get();

        return view('livewire.admin-prodi.mahasiswa-manager', [
            'mahasiswaList' => $mahasiswaList,
            'skemaOptions' => $skemaOptions,
            'filterSkemaOptions' => $filterSkemaOptions,
            'angkatanOptions' => $angkatanOptions,
            'adaFilter' => $this->search !== '' || $this->filterSkemaId || $this->filterAngkatan || $this->filterStatus !== '' || $this->filterAsesor !== '' || $this->filterAkses !== '',
            'asesorOptions' => $asesorOptions,
            'prodiOptions' => $this->prodiOptions(),
            'panelMahasiswa' => $panelMahasiswa,
            'panelFormulir' => $panelMahasiswa ? $dokumen->daftarFormulir($panelMahasiswa) : [],
        ]);
    }
}
