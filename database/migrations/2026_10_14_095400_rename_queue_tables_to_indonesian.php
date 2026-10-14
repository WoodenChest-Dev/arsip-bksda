<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * @var array<string, string>
     */
    private array $tables = [
        'jobs' => 'antrean_pekerjaan',
        'job_batches' => 'kelompok_pekerjaan',
        'failed_jobs' => 'pekerjaan_gagal',
    ];

    public function up(): void
    {
        $this->renameTables($this->tables);
    }

    public function down(): void
    {
        $this->renameTables(array_flip($this->tables));
    }

    /**
     * @param  array<string, string>  $tables
     */
    private function renameTables(array $tables): void
    {
        foreach ($tables as $source => $destination) {
            $sourceExists = Schema::hasTable($source);
            $destinationExists = Schema::hasTable($destination);

            if ($sourceExists === $destinationExists) {
                if ($sourceExists) {
                    throw new \RuntimeException(
                        "Tidak dapat mengganti nama tabel queue: tabel sumber [{$source}] dan tujuan [{$destination}] keduanya ada."
                    );
                }

                throw new \RuntimeException(
                    "Tidak dapat mengganti nama tabel queue: tabel sumber [{$source}] dan tujuan [{$destination}] tidak ditemukan."
                );
            }
        }

        foreach ($tables as $source => $destination) {
            if (Schema::hasTable($source)) {
                Schema::rename($source, $destination);
            }
        }
    }
};
