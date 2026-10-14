<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('arsip_asli', function (Blueprint $table) {
            $table->id();
            $table->foreignId('uploader_id')->constrained('users');
            $table->string('file_name_original');
            $table->string('file_path');
            $table->string('mime_type', 50);
            $table->unsignedInteger('file_size_kb');
            $table->enum('scan_status', ['pending', 'success', 'failed'])->default('pending');
            $table->json('hasil_pemindaian')->nullable();
            $table->timestamps();
            $table->unique(['id', 'uploader_id']);
        });

        Schema::create('data_terpilah', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('file_id');
            $table->foreignId('uploader_id')->constrained('users');
            $table->string('nama')->nullable();
            $table->date('tanggal')->nullable();
            $table->string('wilayah')->nullable();
            $table->json('raw_json')->nullable();
            $table->timestamps();
            $table->foreign(['file_id', 'uploader_id'])
                ->references(['id', 'uploader_id'])
                ->on('arsip_asli')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('data_terpilah');
        Schema::dropIfExists('arsip_asli');
    }
};
