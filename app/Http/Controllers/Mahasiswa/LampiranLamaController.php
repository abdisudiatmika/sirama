<?php

namespace App\Http\Controllers\Mahasiswa;

use App\Http\Controllers\AdminProdi\LampiranLamaController as ArsipAdminController;
use App\Models\Mahasiswa;
use Illuminate\Support\Facades\Auth;

/** Lets students open the files they uploaded in the legacy system, and only their own. */
class LampiranLamaController extends ArsipAdminController
{
    protected function izinkan(Mahasiswa $mahasiswa): void
    {
        abort_unless($mahasiswa->user_id === Auth::id(), 403);
    }
}
