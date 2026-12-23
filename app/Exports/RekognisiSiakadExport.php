<?php

namespace App\Exports;

use App\Models\Mahasiswa;
use App\Models\PengajuanMk;
use App\Services\PenilaianService;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

/**
 * Recognised courses in the SIAKAD upload layout (Template_MK_RPL): one row
 * per prior course behind each course the pleno marked "Direkognisi". A
 * recognised course without prior-course data still gets one row, with the
 * prior-course columns left blank for the admin to complete.
 */
class RekognisiSiakadExport extends DefaultValueBinder implements FromArray, ShouldAutoSize, WithCustomValueBinder, WithHeadings
{
    /** SKS columns stay numeric; everything else is text so NIM and codes keep their exact form. */
    private const KOLOM_ANGKA = ['D', 'I'];

    public function __construct(
        private int $prodiId,
        private ?int $skemaId,
        private PenilaianService $penilaian,
        private ?int $mahasiswaId = null,
    ) {}

    public function headings(): array
    {
        return [
            'NIM MAHASISWA', 'MK KODE ASAL', 'MK NAMA ASAL', 'MK SKS ASAL', 'MK NILAI HURUF ASAL',
            'MK KODE PNB', 'MK NILAI HURUF PNB', 'NILAI INDEKS DIAKUI', 'MK SKS PNB', 'MK NAMA PNB',
        ];
    }

    public function array(): array
    {
        $mahasiswa = Mahasiswa::where('prodi_id', $this->prodiId)
            ->when($this->skemaId, fn ($q) => $q->where('skema_id', $this->skemaId))
            ->when($this->mahasiswaId, fn ($q) => $q->whereKey($this->mahasiswaId))
            ->whereHas('hasilPleno', fn ($q) => $q->where('status', 'Direkognisi'))
            ->with([
                'hasilPleno' => fn ($q) => $q->where('status', 'Direkognisi'),
                'pendidikanTerakhir',
                'pengajuanMk.matakuliah',
                'pengajuanMk.mkAsal',
                'pengajuanMk.bukti',
                'pengajuanMk.lampiranLama',
                'pengajuanMk.penilaian',
            ])
            ->orderBy('nim')
            ->get();

        $baris = [];

        foreach ($mahasiswa as $mhs) {
            $diakui = $mhs->hasilPleno->keyBy('matakuliah_id');
            $tanpaTranskripKuliah = $mhs->tanpaTranskripKuliah();

            $pengajuan = $mhs->pengajuanMk
                ->filter(fn ($p) => $diakui->has($p->matakuliah_id))
                ->sortBy(fn ($p) => [$p->matakuliah->semester ?? PHP_INT_MAX, $p->matakuliah->id]);

            foreach ($pengajuan as $p) {
                $mk = $p->matakuliah;
                $rata = $this->penilaian->rataRataAsesmen($p)['rata_rata'];
                $konversi = $this->penilaian->hurufAkhir($rata, $diakui[$p->matakuliah_id]->nilai_huruf);
                $daftarAsal = $this->daftarAsal($p, $tanpaTranskripKuliah);

                foreach ($daftarAsal as $asal) {
                    $baris[] = [
                        $mhs->nim,
                        $asal['kode'],
                        $asal['nama'],
                        $asal['sks'],
                        $asal['huruf'],
                        $mk->kode,
                        $konversi['huruf'] ?? null,
                        $konversi ? number_format($konversi['bobot'], 2, '.', '') : null,
                        $mk->sks,
                        $mk->nama,
                    ];
                }
            }
        }

        return $baris;
    }

    /** Legacy attachment labels that are evidence, as named in the export (CV and declarations are not). */
    private const LABEL_LAMPIRAN = [
        'ijazah' => 'IJAZAH',
        'transkrip' => 'TRANSKRIP NILAI',
        'sertifikat_pelatihan' => 'SERTIFIKAT PELATIHAN',
        'sertifikat_kompetensi' => 'SERTIFIKAT KOMPETENSI',
        'pengalaman' => 'PENGALAMAN KERJA',
        'video' => 'PENGALAMAN KERJA',
    ];

    /**
     * The prior-course columns for one recognised course. A transcript the
     * student ticked as evidence, with real prior courses entered (and not a
     * high-school graduate), gives one row per prior course. Otherwise the course
     * was recognised from the other evidence: the code and the grade are the
     * student's own grade from Form 3, and the name lists every kind of evidence used.
     *
     * @return list<array{kode: ?string, nama: ?string, sks: mixed, huruf: ?string}>
     */
    private function daftarAsal(PengajuanMk $p, bool $tanpaTranskripKuliah): array
    {
        $transkrip = $p->mkAsalTranskrip($tanpaTranskripKuliah);

        if ($transkrip->isNotEmpty()) {
            return $transkrip->map(fn ($a) => [
                'kode' => $a->kode_asal, 'nama' => $a->nama_mk_asal, 'sks' => $a->sks_asal, 'huruf' => $a->nilai_huruf_asal,
            ])->values()->all();
        }

        $bukti = collect();
        foreach ($p->bukti as $b) {
            // Legacy placeholders only say "migrated"; the real file is among the legacy attachments.
            if (! Str::startsWith((string) $b->url, 'DATA-LAMA')) {
                $bukti->push([mb_strtoupper(trim($b->jenis_bukti)), trim($b->judul)]);
            }
        }
        foreach ($p->lampiranLama as $l) {
            if (isset(self::LABEL_LAMPIRAN[$l->label])) {
                $bukti->push([self::LABEL_LAMPIRAN[$l->label], trim(pathinfo((string) $l->nama_file, PATHINFO_FILENAME))]);
            }
        }
        if ($bukti->isEmpty() && ($lama = $p->bukti->firstWhere('kategori', 'informal'))) {
            $bukti->push([mb_strtoupper(trim($lama->jenis_bukti)), trim($lama->jenis_bukti)]);
        }

        $huruf = $p->nilai_mandiri_huruf ?: null;

        return [[
            'kode' => $huruf,
            'nama' => $bukti->pluck(0)->filter()->unique()->implode(', ') ?: null,
            'sks' => $p->mkAsal->first()?->sks_asal ?? $p->matakuliah->sks,
            'huruf' => $huruf,
        ]];
    }

    public function bindValue(Cell $cell, $value): bool
    {
        if ($value !== null && $value !== '' && ! in_array($cell->getColumn(), self::KOLOM_ANGKA, true)) {
            $cell->setValueExplicit((string) $value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }
}
