<?php

namespace App\Filament\Resources;

use App\Filament\Resources\DataTerpilahResource\Pages;
use App\Models\DataTerpilah;
use App\Services\Archives\SelectedArchiveDataExporter;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Tables\Actions\BulkAction;
use Filament\Tables\Columns\ColumnGroup;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class DataTerpilahResource extends Resource
{
    protected static ?string $model = DataTerpilah::class;

    protected static ?string $navigationIcon = 'heroicon-o-table-cells';

    protected static ?string $navigationLabel = 'Data Terpilah';

    protected static ?string $modelLabel = 'data terpilah';

    protected static ?string $pluralModelLabel = 'data terpilah';

    protected static ?string $navigationGroup = 'Manajemen Arsip';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['arsipAsli', 'uploader']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('no_urut')
                    ->label('No. urut')
                    ->sortable(),
                ColumnGroup::make('Nomor Arsip', [
                    TextColumn::make('nomor_arsip')
                        ->label('Nomor')
                        ->searchable()
                        ->sortable()
                        ->wrap(),
                    TextColumn::make('kode_arsip')
                        ->label('Kode')
                        ->searchable()
                        ->wrap(),
                ]),
                TextColumn::make('indeks')
                    ->label('Index')
                    ->searchable()
                    ->wrap(),
                TextColumn::make('jenis_series_arsip')
                    ->label('Jenis / series arsip')
                    ->searchable()
                    ->wrap(),
                TextColumn::make('tingkat_perkembangan')
                    ->label('Tk. perkembangan')
                    ->searchable()
                    ->wrap(),
                TextColumn::make('kurun_waktu')
                    ->label('Kurun waktu')
                    ->searchable()
                    ->wrap(),
                ColumnGroup::make('Jumlah', [
                    TextColumn::make('jumlah')
                        ->label('Jumlah')
                        ->sortable(),
                    TextColumn::make('satuan')
                        ->label('Satuan')
                        ->wrap(),
                ]),
                TextColumn::make('kondisi')
                    ->label('Kondisi')
                    ->searchable()
                    ->wrap(),
                TextColumn::make('box')
                    ->label('Box')
                    ->searchable()
                    ->wrap(),
                TextColumn::make('keterangan_nasib_akhir')
                    ->label('Keterangan nasib akhir')
                    ->searchable()
                    ->wrap(),
                TextColumn::make('arsipAsli.file_name_original')
                    ->label('Berkas sumber')
                    ->searchable()
                    ->wrap(),
                TextColumn::make('uploader.name')
                    ->label('Pengunggah')
                    ->searchable()
                    ->sortable(),
            ])
            ->filters([
                Filter::make('archive_register_search')
                    ->label('Pencarian data arsip')
                    ->form([
                        TextInput::make('nomor_arsip')
                            ->label('Nomor arsip'),
                        TextInput::make('kode_arsip')
                            ->label('Kode arsip'),
                        TextInput::make('jenis_series_arsip')
                            ->label('Jenis / series arsip'),
                        TextInput::make('box')
                            ->label('Box'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['nomor_arsip'] ?? null, fn (Builder $query, string $value): Builder => $query->where('nomor_arsip', 'like', '%'.$value.'%'))
                        ->when($data['kode_arsip'] ?? null, fn (Builder $query, string $value): Builder => $query->where('kode_arsip', 'like', '%'.$value.'%'))
                        ->when($data['jenis_series_arsip'] ?? null, fn (Builder $query, string $value): Builder => $query->where('jenis_series_arsip', 'like', '%'.$value.'%'))
                        ->when($data['box'] ?? null, fn (Builder $query, string $value): Builder => $query->where('box', 'like', '%'.$value.'%'))),
                SelectFilter::make('uploader')
                    ->label('Pengunggah')
                    ->relationship('uploader', 'name')
                    ->searchable()
                    ->preload(),
            ])
            ->bulkActions([
                BulkAction::make('exportExcel')
                    ->label('Export to Excel')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('success')
                    ->action(fn (Collection $records) => app(SelectedArchiveDataExporter::class)->downloadExcel($records)),
            ])
            ->defaultSort('no_urut')
            ->selectCurrentPageOnly();
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListDataTerpilahs::route('/'),
        ];
    }
}
