<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Prodi extends Model
{
    protected $table = 'prodi';

    protected $fillable = [
        'kode',
        'nama',
        'jenjang',
        'is_aktif',
        'koprodi_nama',
        'koprodi_nip',
        'koprodi_ttd',
        'jurusan_nama',
        'kajur_nama',
        'kajur_nip',
        'kajur_ttd',
    ];

    /** Signers kept per prodi: 'koprodi' signs Form 6–8, 'kajur' Form 9–10. */
    public const PENANDATANGAN = ['koprodi', 'kajur'];

    /** Absolute path of a signer's signature image, or null when none is on disk. */
    public function pathTtd(string $jenis): ?string
    {
        $path = in_array($jenis, self::PENANDATANGAN, true) ? $this->{$jenis.'_ttd'} : null;

        return $path && Storage::disk('local')->exists($path) ? Storage::disk('local')->path($path) : null;
    }

    /** The signature as a data URI, for the PDF recap (dompdf reads no private files). */
    public function ttdDataUri(string $jenis): ?string
    {
        $path = $this->pathTtd($jenis);

        return $path ? 'data:'.(mime_content_type($path) ?: 'image/png').';base64,'.base64_encode(file_get_contents($path)) : null;
    }

    protected function casts(): array
    {
        return [
            'is_aktif' => 'boolean',
        ];
    }

    public function admins(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'admin_prodi_prodi');
    }

    public function matakuliah(): HasMany
    {
        return $this->hasMany(Matakuliah::class);
    }

    public function skema(): HasMany
    {
        return $this->hasMany(Skema::class);
    }

    public function mahasiswa(): HasMany
    {
        return $this->hasMany(Mahasiswa::class);
    }
}
