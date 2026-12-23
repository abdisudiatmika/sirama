<?php

namespace App\Services\Dokumen;

use App\Models\Mahasiswa;
use App\Models\MkAsal;
use App\Models\PendidikanTerakhir;
use App\Models\PengajuanMk;
use App\Services\RekapitulasiService;
use App\Support\Nilai;
use PhpOffice\PhpWord\Element\Section;
use PhpOffice\PhpWord\SimpleType\Jc;
use PhpOffice\PhpWord\SimpleType\TblWidth;
use PhpOffice\PhpWord\Style\Table;

/**
 * Rekapitulasi Asesmen Perolehan SKS. Rows come from RekapitulasiService so
 * the status matches the recap page. A course counts as recognised here only
 * when the pleno recognised it and it rests on a transcript the student ticked
 * as evidence; its row then shows the PNB SKS (transfer), the transcript's SKS
 * (perolehan) and grade (the student's Form 3 grade when the entry has none). A course without a transcript (recognised from other
 * evidence, not submitted, or MK wajib) is empty throughout.
 */
class Form8Generator extends FormulirWord
{
    private const KOLOM = ['no' => 450, 'kode' => 1150, 'nama' => 2700, 'transfer' => 900, 'perolehan' => 900, 'huruf' => 800, 'status' => 1100, 'keterangan' => 1300];

    private const TEKS = ['size' => 10];

    private const TENGAH = ['alignment' => Jc::CENTER, 'spaceAfter' => 0];

    public function __construct(private RekapitulasiService $rekap) {}

    public function nomor(): int
    {
        return 8;
    }

    protected function isi(Section $section, Mahasiswa $mahasiswa): void
    {
        $data = $this->rekap->untuk($mahasiswa);
        $mahasiswa->loadMissing(['pengajuanMk.mkAsal', 'pengajuanMk.bukti', 'pengajuanMk.lampiranLama']);
        $b = $mahasiswa->biodata;
        $p = $mahasiswa->pendidikanTerakhir;

        $section->addText('FORMULIR REKAPITULASI ASESMEN PEROLEHAN SKS', ['bold' => true, 'size' => 13], ['alignment' => Jc::CENTER, 'spaceAfter' => 240]);

        $identitas = $section->addTable(['layout' => Table::LAYOUT_FIXED, 'width' => self::LEBAR_HALAMAN, 'unit' => TblWidth::TWIP, 'borderSize' => 0, 'borderColor' => 'FFFFFF', 'cellMargin' => 20]);
        foreach ([
            ['Nama Pemohon RPL', $b->nama_lengkap ?? $mahasiswa->user->name],
            ['Alamat', $b?->alamat_rumah],
            ['No HP', $b?->telp_rumah_hp],
            ['e-mail', $b->email ?? $mahasiswa->user->email],
            ['Jenis Pendidikan sebelumnya', $this->jenisPendidikan($p)],
            ['Program Pendidikan sebelumnya', $p ? ($p->jenjangTerakhir() === 'SMA/SMK' || $p->namaPt() === null
                ? $p->nama_sekolah
                : collect([$p->jurusan_prodi, $p->nama_pt])->filter()->implode(', ')) : null],
        ] as [$label, $nilai]) {
            $identitas->addRow();
            $identitas->addCell(3300)->addText($label, [], ['spaceAfter' => 0]);
            $identitas->addCell(self::LEBAR_HALAMAN - 3300)->addText(': '.($nilai ?? ''), [], ['spaceAfter' => 0]);
        }

        $section->addTextBreak();

        // Official catalog order (imported courses have no semester; ids follow the official order).
        $baris = $data['baris']->sortBy([
            fn ($a, $b) => ($a->matakuliah->semester === null) <=> ($b->matakuliah->semester === null),
            fn ($a, $b) => $a->matakuliah->semester <=> $b->matakuliah->semester,
            fn ($a, $b) => $a->matakuliah->id <=> $b->matakuliah->id,
        ])->values();

        $this->tabel($section, $baris, $mahasiswa->tanpaTranskripKuliah());

        $section->addText('* Status diisi dari hasil rapat pleno program studi.', ['italic' => true, 'size' => 9], ['spaceBefore' => 120]);
        $this->blokKoordinator($section, $mahasiswa, 5200);
    }

    private function tabel(Section $section, $baris, bool $tanpaTranskripKuliah): void
    {
        $k = self::KOLOM;
        $abu = ['bgColor' => 'D9D9D9', 'valign' => 'center'];
        $kepala = ['bold' => true, 'size' => 10];

        $tabel = $section->addTable([
            'layout' => Table::LAYOUT_FIXED,
            'width' => self::LEBAR_HALAMAN,
            'unit' => TblWidth::TWIP,
            'borderSize' => 6,
            'borderColor' => '000000',
            'cellMargin' => 50,
        ]);

        $tabel->addRow(null, ['tblHeader' => true]);
        $tabel->addCell($k['no'], $abu + ['vMerge' => 'restart'])->addText('No', $kepala, self::TENGAH);
        $tabel->addCell($k['kode'], $abu + ['vMerge' => 'restart'])->addText('Kode Mata Kuliah', $kepala, self::TENGAH);
        $tabel->addCell($k['nama'], $abu + ['vMerge' => 'restart'])->addText('Nama Mata Kuliah', $kepala, self::TENGAH);
        $tabel->addCell($k['transfer'] + $k['perolehan'], $abu + ['gridSpan' => 2])->addText('Hasil Asesmen', $kepala, self::TENGAH);
        $tabel->addCell($k['huruf'], $abu + ['vMerge' => 'restart'])->addText('Nilai huruf', $kepala, self::TENGAH);
        $status = $tabel->addCell($k['status'], $abu + ['vMerge' => 'restart']);
        $status->addText('Status*', $kepala, self::TENGAH);
        $status->addText('(diisi dari hasil rapat pleno)', ['size' => 8], self::TENGAH);
        $tabel->addCell($k['keterangan'], $abu + ['vMerge' => 'restart'])->addText('Keterangan', $kepala, self::TENGAH);

        $tabel->addRow(null, ['tblHeader' => true]);
        foreach (['no', 'kode', 'nama'] as $kunci) {
            $tabel->addCell($k[$kunci], $abu + ['vMerge' => 'continue']);
        }
        $tabel->addCell($k['transfer'], $abu)->addText('Transfer sks', $kepala, self::TENGAH);
        $tabel->addCell($k['perolehan'], $abu)->addText('Perolehan sks', $kepala, self::TENGAH);
        foreach (['huruf', 'status', 'keterangan'] as $kunci) {
            $tabel->addCell($k[$kunci], $abu + ['vMerge' => 'continue']);
        }

        $total = ['transfer' => 0, 'perolehan' => 0, 'diakui' => 0];

        foreach ($baris as $i => $r) {
            $mk = $r->matakuliah;
            $lewatTranskrip = $this->lewatTranskrip($r, $tanpaTranskripKuliah);
            [$sksAsal, $hurufAsal] = $lewatTranskrip ? $this->isianTranskrip($r->pengajuan) : [null, null];
            // Recognised only when the pleno/SK recognises it AND the student ticked a transcript
            // (not a high-school one); that transcript's SKS and grade are printed here.
            $diakui = $r->status === 'Direkognisi' && $lewatTranskrip;
            // This form is only about transcripts: a course without one (recognised from other
            // evidence, not submitted, or MK wajib) stays empty across the row.
            $status = match (true) {
                $diakui => 'Direkognisi',
                ! $lewatTranskrip => '',
                $r->status === null && $r->pengajuan !== null => '',
                default => 'Tidak Direkognisi',
            };
            // Transfer: the PNB course's SKS, perolehan: the transcript's SKS, both only for a
            // course recognised from a transcript.
            if ($diakui) {
                $total['transfer'] += (int) $mk->sks;
                $total['diakui'] += (int) $mk->sks;
                $total['perolehan'] += (int) $sksAsal;
            }

            $tabel->addRow(null, ['cantSplit' => true]);
            $tabel->addCell($k['no'])->addText((string) ($i + 1), self::TEKS, self::TENGAH);
            $tabel->addCell($k['kode'])->addText($mk->kode, self::TEKS, ['spaceAfter' => 0]);
            $tabel->addCell($k['nama'])->addText($mk->nama, self::TEKS, ['spaceAfter' => 0]);
            $tabel->addCell($k['transfer'])->addText($diakui ? (string) $mk->sks : '', self::TEKS, self::TENGAH);
            $tabel->addCell($k['perolehan'])->addText($diakui ? (string) $sksAsal : '', self::TEKS, self::TENGAH);
            $tabel->addCell($k['huruf'])->addText($diakui ? strtoupper((string) $hurufAsal) : '', self::TEKS, self::TENGAH);
            $tabel->addCell($k['status'])->addText($status, self::TEKS, self::TENGAH);
            $tabel->addCell($k['keterangan'])->addText($lewatTranskrip ? $this->keterangan($r, $sksAsal, $hurufAsal) : '', ['size' => 8], ['spaceAfter' => 0]);
        }

        $tebal = ['bold' => true, 'size' => 10];
        $tabel->addRow();
        $tabel->addCell($k['no'] + $k['kode'] + $k['nama'], ['gridSpan' => 3])->addText('Jumlah SKS', $tebal, ['alignment' => Jc::END, 'spaceAfter' => 0]);
        $tabel->addCell($k['transfer'])->addText((string) $total['transfer'], $tebal, self::TENGAH);
        $tabel->addCell($k['perolehan'])->addText((string) $total['perolehan'], $tebal, self::TENGAH);
        $tabel->addCell($k['huruf'] + $k['status'] + $k['keterangan'], ['gridSpan' => 3])->addText('SKS diakui: '.$total['diakui'].' SKS', $tebal, ['spaceAfter' => 0]);
    }

    /** From Form 1: the level the student chose (or inferred for older data). */
    private function jenisPendidikan(?PendidikanTerakhir $p): ?string
    {
        return $p?->jenjangTerakhir();
    }

    /** Submitted with a college transcript ticked as evidence, for a course the scheme can recognise. */
    private function lewatTranskrip(object $r, bool $tanpaTranskripKuliah): bool
    {
        return $r->direkognisi && (bool) $r->pengajuan?->lewatTranskrip($tanpaTranskripKuliah);
    }

    /**
     * SKS and grade on the student's transcript for this course. Only these two are printed
     * here, so an entry whose course name is still "-" counts too; one with a real name is
     * preferred. A missing grade is the one the student gave on Form 3, which is the
     * transcript's grade for these courses; a missing SKS stays empty.
     *
     * @return array{0: ?int, 1: ?string}
     */
    private function isianTranskrip(PengajuanMk $p): array
    {
        $isian = $p->mkAsal
            ->sortByDesc(fn (MkAsal $a) => [filled($a->sks_asal) && filled($a->nilai_huruf_asal), $a->berisi()])
            ->first();

        return [$isian?->sks_asal, $isian?->nilai_huruf_asal ?: ($p->nilai_mandiri_huruf ?: null)];
    }

    private function keterangan(object $r, ?int $sksAsal, ?string $hurufAsal): string
    {
        if ($r->status === 'Direkognisi' && (! $sksAsal || ! $hurufAsal)) {
            return implode(' & ', array_filter([$sksAsal ? null : 'SKS', $hurufAsal ? null : 'nilai'])).' transkrip belum diisi';
        }

        if ($r->status || $r->rata_rata === null) {
            return $r->rata_rata === null ? 'Belum dinilai asesor' : '';
        }

        return 'Usulan: '.$r->usulan.' ('.Nilai::format($r->rata_rata)."; {$r->jumlah_penilai}/{$r->total_asesor} asesor)";
    }
}
