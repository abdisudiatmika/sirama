<?php

namespace App\Services;

use App\Models\Mahasiswa;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;

/**
 * Replaces student numbers in bulk from one Excel sheet, mainly to swap the
 * migration's "LEGACY-xxxxx" numbers for real NIMs. The sheet is checked first
 * (unknown or duplicate numbers stop everything) and saved in one transaction.
 */
class NimMassalService
{
    private const BARIS_KEPALA = 4;

    private const POLA_NIM = '/^[A-Za-z0-9.\-]{3,30}$/';

    public function template(int $prodiId): Spreadsheet
    {
        $mahasiswa = Mahasiswa::with(['user', 'skema'])->where('prodi_id', $prodiId)->get()
            // Students still on a legacy number first, then by number.
            ->sortBy(fn ($m) => [str_starts_with($m->nim, 'LEGACY-') ? 0 : 1, $m->nim])->values();

        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle('Ganti NIM');
        $sheet->setCellValue('A1', 'GANTI NIM MAHASISWA');
        $sheet->setCellValue('A2', 'Isi kolom "NIM Baru" untuk mahasiswa yang NIM-nya diganti. Baris dengan NIM Baru kosong tidak diubah. Jangan ubah kolom "NIM Sekarang".');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $sheet->getStyle('A2')->getFont()->setItalic(true);

        $k = self::BARIS_KEPALA;
        $sheet->fromArray(['No', 'NIM Sekarang', 'Nama Mahasiswa', 'Skema', 'Angkatan', 'NIM Baru'], null, "A{$k}");
        $sheet->getStyle("A{$k}:F{$k}")->getFont()->setBold(true);
        $sheet->getStyle("A{$k}:E{$k}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E2E8F0');
        $sheet->getStyle("F{$k}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FEF3C7');

        foreach ($mahasiswa as $i => $m) {
            $r = $k + 1 + $i;
            $sheet->setCellValue("A{$r}", $i + 1);
            $sheet->setCellValueExplicit("B{$r}", $m->nim, DataType::TYPE_STRING);
            $sheet->setCellValue("C{$r}", $m->user->name);
            $sheet->setCellValue("D{$r}", $m->skema->nama ?? '');
            $sheet->setCellValue("E{$r}", $m->tahun_masuk);
            $sheet->getStyle("F{$r}")->getNumberFormat()->setFormatCode('@');
        }

        foreach (['A' => 5, 'B' => 18, 'C' => 40, 'D' => 40, 'E' => 10, 'F' => 18] as $kol => $lebar) {
            $sheet->getColumnDimension($kol)->setWidth($lebar);
        }
        $sheet->freezePane('A'.($k + 1));

        return $book;
    }

    /**
     * @return array{rencana: list<array{id: int, lama: string, baru: string, nama: string}>, galat: list<string>, dilewati: int}
     */
    public function periksa(int $prodiId, string $path): array
    {
        $sheet = IOFactory::load($path)->getActiveSheet();
        $mahasiswa = Mahasiswa::with('user')->where('prodi_id', $prodiId)->get()->keyBy('nim');
        $rencana = [];
        $galat = [];
        $dilewati = 0;
        $baruDipakai = [];

        for ($r = self::BARIS_KEPALA + 1; $r <= $sheet->getHighestDataRow(); $r++) {
            $lama = trim((string) $sheet->getCell("B{$r}")->getFormattedValue());
            $baru = trim((string) $sheet->getCell("F{$r}")->getFormattedValue());

            if ($lama === '' && $baru === '') {
                continue;
            }
            if ($baru === '' || $baru === $lama) {
                $dilewati++;

                continue;
            }

            $m = $mahasiswa->get($lama);
            if (! $m) {
                $galat[] = "Baris {$r}: NIM sekarang \"{$lama}\" tidak ditemukan di prodi ini.";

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
            $rencana[] = ['id' => $m->id, 'lama' => $lama, 'baru' => $baru, 'nama' => $m->user->name];
        }

        // A new number may only belong to a student whose own number is changing away from it.
        $berubah = collect($rencana)->pluck('lama')->flip();
        $terpakai = Mahasiswa::whereIn('nim', array_keys($baruDipakai))->get(['id', 'nim', 'prodi_id']);
        foreach ($terpakai as $t) {
            if (! ($t->prodi_id === $prodiId && $berubah->has($t->nim))) {
                $galat[] = "NIM baru \"{$t->nim}\" sudah dipakai mahasiswa lain.";
            }
        }

        return ['rencana' => $rencana, 'galat' => $galat, 'dilewati' => $dilewati];
    }

    /** @param list<array{id: int, baru: string}> $rencana */
    public function simpan(array $rencana): int
    {
        return DB::transaction(function () use ($rencana) {
            $rencana = collect($rencana);
            // Two steps so numbers can move between students (A→B and B→A) without clashing.
            $rencana->each(fn ($r) => Mahasiswa::whereKey($r['id'])->update(['nim' => 'TMP-'.$r['id']]));
            $rencana->each(fn ($r) => Mahasiswa::whereKey($r['id'])->update(['nim' => $r['baru']]));

            return $rencana->count();
        });
    }

    public function namaFile(string $kodeProdi): string
    {
        return 'Ganti-NIM-'.$kodeProdi.'-'.now('Asia/Makassar')->format('Ymd-Hi').'.xlsx';
    }
}
