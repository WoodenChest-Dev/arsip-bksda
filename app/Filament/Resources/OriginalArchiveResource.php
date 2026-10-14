<?php

namespace App\Filament\Resources;

use App\Filament\Resources\OriginalArchiveResource\Pages;
use App\Models\ArsipAsli;
use Filament\Resources\Resource;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\BadgeColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;

class OriginalArchiveResource extends Resource
{
    protected static ?string $model = ArsipAsli::class;

    protected static ?string $navigationIcon = 'heroicon-o-archive-box';

    protected static ?string $navigationLabel = 'Arsip Original';

    protected static ?string $modelLabel = 'arsip original';

    protected static ?string $pluralModelLabel = 'arsip original';

    protected static ?string $navigationGroup = 'Manajemen Arsip';

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('file_name_original')
                    ->label('Nama berkas')
                    ->searchable()
                    ->sortable()
                    ->wrap(),
                TextColumn::make('mime_type')
                    ->label('Format')
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'application/pdf' => 'PDF',
                        'application/vnd.ms-excel' => 'XLS',
                        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'XLSX',
                        default => $state,
                    }),
                TextColumn::make('file_size_kb')
                    ->label('Ukuran')
                    ->formatStateUsing(fn (int $state): string => number_format($state / 1024, 2).' MB')
                    ->sortable(),
                BadgeColumn::make('scan_status')
                    ->label('Status pemindaian')
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'pending' => 'Diproses',
                        'success' => 'Selesai',
                        'failed' => 'Gagal',
                    })
                    ->colors([
                        'warning' => 'pending',
                        'success' => 'success',
                        'danger' => 'failed',
                    ]),
                TextColumn::make('uploader.name')
                    ->label('Pengunggah')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('data_terpilah_count')
                    ->label('Jumlah data')
                    ->counts('dataTerpilah')
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('Tanggal unggah')
                    ->dateTime('d-m-Y H:i')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('scan_status')
                    ->label('Status pemindaian')
                    ->options([
                        'pending' => 'Diproses',
                        'success' => 'Selesai',
                        'failed' => 'Gagal',
                    ]),
                SelectFilter::make('uploader')
                    ->label('Pengunggah')
                    ->relationship('uploader', 'name')
                    ->searchable()
                    ->preload(),
                Filter::make('uploaded_at')
                    ->label('Rentang tanggal unggah')
                    ->form([
                        \Filament\Forms\Components\DatePicker::make('from')
                            ->label('Dari tanggal'),
                        \Filament\Forms\Components\DatePicker::make('until')
                            ->label('Sampai tanggal'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate('created_at', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate('created_at', '<=', $date))),
            ])
            ->actions([
                Action::make('download')
                    ->label('Unduh original')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->action(function (ArsipAsli $record) {
                        $disk = Storage::disk('local');

                        abort_unless($disk->exists($record->file_path), 404, 'Berkas arsip tidak ditemukan.');

                        return $disk->download(
                            $record->file_path,
                            $record->file_name_original,
                            ['Content-Type' => $record->mime_type],
                        );
                    }),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListOriginalArchives::route('/'),
        ];
    }
}
