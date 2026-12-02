<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MkAsal extends Model
{
    protected $table = 'mk_asal';

    protected $fillable = [
        'pengajuan_mk_id',
        'kode_asal',
        'nama_mk_asal',
        'sks_asal',
        'nilai_huruf_asal',
        'cpmk_asal',
    ];

    public function pengajuanMk(): BelongsTo
    {
        return $this->belongsTo(PengajuanMk::class);
    }

    /** True when the prior course has a real code or name, not just "-" or blanks. */
    public function berisi(): bool
    {
        $kosong = fn ($v) => preg_match('/^[\s\-–—.]*$/u', (string) $v) === 1;

        return ! ($kosong($this->kode_asal) && $kosong($this->nama_mk_asal));
    }
}
