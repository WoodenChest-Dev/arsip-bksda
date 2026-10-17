<?php

namespace App\Filament\Resources;

use App\Filament\Resources\OriginalArchiveResource\Pages;
use App\Models\ArsipAsli;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\BadgeColumn;
use Filament\Tables\Columns\Layout\Stack;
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

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['uploader:id,name'])
            ->withCount('dataTerpilah');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Stack::make([
                    TextColumn::make('mobile_archive_file')
                        ->label('Nama berkas')
                        ->state(fn (ArsipAsli $record): string => $record->file_name_original)
                        ->weight(FontWeight::Bold)
                        ->description(fn (ArsipAsli $record): string => match ($record->mime_type) {
                            'application/pdf' => 'PDF',
                            'application/vnd.ms-excel' => 'XLS',
                            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'XLSX',
                            default => $record->mime_type,
                        }. ' · '.number_format($record->file_size_kb / 1024, 2).' MB')
                        ->wrap(),
                    TextColumn::make('mobile_archive_status')
                        ->label('Status')
                        ->state(fn (ArsipAsli $record): string => match ($record->scan_status) {
                            'pending' => 'Diproses',
                            'success' => 'Tersimpan',
                            'failed' => 'Gagal',
                        })
                        ->badge()
                        ->color(fn (ArsipAsli $record): string => match ($record->scan_status) {
                            'pending' => 'warning',
                            'success' => 'success',
                            'failed' => 'danger',
                        }),
                    TextColumn::make('mobile_archive_data_count')
                        ->label('Jumlah data terpilah')
                        ->state(fn (ArsipAsli $record): string => 'Data terpilah: '.number_format($record->data_terpilah_count, 0, ',', '.')),
                    TextColumn::make('mobile_archive_uploaded_at')
                        ->label('Tanggal unggah')
                        ->state(fn (ArsipAsli $record): string => 'Diunggah '.$record->created_at->format('d-m-Y H:i')),
                ])->extraAttributes(['class' => 'md:hidden']),
                TextColumn::make('file_name_original')
                    ->label('Nama berkas')
                    ->visibleFrom('md')
                    ->searchable()
                    ->sortable()
                    ->wrap(),
                TextColumn::make('mime_type')
                    ->label('Format')
                    ->visibleFrom('md')
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'application/pdf' => 'PDF',
                        'application/vnd.ms-excel' => 'XLS',
                        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'XLSX',
                        default => $state,
                    }),
                TextColumn::make('file_size_kb')
                    ->label('Ukuran')
                    ->visibleFrom('md')
                    ->formatStateUsing(fn (int $state): string => number_format($state / 1024, 2).' MB')
                    ->sortable(),
                BadgeColumn::make('scan_status')
                    ->label('Status pemindaian')
                    ->visibleFrom('md')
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
                    ->visibleFrom('md')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('data_terpilah_count')
                    ->label('Jumlah data')
                    ->visibleFrom('md')
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('Tanggal unggah')
                    ->visibleFrom('md')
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
                        DatePicker::make('from')
                            ->label('Dari tanggal'),
                        DatePicker::make('until')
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
