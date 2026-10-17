<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\UploadArchive;
use App\Models\ArsipAsli;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;

class RecentArchivesTable extends BaseWidget
{
    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->heading('Aktivitas Arsip Terkini')
            ->query(
                ArsipAsli::query()
                    ->with('uploader:id,name')
                    ->withCount('dataTerpilah')
                    ->latest()
                    ->limit(10),
            )
            ->columns([
                TextColumn::make('file_name_original')
                    ->label('Nama berkas')
                    ->wrap(),
                TextColumn::make('scan_status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'pending' => 'Diproses',
                        'success' => 'Tersimpan',
                        'failed' => 'Gagal',
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'pending' => 'warning',
                        'success' => 'success',
                        'failed' => 'danger',
                    }),
                TextColumn::make('data_terpilah_count')
                    ->label('Jumlah data')
                    ->numeric(),
                TextColumn::make('uploader.name')
                    ->label('Pengunggah')
                    ->visibleFrom('md')
                    ->placeholder('—'),
                TextColumn::make('created_at')
                    ->label('Tanggal unggah')
                    ->visibleFrom('md')
                    ->dateTime('d-m-Y H:i')
                    ->sortable(),
            ])
            ->headerActions([
                Action::make('uploadArchive')
                    ->label('Unggah arsip baru')
                    ->icon('heroicon-o-arrow-up-tray')
                    ->url(UploadArchive::getUrl())
                    ->button(),
            ])
            ->paginated(false);
    }
}
