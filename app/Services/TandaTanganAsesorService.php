<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Stores a signature image (an assessor's or a student's; both keep it in a
 * `tanda_tangan` column) on the private disk and swaps out the previous one.
 * Shared by every upload and the legacy import, so the rules stay the same.
 */
class TandaTanganAsesorService
{
    public const FOLDER = 'ttd-asesor';

    /** Validation rules for an uploaded signature. */
    public const ATURAN = ['required', 'image', 'mimes:png,jpg,jpeg', 'max:2048'];

    public function simpan(Model $asesor, UploadedFile|string $sumber, string $folder = self::FOLDER): void
    {
        $ext = strtolower($sumber instanceof UploadedFile ? $sumber->extension() : pathinfo($sumber, PATHINFO_EXTENSION));
        $ext = $ext === 'jpeg' ? 'jpg' : $ext;
        $path = $folder.'/'.$asesor->id.'-'.Str::random(12).'.'.$ext;

        $sumber instanceof UploadedFile
            ? Storage::disk('local')->putFileAs($folder, $sumber, basename($path))
            : Storage::disk('local')->put($path, file_get_contents($sumber));

        $lama = $asesor->tanda_tangan;
        $asesor->update(['tanda_tangan' => $path]);

        if ($lama && $lama !== $path) {
            Storage::disk('local')->delete($lama);
        }
    }

    public function hapus(Model $asesor): void
    {
        if ($asesor->tanda_tangan) {
            Storage::disk('local')->delete($asesor->tanda_tangan);
        }
        $asesor->update(['tanda_tangan' => null]);
    }
}
