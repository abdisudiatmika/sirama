<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PendidikanTerakhir extends Model
{
    protected $table = 'pendidikan_terakhir';

    protected $fillable = [
        'mahasiswa_id',
        'nama_sekolah',
        'alamat_sekolah',
        'tahun_lulus_sekolah',
        'nama_pt',
        'jurusan_prodi',
        'program',
        'tahun_lulus_pt',
        'jenjang',
    ];

    /** Highest previous education levels a student can choose. */
    public const JENJANG = ['SMA/SMK', 'D1', 'D2', 'D3', 'D4', 'S1', 'S2'];

    /** Levels whose transcript is not used for credit transfer (Forms 6 and 8). */
    public const TANPA_TRANSFER = ['SMA/SMK', 'D1'];

    /**
     * The level printed on the forms: the explicit choice, else the college
     * programme, else D3 when only a college is named, else SMA/SMK.
     */
    public function jenjangTerakhir(): string
    {
        return $this->jenjang ?: ($this->program ?: ($this->namaPt() !== null ? 'D3' : 'SMA/SMK'));
    }

    /** The college name, or null when there is none: high-school graduates typed "-" or "0" in the old system. */
    public function namaPt(): ?string
    {
        $nama = trim((string) $this->nama_pt);

        return preg_match('/^[\s\-–—.0]*$/u', $nama) ? null : $nama;
    }

    /** "D3 Politeknik Negeri Bali" or "SMA/SMK SMAN 1 Tabanan": level plus the institution. */
    public function labelJenjang(): string
    {
        $jenjang = $this->jenjangTerakhir();
        $institusi = $jenjang === 'SMA/SMK' ? $this->nama_sekolah : ($this->namaPt() ?? $this->nama_sekolah);

        // Some students typed only the kind of school as its name; don't print it twice.
        if ($jenjang === 'SMA/SMK' && preg_match('/^\s*(SMA|SMK|SMA\s*\/\s*SMK)\s*$/i', (string) $institusi)) {
            return $jenjang;
        }

        return trim($jenjang.' '.$institusi);
    }

    public function mahasiswa(): BelongsTo
    {
        return $this->belongsTo(Mahasiswa::class);
    }
}
