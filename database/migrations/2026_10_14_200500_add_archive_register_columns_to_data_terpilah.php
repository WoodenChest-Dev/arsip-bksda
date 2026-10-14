<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('data_terpilah', function (Blueprint $table) {
            $table->unsignedInteger('no_urut')->nullable();
            $table->string('nomor_arsip', 100)->nullable();
            $table->string('kode_arsip', 100)->nullable();
            $table->text('indeks')->nullable();
            $table->text('jenis_series_arsip')->nullable();
            $table->string('tingkat_perkembangan', 100)->nullable();
            $table->string('kurun_waktu', 100)->nullable();
            $table->string('jumlah', 50)->nullable();
            $table->string('satuan', 50)->nullable();
            $table->string('kondisi', 100)->nullable();
            $table->text('box')->nullable();
            $table->text('keterangan_nasib_akhir')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('data_terpilah', function (Blueprint $table) {
            $table->dropColumn([
                'no_urut',
                'nomor_arsip',
                'kode_arsip',
                'indeks',
                'jenis_series_arsip',
                'tingkat_perkembangan',
                'kurun_waktu',
                'jumlah',
                'satuan',
                'kondisi',
                'box',
                'keterangan_nasib_akhir',
            ]);
        });
    }
};
