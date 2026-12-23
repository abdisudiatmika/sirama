<?php

namespace Tests\Feature;

use App\Livewire\AdminProdi\MahasiswaManager;
use App\Livewire\Mahasiswa\Wizard;
use App\Models\Mahasiswa;
use App\Models\Prodi;
use App\Models\Skema;
use App\Models\User;
use App\Services\Dokumen\DokumenMahasiswaService;
use App\Services\NimMassalService;
use App\Services\RekapitulasiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class JenjangPendidikanTest extends TestCase
{
    use RefreshDatabase;

    private Prodi $prodi;

    private Mahasiswa $mhs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prodi = Prodi::create(['kode' => 'AKM', 'nama' => 'Akuntansi Manajerial', 'jenjang' => 'D4', 'is_aktif' => true]);
        $skema = Skema::create(['prodi_id' => $this->prodi->id, 'nama' => 'Reguler', 'jenis' => 'RPL', 'tahun_akademik' => '2026/2027', 'is_aktif' => true]);
        $this->mhs = Mahasiswa::create(['user_id' => User::factory()->create(['name' => 'Ayu'])->id, 'prodi_id' => $this->prodi->id, 'skema_id' => $skema->id, 'nim' => 'LEGACY-00001', 'tahun_masuk' => 2026, 'status_berkas' => 'draft']);
    }

    private function pendidikan(array $isi = []): void
    {
        $this->mhs->pendidikanTerakhir()->create($isi + ['nama_sekolah' => 'SMAN 1 Tabanan', 'tahun_lulus_sekolah' => 2015, 'nama_pt' => 'Politeknik Negeri Bali', 'jurusan_prodi' => 'Akuntansi']);
    }

    public function test_form1_mewajibkan_jenjang_dan_perguruan_tinggi_untuk_d3(): void
    {
        $uji = Livewire::actingAs($this->mhs->user)->test(Wizard::class)
            ->set('nama_lengkap', 'Ayu')->set('tempat_lahir', 'Tabanan')->set('tanggal_lahir', '1997-01-01')
            ->set('jenis_kelamin', 'Perempuan')->set('status', 'Menikah')->set('kebangsaan', 'Indonesia')
            ->set('alamat_rumah', 'Jl. Contoh')->set('telp_rumah_hp', '08123')->set('email', 'ayu@contoh.test')
            ->set('nama_sekolah', 'SMAN 1 Tabanan')->set('tahun_lulus_sekolah', 2015);

        $uji->call('simpanForm1', false)->assertHasErrors(['jenjang' => 'required']);
        $uji->set('jenjang', 'D3')->call('simpanForm1', false)->assertHasErrors('nama_pt');
        $uji->set('nama_pt', 'Politeknik Negeri Bali')->call('simpanForm1', false)->assertHasNoErrors();

        $p = $this->mhs->fresh()->pendidikanTerakhir;
        $this->assertSame(['D3', 'D3'], [$p->jenjang, $p->program]);

        $uji->set('jenjang', 'D2')->call('simpanForm1', false)->assertHasNoErrors();
        $p->refresh();
        $this->assertSame(['D2', null], [$p->jenjang, $p->program]); // the old Program list had no D1/D2
    }

    public function test_perguruan_tinggi_strip_atau_nol_dianggap_lulusan_sma(): void
    {
        $this->pendidikan(['jenjang' => null]);
        $label = fn () => app(RekapitulasiService::class)->jenjangSebelumnya($this->mhs->fresh());

        foreach (['-', '0', ' - ', ''] as $kosong) {
            $this->mhs->pendidikanTerakhir()->update(['nama_pt' => $kosong]);
            $this->assertSame('SMA/SMK SMAN 1 Tabanan', $label());
            $this->assertTrue($this->mhs->fresh()->tanpaTranskripKuliah());
        }

        // A school name that is only the level isn't printed twice.
        $this->mhs->pendidikanTerakhir()->update(['nama_sekolah' => 'SMA/SMK']);
        $this->assertSame('SMA/SMK', $label());
    }

    public function test_lulusan_sma_dan_d1_tidak_memakai_transkrip(): void
    {
        $this->pendidikan();
        foreach (['SMA/SMK' => true, 'D1' => true, 'D2' => false, 'D3' => false, 'S1' => false] as $jenjang => $tanpa) {
            $this->mhs->pendidikanTerakhir()->update(['jenjang' => $jenjang]);
            $this->assertSame($tanpa, $this->mhs->fresh()->tanpaTranskripKuliah(), $jenjang);
        }
    }

    public function test_jenjang_dipakai_di_formulir(): void
    {
        $this->pendidikan(['jenjang' => 'SMA/SMK']);
        $this->assertSame('SMA/SMK SMAN 1 Tabanan', app(RekapitulasiService::class)->jenjangSebelumnya($this->mhs->fresh()));

        $this->mhs->pendidikanTerakhir()->update(['jenjang' => null]);
        $this->assertSame('D3 Politeknik Negeri Bali', app(RekapitulasiService::class)->jenjangSebelumnya($this->mhs->fresh()));

        $this->mhs->pendidikanTerakhir()->update(['jenjang' => 'D2']);
        $dokumen = app(DokumenMahasiswaService::class);
        $zip = new \ZipArchive;
        $zip->open($dokumen->simpanFormulir($dokumen->generator(8), $this->mhs->fresh()));
        $this->assertStringContainsString(': D2<', $zip->getFromName('word/document.xml'));
        $zip->close();
    }

    public function test_admin_mengubah_jenjang_satu_per_satu_dan_massal(): void
    {
        $this->pendidikan();
        $admin = User::factory()->create();
        $admin->prodiDikelola()->attach($this->prodi->id);

        Livewire::actingAs($admin)->test(MahasiswaManager::class)
            ->call('edit', $this->mhs->id)
            ->assertSet('adaPendidikan', true)
            ->set('jenjangPendidikan', 'D4')
            ->call('simpan')
            ->assertHasNoErrors();
        $this->assertSame('D4', $this->mhs->fresh()->pendidikanTerakhir->jenjang);

        $tanpa = Mahasiswa::create(['user_id' => User::factory()->create(['name' => 'Bagus'])->id, 'prodi_id' => $this->prodi->id, 'nim' => 'LEGACY-00002', 'tahun_masuk' => 2026, 'status_berkas' => 'draft']);
        $service = app(NimMassalService::class);
        $book = $service->template($this->prodi->id);
        $sheet = $book->getActiveSheet();
        $this->assertSame('D4', $sheet->getCell('G5')->getValue());
        $this->assertSame('Belum isi Form 1', $sheet->getCell('G6')->getValue());
        $sheet->setCellValue('H5', 'sma');
        $sheet->setCellValue('H6', 'D3');
        $path = tempnam(sys_get_temp_dir(), 'jj').'.xlsx';
        (new Xlsx($book))->save($path);

        $cek = $service->periksa($this->prodi->id, $path);
        $this->assertCount(1, $cek['galat']); // Bagus has no education data yet
        $this->assertStringContainsString('Bagus', $cek['galat'][0]);

        $sheet->setCellValue('H6', '');
        (new Xlsx($book))->save($path);
        $cek = $service->periksa($this->prodi->id, $path);
        $this->assertSame([], $cek['galat']);
        $service->simpan($cek['rencana']);
        $this->assertSame('SMA/SMK', $this->mhs->fresh()->pendidikanTerakhir->jenjang);
        $this->assertSame('LEGACY-00001', $this->mhs->fresh()->nim);
        $this->assertNull($tanpa->fresh()->pendidikanTerakhir);
    }
}
