<?php

namespace App\Console\Commands;

use App\Models\Mahasiswa;
use App\Models\MkAsal;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Fills the transcript SKS and grade (Form 8) for courses whose student ticked a
 * transcript but has no complete prior-course entry here. The old system kept both on
 * the picked course (mata_kuliah_pilihan) even when no prior course was typed in, which
 * sirama:import-mk-asal skips. Only blanks are filled and nothing is overwritten, so it
 * is safe to re-run; the prior course's code and name stay "-" for the admin to complete.
 */
class LengkapiTranskripLegacy extends Command
{
    protected $signature = 'sirama:lengkapi-transkrip {--dry-run : hitung saja, tanpa menyimpan}';

    protected $description = 'Lengkapi SKS dan nilai transkrip yang kosong (Form 8) dari database sirama lama';

    public function handle(): int
    {
        ImportSiramaLegacy::daftarkanKoneksiLegacy();

        $pilihan = DB::connection('sirama_legacy')->table('mata_kuliah_pilihan as mp')
            ->join('mata_kuliah_semester as mks', 'mks.id', '=', 'mp.mata_kuliah_semester_id')
            ->join('mata_kuliah as mk', 'mk.id', '=', 'mks.mata_kuliah_id')
            ->join('mahasiswa as m', 'm.id', '=', 'mp.mahasiswa_id')
            ->orderBy('mp.id')
            ->get(['m.id as mahasiswa_id', 'm.email', 'mk.kode_mk', 'mp.sks', 'mp.nilai_huruf'])
            ->groupBy('mahasiswa_id');

        $hurufSah = array_column(config('rpl.konversi_huruf'), 'huruf');
        $ringkasan = [];

        DB::transaction(function () use ($pilihan, $hurufSah, &$ringkasan) {
            foreach ($pilihan as $idLama => $baris) {
                $mahasiswa = ImportSiramaLegacy::cariMahasiswa((int) $idLama, $baris->first()->email);
                if (! $mahasiswa) {
                    continue;
                }

                $jumlah = $this->lengkapi($mahasiswa, $baris->keyBy('kode_mk'), $hurufSah);
                if ($jumlah > 0) {
                    $ringkasan[] = [$mahasiswa->user->name, $jumlah];
                }
            }
        });

        $this->table(['Mahasiswa', 'MK dilengkapi'], $ringkasan);
        $this->info(($this->option('dry-run') ? 'DRY RUN, tidak ada yang disimpan. Akan dilengkapi: ' : 'Dilengkapi: ')
            .array_sum(array_column($ringkasan, 1)).' MK, '.count($ringkasan).' mahasiswa.');

        return self::SUCCESS;
    }

    private function lengkapi(Mahasiswa $mahasiswa, $pilihan, array $hurufSah): int
    {
        $mahasiswa->load(['user', 'pendidikanTerakhir', 'pengajuanMk.matakuliah', 'pengajuanMk.bukti', 'pengajuanMk.lampiranLama', 'pengajuanMk.mkAsal']);
        $jumlah = 0;

        foreach ($mahasiswa->pengajuanMk as $p) {
            $lama = $pilihan->get($p->matakuliah->kode);
            if (! $lama || ! $p->lewatTranskrip($mahasiswa->tanpaTranskripKuliah())
                || $p->mkAsal->contains(fn (MkAsal $a) => filled($a->sks_asal) && filled($a->nilai_huruf_asal))) {
                continue;
            }

            $huruf = strtoupper(trim((string) $lama->nilai_huruf));
            $huruf = in_array($huruf, $hurufSah, true) ? $huruf : null;
            $sks = (int) $lama->sks > 0 ? (int) $lama->sks : null;

            $isian = $p->mkAsal->first() ?? new MkAsal(['pengajuan_mk_id' => $p->id, 'kode_asal' => '-', 'nama_mk_asal' => '-', 'cpmk_asal' => '-']);
            $isian->sks_asal ??= $sks;
            $isian->nilai_huruf_asal ??= $huruf;

            if (! $isian->isDirty(['sks_asal', 'nilai_huruf_asal'])) {
                continue;
            }
            if (! $this->option('dry-run')) {
                $isian->save();
            }
            $jumlah++;
        }

        return $jumlah;
    }
}
