<?php

namespace App\Livewire\AdminProdi;

use App\Livewire\Concerns\InteractsWithProdiContext;
use App\Models\Prodi;
use App\Services\TandaTanganAsesorService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * The people who sign the prodi's forms: the study programme coordinator
 * (Form 6, 7, 8) and the head of department (Form 9, 10), with name, NIP and
 * signature image.
 */
#[Layout('layouts.app')]
#[Title('Penandatangan')]
class Penandatangan extends Component
{
    use InteractsWithProdiContext, WithFileUploads;

    public string $koprodi_nama = '';

    public string $koprodi_nip = '';

    public string $jurusan_nama = '';

    public string $kajur_nama = '';

    public string $kajur_nip = '';

    public $fileKoprodi = null;

    public $fileKajur = null;

    public ?string $pesan = null;

    public function mount(): void
    {
        $this->muat();
    }

    public function updatedProdiId(): void
    {
        $this->assertProdiAuthorized((int) $this->prodiId);
        $this->muat();
    }

    private function prodi(): Prodi
    {
        $this->assertProdiAuthorized((int) $this->prodiId);

        return Prodi::findOrFail($this->prodiId);
    }

    private function muat(): void
    {
        $this->reset(['fileKoprodi', 'fileKajur', 'pesan']);
        $this->resetErrorBag();
        if (! $this->prodiId) {
            return;
        }
        $p = $this->prodi();
        foreach (['koprodi_nama', 'koprodi_nip', 'jurusan_nama', 'kajur_nama', 'kajur_nip'] as $f) {
            $this->{$f} = (string) $p->{$f};
        }
    }

    public function updatedFileKoprodi(): void
    {
        $this->validateOnly('fileKoprodi', ['fileKoprodi' => TandaTanganAsesorService::ATURAN], [], ['fileKoprodi' => 'TTD koordinator']);
    }

    public function updatedFileKajur(): void
    {
        $this->validateOnly('fileKajur', ['fileKajur' => TandaTanganAsesorService::ATURAN], [], ['fileKajur' => 'TTD ketua jurusan']);
    }

    public function simpan(): void
    {
        $data = $this->validate([
            'koprodi_nama' => ['nullable', 'string', 'max:150'],
            'koprodi_nip' => ['nullable', 'string', 'max:40'],
            'jurusan_nama' => ['nullable', 'string', 'max:150'],
            'kajur_nama' => ['nullable', 'string', 'max:150'],
            'kajur_nip' => ['nullable', 'string', 'max:40'],
            'fileKoprodi' => ['nullable', ...array_slice(TandaTanganAsesorService::ATURAN, 1)],
            'fileKajur' => ['nullable', ...array_slice(TandaTanganAsesorService::ATURAN, 1)],
        ], [], ['fileKoprodi' => 'TTD koordinator', 'fileKajur' => 'TTD ketua jurusan']);

        $p = $this->prodi();
        $p->fill(collect($data)->only(['koprodi_nama', 'koprodi_nip', 'jurusan_nama', 'kajur_nama', 'kajur_nip'])
            ->map(fn ($v) => filled($v) ? trim($v) : null)->all());

        foreach (['koprodi' => $this->fileKoprodi, 'kajur' => $this->fileKajur] as $jenis => $file) {
            if ($file) {
                $nama = $p->id.'-'.$jenis.'-'.Str::random(10).'.'.strtolower($file->extension());
                Storage::disk('local')->putFileAs('ttd-prodi', $file, $nama);
                if ($p->{$jenis.'_ttd'}) {
                    Storage::disk('local')->delete($p->{$jenis.'_ttd'});
                }
                $p->{$jenis.'_ttd'} = 'ttd-prodi/'.$nama;
            }
        }
        $p->save();

        $this->reset(['fileKoprodi', 'fileKajur']);
        $this->pesan = 'Data penandatangan '.$p->nama.' disimpan.';
    }

    public function hapusTtd(string $jenis): void
    {
        abort_unless(in_array($jenis, Prodi::PENANDATANGAN, true), 404);
        $p = $this->prodi();
        if ($p->{$jenis.'_ttd'}) {
            Storage::disk('local')->delete($p->{$jenis.'_ttd'});
        }
        $p->update([$jenis.'_ttd' => null]);
        $this->pesan = 'Tanda tangan dihapus.';
    }

    public function render()
    {
        return view('livewire.admin-prodi.penandatangan', [
            'prodi' => $this->prodiId ? Prodi::find($this->prodiId) : null,
            'prodiOptions' => $this->prodiOptions(),
        ]);
    }
}
