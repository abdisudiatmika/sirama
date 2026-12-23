<?php

namespace Tests\Feature;

use App\Livewire\Mahasiswa\Wizard;
use App\Models\Asesor;
use App\Models\Cpmk;
use App\Models\Mahasiswa;
use App\Models\Matakuliah;
use App\Models\PengajuanMk;
use App\Models\Penilaian;
use App\Models\Prodi;
use App\Models\SelfAssessment;
use App\Models\Skema;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class WizardMkWajibTest extends TestCase
{
    use RefreshDatabase;

    public function test_mahasiswa_tidak_melihat_dan_tidak_wajib_melengkapi_mk_wajib_kuliah(): void
    {
        $prodi = Prodi::create(['kode' => 'AKM', 'nama' => 'Akuntansi Manajerial', 'jenjang' => 'D4', 'is_aktif' => true]);
        $skema = Skema::create(['prodi_id' => $prodi->id, 'nama' => 'Skema Koperasi', 'jenis' => 'RPL', 'tahun_akademik' => '2026/2027', 'is_aktif' => true]);
        $user = User::factory()->create();
        $mhs = Mahasiswa::create(['user_id' => $user->id, 'prodi_id' => $prodi->id, 'skema_id' => $skema->id, 'nim' => '2026010001', 'tahun_masuk' => 2026, 'status_berkas' => 'dikembalikan']);

        $buat = function (string $kode, string $nama, bool $direkognisi, bool $lengkap) use ($prodi, $skema, $mhs) {
            $mk = Matakuliah::create(['prodi_id' => $prodi->id, 'kode' => $kode, 'nama' => $nama, 'sks' => 3, 'skor_minimum' => 66, 'dapat_direkognisi' => true, 'is_aktif' => true]);
            $skema->matakuliah()->attach($mk->id, ['direkognisi' => $direkognisi]);
            $cpmk = Cpmk::create(['matakuliah_id' => $mk->id, 'kode' => 'CPMK1', 'deskripsi' => 'Mampu', 'urutan' => 1]);
            $p = PengajuanMk::create(['mahasiswa_id' => $mhs->id, 'matakuliah_id' => $mk->id, 'nilai_mandiri_angka' => 80, 'nilai_mandiri_huruf' => 'AB']);
            if ($lengkap) {
                $p->bukti()->attach($mhs->bukti()->create(['kategori' => 'informal', 'jenis_bukti' => 'Sertifikat', 'judul' => $nama, 'url' => 'https://contoh.test/'.$kode])->id);
            }
            SelfAssessment::create(['pengajuan_mk_id' => $p->id, 'cpmk_id' => $cpmk->id, 'status' => $lengkap ? 'mampu' : null]);

            return $mk;
        };
        $diakui = $buat('MKB001', 'Akuntansi Biaya', true, true);
        $wajib = $buat('MKB56414', 'Anggaran Perusahaan', false, false);

        $uji = Livewire::actingAs($user)->test(Wizard::class);
        $daftar = $uji->viewData('pengajuanList');
        $this->assertTrue($daftar->has($diakui->id));
        $this->assertFalse($daftar->has($wajib->id));

        // The incomplete wajib course no longer blocks the next steps.
        $uji->set('step', 3)->call('lanjutKeForm4')->assertSet('step', 4);
        $uji->set('step', 5)->call('lanjutKeForm6')->assertSet('step', 6);

        // "Check all" leaves the hidden course alone; its record is kept.
        $uji->call('centangSemuaMampuGlobal');
        $this->assertNull(SelfAssessment::whereHas('pengajuanMk', fn ($q) => $q->where('matakuliah_id', $wajib->id))->value('status'));
        $this->assertSame(2, PengajuanMk::where('mahasiswa_id', $mhs->id)->count());
    }

    public function test_berkas_sistem_lama_tampil_di_form_2_dan_berlaku_sebagai_bukti(): void
    {
        $prodi = Prodi::create(['kode' => 'AKM', 'nama' => 'Akuntansi Manajerial', 'jenjang' => 'D4', 'is_aktif' => true]);
        $skema = Skema::create(['prodi_id' => $prodi->id, 'nama' => 'Reguler', 'jenis' => 'RPL', 'tahun_akademik' => '2026/2027', 'is_aktif' => true]);
        $buatMhs = fn (string $nim) => Mahasiswa::create(['user_id' => User::factory()->create()->id, 'prodi_id' => $prodi->id, 'skema_id' => $skema->id, 'nim' => $nim, 'tahun_masuk' => 2026, 'status_berkas' => 'dikembalikan']);
        $mhs = $buatMhs('2026010001');
        $lain = $buatMhs('2026010002');
        $mk = Matakuliah::create(['prodi_id' => $prodi->id, 'kode' => 'MKB001', 'nama' => 'Akuntansi Biaya', 'sks' => 3, 'skor_minimum' => 66, 'dapat_direkognisi' => true, 'is_aktif' => true]);
        $skema->matakuliah()->attach($mk->id, ['direkognisi' => true]);
        $p = PengajuanMk::create(['mahasiswa_id' => $mhs->id, 'matakuliah_id' => $mk->id, 'nilai_mandiri_angka' => 80, 'nilai_mandiri_huruf' => 'AB']);
        $berkas = fn (string $label, string $nama, int $id) => $mhs->lampiranLama()->create(['legacy_id' => $id, 'label' => $label, 'nama_file' => $nama, 'path' => 'uploads/'.$nama, 'mime_type' => 'application/pdf', 'ukuran' => 10]);

        // A CV alone is not evidence of prior learning.
        $p->lampiranLama()->attach($berkas('cv', 'riwayat.pdf', 1)->id);
        $uji = Livewire::actingAs($mhs->user)->test(Wizard::class);
        $uji->set('step', 2)->assertSee('riwayat.pdf')->call('lanjutKeForm3')->assertSet('step', 2);
        $uji->set('step', 3)->call('lanjutKeForm4')->assertSet('step', 3);

        $transkrip = $berkas('transkrip', 'transkrip.pdf', 2);
        $p->lampiranLama()->attach($transkrip->id);
        $uji->set('step', 2)->assertSee('transkrip.pdf')->call('lanjutKeForm3')->assertSet('step', 3)->assertDontSee('Belum lengkap')
            ->assertSee('Bukti:')->assertSee(route('mahasiswa.arsip-lama.file', $transkrip));
        $uji->call('bukaLengkapi', $mk->id)->assertSee('Sudah terlampir dari sistem lama')->call('simpanLengkapi')->assertHasNoErrors();
        $uji->call('lanjutKeForm4')->assertSet('step', 4);
        $uji->set('step', 6)->assertSee('Akuntansi Biaya')->call('lanjutKeRingkasan')->assertSet('step', 7);
        $this->assertSame(2, $p->lampiranLama()->count());

        // Saving an origin course always answers inside the dialog.
        $uji->call('bukaMkAsal', $p->id)->set('mkAsalKode', '-')->set('mkAsalNama', '-')->set('mkAsalSks', 3)->set('mkAsalNilai', 'B')
            ->call('tambahMkAsalRow')->assertSee('Kolom CPMK asal')
            ->set('mkAsalCpmk', '-')->call('tambahMkAsalRow')->assertSee('kode dan nama MK asal masih');
        // Reopening the dialog goes straight to the unfilled row, without an "Ubah" that would wipe the input.
        $uji->call('closeMkAsalModal')->call('bukaMkAsal', $p->id)->assertSet('editingMkAsalId', $p->mkAsal()->sole()->id)
            ->assertSet('mkAsalKode', '')->assertSet('mkAsalSks', 3)->assertSet('mkAsalPesan', '')->assertDontSee('>Ubah</button>', false)
            ->call('tambahMkAsalRow')->assertSee('Kolom kode MK asal wajib diisi')->set('mkAsalKode', 'AK101')->set('mkAsalNama', 'Akuntansi Dasar')
            ->call('tambahMkAsalRow')->assertSee('Tersimpan: AK101 — Akuntansi Dasar.');
        $this->assertSame('AK101', $p->mkAsal()->sole()->kode_asal);

        // A filled row: the form closes after saving, and reopening edits that row instead of showing a blank form.
        $uji->assertSet('mkAsalFormTerbuka', false)->assertSee('Tambah MK asal lain')->assertDontSee('wire:submit="tambahMkAsalRow"', false);
        $uji->call('closeMkAsalModal')->call('bukaMkAsal', $p->id)->assertSet('mkAsalKode', 'AK101')->assertDontSee('Tambah MK asal lain')
            ->set('mkAsalKode', '4')->set('mkAsalSks', 2)->set('mkAsalNilai', 'A')->call('tambahMkAsalRow')->assertSee('Tersimpan: 4');
        $this->assertSame(['4', 2, 'A'], array_values($p->mkAsal()->sole()->only('kode_asal', 'sks_asal', 'nilai_huruf_asal')));

        // A second row is an explicit choice, and "Ubah" is hidden while the form is open.
        $uji->call('bukaFormMkAsalBaru')->assertSet('mkAsalKode', '')->assertDontSee('>Ubah</button>', false)
            ->set('mkAsalKode', '5')->set('mkAsalNama', 'Etika')->set('mkAsalSks', 2)->set('mkAsalNilai', 'B')->set('mkAsalCpmk', '-')->call('tambahMkAsalRow');
        $this->assertSame(2, $p->mkAsal()->count());
        $uji->call('hapusMkAsalRow', $p->mkAsal()->where('kode_asal', '5')->sole()->id);

        // A scored course cannot be dropped, as its scores would go with it; an unscored one can.
        $asesor = Asesor::create(['user_id' => User::factory()->create()->id, 'is_aktif' => true]);
        $nilai = Penilaian::create(['pengajuan_mk_id' => $p->id, 'asesor_id' => $asesor->id, 'jenis' => 'formal', 'nilai' => 85, 'nilai_akhir' => 85]);
        $uji->set('step', 3)->assertSee('Sudah dinilai, tidak bisa dihapus')->call('toggleMatakuliah', $mk->id);
        $this->assertModelExists($p);
        $this->assertModelExists($nilai);
        $nilai->delete();
        $uji->call('toggleMatakuliah', $mk->id);
        $this->assertModelMissing($p);

        // The files are personal: another student is refused.
        Role::findOrCreate('mahasiswa');
        $mhs->user->assignRole('mahasiswa');
        $lain->user->assignRole('mahasiswa');
        $this->actingAs($lain->user)->get(route('mahasiswa.arsip-lama.file', $transkrip))->assertForbidden();
        $this->actingAs($mhs->user)->get(route('mahasiswa.arsip-lama.file', $transkrip))->assertNotFound();
    }
}
