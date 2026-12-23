<?php

namespace App\Livewire\Mahasiswa;

use App\Models\Bukti;
use App\Models\Cpmk;
use App\Models\Mahasiswa;
use App\Models\MkAsal;
use App\Models\PendidikanTerakhir;
use App\Models\PengajuanMk;
use App\Models\Pernyataan;
use App\Models\SelfAssessment;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Pengajuan RPL')]
class Wizard extends Component
{
    public int $step = 1;

    public int $mahasiswaId;

    // Form 1 — Biodata
    public string $nama_lengkap = '';

    public string $tempat_lahir = '';

    public ?string $tanggal_lahir = null;

    public string $jenis_kelamin = 'Laki-laki';

    public string $status = 'Belum Menikah';

    public string $kebangsaan = 'Indonesia';

    public string $alamat_rumah = '';

    public string $kode_pos = '';

    public string $telp_rumah_hp = '';

    public string $alamat_kantor = '';

    public string $telp_kantor = '';

    public string $email = '';

    // Form 1 — Pendidikan Terakhir
    public string $nama_sekolah = '';

    public string $alamat_sekolah = '';

    public ?int $tahun_lulus_sekolah = null;

    public string $nama_pt = '';

    public string $jurusan_prodi = '';

    public ?string $program = null;

    /** Highest previous education (SMA/SMK, D1–S2); drives the forms that print it. */
    public ?string $jenjang = null;

    public ?int $tahun_lulus_pt = null;

    // Form 2 — Bukti
    public bool $showBuktiModal = false;

    public ?int $editingBuktiId = null;

    public string $bukti_kategori = 'formal';

    public string $bukti_jenis = 'Ijazah';

    public string $bukti_judul = '';

    public string $bukti_penerbit = '';

    public ?int $bukti_tahun = null;

    public string $bukti_url = '';

    public string $bukti_keterangan = '';

    // Form 3 — Pemetaan MK
    public bool $showLengkapiModal = false;

    public ?int $lengkapiMatakuliahId = null;

    /** @var array<int> */
    public array $lengkapiBuktiIds = [];

    public ?int $lengkapiNilaiAngka = null;

    public string $lengkapiNilaiHuruf = 'A';

    // Form 4 — CV & Pernyataan
    public string $cv_url = '';

    public string $cv_keterangan = '';

    public bool $pernyataan_setuju = false;

    public string $pernyataan_tempat = '';

    public ?string $pernyataan_tanggal = null;

    // Form 5 — Self Assessment
    public bool $showSelfAssessmentModal = false;

    public ?int $selfAssessmentPengajuanId = null;

    // Form 6 — MK Asal
    public bool $showMkAsalModal = false;

    public ?int $mkAsalPengajuanMkId = null;

    public string $mkAsalKode = '';

    public string $mkAsalNama = '';

    public string $mkAsalCpmk = '';

    public ?int $mkAsalSks = null;

    public string $mkAsalNilai = '';

    /** Result of the last save, shown inside the dialog. */
    public string $mkAsalPesan = '';

    public bool $mkAsalFormTerbuka = false;

    public ?int $editingMkAsalId = null;

    public array $jenisBuktiOptions = [
        'formal' => ['Ijazah', 'Transkrip Nilai'],
        'informal' => ['Video', 'Surat Pengalaman Kerja'],
    ];

    public array $hurufOptions = ['A', 'AB', 'B', 'BC', 'C', 'D', 'E'];

    public function mount(): void
    {
        $mahasiswa = Auth::user()->mahasiswa;
        abort_unless($mahasiswa, 403);
        $this->mahasiswaId = $mahasiswa->id;

        if ($mahasiswa->status_berkas !== 'draft' && $mahasiswa->status_berkas !== 'dikembalikan') {
            $this->step = 7;
        }

        $this->loadForm1();
        $this->loadForm4();
    }

    private function mhs(): Mahasiswa
    {
        return Mahasiswa::with('skema.matakuliah.cpmk')->findOrFail($this->mahasiswaId);
    }

    /**
     * Scopes a submissions query to this student's courses that the scheme can
     * recognise. Courses marked "wajib kuliah" after the student picked them stay
     * on record, but the student no longer sees them or has to complete them.
     */
    private function pengajuanSaya(): \Closure
    {
        $ids = Mahasiswa::findOrFail($this->mahasiswaId)->idMkDirekognisi();

        return fn ($q) => $q->where('mahasiswa_id', $this->mahasiswaId)
            ->when($ids !== null, fn ($w) => $w->whereIn('matakuliah_id', $ids));
    }

    private function isReadOnly(): bool
    {
        return ! in_array($this->mhs()->status_berkas, ['draft', 'dikembalikan']);
    }

    // ================= Form 1 =================

    private function loadForm1(): void
    {
        $mhs = $this->mhs();
        $biodata = $mhs->biodata;
        $pendidikan = $mhs->pendidikanTerakhir;

        if ($biodata) {
            $this->nama_lengkap = $biodata->nama_lengkap;
            $this->tempat_lahir = $biodata->tempat_lahir;
            $this->tanggal_lahir = $biodata->tanggal_lahir?->format('Y-m-d');
            $this->jenis_kelamin = $biodata->jenis_kelamin;
            $this->status = $biodata->status;
            $this->kebangsaan = $biodata->kebangsaan;
            $this->alamat_rumah = $biodata->alamat_rumah;
            $this->kode_pos = (string) $biodata->kode_pos;
            $this->telp_rumah_hp = $biodata->telp_rumah_hp;
            $this->alamat_kantor = (string) $biodata->alamat_kantor;
            $this->telp_kantor = (string) $biodata->telp_kantor;
            $this->email = $biodata->email;
        } else {
            $this->email = $mhs->user->email;
            $this->nama_lengkap = $mhs->user->name;
        }

        if ($pendidikan) {
            $this->nama_sekolah = $pendidikan->nama_sekolah;
            $this->alamat_sekolah = (string) $pendidikan->alamat_sekolah;
            $this->tahun_lulus_sekolah = $pendidikan->tahun_lulus_sekolah;
            $this->nama_pt = (string) $pendidikan->nama_pt;
            $this->jurusan_prodi = (string) $pendidikan->jurusan_prodi;
            $this->program = $pendidikan->program;
            $this->jenjang = $pendidikan->jenjang ?: $pendidikan->program;
            $this->tahun_lulus_pt = $pendidikan->tahun_lulus_pt;
        }
    }

    protected function rulesForm1(): array
    {
        return [
            'nama_lengkap' => ['required', 'string', 'max:150'],
            'tempat_lahir' => ['required', 'string', 'max:100'],
            'tanggal_lahir' => ['required', 'date', 'before_or_equal:today'],
            'jenis_kelamin' => ['required', 'in:Laki-laki,Perempuan'],
            'status' => ['required', 'in:Belum Menikah,Menikah,Lainnya'],
            'kebangsaan' => ['required', 'string', 'max:50'],
            'alamat_rumah' => ['required', 'string'],
            'kode_pos' => ['nullable', 'digits:5'],
            'telp_rumah_hp' => ['required', 'regex:/^[0-9+ ]+$/'],
            'alamat_kantor' => ['nullable', 'string'],
            'telp_kantor' => ['nullable', 'regex:/^[0-9+ ]+$/'],
            'email' => ['required', 'email'],
            'nama_sekolah' => ['required', 'string', 'max:150'],
            'alamat_sekolah' => ['nullable', 'string'],
            'tahun_lulus_sekolah' => ['required', 'integer', 'min:1970', 'max:'.now()->year],
            'jenjang' => ['required', Rule::in(PendidikanTerakhir::JENJANG)],
            // A college level needs the college itself.
            'nama_pt' => ['nullable', 'required_unless:jenjang,SMA/SMK', 'string', 'max:150'],
            'jurusan_prodi' => ['nullable', 'string', 'max:150'],
            'tahun_lulus_pt' => ['nullable', 'integer', 'min:1970', 'max:'.now()->year],
        ];
    }

    public function simpanForm1(bool $lanjut = true): void
    {
        $data = $this->validate($this->rulesForm1(), [
            'nama_pt.required_unless' => 'Isi nama perguruan tinggi untuk jenjang '.$this->jenjang.'.',
        ], ['jenjang' => 'jenjang pendidikan terakhir']);

        $mhs = $this->mhs();

        $mhs->biodata()->updateOrCreate(['mahasiswa_id' => $mhs->id], [
            'nama_lengkap' => $data['nama_lengkap'],
            'tempat_lahir' => $data['tempat_lahir'],
            'tanggal_lahir' => $data['tanggal_lahir'],
            'jenis_kelamin' => $data['jenis_kelamin'],
            'status' => $data['status'],
            'kebangsaan' => $data['kebangsaan'],
            'alamat_rumah' => $data['alamat_rumah'],
            'kode_pos' => $data['kode_pos'],
            'telp_rumah_hp' => $data['telp_rumah_hp'],
            'alamat_kantor' => $data['alamat_kantor'],
            'telp_kantor' => $data['telp_kantor'],
            'email' => $data['email'],
        ]);

        $mhs->pendidikanTerakhir()->updateOrCreate(['mahasiswa_id' => $mhs->id], [
            'nama_sekolah' => $data['nama_sekolah'],
            'alamat_sekolah' => $data['alamat_sekolah'],
            'tahun_lulus_sekolah' => $data['tahun_lulus_sekolah'],
            'nama_pt' => $data['nama_pt'],
            'jurusan_prodi' => $data['jurusan_prodi'],
            'jenjang' => $data['jenjang'],
            // Form 1 still prints the college programme; it follows the chosen level.
            'program' => in_array($data['jenjang'], ['D3', 'D4', 'S1', 'S2'], true) ? $data['jenjang'] : null,
            'tahun_lulus_pt' => $data['tahun_lulus_pt'],
        ]);

        session()->flash('success', 'Form 1 tersimpan.');

        if ($lanjut) {
            $this->step = 2;
        }
    }

    // ================= Form 2 — Bukti =================

    public function updatedBuktiKategori(): void
    {
        $this->bukti_jenis = $this->jenisBuktiOptions[$this->bukti_kategori][0];
    }

    public function tambahBukti(): void
    {
        $this->resetBuktiForm();
        $this->showBuktiModal = true;
    }

    public function editBukti(int $id): void
    {
        $bukti = Bukti::where('mahasiswa_id', $this->mahasiswaId)->findOrFail($id);
        $this->editingBuktiId = $bukti->id;
        $this->bukti_kategori = $bukti->kategori;
        $this->bukti_jenis = $bukti->jenis_bukti;
        $this->bukti_judul = $bukti->judul;
        $this->bukti_penerbit = (string) $bukti->penerbit;
        $this->bukti_tahun = $bukti->tahun;
        $this->bukti_url = $bukti->url;
        $this->bukti_keterangan = (string) $bukti->keterangan;
        $this->showBuktiModal = true;
    }

    public function simpanBukti(): void
    {
        $data = $this->validate([
            'bukti_kategori' => ['required', 'in:formal,informal'],
            'bukti_jenis' => ['required', 'string'],
            'bukti_judul' => ['required', 'string', 'max:150'],
            'bukti_penerbit' => ['nullable', 'string', 'max:150'],
            'bukti_tahun' => ['nullable', 'integer', 'min:1970', 'max:'.now()->year],
            'bukti_url' => ['required', 'url', 'max:500'],
            'bukti_keterangan' => ['nullable', 'string'],
        ]);

        Bukti::updateOrCreate(
            ['id' => $this->editingBuktiId, 'mahasiswa_id' => $this->mahasiswaId],
            [
                'mahasiswa_id' => $this->mahasiswaId,
                'kategori' => $data['bukti_kategori'],
                'jenis_bukti' => $data['bukti_jenis'],
                'judul' => $data['bukti_judul'],
                'penerbit' => $data['bukti_penerbit'],
                'tahun' => $data['bukti_tahun'],
                'url' => $data['bukti_url'],
                'keterangan' => $data['bukti_keterangan'],
            ]
        );

        $this->closeBuktiModal();
    }

    public function hapusBukti(int $id): void
    {
        Bukti::where('mahasiswa_id', $this->mahasiswaId)->where('id', $id)->delete();
    }

    public function closeBuktiModal(): void
    {
        $this->showBuktiModal = false;
        $this->resetBuktiForm();
    }

    private function resetBuktiForm(): void
    {
        $this->reset(['editingBuktiId', 'bukti_judul', 'bukti_penerbit', 'bukti_tahun', 'bukti_url', 'bukti_keterangan']);
        $this->bukti_kategori = 'formal';
        $this->bukti_jenis = 'Ijazah';
        $this->resetErrorBag();
    }

    public function lanjutKeForm3(): void
    {
        if (! Bukti::where('mahasiswa_id', $this->mahasiswaId)->exists() && ! $this->mhs()->lampiranLama()->sebagaiBukti()->exists()) {
            session()->flash('error', 'Minimal 1 bukti harus terdaftar sebelum lanjut.');

            return;
        }

        $this->step = 3;
    }

    // ================= Form 3 — Pemetaan MK =================

    public function toggleMatakuliah(int $matakuliahId): void
    {
        $mhs = $this->mhs();
        $existing = PengajuanMk::where('mahasiswa_id', $mhs->id)->where('matakuliah_id', $matakuliahId)->first();

        if ($existing) {
            if ($existing->sudahDinilai()) {
                session()->flash('error', 'Matakuliah ini sudah dinilai asesor, jadi tidak bisa dihapus dari pengajuan. Hubungi admin prodi bila perlu diubah.');

                return;
            }

            $existing->delete();

            return;
        }

        // Only courses the scheme can recognise may be submitted.
        abort_unless($mhs->mkDirekognisi($matakuliahId), 403);

        $this->lengkapiMatakuliahId = $matakuliahId;
        $this->lengkapiBuktiIds = [];
        $this->lengkapiNilaiAngka = null;
        $this->lengkapiNilaiHuruf = 'A';
        $this->showLengkapiModal = true;
    }

    public function bukaLengkapi(int $matakuliahId): void
    {
        $pengajuan = PengajuanMk::where('mahasiswa_id', $this->mahasiswaId)->where('matakuliah_id', $matakuliahId)->first();

        $this->lengkapiMatakuliahId = $matakuliahId;
        $this->lengkapiBuktiIds = $pengajuan?->bukti->pluck('id')->toArray() ?? [];
        $this->lengkapiNilaiAngka = $pengajuan?->nilai_mandiri_angka;
        $this->lengkapiNilaiHuruf = $pengajuan?->nilai_mandiri_huruf ?? 'A';
        $this->showLengkapiModal = true;
    }

    public function simpanLengkapi(): void
    {
        // Files carried over from the legacy system already count as this course's evidence.
        $adaBuktiLama = PengajuanMk::where('mahasiswa_id', $this->mahasiswaId)
            ->where('matakuliah_id', $this->lengkapiMatakuliahId)
            ->whereHas('lampiranLama', fn ($q) => $q->sebagaiBukti())
            ->exists();

        $data = $this->validate([
            'lengkapiBuktiIds' => $adaBuktiLama ? ['array'] : ['required', 'array', 'min:1'],
            'lengkapiNilaiAngka' => ['required', 'integer', 'min:0', 'max:100'],
            'lengkapiNilaiHuruf' => ['required', 'in:A,AB,B,BC,C,D,E'],
        ], [
            'lengkapiBuktiIds.required' => 'Pilih minimal 1 bukti untuk matakuliah ini.',
        ]);

        $mhs = $this->mhs();
        abort_unless($mhs->mkDirekognisi((int) $this->lengkapiMatakuliahId), 403);
        // Evidence must be the student's own.
        abort_unless($mhs->bukti()->whereIn('id', $data['lengkapiBuktiIds'])->count() === count(array_unique($data['lengkapiBuktiIds'])), 403);

        $pengajuan = PengajuanMk::updateOrCreate(
            ['mahasiswa_id' => $this->mahasiswaId, 'matakuliah_id' => $this->lengkapiMatakuliahId],
            [
                'nilai_mandiri_angka' => $data['lengkapiNilaiAngka'],
                'nilai_mandiri_huruf' => $data['lengkapiNilaiHuruf'],
            ]
        );

        $pengajuan->bukti()->sync($data['lengkapiBuktiIds']);

        // Keep self-assessment rows in sync with the matakuliah's current CPMK set.
        $matakuliah = $pengajuan->matakuliah()->with('cpmk')->first();
        foreach ($matakuliah->cpmk as $cpmk) {
            SelfAssessment::firstOrCreate([
                'pengajuan_mk_id' => $pengajuan->id,
                'cpmk_id' => $cpmk->id,
            ]);
        }

        $this->closeLengkapiModal();
    }

    public function closeLengkapiModal(): void
    {
        $this->showLengkapiModal = false;
        $this->lengkapiMatakuliahId = null;
        $this->lengkapiBuktiIds = [];
        $this->resetErrorBag();
    }

    public function lanjutKeForm4(): void
    {
        $belumLengkap = PengajuanMk::where($this->pengajuanSaya())
            ->where(fn ($q) => $q->whereNull('nilai_mandiri_angka')
                ->orWhere(fn ($w) => $w->whereDoesntHave('bukti')->whereDoesntHave('lampiranLama', fn ($l) => $l->sebagaiBukti())))
            ->exists();

        if (PengajuanMk::where($this->pengajuanSaya())->count() === 0) {
            session()->flash('error', 'Pilih minimal 1 matakuliah untuk direkognisi.');

            return;
        }

        if ($belumLengkap) {
            session()->flash('error', 'Masih ada matakuliah yang belum dilengkapi bukti/nilai mandiri.');

            return;
        }

        $this->step = 4;
    }

    // ================= Form 4 — CV & Pernyataan =================

    private function loadForm4(): void
    {
        $mhs = $this->mhs();
        $cv = $mhs->dokumenCv;
        $pernyataan = $mhs->pernyataan;

        if ($cv) {
            $this->cv_url = $cv->url;
            $this->cv_keterangan = (string) $cv->keterangan;
        }

        if ($pernyataan) {
            $this->pernyataan_setuju = $pernyataan->disetujui;
            $this->pernyataan_tempat = (string) $pernyataan->tempat;
            $this->pernyataan_tanggal = $pernyataan->tanggal?->format('Y-m-d');
        } else {
            $this->pernyataan_tempat = $this->mhs()->prodi->nama ?? '';
            $this->pernyataan_tanggal = now()->format('Y-m-d');
        }
    }

    public function simpanForm4(): void
    {
        $data = $this->validate([
            'cv_url' => ['required', 'url', 'max:500'],
            'cv_keterangan' => ['nullable', 'string'],
            'pernyataan_setuju' => ['accepted'],
            'pernyataan_tempat' => ['required', 'string', 'max:100'],
            'pernyataan_tanggal' => ['required', 'date'],
        ], [
            'pernyataan_setuju.accepted' => 'Anda harus menyetujui pernyataan calon peserta untuk melanjutkan.',
        ]);

        $mhs = $this->mhs();

        $mhs->dokumenCv()->updateOrCreate(['mahasiswa_id' => $mhs->id], [
            'url' => $data['cv_url'],
            'keterangan' => $data['cv_keterangan'],
        ]);

        $mhs->pernyataan()->updateOrCreate(['mahasiswa_id' => $mhs->id], [
            'disetujui' => true,
            'tempat' => $data['pernyataan_tempat'],
            'tanggal' => $data['pernyataan_tanggal'],
            'waktu_setuju' => now(),
            'ip_address' => request()->ip(),
        ]);

        $this->step = 5;
    }

    // ================= Form 5 — Self Assessment =================

    public function bukaSelfAssessment(int $pengajuanMkId): void
    {
        $this->selfAssessmentPengajuanId = $pengajuanMkId;
        $this->showSelfAssessmentModal = true;
    }

    public function closeSelfAssessmentModal(): void
    {
        $this->showSelfAssessmentModal = false;
        $this->selfAssessmentPengajuanId = null;
    }

    public function setSelfAssessment(int $selfAssessmentId, string $status): void
    {
        SelfAssessment::whereHas('pengajuanMk', $this->pengajuanSaya())
            ->where('id', $selfAssessmentId)
            ->update(['status' => $status]);
    }

    public function centangSemuaMampu(int $pengajuanMkId): void
    {
        SelfAssessment::where('pengajuan_mk_id', $pengajuanMkId)
            ->whereHas('pengajuanMk', $this->pengajuanSaya())
            ->update(['status' => 'mampu']);
    }

    public function centangSemuaMampuGlobal(): void
    {
        SelfAssessment::whereHas('pengajuanMk', $this->pengajuanSaya())
            ->update(['status' => 'mampu']);
    }

    public function lanjutKeForm6(): void
    {
        $belum = SelfAssessment::whereHas('pengajuanMk', $this->pengajuanSaya())
            ->whereNull('status')
            ->exists();

        if ($belum) {
            session()->flash('error', 'Seluruh CPMK harus dinilai (Mampu / Belum Mampu) sebelum lanjut.');

            return;
        }

        $this->step = 6;
    }

    // ================= Form 6 — MK Asal =================

    public function bukaMkAsal(int $pengajuanMkId): void
    {
        $this->mkAsalPengajuanMkId = $pengajuanMkId;
        $this->resetMkAsalForm();
        $this->showMkAsalModal = true;

        // The form never sits blank above an existing row: students filled it in and then lost
        // everything by clicking "Ubah". Go straight to the unfilled row, or to the only one.
        $baris = $this->mkAsalMilikSendiri()->where('pengajuan_mk_id', $pengajuanMkId)->orderBy('id')->get();
        $tuju = $baris->first(fn (MkAsal $a) => ! $a->berisi()) ?? ($baris->count() === 1 ? $baris->first() : null);

        if ($tuju) {
            $this->editMkAsalRow($tuju->id);
        } else {
            $this->mkAsalFormTerbuka = $baris->isEmpty();
        }
    }

    public function bukaFormMkAsalBaru(): void
    {
        $this->resetMkAsalForm();
        $this->mkAsalFormTerbuka = true;
    }

    public function tambahMkAsalRow(): void
    {
        $data = $this->validate([
            'mkAsalKode' => ['required', 'string', 'max:30'],
            'mkAsalNama' => ['required', 'string', 'max:150'],
            'mkAsalSks' => ['required', 'integer', 'min:1', 'max:24'],
            'mkAsalNilai' => ['required', Rule::in(array_column(config('rpl.konversi_huruf'), 'huruf'))],
            'mkAsalCpmk' => ['required', 'string'],
        ], [
            'required' => 'Kolom :attribute wajib diisi.',
        ], [
            'mkAsalKode' => 'kode MK asal',
            'mkAsalNama' => 'nama MK asal',
            'mkAsalCpmk' => 'CPMK asal (isi "-" bila tidak ada)',
            'mkAsalSks' => 'SKS asal',
            'mkAsalNilai' => 'nilai huruf asal',
        ]);

        $isi = [
            'kode_asal' => $data['mkAsalKode'],
            'nama_mk_asal' => $data['mkAsalNama'],
            'sks_asal' => $data['mkAsalSks'],
            'nilai_huruf_asal' => $data['mkAsalNilai'],
            'cpmk_asal' => $data['mkAsalCpmk'],
        ];

        if ($this->editingMkAsalId) {
            $this->mkAsalMilikSendiri()->whereKey($this->editingMkAsalId)->update($isi);
        } else {
            abort_unless(PengajuanMk::where($this->pengajuanSaya())->whereKey($this->mkAsalPengajuanMkId)->exists(), 403);
            MkAsal::create($isi + ['pengajuan_mk_id' => $this->mkAsalPengajuanMkId]);
        }

        $this->resetMkAsalForm();
        $this->mkAsalPesan = (new MkAsal($isi))->berisi()
            ? "Tersimpan: {$isi['kode_asal']} — {$isi['nama_mk_asal']}."
            : 'Tersimpan, tetapi kode dan nama MK asal masih "-". Klik Ubah dan isi sesuai transkrip agar muncul di Form 6.';
    }

    public function editMkAsalRow(int $id): void
    {
        $row = $this->mkAsalMilikSendiri()->findOrFail($id);
        $this->resetMkAsalForm();
        $this->mkAsalFormTerbuka = true;
        $this->editingMkAsalId = $row->id;
        // A placeholder "-" is shown as an empty field, so it has to be filled in.
        $this->mkAsalKode = $row->berisi() ? $row->kode_asal : '';
        $this->mkAsalNama = $row->berisi() ? $row->nama_mk_asal : '';
        $this->mkAsalSks = $row->sks_asal;
        $this->mkAsalNilai = (string) $row->nilai_huruf_asal;
        $this->mkAsalCpmk = $row->cpmk_asal;
    }

    public function hapusMkAsalRow(int $id): void
    {
        $this->mkAsalMilikSendiri()->whereKey($id)->delete();

        if ($this->editingMkAsalId === $id) {
            $this->resetMkAsalForm();
        }
    }

    /** The ids above arrive from the browser, so only ever touch this student's own rows. */
    private function mkAsalMilikSendiri()
    {
        return MkAsal::whereHas('pengajuanMk', fn ($q) => $q->where('mahasiswa_id', $this->mahasiswaId));
    }

    public function batalEditMkAsal(): void
    {
        $this->resetMkAsalForm();
    }

    public function closeMkAsalModal(): void
    {
        $this->showMkAsalModal = false;
        $this->mkAsalPengajuanMkId = null;
        $this->resetMkAsalForm();
    }

    private function resetMkAsalForm(): void
    {
        $this->reset(['editingMkAsalId', 'mkAsalKode', 'mkAsalNama', 'mkAsalSks', 'mkAsalNilai', 'mkAsalCpmk', 'mkAsalPesan', 'mkAsalFormTerbuka']);
        $this->resetErrorBag();
    }

    public function pengajuanBerbuktiFormal(): Collection
    {
        if ($this->mhs()->tanpaTranskripKuliah()) {
            return collect();
        }

        return PengajuanMk::where($this->pengajuanSaya())
            ->with(['matakuliah', 'bukti', 'lampiranLama', 'mkAsal'])
            ->get()
            ->filter(fn ($p) => $p->bukti->contains('kategori', 'formal') || $p->pakaiTranskrip());
    }

    public function lanjutKeRingkasan(): void
    {
        $belum = $this->pengajuanBerbuktiFormal()->filter(fn ($p) => $p->mkAsal->isEmpty() && $p->bukti->contains('kategori', 'formal'));

        if ($belum->isNotEmpty()) {
            session()->flash('error', 'Lengkapi data matakuliah asal untuk setiap matakuliah berbukti formal.');

            return;
        }

        $this->step = 7;
    }

    public function kembali(): void
    {
        $this->step = max(1, $this->step - 1);
    }

    public function keStep(int $step): void
    {
        if ($step < $this->step) {
            $this->step = $step;
        }
    }

    // ================= Submit Final =================

    public function submitFinal(): void
    {
        $mhs = $this->mhs();

        if (! in_array($mhs->status_berkas, ['draft', 'dikembalikan'])) {
            return;
        }

        $mhs->update(['status_berkas' => 'diajukan']);
        session()->flash('success', 'Berkas berhasil diajukan dan sekarang terkunci. Anda akan diberi tahu setelah asesor mulai menilai.');
        $this->step = 7;
    }

    public function render()
    {
        $mhs = $this->mhs();

        $matakuliahOptions = $mhs->skema?->matakuliahDirekognisi()->where('is_aktif', true)->where('dapat_direkognisi', true)->with('cpmk')->orderBy('nama')->get()
            ?? collect();

        $buktiList = Bukti::where('mahasiswa_id', $this->mahasiswaId)->orderByDesc('created_at')->get();

        $pengajuanList = PengajuanMk::where($this->pengajuanSaya())
            ->with(['matakuliah', 'bukti', 'lampiranLama', 'selfAssessment.cpmk', 'mkAsal', 'penilaian'])
            ->get()
            ->keyBy('matakuliah_id');

        $lengkapiBuktiOptions = $this->lengkapiMatakuliahId
            ? $buktiList
            : collect();

        $pengembalianTerakhir = $mhs->status_berkas === 'dikembalikan'
            ? $mhs->pengembalianBerkas()->with('admin')->first()
            : null;

        return view('livewire.mahasiswa.wizard', [
            'mhs' => $mhs,
            'matakuliahOptions' => $matakuliahOptions,
            'buktiList' => $buktiList,
            'arsipLama' => $mhs->lampiranLama()->orderBy('id')->get(),
            'pengajuanList' => $pengajuanList,
            'lengkapiBuktiOptions' => $lengkapiBuktiOptions,
            'pengajuanBerbuktiFormal' => $this->step >= 6 ? $this->pengajuanBerbuktiFormal() : collect(),
            'readOnly' => $this->isReadOnly(),
            'pengembalianTerakhir' => $pengembalianTerakhir,
        ]);
    }
}
