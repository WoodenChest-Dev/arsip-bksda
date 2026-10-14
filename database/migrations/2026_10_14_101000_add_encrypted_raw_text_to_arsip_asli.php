<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('arsip_asli', function (Blueprint $table) {
            $table->longText('teks_mentah')->nullable()->after('scan_status');
        });
    }

    public function down(): void
    {
        Schema::table('arsip_asli', function (Blueprint $table) {
            $table->dropColumn('teks_mentah');
        });
    }
};
