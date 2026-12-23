<?php

namespace Tests\Feature;

use App\Livewire\AdminProdi\AsesorDirectory;
use App\Livewire\AdminProdi\Penandatangan;
use App\Livewire\Asesor\Dashboard;
use App\Livewire\Asesor\FormPenilaian;
use App\Models\Asesor;
use App\Models\Cpmk;
use App\Models\Mahasiswa;
use App\Models\Matakuliah;
use App\Models\PengajuanMk;
use App\Models\Penilaian;
use App\Models\PenugasanAsesor;
use App\Models\Prodi;
use App\Models\Skema;
use App\Models\User;
use App\Models\ValidasiCpmk;
use App\Services\Dokumen\DokumenMahasiswaService;
use App\Services\RekapitulasiService;
use App\Services\TandaTanganAsesorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TandaTanganAsesorTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Asesor $asesor;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        foreach (['admin_prodi', 'asesor'] as $r) {
            Role::findOrCreate($r);
        }

        $prodi = Prodi::create(['kode' => 'AKM', 'nama' => 'Akuntansi Manajerial', 'jenjang' => 'D4', 'is_aktif' => true]);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin_prodi');
        $this->admin->prodiDikelola()->attach($prodi->id);

        $user = User::factory()->create(['name' => 'Asesor Satu']);
        $user->assignRole('asesor');
        $this->asesor = Asesor::create(['user_id' => $user->id, 'nidn' => '0011', 'no_hp' => '0812', 'is_aktif' => true]);
    }

    public function test_admin_mengunggah_mengganti_dan_menghapus_ttd(): void
    {
        $uji = Livewire::actingAs($this->admin)->test(AsesorDirectory::class);

        $uji->call('bukaTtd', $this->asesor->id)
            ->set('fileTtd', UploadedFile::fake()->create('ttd.pdf', 10, 'application/pdf'))
            ->call('simpanTtd')
            ->assertHasErrors('fileTtd');

        $uji->set('fileTtd', UploadedFile::fake()->image('ttd.png', 300, 100))->call('simpanTtd')->assertHasNoErrors();
        $pertama = $this->asesor->fresh()->tanda_tangan;
        Storage::disk('local')->assertExists($pertama);

        $uji->call('bukaTtd', $this->asesor->id)->set('fileTtd', UploadedFile::fake()->image('baru.jpg', 300, 100))->call('simpanTtd');
        $kedua = $this->asesor->fresh()->tanda_tangan;
        $this->assertNotSame($pertama, $kedua);
        Storage::disk('local')->assertMissing($pertama);

        $this->actingAs($this->admin)->get(route('admin-prodi.asesor.ttd', $this->asesor))->assertOk();

        $uji->call('bukaTtd', $this->asesor->id)->call('hapusTtd');
        $this->assertNull($this->asesor->fresh()->tanda_tangan);
        Storage::disk('local')->assertMissing($kedua);
    }

    public function test_asesor_mengunggah_ttd_sendiri_dan_hanya_melihat_miliknya(): void
    {
        Livewire::actingAs($this->asesor->user)->test(Dashboard::class)
            ->set('fileTtd', UploadedFile::fake()->image('ttd.png', 300, 100))
            ->call('simpanTtd')
            ->assertHasNoErrors();

        $this->assertNotNull($this->asesor->fresh()->tanda_tangan);
        $this->actingAs($this->asesor->user)->get(route('asesor.ttd'))->assertOk();
        $this->actingAs($this->asesor->user)->get(route('admin-prodi.asesor.ttd', $this->asesor))->assertForbidden();
    }

    public function test_ekspor_excel_memuat_data_dan_gambar_ttd(): void
    {
        app(TandaTanganAsesorService::class)->simpan($this->asesor, UploadedFile::fake()->image('ttd.png', 300, 100));
        $lain = Asesor::create(['user_id' => User::factory()->create(['name' => 'Asesor Dua'])->id, 'is_aktif' => true]);

        $respon = $this->actingAs($this->admin)->get(route('admin-prodi.asesor.ekspor'))->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'ases').'.xlsx';
        file_put_contents($path, $respon->streamedContent());

        $sheet = IOFactory::load($path)->getActiveSheet();
        $this->assertSame('Asesor Dua', $sheet->getCell('B5')->getValue());
        $this->assertSame('Belum ada', $sheet->getCell('I5')->getValue());
        $this->assertSame('Asesor Satu', $sheet->getCell('B6')->getValue());
        $this->assertSame('0011', $sheet->getCell('E6')->getValue());
        $this->assertSame('Ada', $sheet->getCell('I6')->getValue());
        $this->assertCount(1, $sheet->getDrawingCollection());
        $this->assertSame('J6', $sheet->getDrawingCollection()[0]->getCoordinates());
    }

    public function test_form5_mencetak_ttd_asesor(): void
    {
        $prodi = Prodi::first();
        $skema = Skema::create(['prodi_id' => $prodi->id, 'nama' => 'Reguler', 'jenis' => 'RPL', 'tahun_akademik' => '2026/2027', 'is_aktif' => true]);
        $mhs = Mahasiswa::create(['user_id' => User::factory()->create()->id, 'prodi_id' => $prodi->id, 'skema_id' => $skema->id, 'nim' => '2026010001', 'tahun_masuk' => 2026, 'status_berkas' => 'diajukan']);
        PenugasanAsesor::create(['mahasiswa_id' => $mhs->id, 'asesor_id' => $this->asesor->id, 'urutan' => 1, 'assigned_at' => now()]);

        $dokumen = app(DokumenMahasiswaService::class);
        $form5 = $dokumen->generator(5)->denganVarian(1);
        $tanpa = $dokumen->simpanFormulir($form5, $mhs);
        $this->assertStringNotContainsString('word/media/', $this->isiZip($tanpa));

        app(TandaTanganAsesorService::class)->simpan($this->asesor, UploadedFile::fake()->image('ttd.png', 300, 100));
        $dengan = $dokumen->simpanFormulir($form5, $mhs->fresh());
        $this->assertStringContainsString('word/media/', $this->isiZip($dengan));
    }

    public function test_admin_mengunduh_ttd_satu_per_satu_dan_zip(): void
    {
        $this->actingAs($this->admin)->get(route('admin-prodi.asesor.ttd-semua'))->assertNotFound();

        app(TandaTanganAsesorService::class)->simpan($this->asesor, UploadedFile::fake()->image('ttd.png', 300, 100));
        $user = User::factory()->create(['name' => 'Dr. Asesor Dua, S.E.']);
        $dua = Asesor::create(['user_id' => $user->id, 'is_aktif' => true]);
        app(TandaTanganAsesorService::class)->simpan($dua, UploadedFile::fake()->image('ttd.jpg', 300, 100));

        $this->actingAs($this->admin)->get(route('admin-prodi.asesor.ttd-unduh', $dua))
            ->assertOk()->assertDownload('TTD-dr-asesor-dua.jpg');

        $respon = $this->actingAs($this->admin)->get(route('admin-prodi.asesor.ttd-semua'))->assertOk();
        $this->assertSame(['TTD-asesor-satu.png', 'TTD-dr-asesor-dua.jpg'], explode("\n", $this->isiZip($respon->baseResponse->getFile()->getPathname())));

        $this->actingAs($this->asesor->user)->get(route('admin-prodi.asesor.ttd-semua'))->assertForbidden();
    }

    public function test_form5_vatm_otomatis_bila_asesor_menilai_tanpa_mengisi_vatm(): void
    {
        $prodi = Prodi::first();
        $skema = Skema::create(['prodi_id' => $prodi->id, 'nama' => 'Reguler', 'jenis' => 'RPL', 'tahun_akademik' => '2026/2027', 'is_aktif' => true]);
        $mhs = Mahasiswa::create(['user_id' => User::factory()->create()->id, 'prodi_id' => $prodi->id, 'skema_id' => $skema->id, 'nim' => '2026010001', 'tahun_masuk' => 2026, 'status_berkas' => 'diajukan']);
        $lain = Asesor::create(['user_id' => User::factory()->create()->id, 'is_aktif' => true]);
        PenugasanAsesor::create(['mahasiswa_id' => $mhs->id, 'asesor_id' => $this->asesor->id, 'urutan' => 1, 'assigned_at' => now()]);
        PenugasanAsesor::create(['mahasiswa_id' => $mhs->id, 'asesor_id' => $lain->id, 'urutan' => 2, 'assigned_at' => now()]);

        $mk = Matakuliah::create(['prodi_id' => $prodi->id, 'kode' => 'MKB001', 'nama' => 'Akuntansi Biaya', 'sks' => 3, 'skor_minimum' => 66, 'dapat_direkognisi' => true, 'is_aktif' => true]);
        $skema->matakuliah()->attach($mk->id, ['direkognisi' => true]);
        $cp1 = Cpmk::create(['matakuliah_id' => $mk->id, 'kode' => 'C1', 'deskripsi' => 'Satu', 'urutan' => 1]);
        $cp2 = Cpmk::create(['matakuliah_id' => $mk->id, 'kode' => 'C2', 'deskripsi' => 'Dua', 'urutan' => 2]);
        $p = PengajuanMk::create(['mahasiswa_id' => $mhs->id, 'matakuliah_id' => $mk->id, 'nilai_mandiri_angka' => 80, 'nilai_mandiri_huruf' => 'AB']);

        // Assessor 1 scored (e.g. via Excel) but never ticked VATM; assessor 2 ticked only "valid" on one indicator.
        Penilaian::create(['pengajuan_mk_id' => $p->id, 'asesor_id' => $this->asesor->id, 'jenis' => 'informal', 'nilai' => 80, 'nilai_akhir' => 80]);
        Penilaian::create(['pengajuan_mk_id' => $p->id, 'asesor_id' => $lain->id, 'jenis' => 'informal', 'nilai' => 80, 'nilai_akhir' => 80]);
        ValidasiCpmk::create(['pengajuan_mk_id' => $p->id, 'asesor_id' => $lain->id, 'cpmk_id' => $cp1->id, 'valid' => true]);

        $dokumen = app(DokumenMahasiswaService::class);
        $centang = function (int $varian) use ($dokumen, $mhs) {
            $zip = new \ZipArchive;
            $zip->open($dokumen->simpanFormulir($dokumen->generator(5)->denganVarian($varian), $mhs->fresh()));
            $xml = $zip->getFromName('word/document.xml');
            $zip->close();

            return substr_count($xml, '>√<');
        };

        // Every count includes 2 "Ya" ticks: the empty self-assessment counts as "Ya".
        $this->assertSame(2 + 8, $centang(1)); // 2 indicators x 4 columns, filled automatically
        $this->assertSame(2 + 1, $centang(2)); // the assessor's own ticks win

        // A saved VATM row without any tick counts as never filled in.
        ValidasiCpmk::where('asesor_id', $lain->id)->update(['valid' => false]);
        $this->assertSame(2 + 8, $centang(2));

        // On the scoring page VATM must be filled in for every indicator before a score can be saved.
        $p->bukti()->attach($mhs->bukti()->create(['kategori' => 'informal', 'jenis_bukti' => 'Sertifikat', 'judul' => 'Pelatihan', 'url' => 'https://contoh.test/s'])->id);
        $uji = Livewire::actingAs($lain->user)->test(FormPenilaian::class, ['mahasiswa' => $mhs, 'pengajuanMk' => $p])
            ->assertSee('Isi VATM untuk setiap CPMK dulu')
            ->set('nilaiInformal', 90)->call('simpanInformal')->assertHasErrors('vatm')
            ->call('simpanDanLanjut')->assertHasErrors('vatm')->assertNoRedirect()
            ->call('toggleVatm', $cp1->id, 'valid')->call('simpanInformal')->assertHasErrors('vatm');
        $this->assertEquals(80, Penilaian::where('asesor_id', $lain->id)->value('nilai'));

        $uji->call('toggleVatm', $cp2->id, 'asli')->assertDontSee('Isi VATM untuk setiap CPMK dulu')
            ->call('simpanInformal')->assertHasNoErrors();
        $this->assertEquals(90, Penilaian::where('asesor_id', $lain->id)->value('nilai'));
    }

    public function test_penandatangan_prodi_dicetak_di_form_6_8_dan_rekap(): void
    {
        $prodi = Prodi::first();
        Livewire::actingAs($this->admin)->test(Penandatangan::class)
            ->set('koprodi_nama', 'Dr. Koordinator AKM, M.Si.')
            ->set('koprodi_nip', '198001012005011001')
            ->set('jurusan_nama', 'Akuntansi')
            ->set('kajur_nama', 'Dr. Ketua Jurusan, M.Ak.')
            ->set('kajur_nip', '197501012000031002')
            ->set('fileKoprodi', UploadedFile::fake()->image('koprodi.png', 300, 100))
            ->set('fileKajur', UploadedFile::fake()->image('kajur.png', 300, 100))
            ->call('simpan')
            ->assertHasNoErrors()
            ->assertSet('pesan', 'Data penandatangan Akuntansi Manajerial disimpan.');

        $prodi->refresh();
        $this->assertNotNull($prodi->pathTtd('koprodi'));
        $this->actingAs($this->admin)->get(route('admin-prodi.penandatangan.ttd', [$prodi, 'kajur']))->assertOk();

        $skema = Skema::create(['prodi_id' => $prodi->id, 'nama' => 'Reguler', 'jenis' => 'RPL', 'tahun_akademik' => '2026/2027', 'is_aktif' => true]);
        $mhs = Mahasiswa::create(['user_id' => User::factory()->create()->id, 'prodi_id' => $prodi->id, 'skema_id' => $skema->id, 'nim' => '2026010001', 'tahun_masuk' => 2026, 'status_berkas' => 'diajukan']);
        $dokumen = app(DokumenMahasiswaService::class);
        foreach ([6, 7, 8] as $nomor) {
            $path = $dokumen->simpanFormulir($dokumen->generator($nomor), $mhs);
            $zip = new \ZipArchive;
            $zip->open($path);
            $xml = $zip->getFromName('word/document.xml');
            $zip->close();
            $this->assertStringContainsString('Dr. Koordinator AKM, M.Si.', $xml, "Form {$nomor}");
            $this->assertStringContainsString('NIP. 198001012005011001', $xml, "Form {$nomor}");
            $this->assertStringContainsString('word/media/', $this->isiZip($path), "Form {$nomor}");
        }

        $html = view('pdf.rekapitulasi', app(RekapitulasiService::class)->untuk($mhs))->render();
        $this->assertStringContainsString('Ketua Jurusan Akuntansi', $html);
        $this->assertStringContainsString('Dr. Ketua Jurusan, M.Ak.', $html);
        $this->assertStringContainsString('data:image/png;base64,', $html);

        Livewire::actingAs($this->admin)->test(Penandatangan::class)->call('hapusTtd', 'kajur');
        $this->assertNull($prodi->fresh()->kajur_ttd);
    }

    private function isiZip(string $path): string
    {
        $zip = new \ZipArchive;
        $zip->open($path);
        $nama = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $nama[] = $zip->getNameIndex($i);
        }
        $zip->close();

        return implode("\n", $nama);
    }
}
