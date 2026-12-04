<?php

namespace App\Livewire\Mahasiswa;

use App\Services\TandaTanganAsesorService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * The student's own signature, printed where the participant signs (Form 3,
 * Form 4 and Form 5). It can be changed at any time, also after submitting.
 */
#[Layout('layouts.app')]
#[Title('Tanda Tangan')]
class TandaTangan extends Component
{
    use WithFileUploads;

    public const FOLDER = 'ttd-mahasiswa';

    public $fileTtd = null;

    public ?string $pesan = null;

    private function mahasiswa()
    {
        $mahasiswa = Auth::user()->mahasiswa;
        abort_unless($mahasiswa, 403);

        return $mahasiswa;
    }

    public function updatedFileTtd(): void
    {
        $this->validateOnly('fileTtd', ['fileTtd' => TandaTanganAsesorService::ATURAN], [], ['fileTtd' => 'file tanda tangan']);
    }

    public function simpan(TandaTanganAsesorService $ttd): void
    {
        $this->validate(['fileTtd' => TandaTanganAsesorService::ATURAN], [], ['fileTtd' => 'file tanda tangan']);
        $ttd->simpan($this->mahasiswa(), $this->fileTtd, self::FOLDER);

        $this->reset('fileTtd');
        $this->pesan = 'Tanda tangan disimpan dan akan tercetak di Form 3, Form 4, dan Form 5.';
    }

    public function hapus(TandaTanganAsesorService $ttd): void
    {
        $ttd->hapus($this->mahasiswa());
        $this->pesan = 'Tanda tangan dihapus.';
    }

    public function render()
    {
        return view('livewire.mahasiswa.tanda-tangan', ['mahasiswa' => $this->mahasiswa()->fresh()]);
    }
}
