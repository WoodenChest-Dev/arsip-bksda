<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('data_terpilah', 'uraian_informasi')) {
            Schema::table('data_terpilah', function (Blueprint $table) {
                $table->text('uraian_informasi')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('data_terpilah', 'uraian_informasi')) {
            Schema::table('data_terpilah', function (Blueprint $table) {
                $table->dropColumn('uraian_informasi');
            });
        }
    }
};
