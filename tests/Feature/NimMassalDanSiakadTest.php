<?php

namespace Tests\Feature;

use App\Exports\RekognisiSiakadExport;
use App\Livewire\AdminProdi\MahasiswaManager;
use App\Models\HasilPleno;
use App\Models\Mahasiswa;
use App\Models\Matakuliah;
use App\Models\PengajuanMk;
use App\Models\Prodi;
use App\Models\Skema;
use App\Models\User;
use App\Services\NimMassalService;
use App\Services\PenilaianService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class NimMassalDanSiakadTest extends TestCase
{
    use RefreshDatabase;

    private Prodi $prodi;

    private Skema $skema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prodi = Prodi::create(['kode' => 'AKM', 'nama' => 'Akuntansi Manajerial', 'jenjang' => 'D4', 'is_aktif' => true]);
        $this->skema = Skema::create(['prodi_id' => $this->prodi->id, 'nama' => 'Reguler', 'jenis' => 'RPL', 'tahun_akademik' => '2026/2027', 'is_aktif' => true]);
    }

    private function mhs(string $nim, string $nama, ?Prodi $prodi = null): Mahasiswa
    {
        return Mahasiswa::create(['user_id' => User::factory()->create(['name' => $nama])->id, 'prodi_id' => ($prodi ?? $this->prodi)->id, 'skema_id' => $this->skema->id, 'nim' => $nim, 'tahun_masuk' => 2026, 'status_berkas' => 'diajukan']);
    }

    /** @param array<string,string> $nimBaru NIM sekarang => NIM baru */
    private function fileIsi(array $nimBaru): string
    {
        $book = app(NimMassalService::class)->template($this->prodi->id);
        $sheet = $book->getActiveSheet();
        for ($r = 5; $r <= $sheet->getHighestDataRow(); $r++) {
            $lama = (string) $sheet->getCell("B{$r}")->getValue();
            if (isset($nimBaru[$lama])) {
                $sheet->setCellValueExplicit("F{$r}", $nimBaru[$lama], DataType::TYPE_STRING);
            }
        }
        $path = tempnam(sys_get_temp_dir(), 'nim').'.xlsx';
        (new Xlsx($book))->save($path);

        return $path;
    }

    public function test_template_mendahulukan_legacy_dan_nim_massal_diganti(): void
    {
        $this->mhs('2026010009', 'Sudah Ber-NIM');
        $a = $this->mhs('LEGACY-00035', 'Ayu');
        $b = $this->mhs('LEGACY-00036', 'Bagus');

        $sheet = app(NimMassalService::class)->template($this->prodi->id)->getActiveSheet();
        $this->assertSame(['LEGACY-00035', 'LEGACY-00036', '2026010009'], [$sheet->getCell('B5')->getValue(), $sheet->getCell('B6')->getValue(), $sheet->getCell('B7')->getValue()]);

        $cek = app(NimMassalService::class)->periksa($this->prodi->id, $this->fileIsi(['LEGACY-00035' => '2215644001', 'LEGACY-00036' => '0215644002']));
        $this->assertSame([], $cek['galat']);
        $this->assertSame(2, $cek['dilewati'] + 1); // the student who keeps their number is skipped
        $this->assertSame(2, app(NimMassalService::class)->simpan($cek['rencana']));

        $this->assertSame('2215644001', $a->fresh()->nim);
        $this->assertSame('0215644002', $b->fresh()->nim); // leading zero kept
    }

    public function test_nim_bentrok_atau_ganda_ditolak_tanpa_menyimpan(): void
    {
        $this->mhs('LEGACY-00035', 'Ayu');
        $this->mhs('LEGACY-00036', 'Bagus');
        $this->mhs('2215644009', 'Prodi Lain', Prodi::create(['kode' => 'AKP', 'nama' => 'Akuntansi Perpajakan', 'jenjang' => 'D4', 'is_aktif' => true]));

        $cek = app(NimMassalService::class)->periksa($this->prodi->id, $this->fileIsi(['LEGACY-00035' => '2215644009', 'LEGACY-00036' => 'NIM SALAH!']));
        $this->assertCount(2, $cek['galat']);

        $cek = app(NimMassalService::class)->periksa($this->prodi->id, $this->fileIsi(['LEGACY-00035' => '2215644001', 'LEGACY-00036' => '2215644001']));
        $this->assertNotEmpty($cek['galat']);
    }

    public function test_nim_dua_mahasiswa_bisa_ditukar(): void
    {
        $a = $this->mhs('2215644001', 'Ayu');
        $b = $this->mhs('2215644002', 'Bagus');

        $cek = app(NimMassalService::class)->periksa($this->prodi->id, $this->fileIsi(['2215644001' => '2215644002', '2215644002' => '2215644001']));
        $this->assertSame([], $cek['galat']);
        app(NimMassalService::class)->simpan($cek['rencana']);
        $this->assertSame('2215644002', $a->fresh()->nim);
        $this->assertSame('2215644001', $b->fresh()->nim);
    }

    public function test_menu_mahasiswa_ganti_nim_massal(): void
    {
        Role::findOrCreate('admin_prodi');
        $admin = User::factory()->create();
        $admin->assignRole('admin_prodi');
        $admin->prodiDikelola()->attach($this->prodi->id);
        $a = $this->mhs('LEGACY-00035', 'Ayu');
        $path = $this->fileIsi(['LEGACY-00035' => '2215644001']);

        Livewire::actingAs($admin)->test(MahasiswaManager::class)
            ->call('bukaGantiNim')
            ->set('fileNim', UploadedFile::fake()->createWithContent('nim.xlsx', file_get_contents($path)))
            ->call('periksaNim')
            ->assertSee('2215644001')
            ->call('simpanNim')
            ->assertSet('pesanNim', 'Data 1 mahasiswa berhasil diperbarui.');

        $this->assertSame('2215644001', $a->fresh()->nim);
        $this->actingAs($admin)->get(route('admin-prodi.mahasiswa.template-nim', ['prodi' => $this->prodi->id]))->assertOk();
    }

    public function test_ekspor_siakad_mk_dari_pengalaman_memakai_bukti_dan_nilai_form3(): void
    {
        $m = $this->mhs('2215644001', 'Ayu');
        $buat = fn ($kode) => tap(Matakuliah::create(['prodi_id' => $this->prodi->id, 'kode' => $kode, 'nama' => 'MK '.$kode, 'sks' => 3, 'skor_minimum' => 66, 'dapat_direkognisi' => true, 'is_aktif' => true]), fn ($mk) => $this->skema->matakuliah()->attach($mk->id, ['direkognisi' => true]));
        $formal = $buat('MKB001');
        $pengalaman = $buat('MKB002');

        $p1 = PengajuanMk::create(['mahasiswa_id' => $m->id, 'matakuliah_id' => $formal->id, 'nilai_mandiri_angka' => 80, 'nilai_mandiri_huruf' => 'AB']);
        $p1->mkAsal()->create(['kode_asal' => 'AK101', 'nama_mk_asal' => 'Akuntansi Dasar', 'sks_asal' => 2, 'nilai_huruf_asal' => 'B', 'cpmk_asal' => '-']);
        $p1->bukti()->attach($m->bukti()->create(['kategori' => 'formal', 'jenis_bukti' => 'Transkrip Nilai', 'judul' => 'Transkrip D3', 'url' => 'https://contoh.test/t'])->id);
        $p2 = PengajuanMk::create(['mahasiswa_id' => $m->id, 'matakuliah_id' => $pengalaman->id, 'nilai_mandiri_angka' => 85, 'nilai_mandiri_huruf' => 'A']);
        $p2->mkAsal()->create(['kode_asal' => '-', 'nama_mk_asal' => '-', 'cpmk_asal' => '-']);
        $p2->bukti()->attach($m->bukti()->create(['kategori' => 'informal', 'jenis_bukti' => 'Pengalaman Kerja', 'judul' => 'Staf Akuntansi PT Contoh', 'url' => 'https://contoh.test/a'])->id);
        foreach ([$formal, $pengalaman] as $mk) {
            HasilPleno::create(['mahasiswa_id' => $m->id, 'matakuliah_id' => $mk->id, 'status' => 'Direkognisi', 'nilai_huruf' => 'A']);
        }

        $baris = collect((new RekognisiSiakadExport($this->prodi->id, null, app(PenilaianService::class), $m->id))->array())->keyBy(5);
        $this->assertSame(['2215644001', 'AK101', 'Akuntansi Dasar', 2, 'B'], array_slice($baris['MKB001'], 0, 5));
        $this->assertSame(['2215644001', 'A', 'PENGALAMAN KERJA', 3, 'A'], array_slice($baris['MKB002'], 0, 5));
    }
}
