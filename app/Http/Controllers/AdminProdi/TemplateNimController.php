<?php

namespace App\Http\Controllers\AdminProdi;

use App\Http\Controllers\Controller;
use App\Models\Prodi;
use App\Services\NimMassalService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** The bulk NIM sheet for one prodi, listing every student with an empty "NIM Baru" column. */
class TemplateNimController extends Controller
{
    public function __invoke(Request $request, NimMassalService $nim)
    {
        $prodi = Prodi::findOrFail($request->integer('prodi'));
        abort_unless(Auth::user()->prodiDikelola()->whereKey($prodi->id)->exists(), 403);

        $book = $nim->template($prodi->id);

        return response()->streamDownload(
            fn () => (new Xlsx($book))->save('php://output'),
            $nim->namaFile($prodi->kode),
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
        );
    }
}
