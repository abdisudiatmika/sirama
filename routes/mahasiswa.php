<?php

use App\Http\Controllers\Mahasiswa\LampiranLamaController;
use App\Http\Controllers\Mahasiswa\TemplateFormulirController;
use App\Livewire\Mahasiswa\Dashboard;
use App\Livewire\Mahasiswa\TandaTangan;
use App\Livewire\Mahasiswa\Wizard;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'role:mahasiswa'])
    ->prefix('mahasiswa')
    ->name('mahasiswa.')
    ->group(function () {
        Route::get('/', Dashboard::class)->name('dashboard');
        Route::get('/pengajuan', Wizard::class)->name('wizard');
        Route::get('/tanda-tangan', TandaTangan::class)->name('tanda-tangan');
        Route::get('/tanda-tangan/gambar', function () {
            $path = auth()->user()->mahasiswa?->pathTandaTangan();
            abort_unless($path, 404);

            return response()->file($path, ['Cache-Control' => 'private, max-age=300']);
        })->name('ttd');
        Route::get('/arsip-lama/file/{lampiran}', [LampiranLamaController::class, 'file'])->name('arsip-lama.file');
        Route::get('/pengajuan/template/{nomor}', TemplateFormulirController::class)->whereNumber('nomor')->name('template-formulir');
    });
