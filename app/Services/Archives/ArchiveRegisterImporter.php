<?php

namespace App\Services\Archives;

use App\Models\ArsipAsli;
use Illuminate\Support\Facades\DB;

class ArchiveRegisterImporter
{
    /**
     * @param  list<array<string, bool|int|string|null>>  $records
     */
    public function import(ArsipAsli $archive, array $records): int
    {
        return DB::transaction(function () use ($archive, $records): int {
            $lockedArchive = ArsipAsli::query()
                ->lockForUpdate()
                ->findOrFail($archive->id);

            if ($lockedArchive->dataTerpilah()->exists()) {
                $lockedArchive->update([
                    'hasil_pemindaian' => null,
                    'scan_status' => 'success',
                ]);

                return 0;
            }

            $now = now();

            foreach (array_chunk($records, 500) as $chunk) {
                $rows = array_map(
                    static fn (array $record): array => [
                        'file_id' => $lockedArchive->id,
                        'uploader_id' => $lockedArchive->uploader_id,
                        ...$record,
                        'raw_json' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ],
                    $chunk,
                );

                DB::table('data_terpilah')->insert($rows);
            }

            $lockedArchive->update([
                'hasil_pemindaian' => null,
                'scan_status' => 'success',
            ]);

            return count($records);
        });
    }
}
