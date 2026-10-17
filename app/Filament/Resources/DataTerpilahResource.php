<?php

namespace App\Filament\Resources;

use App\Filament\Resources\DataTerpilahResource\Pages;
use App\Models\ArsipAsli;
use App\Models\DataTerpilah;
use App\Services\Archives\ArchiveActionRateLimiter;
use App\Services\Archives\SelectedArchiveDataExporter;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Actions\BulkAction;
use Filament\Tables\Actions\CreateAction;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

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
                Stack::make([
                    TextColumn::make('mobile_archive_identifier')
                        ->label('Nomor arsip')
                        ->state(fn (DataTerpilah $record): string => trim(($record->no_urut === null ? '' : $record->no_urut.'. ').($record->nomor_arsip ?? '')) ?: 'Nomor arsip belum diisi')
                        ->weight(FontWeight::Bold)
                        ->description(fn (DataTerpilah $record): ?string => filled($record->kode_arsip) ? 'Kode: '.$record->kode_arsip : null)
                        ->wrap(),
                    TextColumn::make('mobile_archive_description')
                        ->label('Uraian arsip')
                        ->state(fn (DataTerpilah $record): string => $record->indeks ?: 'Index belum diisi')
                        ->description(fn (DataTerpilah $record): ?string => filled($record->jenis_series_arsip) ? 'Jenis / series: '.$record->jenis_series_arsip : null)
                        ->wrap(),
                    TextColumn::make('mobile_archive_period')
                        ->label('Kurun waktu')
                        ->state(fn (DataTerpilah $record): string => $record->kurun_waktu ?: 'Kurun waktu belum diisi')
                        ->description(fn (DataTerpilah $record): ?string => filled($record->jumlah)
                            ? 'Jumlah: '.$record->jumlah.($record->satuan === null ? '' : ' '.$record->satuan)
                            : null)
                        ->wrap(),
                    TextColumn::make('mobile_archive_condition')
                        ->label('Kondisi arsip')
                        ->state(fn (DataTerpilah $record): string => $record->kondisi ?: 'Kondisi belum diisi')
                        ->description(fn (DataTerpilah $record): ?string => collect([
                            filled($record->box) ? 'Box: '.$record->box : null,
                            filled($record->keterangan_nasib_akhir) ? 'Nasib akhir: '.$record->keterangan_nasib_akhir : null,
                        ])->filter()->implode(' · ') ?: null)
                        ->wrap(),
                    TextColumn::make('mobile_archive_source')
                        ->label('Berkas sumber')
                        ->state(fn (DataTerpilah $record): string => $record->arsipAsli?->file_name_original ?? 'Berkas sumber tidak tersedia')
                        ->description(fn (DataTerpilah $record): ?string => $record->uploader?->name === null ? null : 'Pengunggah: '.$record->uploader->name)
                        ->wrap(),
                ])->extraAttributes(['class' => 'md:hidden']),
                TextColumn::make('no_urut')
                    ->label('No. urut')
                    ->visibleFrom('md')
                    ->sortable(),
                TextColumn::make('nomor_arsip')
                    ->label('Nomor arsip')
                    ->visibleFrom('md')
                    ->searchable()
                    ->sortable()
                    ->wrap(),
                TextColumn::make('kode_arsip')
                    ->label('Kode arsip')
                    ->visibleFrom('md')
                    ->searchable()
                    ->wrap(),
                TextColumn::make('indeks')
                    ->label('Index')
                    ->visibleFrom('md')
                    ->searchable()
                    ->wrap(),
                TextColumn::make('jenis_series_arsip')
                    ->label('Jenis / series arsip')
                    ->visibleFrom('md')
                    ->searchable()
                    ->wrap(),
                TextColumn::make('tingkat_perkembangan')
                    ->label('Tk. perkembangan')
                    ->visibleFrom('md')
                    ->searchable()
                    ->wrap(),
                TextColumn::make('kurun_waktu')
                    ->label('Kurun waktu')
                    ->visibleFrom('md')
                    ->searchable()
                    ->wrap(),
                TextColumn::make('jumlah')
                    ->label('Jumlah')
                    ->visibleFrom('md')
                    ->sortable(),
                TextColumn::make('satuan')
                    ->label('Satuan')
                    ->visibleFrom('md')
                    ->wrap(),
                TextColumn::make('kondisi')
                    ->label('Kondisi')
                    ->visibleFrom('md')
                    ->searchable()
                    ->wrap(),
                TextColumn::make('box')
                    ->label('Box')
                    ->visibleFrom('md')
                    ->searchable()
                    ->wrap(),
                TextColumn::make('keterangan_nasib_akhir')
                    ->label('Keterangan nasib akhir')
                    ->visibleFrom('md')
                    ->searchable()
                    ->wrap(),
                TextColumn::make('arsipAsli.file_name_original')
                    ->label('Berkas sumber')
                    ->visibleFrom('md')
                    ->searchable()
                    ->wrap(),
                TextColumn::make('uploader.name')
                    ->label('Pengunggah')
                    ->visibleFrom('md')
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
            ->headerActions([
                CreateAction::make('createManual')
                    ->label('Tambah data manual')
                    ->icon('heroicon-o-pencil-square')
                    ->modalHeading('Tambah data arsip secara manual')
                    ->modalDescription('Unggah berkas arsip terlebih dahulu. Data yang Anda isi akan langsung disimpan dan ditautkan ke berkas tersebut.')
                    ->form([
                        Select::make('file_id')
                            ->label('Berkas sumber')
                            ->required()
                            ->rules([
                                Rule::exists('arsip_asli', 'id')
                                    ->where('uploader_id', auth()->id()),
                            ])
                            ->searchable()
                            ->getSearchResultsUsing(fn (string $search): array => ArsipAsli::query()
                                ->where('uploader_id', auth()->id())
                                ->where('file_name_original', 'like', '%'.$search.'%')
                                ->latest()
                                ->limit(50)
                                ->pluck('file_name_original', 'id')
                                ->all())
                            ->getOptionLabelUsing(fn ($value): ?string => ArsipAsli::query()
                                ->where('uploader_id', auth()->id())
                                ->whereKey($value)
                                ->value('file_name_original'))
                            ->helperText('Hanya berkas yang Anda unggah yang dapat dipilih.'),
                        TextInput::make('no_urut')
                            ->label('No. urut')
                            ->numeric()
                            ->integer()
                            ->minValue(1),
                        TextInput::make('nomor_arsip')
                            ->label('Nomor arsip')
                            ->maxLength(100),
                        TextInput::make('kode_arsip')
                            ->label('Kode arsip')
                            ->maxLength(100),
                        Textarea::make('indeks')
                            ->label('Index / uraian arsip')
                            ->required()
                            ->rows(2),
                        Textarea::make('jenis_series_arsip')
                            ->label('Jenis / series arsip')
                            ->rows(2),
                        TextInput::make('tingkat_perkembangan')
                            ->label('Tingkat perkembangan')
                            ->maxLength(100),
                        TextInput::make('kurun_waktu')
                            ->label('Kurun waktu')
                            ->maxLength(100),
                        TextInput::make('jumlah')
                            ->label('Jumlah')
                            ->maxLength(50),
                        TextInput::make('satuan')
                            ->label('Satuan')
                            ->maxLength(50),
                        TextInput::make('kondisi')
                            ->label('Kondisi')
                            ->maxLength(100),
                        Textarea::make('box')
                            ->label('Box')
                            ->rows(2),
                        Textarea::make('keterangan_nasib_akhir')
                            ->label('Keterangan nasib akhir')
                            ->rows(2),
                    ])
                    ->using(function (array $data): DataTerpilah {
                        return DB::transaction(function () use ($data): DataTerpilah {
                            $archive = ArsipAsli::query()
                                ->lockForUpdate()
                                ->findOrFail($data['file_id']);

                            Gate::authorize('update', $archive);

                            return $archive->dataTerpilah()->create([
                                'uploader_id' => auth()->id(),
                                'no_urut' => filled($data['no_urut'] ?? null) ? (int) $data['no_urut'] : null,
                                'nomor_arsip' => filled($data['nomor_arsip'] ?? null) ? trim($data['nomor_arsip']) : null,
                                'kode_arsip' => filled($data['kode_arsip'] ?? null) ? trim($data['kode_arsip']) : null,
                                'indeks' => trim($data['indeks']),
                                'jenis_series_arsip' => filled($data['jenis_series_arsip'] ?? null) ? trim($data['jenis_series_arsip']) : null,
                                'tingkat_perkembangan' => filled($data['tingkat_perkembangan'] ?? null) ? trim($data['tingkat_perkembangan']) : null,
                                'kurun_waktu' => filled($data['kurun_waktu'] ?? null) ? trim($data['kurun_waktu']) : null,
                                'jumlah' => filled($data['jumlah'] ?? null) ? trim($data['jumlah']) : null,
                                'satuan' => filled($data['satuan'] ?? null) ? trim($data['satuan']) : null,
                                'kondisi' => filled($data['kondisi'] ?? null) ? trim($data['kondisi']) : null,
                                'box' => filled($data['box'] ?? null) ? trim($data['box']) : null,
                                'keterangan_nasib_akhir' => filled($data['keterangan_nasib_akhir'] ?? null)
                                    ? trim($data['keterangan_nasib_akhir'])
                                    : null,
                                'raw_json' => null,
                            ]);
                        });
                    }),
            ])
            ->bulkActions([
                BulkAction::make('exportExcel')
                    ->label('Export to Excel')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('success')
                    ->action(function (Collection $records) {
                        app(ArchiveActionRateLimiter::class)->ensureAllowed('export');

                        return app(SelectedArchiveDataExporter::class)->downloadExcel($records);
                    }),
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
