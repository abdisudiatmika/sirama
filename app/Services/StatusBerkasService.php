<?php

namespace App\Services;

use App\Models\Mahasiswa;

/**
 * Moves a file along as scores come in (§9): the first saved score turns
 * "diajukan" into "sedang_dinilai", and once every assigned assessor has
 * finished every submitted course it becomes "selesai_dinilai". Shared by the
 * assessor form and the admin's Excel import so both follow the same rule.
 */
class StatusBerkasService
{
    public function perbarui(Mahasiswa $mahasiswa): void
    {
        $mahasiswa->load(['pengajuanMk.bukti', 'pengajuanMk.penilaian', 'penugasanAsesor']);

        if ($mahasiswa->status_berkas === 'diajukan') {
            $mahasiswa->update(['status_berkas' => 'sedang_dinilai']);
        }

        $this->tandaiSelesaiBilaLengkap($mahasiswa);
    }

    /**
     * Moves a file under assessment to "selesai_dinilai" once every assigned
     * assessor has finished every recognisable course. Also needed when nothing
     * was scored but the work shrank, e.g. a course became "wajib kuliah".
     */
    public function tandaiSelesaiBilaLengkap(Mahasiswa $mahasiswa): bool
    {
        if (! in_array($mahasiswa->status_berkas, ['diajukan', 'sedang_dinilai'], true)) {
            return false;
        }

        $mahasiswa->loadMissing(['pengajuanMk.bukti', 'pengajuanMk.penilaian', 'penugasanAsesor']);
        $asesorIds = $mahasiswa->penugasanAsesor->pluck('asesor_id');
        $semuaSelesai = $asesorIds->isNotEmpty() && $asesorIds->every(
            fn ($asesorId) => $mahasiswa->pengajuanDirekognisi()->every(fn ($p) => $p->selesaiDinilaiOleh($asesorId))
        );

        if ($semuaSelesai) {
            $mahasiswa->update(['status_berkas' => 'selesai_dinilai']);
        }

        return $semuaSelesai;
    }
}
