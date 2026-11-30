<?php

namespace App\Livewire\AdminProdi;

use App\Models\HasilPleno;
use App\Models\Mahasiswa;
use App\Services\RekapitulasiService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Formulir Rekapitulasi')]
class Rekapitulasi extends Component
{
    public int $mahasiswaId;

    /** Result of the last bulk action, shown above the table. */
    public ?string $pesan = null;

    public function mount(Mahasiswa $mahasiswa): void
    {
        $prodiIds = Auth::user()->prodiDikelola()->pluck('prodi.id');
        abort_unless($prodiIds->contains($mahasiswa->prodi_id), 403);

        $this->mahasiswaId = $mahasiswa->id;
    }

    public function simpanStatus(int $matakuliahId, ?string $status): void
    {
        if (! Mahasiswa::findOrFail($this->mahasiswaId)->mkDirekognisi($matakuliahId)) {
            session()->flash('error', 'Mata kuliah ini di luar MK yang direkognisi skema, statusnya selalu Tidak Direkognisi.');

            return;
        }

        HasilPleno::updateOrCreate(
            ['mahasiswa_id' => $this->mahasiswaId, 'matakuliah_id' => $matakuliahId],
            [
                'status' => $status ?: null,
                'ditetapkan_oleh' => Auth::id(),
                'tanggal_pleno' => now(),
            ]
        );

        session()->flash('success', 'Status rekognisi disimpan.');
    }

    /**
     * Marks every submitted, recognisable course still without a decision as
     * Direkognisi. Courses already decided (e.g. Tidak Direkognisi from the SK)
     * are left as they are.
     */
    public function rekognisiSemua(RekapitulasiService $service): void
    {
        $belum = $this->belumDiputuskan($service);

        foreach ($belum as $row) {
            HasilPleno::updateOrCreate(
                ['mahasiswa_id' => $this->mahasiswaId, 'matakuliah_id' => $row->matakuliah->id],
                ['status' => 'Direkognisi', 'ditetapkan_oleh' => Auth::id(), 'tanggal_pleno' => now()]
            );
        }

        $this->pesan = $belum->isEmpty()
            ? 'Tidak ada mata kuliah yang belum diputuskan.'
            : $belum->count().' mata kuliah ditetapkan Direkognisi.';
    }

    private function belumDiputuskan(RekapitulasiService $service)
    {
        return $service->untuk(Mahasiswa::findOrFail($this->mahasiswaId))['baris']
            ->filter(fn ($r) => $r->direkognisi && $r->pengajuan && ! $r->status)
            ->values();
    }

    public function render(RekapitulasiService $service)
    {
        $data = $service->untuk(Mahasiswa::findOrFail($this->mahasiswaId));
        $data['jumlahBelum'] = $data['baris']->filter(fn ($r) => $r->direkognisi && $r->pengajuan && ! $r->status)->count();

        return view('livewire.admin-prodi.rekapitulasi', $data);
    }
}
