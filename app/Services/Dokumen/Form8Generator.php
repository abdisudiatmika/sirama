<?php

namespace App\Services\Dokumen;

use App\Models\Mahasiswa;
use App\Models\MkAsal;
use App\Models\PendidikanTerakhir;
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
 * (perolehan) and grade. A course without a transcript (recognised from other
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

        $this->tabel($section, $baris, $mahasiswa->lulusanSmaSmk());

        $section->addText('* Status diisi dari hasil rapat pleno program studi.', ['italic' => true, 'size' => 9], ['spaceBefore' => 120]);
        $this->blokKoordinator($section, $mahasiswa, 5200);
    }

    private function tabel(Section $section, $baris, bool $lulusanSmaSmk): void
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
            $transkrip = $this->transkrip($r, $lulusanSmaSmk);
            // Recognised only when the pleno/SK recognises it AND the student ticked a transcript
            // (not a high-school one) and entered its SKS and grade; those are printed here.
            $diakui = $r->status === 'Direkognisi' && $transkrip !== null;
            // This form is only about transcripts: a course without one (recognised from other
            // evidence, not submitted, or MK wajib) stays empty across the row.
            $status = match (true) {
                $diakui => 'Direkognisi',
                ! $this->lewatTranskrip($r, $lulusanSmaSmk) => '',
                $r->status === null && $r->pengajuan !== null => '',
                default => 'Tidak Direkognisi',
            };
            // Transfer: the PNB course's SKS, perolehan: the transcript's SKS, both only for a
            // course recognised from a transcript.
            if ($diakui) {
                $total['transfer'] += (int) $mk->sks;
                $total['diakui'] += (int) $mk->sks;
                $total['perolehan'] += (int) $transkrip->sks_asal;
            }

            $tabel->addRow(null, ['cantSplit' => true]);
            $tabel->addCell($k['no'])->addText((string) ($i + 1), self::TEKS, self::TENGAH);
            $tabel->addCell($k['kode'])->addText($mk->kode, self::TEKS, ['spaceAfter' => 0]);
            $tabel->addCell($k['nama'])->addText($mk->nama, self::TEKS, ['spaceAfter' => 0]);
            $tabel->addCell($k['transfer'])->addText($diakui ? (string) $mk->sks : '', self::TEKS, self::TENGAH);
            $tabel->addCell($k['perolehan'])->addText($diakui ? (string) $transkrip->sks_asal : '', self::TEKS, self::TENGAH);
            $tabel->addCell($k['huruf'])->addText($diakui ? strtoupper((string) $transkrip->nilai_huruf_asal) : '', self::TEKS, self::TENGAH);
            $tabel->addCell($k['status'])->addText($status, self::TEKS, self::TENGAH);
            $tabel->addCell($k['keterangan'])->addText($this->keterangan($r, $transkrip, $lulusanSmaSmk), ['size' => 8], ['spaceAfter' => 0]);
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
    private function lewatTranskrip(object $r, bool $lulusanSmaSmk): bool
    {
        return $r->direkognisi && ! $lulusanSmaSmk && (bool) $r->pengajuan?->pakaiTranskrip();
    }

    /**
     * The student's transcript entry for this course (SKS and grade both filled), if any.
     * Only those two are printed here, so an entry whose course name is still "-" counts
     * too; one with a real name is preferred.
     */
    private function transkrip(object $r, bool $lulusanSmaSmk): ?MkAsal
    {
        if (! $this->lewatTranskrip($r, $lulusanSmaSmk)) {
            return null;
        }

        return $r->pengajuan->mkAsal
            ->filter(fn (MkAsal $a) => filled($a->sks_asal) && filled($a->nilai_huruf_asal))
            ->sortByDesc(fn (MkAsal $a) => $a->berisi())
            ->first();
    }

    private function keterangan(object $r, ?MkAsal $transkrip, bool $lulusanSmaSmk): string
    {
        // No transcript behind this course: the whole row stays empty.
        if (! $this->lewatTranskrip($r, $lulusanSmaSmk)) {
            return '';
        }

        if ($r->status === 'Direkognisi' && ! $transkrip) {
            return 'SKS & nilai transkrip belum diisi';
        }

        if ($r->status || $r->rata_rata === null) {
            return $r->rata_rata === null ? 'Belum dinilai asesor' : '';
        }

        return 'Usulan: '.$r->usulan.' ('.Nilai::format($r->rata_rata)."; {$r->jumlah_penilai}/{$r->total_asesor} asesor)";
    }
}
