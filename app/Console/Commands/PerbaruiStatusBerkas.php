<?php

namespace App\Console\Commands;

use App\Models\Mahasiswa;
use App\Services\StatusBerkasService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Marks files "selesai_dinilai" whose assessment is already complete but whose status was never recalculated. */
class PerbaruiStatusBerkas extends Command
{
    protected $signature = 'sirama:perbarui-status-berkas {--dry-run : tampilkan saja, tanpa menyimpan}';

    protected $description = 'Tandai Selesai Dinilai untuk berkas yang semua asesornya sudah selesai menilai';

    public function handle(StatusBerkasService $status): int
    {
        DB::beginTransaction();
        $diubah = Mahasiswa::with('user')->whereIn('status_berkas', ['diajukan', 'sedang_dinilai'])->orderBy('nim')->get()
            ->filter(fn ($m) => $status->tandaiSelesaiBilaLengkap($m));

        foreach ($diubah as $m) {
            $this->line("  + {$m->nim} {$m->user->name}");
        }

        if ($this->option('dry-run')) {
            DB::rollBack();
            $this->warn("DRY RUN — {$diubah->count()} berkas akan menjadi Selesai Dinilai.");
        } else {
            DB::commit();
            $this->info("{$diubah->count()} berkas ditandai Selesai Dinilai.");
        }

        return self::SUCCESS;
    }
}
