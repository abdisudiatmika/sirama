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

    /**
     * The level printed on the forms: the explicit choice, else the college
     * programme, else D3 when only a college is named, else SMA/SMK.
     */
    public function jenjangTerakhir(): string
    {
        return $this->jenjang ?: ($this->program ?: (filled($this->nama_pt) ? 'D3' : 'SMA/SMK'));
    }

    /** "D3 Politeknik Negeri Bali" or "SMA/SMK SMAN 1 Tabanan": level plus the institution. */
    public function labelJenjang(): string
    {
        $jenjang = $this->jenjangTerakhir();
        $institusi = $jenjang === 'SMA/SMK' || blank($this->nama_pt) ? $this->nama_sekolah : $this->nama_pt;

        return trim($jenjang.' '.$institusi);
    }

    public function mahasiswa(): BelongsTo
    {
        return $this->belongsTo(Mahasiswa::class);
    }
}
