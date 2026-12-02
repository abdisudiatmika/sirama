<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The student's highest previous education, chosen explicitly (SMA/SMK, D1–D4,
     * S1, S2). Existing rows are filled where the answer is already certain: the
     * programme they picked, or SMA/SMK when no college was entered. Rows naming a
     * college without a programme stay empty for the admin to confirm.
     */
    public function up(): void
    {
        Schema::table('pendidikan_terakhir', function (Blueprint $table) {
            $table->string('jenjang', 10)->nullable()->after('tahun_lulus_sekolah');
        });

        DB::table('pendidikan_terakhir')->whereNotNull('program')->update(['jenjang' => DB::raw('program')]);
        DB::table('pendidikan_terakhir')->whereNull('program')
            ->where(fn ($q) => $q->whereNull('nama_pt')->orWhere('nama_pt', ''))
            ->update(['jenjang' => 'SMA/SMK']);
    }

    public function down(): void
    {
        Schema::table('pendidikan_terakhir', function (Blueprint $table) {
            $table->dropColumn('jenjang');
        });
    }
};
