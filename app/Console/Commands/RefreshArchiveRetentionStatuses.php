<?php

namespace App\Console\Commands;

use App\Models\DataTerpilah;
use App\Services\Archives\ArchiveRetentionService;
use Illuminate\Console\Command;

class RefreshArchiveRetentionStatuses extends Command
{
    protected $signature = 'arsip:refresh-retention-statuses';

    protected $description = 'Hitung ulang status JRA seluruh data arsip berdasarkan tahunnya.';

    public function handle(ArchiveRetentionService $retention): int
    {
        $processed = 0;
        $updated = 0;

        DataTerpilah::query()
            ->select(['id', 'tahun', 'kurun_waktu'])
            ->orderBy('id')
            ->chunkById(500, function ($records) use ($retention, &$processed, &$updated): void {
                $idsByStatus = [];

                foreach ($records as $record) {
                    $processed++;
                    $year = $record->tahun;

                    if ($year === null && preg_match('/^\d{4}$/', trim((string) $record->kurun_waktu))) {
                        $year = (int) $record->kurun_waktu;
                    }

                    $status = $retention->statusForYear($year);
                    $idsByStatus[$status][] = $record->id;
                }

                foreach ($idsByStatus as $status => $ids) {
                    $updated += DataTerpilah::query()
                        ->whereIn('id', $ids)
                        ->where(static fn ($query) => $query
                            ->where('status_arsip', '<>', $status)
                            ->orWhereNull('status_arsip'))
                        ->update(['status_arsip' => $status]);
                }
            });

        $this->info("Jumlah arsip diperiksa: {$processed}");
        $this->info("Jumlah status diperbarui: {$updated}");

        return self::SUCCESS;
    }
}
