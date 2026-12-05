<?php

namespace Tests\Feature;

use App\Livewire\AdminProdi\MahasiswaManager;
use App\Livewire\Mahasiswa\TandaTangan;
use App\Models\Mahasiswa;
use App\Models\Prodi;
use App\Models\Skema;
use App\Models\User;
use App\Services\Dokumen\DokumenMahasiswaService;
use App\Services\RekapitulasiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TandaTanganMahasiswaTest extends TestCase
{
    use RefreshDatabase;

    public function test_mahasiswa_mengunggah_ttd_yang_tercetak_hanya_di_form_5(): void
    {
        Storage::fake('local');
        foreach (['mahasiswa', 'admin_prodi'] as $r) {
            Role::findOrCreate($r);
        }
        $prodi = Prodi::create(['kode' => 'AKM', 'nama' => 'Akuntansi Manajerial', 'jenjang' => 'D4', 'is_aktif' => true]);
        $skema = Skema::create(['prodi_id' => $prodi->id, 'nama' => 'Reguler', 'jenis' => 'RPL', 'tahun_akademik' => '2026/2027', 'is_aktif' => true]);
        $user = User::factory()->create();
        $user->assignRole('mahasiswa');
        $mhs = Mahasiswa::create(['user_id' => $user->id, 'prodi_id' => $prodi->id, 'skema_id' => $skema->id, 'nim' => '2026010001', 'tahun_masuk' => 2026, 'status_berkas' => 'diajukan']);

        $dokumen = app(DokumenMahasiswaService::class);
        $adaGambar = function (int $nomor) use ($dokumen, $mhs) {
            $zip = new \ZipArchive;
            $zip->open($dokumen->simpanFormulir($dokumen->generator($nomor), $mhs->fresh()));
            $ada = false;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $ada = $ada || str_starts_with($zip->getNameIndex($i), 'word/media/');
            }
            $zip->close();

            return $ada;
        };
        $this->assertFalse($adaGambar(3));

        Livewire::actingAs($user)->test(TandaTangan::class)
            ->set('fileTtd', UploadedFile::fake()->create('ttd.pdf', 10, 'application/pdf'))
            ->assertHasErrors('fileTtd')
            ->set('fileTtd', UploadedFile::fake()->image('ttd.png', 300, 100))
            ->call('simpan')
            ->assertHasNoErrors();

        $this->assertNotNull($mhs->fresh()->pathTandaTangan());
        $this->actingAs($user)->get(route('mahasiswa.ttd'))->assertOk();
        $this->assertTrue($adaGambar(5));
        $this->assertFalse($adaGambar(3));
        $this->assertFalse($adaGambar(4));

        $admin = User::factory()->create();
        $admin->assignRole('admin_prodi');
        $admin->prodiDikelola()->attach($prodi->id);
        $this->actingAs($admin)->get(route('admin-prodi.mahasiswa.ttd', $mhs))->assertOk();

        // Admin can replace and delete the signature from the student panel.
        $lama = $mhs->fresh()->tanda_tangan;
        $panel = Livewire::actingAs($admin)->test(MahasiswaManager::class)
            ->set('prodiId', $prodi->id)
            ->call('bukaPanel', $mhs->id)
            ->set('fileTtdMhs', UploadedFile::fake()->create('ttd.pdf', 10, 'application/pdf'))
            ->assertHasErrors('fileTtdMhs')
            ->set('fileTtdMhs', UploadedFile::fake()->image('ttd-admin.png', 300, 100))
            ->call('simpanTtdMahasiswa')
            ->assertHasNoErrors();
        $this->assertNotSame($lama, $mhs->fresh()->tanda_tangan);
        $this->assertTrue($adaGambar(5));
        $panel->call('hapusTtdMahasiswa');
        $this->assertNull($mhs->fresh()->tanda_tangan);
        $panel->set('fileTtdMhs', UploadedFile::fake()->image('ttd-admin.png', 300, 100))->call('simpanTtdMahasiswa');
        $this->assertNotNull($mhs->fresh()->pathTandaTangan());

        Livewire::actingAs($user)->test(TandaTangan::class)->call('hapus');
        $this->assertNull($mhs->fresh()->tanda_tangan);
    }

    public function test_form_5_sampai_9_bertanggal_unduh_waktu_wita(): void
    {
        $this->travelTo(Carbon::parse('2026-12-04 23:30:00', 'UTC'));
        $prodi = Prodi::create(['kode' => 'AKM', 'nama' => 'Akuntansi Manajerial', 'jenjang' => 'D4', 'is_aktif' => true]);
        $skema = Skema::create(['prodi_id' => $prodi->id, 'nama' => 'Reguler', 'jenis' => 'RPL', 'tahun_akademik' => '2026/2027', 'is_aktif' => true]);
        $mhs = Mahasiswa::create(['user_id' => User::factory()->create()->id, 'prodi_id' => $prodi->id, 'skema_id' => $skema->id, 'nim' => '2026010001', 'tahun_masuk' => 2026, 'status_berkas' => 'diajukan']);

        $dokumen = app(DokumenMahasiswaService::class);
        foreach ([5, 6, 7, 8] as $nomor) {
            $zip = new \ZipArchive;
            $zip->open($dokumen->simpanFormulir($dokumen->generator($nomor), $mhs));
            $this->assertStringContainsString('5 Desember 2026', $zip->getFromName('word/document.xml'), "Form {$nomor}");
            $zip->close();
        }
        $html = view('pdf.rekapitulasi', app(RekapitulasiService::class)->untuk($mhs))->render();
        $this->assertStringContainsString('Badung, 5 Desember 2026', $html);
    }
}
