<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\UploadArchive;
use App\Filament\Resources\OriginalArchiveResource;
use App\Models\ArsipAsli;
use App\Models\DataTerpilah;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class ArchiveStatsOverview extends BaseWidget
{
    protected function getStats(): array
    {
        return [
            Stat::make('Arsip Original', number_format(ArsipAsli::query()->count(), 0, ',', '.'))
                ->description('Total berkas yang tersimpan')
                ->descriptionIcon('heroicon-m-archive-box')
                ->color('primary')
                ->url(OriginalArchiveResource::getUrl()),
            Stat::make('Data Terpilah', number_format(DataTerpilah::query()->count(), 0, ',', '.'))
                ->description('Baris data yang sudah dicatat')
                ->descriptionIcon('heroicon-m-table-cells')
                ->color('success'),
            Stat::make(
                'Perlu Input Manual',
                number_format(
                    ArsipAsli::query()
                        ->where('scan_status', 'success')
                        ->whereDoesntHave('dataTerpilah')
                        ->count(),
                    0,
                    ',',
                    '.',
                ),
            )
                ->description('Arsip tersimpan tanpa data terpilah')
                ->descriptionIcon('heroicon-m-pencil-square')
                ->color('warning'),
            Stat::make(
                'Sedang Diproses',
                number_format(ArsipAsli::query()->where('scan_status', 'pending')->count(), 0, ',', '.'),
            )
                ->description('Pemindaian yang masih berjalan')
                ->descriptionIcon('heroicon-m-arrow-path')
                ->color('info'),
        ];
    }
}
