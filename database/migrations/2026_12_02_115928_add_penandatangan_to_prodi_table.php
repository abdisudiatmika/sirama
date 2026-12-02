<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Who signs the prodi's forms: the coordinator (Form 6–8) and the head of department (Form 9–10). */
    public function up(): void
    {
        Schema::table('prodi', function (Blueprint $table) {
            $table->string('koprodi_nama')->nullable();
            $table->string('koprodi_nip', 40)->nullable();
            $table->string('koprodi_ttd')->nullable();
            $table->string('jurusan_nama')->nullable();
            $table->string('kajur_nama')->nullable();
            $table->string('kajur_nip', 40)->nullable();
            $table->string('kajur_ttd')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('prodi', function (Blueprint $table) {
            $table->dropColumn(['koprodi_nama', 'koprodi_nip', 'koprodi_ttd', 'jurusan_nama', 'kajur_nama', 'kajur_nip', 'kajur_ttd']);
        });
    }
};
