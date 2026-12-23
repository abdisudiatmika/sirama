<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class PengajuanMk extends Model
{
    protected $table = 'pengajuan_mk';

    protected $fillable = [
        'mahasiswa_id',
        'matakuliah_id',
        'nilai_mandiri_angka',
        'nilai_mandiri_huruf',
    ];

    public function mahasiswa(): BelongsTo
    {
        return $this->belongsTo(Mahasiswa::class);
    }

    public function matakuliah(): BelongsTo
    {
        return $this->belongsTo(Matakuliah::class);
    }

    public function bukti(): BelongsToMany
    {
        return $this->belongsToMany(Bukti::class, 'pengajuan_bukti');
    }

    /** Files the student attached to this course in the legacy system. */
    public function lampiranLama(): BelongsToMany
    {
        return $this->belongsToMany(LampiranLama::class, 'pengajuan_lampiran_lama')->withTimestamps();
    }

    /** Has evidence of either kind: registered here, or carried over from the legacy system. */
    public function adaBukti(): bool
    {
        return $this->bukti->isNotEmpty()
            || $this->lampiranLama->contains(fn (LampiranLama $l) => ! in_array($l->label, LampiranLama::BUKAN_BUKTI, true));
    }

    /** An assessor has scored this course; deleting it would delete those scores too. */
    public function sudahDinilai(): bool
    {
        return $this->penilaian->contains(fn (Penilaian $n) => $n->nilai !== null);
    }

    public function selfAssessment(): HasMany
    {
        return $this->hasMany(SelfAssessment::class);
    }

    public function mkAsal(): HasMany
    {
        return $this->hasMany(MkAsal::class);
    }

    public function penilaian(): HasMany
    {
        return $this->hasMany(Penilaian::class);
    }

    public function validasiCpmk(): HasMany
    {
        return $this->hasMany(ValidasiCpmk::class);
    }

    /**
     * True when the student listed a transcript as evidence for this course: an
     * uploaded "Transkrip Nilai" or a legacy attachment labelled transkrip. The
     * legacy migration's placeholders don't say what was attached, so they don't count.
     */
    public function pakaiTranskrip(): bool
    {
        return $this->lampiranLama->contains('label', 'transkrip')
            || $this->bukti->contains(fn (Bukti $b) => ! Str::startsWith((string) $b->url, 'DATA-LAMA')
                && Str::contains(Str::lower((string) $b->jenis_bukti), 'transkrip'));
    }

    /**
     * Whether this course is a formal transfer (Forms 6 and 8): a college transcript is
     * ticked as its evidence. SMA/SMK and D1 graduates have none that counts.
     */
    public function lewatTranskrip(bool $tanpaTranskripKuliah): bool
    {
        return ! $tanpaTranskripKuliah && $this->pakaiTranskrip();
    }

    /**
     * The prior courses that count as a transcript credit transfer (Forms 6 and 8,
     * SIAKAD): only when the transcript was ticked as evidence, the student is not
     * an SMA/SMK or D1 graduate, and the entry names a real course.
     *
     * @return Collection<int, MkAsal>
     */
    public function mkAsalTranskrip(bool $tanpaTranskripKuliah): Collection
    {
        if ($tanpaTranskripKuliah || ! $this->pakaiTranskrip()) {
            return collect();
        }

        return $this->mkAsal->filter(fn (MkAsal $a) => $a->berisi())->values();
    }

    /**
     * Which evidence categories are attached — drives F-ASR-07's conditional
     * scoring form(s) and whether Form 6 (mk_asal) applies (F-MHS-26).
     */
    public function jenisPenilaianTersedia(): array
    {
        $kategori = $this->bukti->pluck('kategori')->unique();
        $jenis = [];

        if ($kategori->contains('formal')) {
            $jenis[] = 'formal';
        }

        if ($kategori->contains('informal')) {
            $jenis[] = 'informal';
        }

        return $jenis;
    }

    /**
     * §6.3 — a matakuliah counts as done for one asesor once every jenis
     * form that applies to it (1 or 2, per jenisPenilaianTersedia) has been
     * saved by that asesor.
     */
    public function selesaiDinilaiOleh(int $asesorId): bool
    {
        $jenisTersedia = $this->jenisPenilaianTersedia();

        if (empty($jenisTersedia)) {
            return false;
        }

        $jenisTersimpan = $this->penilaian->where('asesor_id', $asesorId)->pluck('jenis')->unique();

        return collect($jenisTersedia)->diff($jenisTersimpan)->isEmpty();
    }
}
