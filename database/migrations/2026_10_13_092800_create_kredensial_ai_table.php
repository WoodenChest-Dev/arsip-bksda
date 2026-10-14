<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kredensial_ai', function (Blueprint $table) {
            $table->id();
            $table->string('provider_name', 50);
            $table->text('api_key');
            $table->unsignedInteger('priority');
            $table->enum('status', ['active', 'exhausted'])->default('active');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kredensial_ai');
    }
};
