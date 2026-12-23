<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

class Mahasiswa extends Model
{
    protected $table = 'mahasiswa';

    protected $fillable = [
        'user_id',
        'prodi_id',
        'skema_id',
        'nim',
        'tahun_masuk',
        'status_berkas',
        'tanda_tangan',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function prodi(): BelongsTo
    {
        return $this->belongsTo(Prodi::class);
    }

    public function skema(): BelongsTo
    {
        return $this->belongsTo(Skema::class);
    }

    public function penugasanAsesor(): HasMany
    {
        return $this->hasMany(PenugasanAsesor::class)->orderBy('urutan');
    }

    public function biodata(): HasOne
    {
        return $this->hasOne(Biodata::class);
    }

    /** Absolute path of the student's signature image, or null when none is on disk. */
    public function pathTandaTangan(): ?string
    {
        return $this->tanda_tangan && Storage::disk('local')->exists($this->tanda_tangan)
            ? Storage::disk('local')->path($this->tanda_tangan)
            : null;
    }

    public function pendidikanTerakhir(): HasOne
    {
        return $this->hasOne(PendidikanTerakhir::class);
    }

    public function bukti(): HasMany
    {
        return $this->hasMany(Bukti::class);
    }

    public function dokumenCv(): HasOne
    {
        return $this->hasOne(DokumenCv::class);
    }

    public function pernyataan(): HasOne
    {
        return $this->hasOne(Pernyataan::class);
    }

    public function pengajuanMk(): HasMany
    {
        return $this->hasMany(PengajuanMk::class);
    }

    public function hasilPleno(): HasMany
    {
        return $this->hasMany(HasilPleno::class);
    }

    public function lampiranLama(): HasMany
    {
        return $this->hasMany(LampiranLama::class);
    }

    public function pengembalianBerkas(): HasMany
    {
        return $this->hasMany(PengembalianBerkas::class)->latest();
    }

    /** @var Collection<int,int>|false|null memo for idMkDirekognisi() */
    private Collection|false|null $idMkDirekognisiMemo = false;

    /**
     * Course ids the student's scheme lets them have recognised, or null when
     * the student has no scheme (then every submitted course counts).
     */
    public function idMkDirekognisi(): ?Collection
    {
        if ($this->idMkDirekognisiMemo === false) {
            $this->idMkDirekognisiMemo = $this->skema_id
                ? $this->skema()->first()?->matakuliahDirekognisi()->pluck('matakuliah.id')
                : null;
        }

        return $this->idMkDirekognisiMemo;
    }

    /**
     * Submitted courses that count: those the scheme can recognise. A course
     * outside it (submitted before the scheme was narrowed) stays on record but
     * is not assessed, exported or counted towards progress.
     *
     * @return Collection<int, PengajuanMk>
     */
    public function pengajuanDirekognisi(): Collection
    {
        $ids = $this->idMkDirekognisi();

        return $ids === null ? $this->pengajuanMk : $this->pengajuanMk->filter(fn ($p) => $ids->contains($p->matakuliah_id))->values();
    }

    /**
     * True when the last education (Form 1, or set by the admin) is SMA/SMK or D1. The prodi doesn't
     * transfer credits from those, so Forms 6 and 8 stay empty even with a transcript attached.
     */
    public function tanpaTranskripKuliah(): bool
    {
        return in_array($this->pendidikanTerakhir?->jenjangTerakhir(), PendidikanTerakhir::TANPA_TRANSFER, true);
    }

    public function mkDirekognisi(int $matakuliahId): bool
    {
        $ids = $this->idMkDirekognisi();

        return $ids === null || $ids->contains($matakuliahId);
    }
}
