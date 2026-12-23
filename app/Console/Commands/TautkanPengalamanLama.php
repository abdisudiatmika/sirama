<?php

namespace App\Console\Commands;

use App\Models\Mahasiswa;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Links the student's work-experience upload to courses that have no evidence, so
 * Forms 5 and 7 stop printing "-" for them. By default only for courses the student
 * never picked in the old system (they were added later, with the SK), as those could
 * not have been given evidence there. With several uploads, the one the student used
 * for most of their other courses is taken. Existing evidence is never changed.
 */
class TautkanPengalamanLama extends Command
{
    protected $signature = 'sirama:tautkan-pengalaman
        {--dry-run : tampilkan saja, tanpa menyimpan}
        {--termasuk-dipilih : juga MK yang dipilih mahasiswa di sistem lama tetapi tanpa bukti}';

    protected $description = 'Tautkan file pengalaman kerja ke mata kuliah yang belum punya bukti (Form 5 dan 7)';

    public function handle(): int
    {
        ImportSiramaLegacy::daftarkanKoneksiLegacy();

        $dipilih = $this->kodeDipilih();
        $ringkasan = [];
        $total = 0;

        DB::transaction(function () use ($dipilih, &$ringkasan, &$total) {
            Mahasiswa::whereHas('pengajuanMk', fn ($q) => $q->doesntHave('bukti')->doesntHave('lampiranLama'))
                ->with(['user', 'skema.matakuliah', 'lampiranLama', 'pengajuanMk.matakuliah', 'pengajuanMk.bukti', 'pengajuanMk.lampiranLama'])
                ->lazyById(20)
                ->each(function (Mahasiswa $m) use ($dipilih, &$ringkasan, &$total) {
                    $kosong = $m->pengajuanDirekognisi()->filter(fn ($p) => $p->bukti->isEmpty() && $p->lampiranLama->isEmpty());
                    $sasaran = $this->option('termasuk-dipilih')
                        ? $kosong
                        : $kosong->reject(fn ($p) => isset($dipilih[$m->id][$p->matakuliah->kode]));
                    if ($kosong->isEmpty()) {
                        return;
                    }

                    $terpakai = $m->pengajuanMk->flatMap->lampiranLama->countBy('id');
                    $file = $m->lampiranLama->where('label', 'pengalaman')
                        ->sortBy([fn ($a, $b) => $terpakai->get($b->id, 0) <=> $terpakai->get($a->id, 0), fn ($a, $b) => $a->id <=> $b->id])
                        ->first();

                    $jumlah = $file ? $sasaran->count() : 0;
                    if ($jumlah && ! $this->option('dry-run')) {
                        $sasaran->each(fn ($p) => $p->lampiranLama()->syncWithoutDetaching([$file->id]));
                    }
                    $total += $jumlah;
                    $ringkasan[] = [$m->user->name, $jumlah, $kosong->count() - $jumlah, $file->nama_file ?? '(tidak ada file pengalaman)'];
                });
        });

        $this->table(['Mahasiswa', 'MK ditautkan', 'Tetap tanpa bukti', 'File'], $ringkasan);
        $this->info(($this->option('dry-run') ? 'DRY RUN, tidak ada yang disimpan. Akan ditautkan: ' : 'Ditautkan: ')."{$total} MK.");

        return self::SUCCESS;
    }

    /** @return array<int, array<string, true>> our student id => codes of the courses picked in the old system */
    private function kodeDipilih(): array
    {
        $hasil = [];
        DB::connection('sirama_legacy')->table('mata_kuliah_pilihan as mp')
            ->join('mata_kuliah_semester as mks', 'mks.id', '=', 'mp.mata_kuliah_semester_id')
            ->join('mata_kuliah as mk', 'mk.id', '=', 'mks.mata_kuliah_id')
            ->join('mahasiswa as m', 'm.id', '=', 'mp.mahasiswa_id')
            ->get(['m.id', 'm.email', 'mk.kode_mk'])
            ->groupBy('id')
            ->each(function ($baris, $idLama) use (&$hasil) {
                $mahasiswa = ImportSiramaLegacy::cariMahasiswa((int) $idLama, $baris->first()->email);
                if ($mahasiswa) {
                    $hasil[$mahasiswa->id] = array_fill_keys($baris->pluck('kode_mk')->all(), true);
                }
            });

        return $hasil;
    }
}
