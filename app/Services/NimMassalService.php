<?php

namespace App\Services;

use App\Models\Mahasiswa;
use App\Models\PendidikanTerakhir;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;

/**
 * Replaces student numbers and sets previous-education levels in bulk from one
 * Excel sheet, mainly to swap the migration's "LEGACY-xxxxx" numbers for real
 * NIMs and to confirm levels the old data left open. The sheet is checked first
 * (any problem stops everything) and saved in one transaction.
 */
class NimMassalService
{
    private const BARIS_KEPALA = 4;

    private const POLA_NIM = '/^[A-Za-z0-9.\-]{3,30}$/';

    public function template(int $prodiId): Spreadsheet
    {
        $mahasiswa = Mahasiswa::with(['user', 'skema', 'pendidikanTerakhir'])->where('prodi_id', $prodiId)->get()
            // Students still on a legacy number first, then by number.
            ->sortBy(fn ($m) => [str_starts_with($m->nim, 'LEGACY-') ? 0 : 1, $m->nim])->values();

        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle('Ubah NIM & Jenjang');
        $sheet->setCellValue('A1', 'UBAH NIM & JENJANG PENDIDIKAN MAHASISWA');
        $sheet->setCellValue('A2', 'Isi "NIM Baru" dan/atau "Jenjang Baru" (SMA/SMK, D1, D2, D3, D4, S1, S2) hanya untuk yang diubah; yang kosong tidak diubah. Jangan ubah kolom "NIM Sekarang".');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $sheet->getStyle('A2')->getFont()->setItalic(true);

        $k = self::BARIS_KEPALA;
        $sheet->fromArray(['No', 'NIM Sekarang', 'Nama Mahasiswa', 'Skema', 'Angkatan', 'NIM Baru', 'Jenjang Sekarang', 'Jenjang Baru'], null, "A{$k}");
        $sheet->getStyle("A{$k}:H{$k}")->getFont()->setBold(true);
        $sheet->getStyle("A{$k}:E{$k}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E2E8F0');
        $sheet->getStyle("G{$k}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E2E8F0');
        foreach (['F', 'H'] as $kol) {
            $sheet->getStyle("{$kol}{$k}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FEF3C7');
        }

        foreach ($mahasiswa as $i => $m) {
            $r = $k + 1 + $i;
            $sheet->setCellValue("A{$r}", $i + 1);
            $sheet->setCellValueExplicit("B{$r}", $m->nim, DataType::TYPE_STRING);
            $sheet->setCellValue("C{$r}", $m->user->name);
            $sheet->setCellValue("D{$r}", $m->skema->nama ?? '');
            $sheet->setCellValue("E{$r}", $m->tahun_masuk);
            $sheet->getStyle("F{$r}")->getNumberFormat()->setFormatCode('@');
            $p = $m->pendidikanTerakhir;
            // Show the stored level, or what the forms currently infer (marked so the admin can confirm it).
            $sheet->setCellValue("G{$r}", $p ? ($p->jenjang ?: $p->jenjangTerakhir().' (perkiraan)') : 'Belum isi Form 1');
            $validasi = $sheet->getCell("H{$r}")->getDataValidation();
            $validasi->setType(DataValidation::TYPE_LIST)->setAllowBlank(true)->setShowDropDown(true)
                ->setFormula1('"'.implode(',', PendidikanTerakhir::JENJANG).'"');
        }

        foreach (['A' => 5, 'B' => 18, 'C' => 40, 'D' => 40, 'E' => 10, 'F' => 18, 'G' => 22, 'H' => 14] as $kol => $lebar) {
            $sheet->getColumnDimension($kol)->setWidth($lebar);
        }
        $sheet->freezePane('A'.($k + 1));

        return $book;
    }

    /**
     * @return array{rencana: list<array{id: int, lama: string, baru: string, nama: string, jenjang_lama: ?string, jenjang_baru: ?string}>, galat: list<string>, dilewati: int}
     */
    public function periksa(int $prodiId, string $path): array
    {
        $sheet = IOFactory::load($path)->getActiveSheet();
        $mahasiswa = Mahasiswa::with(['user', 'pendidikanTerakhir'])->where('prodi_id', $prodiId)->get()->keyBy('nim');
        $rencana = [];
        $galat = [];
        $dilewati = 0;
        $baruDipakai = [];

        for ($r = self::BARIS_KEPALA + 1; $r <= $sheet->getHighestDataRow(); $r++) {
            $lama = trim((string) $sheet->getCell("B{$r}")->getFormattedValue());
            $baru = trim((string) $sheet->getCell("F{$r}")->getFormattedValue());
            $jenjangIsi = trim((string) $sheet->getCell("H{$r}")->getFormattedValue());

            if ($lama === '' && $baru === '' && $jenjangIsi === '') {
                continue;
            }

            $m = $mahasiswa->get($lama);
            $jenjangBaru = $jenjangIsi === '' ? null : $this->normalJenjang($jenjangIsi);
            $gantiNim = $baru !== '' && $baru !== $lama;
            $gantiJenjang = $jenjangIsi !== '' && $jenjangBaru !== $m?->pendidikanTerakhir?->jenjang;

            if (! $gantiNim && ! $gantiJenjang) {
                $dilewati++;

                continue;
            }
            if (! $m) {
                $galat[] = "Baris {$r}: NIM sekarang \"{$lama}\" tidak ditemukan di prodi ini.";

                continue;
            }
            if ($gantiJenjang && ! $jenjangBaru) {
                $galat[] = "Baris {$r}: jenjang \"{$jenjangIsi}\" tidak dikenal (pakai ".implode(', ', PendidikanTerakhir::JENJANG).').';

                continue;
            }
            if ($gantiJenjang && ! $m->pendidikanTerakhir) {
                $galat[] = "Baris {$r}: {$m->user->name} belum mengisi data pendidikan di Form 1, jenjang belum bisa disimpan.";

                continue;
            }
            $baru = $gantiNim ? $baru : $lama;
            $rencanaBaris = ['id' => $m->id, 'lama' => $lama, 'baru' => $baru, 'nama' => $m->user->name,
                'jenjang_lama' => $m->pendidikanTerakhir?->jenjang, 'jenjang_baru' => $gantiJenjang ? $jenjangBaru : null];

            if (! $gantiNim) {
                $rencana[] = $rencanaBaris;

                continue;
            }
            if (! preg_match(self::POLA_NIM, $baru)) {
                $galat[] = "Baris {$r}: NIM baru \"{$baru}\" tidak valid (3–30 karakter: huruf, angka, titik atau strip).";

                continue;
            }
            if (isset($baruDipakai[$baru])) {
                $galat[] = "Baris {$r}: NIM baru \"{$baru}\" juga dipakai di baris {$baruDipakai[$baru]}.";

                continue;
            }
            $baruDipakai[$baru] = $r;
            $rencana[] = $rencanaBaris;
        }

        // A new number may only belong to a student whose own number is changing away from it.
        $berubah = collect($rencana)->filter(fn ($r) => $r['baru'] !== $r['lama'])->pluck('lama')->flip();
        $terpakai = Mahasiswa::whereIn('nim', array_keys($baruDipakai))->get(['id', 'nim', 'prodi_id']);
        foreach ($terpakai as $t) {
            if (! ($t->prodi_id === $prodiId && $berubah->has($t->nim))) {
                $galat[] = "NIM baru \"{$t->nim}\" sudah dipakai mahasiswa lain.";
            }
        }

        return ['rencana' => $rencana, 'galat' => $galat, 'dilewati' => $dilewati];
    }

    /** @param list<array{id: int, lama: string, baru: string, jenjang_baru: ?string}> $rencana */
    public function simpan(array $rencana): int
    {
        return DB::transaction(function () use ($rencana) {
            $rencana = collect($rencana);
            $nim = $rencana->filter(fn ($r) => $r['baru'] !== $r['lama']);
            // Two steps so numbers can move between students (A→B and B→A) without clashing.
            $nim->each(fn ($r) => Mahasiswa::whereKey($r['id'])->update(['nim' => 'TMP-'.$r['id']]));
            $nim->each(fn ($r) => Mahasiswa::whereKey($r['id'])->update(['nim' => $r['baru']]));

            $rencana->filter(fn ($r) => ($r['jenjang_baru'] ?? null) !== null)
                ->each(fn ($r) => PendidikanTerakhir::where('mahasiswa_id', $r['id'])->update(['jenjang' => $r['jenjang_baru']]));

            return $rencana->count();
        });
    }

    /** Accepts "SMA", "SMK", "sma/smk", "d3" and the like. */
    private function normalJenjang(string $isi): ?string
    {
        $isi = strtoupper(str_replace(' ', '', $isi));
        if (in_array($isi, ['SMA', 'SMK', 'SMA/SMK', 'SMK/SMA', 'SLTA', 'MA'], true)) {
            return 'SMA/SMK';
        }

        return in_array($isi, PendidikanTerakhir::JENJANG, true) ? $isi : null;
    }

    public function namaFile(string $kodeProdi): string
    {
        return 'Ubah-NIM-Jenjang-'.$kodeProdi.'-'.now('Asia/Makassar')->format('Ymd-Hi').'.xlsx';
    }
}
