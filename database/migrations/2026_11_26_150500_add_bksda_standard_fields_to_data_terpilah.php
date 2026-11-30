<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('data_terpilah', function (Blueprint $table) {
            $table->string('nomor_berkas', 100)->nullable();
            $table->unsignedInteger('tahun')->nullable()->index();
            $table->string('unit_kerja')->default('BKSDA Jakarta');
            $table->string('kode_klasifikasi', 100)->nullable();
            $table->string('judul_arsip')->nullable();
            $table->text('isi_ringkas')->nullable();
            $table->string('tanggal_arsip', 100)->nullable();
            $table->string('keadaan', 100)->default('Baik');
            $table->string('jumlah_fisik', 50)->nullable();
            $table->string('no_boks', 100)->nullable();
            $table->string('tempat_simpan')->default('Ruang Arsip BKSDA Jakarta');
            $table->string('rute_arsip')->nullable();
            $table->enum('status_arsip', ['aktif', 'inaktif', 'usul_musnah'])->default('inaktif');
            $table->boolean('is_lengkap')->default(false);
            $table->boolean('butuh_verifikasi')->default(false);
            $table->string('sumber_ekstraksi', 50)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('data_terpilah', function (Blueprint $table) {
            $table->dropColumn([
                'nomor_berkas',
                'tahun',
                'unit_kerja',
                'kode_klasifikasi',
                'judul_arsip',
                'isi_ringkas',
                'tanggal_arsip',
                'keadaan',
                'jumlah_fisik',
                'no_boks',
                'tempat_simpan',
                'rute_arsip',
                'status_arsip',
                'is_lengkap',
                'butuh_verifikasi',
                'sumber_ekstraksi',
            ]);
        });
    }
};
