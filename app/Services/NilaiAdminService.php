<?php

namespace App\Services;

use App\Models\Mahasiswa;
use App\Models\PengajuanMk;
use App\Models\Penilaian;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Lets the admin enter assessor scores from Excel, either for one student
 * (from the student panel) or for many at once (the Input Nilai menu).
 *
 * Each value becomes that assessor's final score for the course (nilai and
 * nilai_akhir alike, as the SK import does), so the recap average is simply
 * the average of the three assessor columns. A blank cell leaves the current
 * score untouched, a file with any bad row saves nothing, and rows written
 * this way are marked with diinput_oleh.
 */
class NilaiAdminService
{
    /** Per-student template: identity block on top, table header marked by this cell in column B. */
    private const PENANDA_TABEL = 'Kode MK';

    private const KOLOM_ASESOR = ['E' => 1, 'F' => 2, 'G' => 3];

    /** Bulk template: NIM in B, course code in D, assessor scores in F–H, assessor names in I–K. */
    private const KOLOM_ASESOR_MASSAL = ['F' => 1, 'G' => 2, 'H' => 3];

    /** Bulk template, right of the assessor names: completeness of the notes in L, then four note columns per assessor. */
    private const KOLOM_STATUS_CATATAN = 'L';

    /** column => [assessor slot, jenis, field]; formal notes go to Form 6, informal ones to Form 7 */
    private const KOLOM_CATATAN_MASSAL = [
        'M' => [1, 'formal', 'catatan_kesenjangan'], 'N' => [1, 'formal', 'catatan_reviewer'],
        'O' => [1, 'informal', 'catatan_kesenjangan'], 'P' => [1, 'informal', 'catatan_reviewer'],
        'Q' => [2, 'formal', 'catatan_kesenjangan'], 'R' => [2, 'formal', 'catatan_reviewer'],
        'S' => [2, 'informal', 'catatan_kesenjangan'], 'T' => [2, 'informal', 'catatan_reviewer'],
        'U' => [3, 'formal', 'catatan_kesenjangan'], 'V' => [3, 'formal', 'catatan_reviewer'],
        'W' => [3, 'informal', 'catatan_kesenjangan'], 'X' => [3, 'informal', 'catatan_reviewer'],
    ];

    private const JUDUL_CATATAN = ['catatan_kesenjangan' => 'Kesenjangan', 'catatan_reviewer' => 'Catatan'];

    private const RELASI = ['user', 'skema', 'pengajuanMk.matakuliah', 'pengajuanMk.mkAsal', 'pengajuanMk.bukti', 'pengajuanMk.lampiranLama', 'pengajuanMk.penilaian', 'pendidikanTerakhir', 'penugasanAsesor.asesor.user'];

    public function __construct(private StatusBerkasService $statusBerkas) {}

    // ---------------------------------------------------------------- per mahasiswa

    /** Submitted courses in catalog order, with each assessor's current final score keyed by assessor slot. */
    public function baris(Mahasiswa $mahasiswa): Collection
    {
        $mahasiswa->loadMissing(self::RELASI);

        return $this->urutkan($mahasiswa->pengajuanDirekognisi())->map(fn (PengajuanMk $p) => (object) [
            'pengajuan' => $p,
            'nilai' => collect([1, 2, 3])->mapWithKeys(fn ($urutan) => [$urutan => $this->nilaiAsesor($mahasiswa, $p, $urutan)]),
        ]);
    }

    public function template(Mahasiswa $mahasiswa): Spreadsheet
    {
        $mahasiswa->loadMissing(self::RELASI);
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle('Nilai');

        $sheet->setCellValue('A1', 'TEMPLATE NILAI ASESOR — SIRAMA');
        $sheet->setCellValue('A2', 'NIM');
        $sheet->setCellValueExplicit('B2', $mahasiswa->nim, DataType::TYPE_STRING);
        $sheet->setCellValue('A3', 'Nama');
        $sheet->setCellValue('B3', $mahasiswa->user->name);
        $sheet->setCellValue('A4', 'Skema');
        $sheet->setCellValue('B4', $mahasiswa->skema?->nama ?? '-');
        $sheet->setCellValue('A5', 'Isi nilai 0–100 (boleh dua desimal) pada kolom asesor. Sel kosong tidak mengubah nilai yang sudah ada. Jangan mengubah NIM dan Kode MK.');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $sheet->getStyle('A2:A4')->getFont()->setBold(true);
        $sheet->getStyle('A5')->getFont()->setItalic(true)->getColor()->setRGB('64748B');

        $kepala = ['No', self::PENANDA_TABEL, 'Nama MK', 'SKS'];
        foreach (self::KOLOM_ASESOR as $urutan) {
            $penugasan = $mahasiswa->penugasanAsesor->firstWhere('urutan', $urutan);
            $kepala[] = "Asesor {$urutan}".($penugasan ? ' — '.$penugasan->asesor->user->name : ' (belum ditugaskan)');
        }
        $sheet->fromArray($kepala, null, 'A7');
        $this->gayaKepala($sheet, 'A7:G7');

        $baris = $this->baris($mahasiswa);
        foreach ($baris as $i => $b) {
            $r = 8 + $i;
            $sheet->setCellValue("A{$r}", $i + 1);
            $sheet->setCellValueExplicit("B{$r}", $b->pengajuan->matakuliah->kode, DataType::TYPE_STRING);
            $sheet->setCellValue("C{$r}", $b->pengajuan->matakuliah->nama);
            $sheet->setCellValue("D{$r}", (int) $b->pengajuan->matakuliah->sks);
            foreach (self::KOLOM_ASESOR as $kolom => $urutan) {
                $this->isiNilai($sheet, "{$kolom}{$r}", $b->nilai[$urutan], (bool) $mahasiswa->penugasanAsesor->firstWhere('urutan', $urutan));
            }
        }

        $akhir = 7 + max(1, $baris->count());
        $this->gayaTabel($sheet, "A7:G{$akhir}", "E8:G{$akhir}");
        $this->lebarKolom($sheet, ['A' => 5, 'B' => 14, 'C' => 42, 'D' => 6, 'E' => 26, 'F' => 26, 'G' => 26]);
        $sheet->freezePane('A8');

        return $book;
    }

    public function namaFile(Mahasiswa $mahasiswa): string
    {
        return 'Nilai-Asesor-'.str($mahasiswa->user->name)->slug().'-'.$mahasiswa->nim.'.xlsx';
    }

    /**
     * Reads a filled per-student template and saves it straight away.
     *
     * @return array{tersimpan: int, berubah: int, galat: list<string>}
     */
    public function impor(Mahasiswa $mahasiswa, string $path, int $userId): array
    {
        $mahasiswa->loadMissing(self::RELASI);

        $sheet = $this->buka($path);
        if (is_string($sheet)) {
            return $this->gagal($sheet);
        }

        $nimFile = trim((string) $sheet->getCell('B2')->getValue());
        if ($nimFile !== $mahasiswa->nim) {
            return $this->gagal("Template ini untuk NIM {$nimFile}, bukan {$mahasiswa->nim}. Unduh template dari panel mahasiswa yang benar.");
        }

        $mulai = $this->barisKepala($sheet, ['B' => self::PENANDA_TABEL]);
        if (! $mulai) {
            return $this->gagal('Kolom "Kode MK" tidak ditemukan. Gunakan template yang diunduh dari sistem.');
        }

        $pengajuan = $mahasiswa->pengajuanDirekognisi()->keyBy(fn ($p) => $p->matakuliah->kode);
        $galat = [];
        $rencana = [];

        for ($r = $mulai; $r <= $sheet->getHighestRow(); $r++) {
            $kode = trim((string) $sheet->getCell("B{$r}")->getValue());
            if ($kode === '') {
                continue;
            }
            $p = $pengajuan->get($kode);
            if (! $p) {
                $galat[] = "Baris {$r}: kode MK {$kode} ".$this->alasanDitolak($mahasiswa, $kode).'.';

                continue;
            }
            $this->bacaBaris($sheet, $r, self::KOLOM_ASESOR, $mahasiswa, $p, "Baris {$r} ({$kode})", $rencana, $galat);
        }

        if ($galat) {
            return $this->gagal($galat);
        }

        return ['tersimpan' => count($rencana), 'berubah' => $this->simpanRencana($rencana, $userId), 'galat' => []];
    }

    // ---------------------------------------------------------------- massal

    /** Students of a prodi that have submitted courses, narrowed by the menu's filters. */
    public function mahasiswaMassal(int $prodiId, ?int $skemaId = null, ?int $angkatan = null, ?string $status = null): Collection
    {
        return Mahasiswa::where('prodi_id', $prodiId)
            ->when($skemaId, fn ($q) => $q->where('skema_id', $skemaId))
            ->when($angkatan, fn ($q) => $q->where('tahun_masuk', $angkatan))
            ->when($status, fn ($q) => $q->where('status_berkas', $status))
            ->whereHas('pengajuanMk')
            ->orderBy('nim')
            ->get();
    }

    /** One row per student × submitted course; scores already in the system are filled in. */
    public function templateMassal(Collection $mahasiswa, string $keterangan): Spreadsheet
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle('Nilai');

        $sheet->setCellValue('A1', 'TEMPLATE NILAI ASESOR (MASSAL) — SIRAMA');
        $sheet->setCellValue('A2', $keterangan);
        $sheet->setCellValue('A3', 'Isi nilai 0–100 (boleh dua desimal) pada kolom Asesor 1–3. Isi Kesenjangan dan Catatan sesuai asesornya: Formal untuk Form 6, Informal untuk Form 7. Filter kolom Status Catatan untuk melihat yang masih kosong (sel kuning); sel abu-abu tidak diisi. Sel kosong tidak mengubah isi yang sudah ada. Jangan mengubah NIM dan Kode MK; baris boleh difilter, diurutkan, atau dihapus.');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $sheet->getStyle('A3')->getFont()->setItalic(true)->getColor()->setRGB('64748B');

        $sheet->fromArray(['No', 'NIM', 'Nama Mahasiswa', 'Kode MK', 'Nama MK', 'Asesor 1', 'Asesor 2', 'Asesor 3', 'Nama Asesor 1', 'Nama Asesor 2', 'Nama Asesor 3', 'Status Catatan'], null, 'A5');
        foreach (self::KOLOM_CATATAN_MASSAL as $kolom => $k) {
            $sheet->setCellValue("{$kolom}5", $this->judulCatatan(...$k));
        }
        $this->gayaKepala($sheet, 'A5:X5');

        $r = 6;
        foreach ($this->bertahap($mahasiswa) as $m) {
            $nama = collect([1, 2, 3])->map(fn ($u) => $m->penugasanAsesor->firstWhere('urutan', $u)?->asesor->user->name ?? '(belum ditugaskan)');
            foreach ($this->urutkan($m->pengajuanDirekognisi()) as $p) {
                $sheet->setCellValue("A{$r}", $r - 5);
                $sheet->setCellValueExplicit("B{$r}", $m->nim, DataType::TYPE_STRING);
                $sheet->setCellValue("C{$r}", $m->user->name);
                $sheet->setCellValueExplicit("D{$r}", $p->matakuliah->kode, DataType::TYPE_STRING);
                $sheet->setCellValue("E{$r}", $p->matakuliah->nama);
                foreach (self::KOLOM_ASESOR_MASSAL as $kolom => $urutan) {
                    $this->isiNilai($sheet, "{$kolom}{$r}", $this->nilaiAsesor($m, $p, $urutan), (bool) $m->penugasanAsesor->firstWhere('urutan', $urutan));
                }
                $sheet->fromArray($nama->all(), null, "I{$r}");
                $this->isiCatatan($sheet, $r, $m, $p);
                $r++;
            }
        }

        $akhir = max(6, $r - 1);
        $this->gayaTabel($sheet, "A5:X{$akhir}", "F6:H{$akhir}");
        $sheet->getStyle("M6:X{$akhir}")->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
        $sheet->getStyle("I6:K{$akhir}")->getFont()->getColor()->setRGB('64748B');
        $this->lebarKolom($sheet, ['A' => 6, 'B' => 16, 'C' => 30, 'D' => 13, 'E' => 36, 'F' => 10, 'G' => 10, 'H' => 10, 'I' => 30, 'J' => 30, 'K' => 30, 'L' => 34] + array_fill_keys(array_keys(self::KOLOM_CATATAN_MASSAL), 34));
        $sheet->setAutoFilter("A5:X{$akhir}");
        $sheet->freezePane('F6');

        return $book;
    }

    /**
     * Checks a filled bulk template without saving anything.
     *
     * @return array{rencana: list<array{0: PengajuanMk, 1: int, 2: float, 3: Mahasiswa}>, catatan: list<array{0: PengajuanMk, 1: int, 2: string, 3: string, 4: string, 5: Mahasiswa}>, galat: list<string>, ringkasan: array{nilai: int, berubah: int, catatan: int, mahasiswa: list<array{nim: string, nama: string, berubah: int, catatan: int}>}}
     */
    public function periksaMassal(int $prodiId, string $path): array
    {
        // A whole prodi is thousands of rows; the default limit is too small to read that back.
        @set_time_limit(300);
        ini_set('memory_limit', '512M');
        $kosong = ['rencana' => [], 'catatan' => [], 'galat' => [], 'ringkasan' => ['nilai' => 0, 'berubah' => 0, 'catatan' => 0, 'mahasiswa' => []]];

        $sheet = $this->buka($path);
        if (is_string($sheet)) {
            return ['galat' => [$sheet]] + $kosong;
        }
        $mulai = $this->barisKepala($sheet, ['B' => 'NIM', 'D' => 'Kode MK']);
        if (! $mulai) {
            return ['galat' => ['Kolom "NIM" dan "Kode MK" tidak ditemukan. Gunakan template massal yang diunduh dari menu Input Nilai.']] + $kosong;
        }

        // Templates downloaded before the note columns existed simply have none of these headers.
        $kolomCatatan = array_filter(
            self::KOLOM_CATATAN_MASSAL,
            fn (array $k, string $kolom) => trim((string) $sheet->getCell($kolom.($mulai - 1))->getValue()) === $this->judulCatatan(...$k),
            ARRAY_FILTER_USE_BOTH,
        );

        $barisPerNim = [];
        for ($r = $mulai; $r <= $sheet->getHighestRow(); $r++) {
            $nim = trim((string) $sheet->getCell("B{$r}")->getValue());
            $kode = trim((string) $sheet->getCell("D{$r}")->getValue());
            if ($nim !== '' || $kode !== '') {
                $barisPerNim[$nim][$r] = $kode;
            }
        }
        $mahasiswa = Mahasiswa::where('prodi_id', $prodiId)->whereIn('nim', array_map('strval', array_keys($barisPerNim)))->orderBy('nim')->get();

        $galatPerBaris = [];
        foreach (array_diff_key($barisPerNim, $mahasiswa->keyBy('nim')->all()) as $nim => $baris) {
            foreach (array_keys($baris) as $r) {
                $galatPerBaris[$r] = ["Baris {$r}: NIM {$nim} tidak ditemukan di prodi ini."];
            }
        }

        $rencana = [];
        $catatan = [];
        $terbaca = 0;
        foreach ($this->bertahap($mahasiswa) as $m) {
            $rencanaMhs = [];
            foreach ($barisPerNim[$m->nim] as $r => $kode) {
                $kode = (string) $kode;
                $galatPerBaris[$r] = [];
                $p = $m->pengajuanDirekognisi()->first(fn ($x) => $x->matakuliah->kode === $kode);
                if (! $p) {
                    $galatPerBaris[$r][] = "Baris {$r}: kode MK {$kode} ".$this->alasanDitolak($m, $kode)." ({$m->user->name}).";

                    continue;
                }
                $label = "Baris {$r} ({$m->nim}, {$kode})";
                $this->bacaBaris($sheet, $r, self::KOLOM_ASESOR_MASSAL, $m, $p, $label, $rencanaMhs, $galatPerBaris[$r]);
                $this->bacaCatatan($sheet, $r, $kolomCatatan, $m, $p, $label, $rencanaMhs, $catatan, $galatPerBaris[$r]);
            }
            $terbaca += count($rencanaMhs);
            // The template arrives prefilled, so a cell still equal to the stored final score was not edited. Leaving it
            // out keeps a notes-only upload from overwriting separate formal/informal scores with their average.
            array_push($rencana, ...array_filter($rencanaMhs, fn ($x) => ! $this->samaDenganNilaiAkhir($x[0], $x[1], $x[2])));
        }
        ksort($galatPerBaris);
        $galat = array_merge(...array_values($galatPerBaris));

        $perMahasiswa = [];
        $berubah = 0;
        foreach ($rencana as [$p, $asesorId, $nilai, $m]) {
            if ($this->perluDitulis($p, $asesorId, $nilai)) {
                $berubah++;
                $perMahasiswa[$m->nim] ??= ['nim' => $m->nim, 'nama' => $m->user->name, 'berubah' => 0, 'catatan' => 0];
                $perMahasiswa[$m->nim]['berubah']++;
            }
        }
        foreach ($catatan as [, , , , , $m]) {
            $perMahasiswa[$m->nim] ??= ['nim' => $m->nim, 'nama' => $m->user->name, 'berubah' => 0, 'catatan' => 0];
            $perMahasiswa[$m->nim]['catatan']++;
        }

        return [
            'rencana' => $rencana,
            'catatan' => $catatan,
            'galat' => $galat,
            'ringkasan' => ['nilai' => $terbaca, 'berubah' => $berubah, 'catatan' => count($catatan), 'mahasiswa' => array_values($perMahasiswa)],
        ];
    }

    /**
     * Saves a checked plan: only scores that differ are written, then every
     * affected student's file status is refreshed. Notes go onto the assessor's
     * row of that jenis and never change a score. Returns how many scores changed.
     *
     * @param  list<array{0: PengajuanMk, 1: int, 2: float, 3?: Mahasiswa}>  $rencana
     * @param  list<array{0: PengajuanMk, 1: int, 2: string, 3: string, 4: string, 5?: Mahasiswa}>  $catatan
     */
    public function simpanRencana(array $rencana, int $userId, array $catatan = []): int
    {
        @set_time_limit(300);
        $berubah = 0;
        $mahasiswaIds = [];

        DB::transaction(function () use ($rencana, $userId, $catatan, &$berubah, &$mahasiswaIds) {
            foreach ($rencana as [$p, $asesorId, $nilai]) {
                if (! $this->perluDitulis($p, $asesorId, $nilai)) {
                    continue;
                }
                $this->tulis($p, $asesorId, $nilai, $userId);
                $berubah++;
                $mahasiswaIds[$p->mahasiswa_id] = true;
            }
            foreach ($catatan as [$p, $asesorId, $jenis, $field, $teks]) {
                $this->tulisCatatan($p, $asesorId, $jenis, $field, $teks);
            }
        });

        foreach (Mahasiswa::whereIn('id', array_keys($mahasiswaIds))->get() as $m) {
            $this->statusBerkas->perbarui($m);
        }

        return $berubah;
    }

    // ---------------------------------------------------------------- bantuan

    /** Reads the three assessor cells of one row into the plan, or explains what is wrong. */
    private function bacaBaris(Worksheet $sheet, int $r, array $kolomAsesor, Mahasiswa $m, PengajuanMk $p, string $label, array &$rencana, array &$galat): void
    {
        foreach ($kolomAsesor as $kolom => $urutan) {
            $mentah = $sheet->getCell("{$kolom}{$r}")->getCalculatedValue();
            $teks = trim((string) $mentah);
            if ($teks === '' || $teks === '-') {
                continue;
            }
            $teks = str_replace(',', '.', $teks);
            if (! is_numeric($teks) || (float) $teks < 0 || (float) $teks > 100) {
                $galat[] = "{$label}, Asesor {$urutan}: nilai \"{$mentah}\" harus angka 0–100.";

                continue;
            }
            $asesorId = $m->penugasanAsesor->firstWhere('urutan', $urutan)?->asesor_id;
            if (! $asesorId) {
                $galat[] = "{$label}: Asesor {$urutan} belum ditugaskan, nilainya tidak bisa disimpan.";

                continue;
            }
            $rencana[] = [$p, $asesorId, round((float) $teks, 2), $m];
        }
    }

    /** Collects the notes of one row that differ from what is stored; blank cells and lone dashes are skipped. */
    private function bacaCatatan(Worksheet $sheet, int $r, array $kolomCatatan, Mahasiswa $m, PengajuanMk $p, string $label, array $rencana, array &$catatan, array &$galat): void
    {
        foreach ($kolomCatatan as $kolom => [$urutan, $jenis, $field]) {
            $teks = $this->rapikanCatatan((string) $sheet->getCell("{$kolom}{$r}")->getValue());
            $asesorId = $m->penugasanAsesor->firstWhere('urutan', $urutan)?->asesor_id;
            if ($teks === '' || ($asesorId && $teks === $this->catatanAsesor($p, $asesorId, $jenis, $field))) {
                continue;
            }
            $judul = $this->judulCatatan($urutan, $jenis, $field);
            $adaNilai = $asesorId && ($p->penilaian->contains('asesor_id', $asesorId)
                || collect($rencana)->contains(fn ($x) => $x[0]->id === $p->id && $x[1] === $asesorId));
            $masalah = match (true) {
                ! $asesorId => "Asesor {$urutan} belum ditugaskan, kolom {$judul} tidak bisa disimpan.",
                ! in_array($jenis, $this->jenisCatatan($p), true) => "MK ini tidak punya bukti {$jenis}, kosongkan kolom {$judul}.",
                ! $adaNilai => "Asesor {$urutan} belum memberi nilai, isi nilainya dulu sebelum kolom {$judul}.",
                default => null,
            };
            if ($masalah) {
                $galat[] = "{$label}: {$masalah}";

                continue;
            }
            $catatan[] = [$p, $asesorId, $jenis, $field, $teks, $m];
        }
    }

    /** Writes the stored notes, marks the ones a form would print empty, and sums that up for filtering. */
    private function isiCatatan(Worksheet $sheet, int $r, Mahasiswa $m, PengajuanMk $p): void
    {
        $jenisAda = $this->jenisCatatan($p);
        $kurang = $this->catatanKurang($m, $p, $jenisAda);
        $sheet->setCellValue(self::KOLOM_STATUS_CATATAN.$r, match (true) {
            $p->penilaian->isEmpty() => 'Belum dinilai',
            $kurang !== [] => implode(', ', $kurang).' kosong',
            default => 'Lengkap',
        });

        foreach (self::KOLOM_CATATAN_MASSAL as $kolom => [$urutan, $jenis, $field]) {
            $asesorId = $m->penugasanAsesor->firstWhere('urutan', $urutan)?->asesor_id;
            $teks = $asesorId ? $this->catatanAsesor($p, $asesorId, $jenis, $field) : '';
            if ($teks !== '') {
                $sheet->setCellValueExplicit("{$kolom}{$r}", $teks, DataType::TYPE_STRING);
            }
            $warna = match (true) {
                ! $asesorId, ! in_array($jenis, $jenisAda, true) => 'E2E8F0',
                isset($kurang["{$jenis}.{$field}"]) && $p->penilaian->contains('asesor_id', $asesorId) => 'FEF3C7',
                default => null,
            };
            if ($warna) {
                $sheet->getStyle("{$kolom}{$r}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($warna);
            }
        }
    }

    /** The routes a course can carry notes for: those with evidence and those already scored. */
    private function jenisCatatan(PengajuanMk $p): array
    {
        return array_values(array_unique([...$this->jenisUntuk($p, $p->penilaian), ...$p->penilaian->pluck('jenis')]));
    }

    /**
     * Notes no assessor has filled that leave a form empty. Form 6 prints the formal
     * ones for a transcript; Form 7 the informal ones, falling back to the formal.
     *
     * @return array<string, string> "jenis.field" => label
     */
    private function catatanKurang(Mahasiswa $m, PengajuanMk $p, array $jenisAda): array
    {
        $kosong = fn (string $field, array $jenis) => $p->penilaian->whereIn('jenis', $jenis)
            ->every(fn ($x) => $this->rapikanCatatan((string) $x->{$field}) === '');
        $informal = in_array('informal', $jenisAda, true);
        $formal = in_array('formal', $jenisAda, true) && (! $informal || $p->lewatTranskrip($m->tanpaTranskripKuliah()));

        $kurang = [];
        foreach (self::JUDUL_CATATAN as $field => $judul) {
            if ($formal && $kosong($field, ['formal'])) {
                $kurang["formal.{$field}"] = "{$judul} Formal";
            }
            if ($informal && $kosong($field, ['formal', 'informal'])) {
                $kurang["informal.{$field}"] = "{$judul} Informal";
            }
        }

        return $kurang;
    }

    /** Saves one note; a route the assessor has no row for yet copies their existing scores, so results stay the same. */
    private function tulisCatatan(PengajuanMk $p, int $asesorId, string $jenis, string $field, string $teks): void
    {
        $baris = Penilaian::where('pengajuan_mk_id', $p->id)->where('asesor_id', $asesorId)->get()->keyBy('jenis');
        $sasaran = $baris->get($jenis)
            ?? $baris->first()->replicate()->fill(['jenis' => $jenis, 'catatan_kesenjangan' => null, 'catatan_reviewer' => null]);
        $sasaran->fill([$field => $teks])->save();
    }

    private function catatanAsesor(PengajuanMk $p, int $asesorId, string $jenis, string $field): string
    {
        return $this->rapikanCatatan((string) $p->penilaian->where('asesor_id', $asesorId)->firstWhere('jenis', $jenis)?->{$field});
    }

    /** Trimmed text with plain line breaks; a lone "-" or "." counts as blank, as on the forms. */
    private function rapikanCatatan(string $teks): string
    {
        $teks = trim(str_replace(["\r\n", "\r"], "\n", $teks));

        return preg_match('/^[\s\-–—.]*$/u', $teks) === 1 ? '' : $teks;
    }

    private function judulCatatan(int $urutan, string $jenis, string $field): string
    {
        return self::JUDUL_CATATAN[$field].' '.ucfirst($jenis)." Asesor {$urutan}";
    }

    private function alasanDitolak(Mahasiswa $m, string $kode): string
    {
        return $m->pengajuanMk->contains(fn ($p) => $p->matakuliah->kode === $kode)
            ? 'berada di luar MK yang direkognisi skema mahasiswa ini (wajib kuliah), nilainya tidak diinput'
            : 'tidak termasuk mata kuliah yang diajukan';
    }

    /** Formal and/or informal, from the course's evidence; otherwise what already exists, else by prior-course data. */
    private function jenisUntuk(PengajuanMk $p, Collection $ada): array
    {
        return $p->jenisPenilaianTersedia()
            ?: ($ada->pluck('jenis')->unique()->values()->all()
                ?: [$p->mkAsal->isNotEmpty() ? 'formal' : 'informal']);
    }

    /** True when the assessor lacks a needed row or any of their rows holds another final score. */
    private function perluDitulis(PengajuanMk $p, int $asesorId, float $nilai): bool
    {
        $ada = $p->penilaian->where('asesor_id', $asesorId);

        return collect($this->jenisUntuk($p, $ada))->diff($ada->pluck('jenis'))->isNotEmpty()
            || $ada->contains(fn ($x) => round((float) $x->nilai_akhir, 2) !== $nilai || round((float) $x->nilai, 2) !== $nilai);
    }

    private function samaDenganNilaiAkhir(PengajuanMk $p, int $asesorId, float $nilai): bool
    {
        $akhir = $p->penilaian->where('asesor_id', $asesorId)->first()?->nilai_akhir;

        return $akhir !== null && round((float) $akhir, 2) === $nilai;
    }

    private function tulis(PengajuanMk $p, int $asesorId, float $nilai, int $userId): void
    {
        $ada = Penilaian::where('pengajuan_mk_id', $p->id)->where('asesor_id', $asesorId)->get();
        $jenis = $this->jenisUntuk($p, $ada);

        foreach ($jenis as $j) {
            Penilaian::updateOrCreate(
                ['pengajuan_mk_id' => $p->id, 'asesor_id' => $asesorId, 'jenis' => $j],
                ['nilai' => $nilai, 'nilai_akhir' => $nilai, 'diinput_oleh' => $userId],
            );
        }

        // Rows of another jenis (from older evidence) keep the same final score, so the average stays one value per assessor.
        Penilaian::where('pengajuan_mk_id', $p->id)->where('asesor_id', $asesorId)->whereNotIn('jenis', $jenis)
            ->update(['nilai' => $nilai, 'nilai_akhir' => $nilai, 'diinput_oleh' => $userId]);
    }

    private function nilaiAsesor(Mahasiswa $m, PengajuanMk $p, int $urutan): ?float
    {
        $asesorId = $m->penugasanAsesor->firstWhere('urutan', $urutan)?->asesor_id;
        $nilai = $asesorId ? $p->penilaian->where('asesor_id', $asesorId)->first()?->nilai_akhir : null;

        return $nilai === null ? null : (float) $nilai;
    }

    /**
     * Walks the students with their relations loaded ten at a time and let go again,
     * as a whole scheme at once exceeds the memory the hosting account allows.
     *
     * @return \Generator<int, Mahasiswa>
     */
    private function bertahap(Collection $mahasiswa): \Generator
    {
        foreach ($mahasiswa->chunk(10) as $kelompok) {
            $kelompok = Mahasiswa::whereKey($kelompok->modelKeys())->with(self::RELASI)->orderBy('nim')->get();
            foreach ($kelompok as $m) {
                yield $m;
            }
        }
    }

    /** Official catalog order (imported courses have no semester; ids follow the catalog). */
    private function urutkan(Collection $pengajuan): Collection
    {
        return $pengajuan->sortBy([
            fn ($a, $b) => ($a->matakuliah->semester === null) <=> ($b->matakuliah->semester === null),
            fn ($a, $b) => $a->matakuliah->semester <=> $b->matakuliah->semester,
            fn ($a, $b) => $a->matakuliah->id <=> $b->matakuliah->id,
        ])->values();
    }

    private function buka(string $path): Worksheet|string
    {
        try {
            // Values only: skipping cell styles halves the memory a bulk file needs.
            return IOFactory::createReader('Xlsx')->setReadDataOnly(true)->load($path)->getSheet(0);
        } catch (\Throwable) {
            return 'File tidak bisa dibaca. Gunakan template Excel (.xlsx) yang diunduh dari sistem.';
        }
    }

    /** First data row under the header whose cells match $penanda (column => text), within the first 50 rows. */
    private function barisKepala(Worksheet $sheet, array $penanda): ?int
    {
        for ($r = 1; $r <= min(50, $sheet->getHighestRow()); $r++) {
            if (collect($penanda)->every(fn ($teks, $kolom) => trim((string) $sheet->getCell("{$kolom}{$r}")->getValue()) === $teks)) {
                return $r + 1;
            }
        }

        return null;
    }

    private function gagal(string|array $galat): array
    {
        return ['tersimpan' => 0, 'berubah' => 0, 'galat' => (array) $galat];
    }

    private function isiNilai(Worksheet $sheet, string $sel, ?float $nilai, bool $adaAsesor): void
    {
        if ($nilai !== null) {
            $sheet->setCellValue($sel, $nilai);
        }
        if (! $adaAsesor) {
            $sheet->getStyle($sel)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E2E8F0');
        }
    }

    private function gayaKepala(Worksheet $sheet, string $rentang): void
    {
        $sheet->getStyle($rentang)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '4F46E5']],
            'alignment' => ['wrapText' => true, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension((int) preg_replace('/\D/', '', explode(':', $rentang)[0]))->setRowHeight(32);
    }

    private function gayaTabel(Worksheet $sheet, string $rentang, string $rentangNilai): void
    {
        $sheet->getStyle($rentang)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('CBD5E1');
        $sheet->getStyle($rentangNilai)->getNumberFormat()->setFormatCode('0.00');
    }

    private function lebarKolom(Worksheet $sheet, array $lebar): void
    {
        foreach ($lebar as $kolom => $l) {
            $sheet->getColumnDimension($kolom)->setWidth($l);
        }
    }
}
