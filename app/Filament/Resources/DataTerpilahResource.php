<?php

namespace App\Filament\Resources;

use App\Filament\Resources\DataTerpilahResource\Pages;
use App\Filament\Tables\Columns\LayoutAwareToggleableTextColumn;
use App\Models\ArsipAsli;
use App\Models\DataTerpilah;
use App\Services\Archives\ArchiveActionRateLimiter;
use App\Services\Archives\ArchiveRetentionService;
use App\Services\Archives\SelectedArchiveDataExporter;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Actions\BulkAction;
use Filament\Tables\Actions\CreateAction;
use Filament\Tables\Columns\Layout\Grid;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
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
        $toggleableColumn = fn (string $name): TextColumn => LayoutAwareToggleableTextColumn::make($name)
            ->toggleable(isToggledHiddenByDefault: true)
            ->visible(fn (HasTable $livewire): bool => ! $livewire->isTableColumnToggledHidden($name));
        $mobileCardFieldAttributes = [
            'class' => 'rounded-lg border border-gray-200 p-3 dark:border-white/10',
        ];
        $desktopColumns = [
            $toggleableColumn('no_urut')
                ->label('No. urut')
                ->visibleFrom('md')
                ->sortable(),
            TextColumn::make('nomor_berkas')
                ->label('No.')
                ->state(fn (DataTerpilah $record): ?string => $record->nomor_berkas ?? $record->nomor_arsip)
                ->visibleFrom('md')
                ->sortable()
                ->wrap(),
            TextColumn::make('tahun')
                ->label('Tahun')
                ->state(fn (DataTerpilah $record): ?string => $record->tahun === null ? $record->kurun_waktu : (string) $record->tahun)
                ->visibleFrom('md')
                ->sortable(),
            $toggleableColumn('unit_kerja')
                ->label('Unit kerja')
                ->visibleFrom('md')
                ->searchable()
                ->wrap(),
            TextColumn::make('kode_klasifikasi')
                ->label('Kode klasifikasi')
                ->state(fn (DataTerpilah $record): ?string => $record->kode_klasifikasi ?? $record->kode_arsip)
                ->visibleFrom('md')
                ->searchable()
                ->wrap(),
            TextColumn::make('judul_arsip')
                ->label('Indeks')
                ->state(fn (DataTerpilah $record): ?string => $record->judul_arsip ?? $record->indeks)
                ->visibleFrom('md')
                ->searchable()
                ->wrap(),
            TextColumn::make('isi_ringkas')
                ->label('Isi ringkas')
                ->visibleFrom('md')
                ->limit(80)
                ->wrap(),
            TextColumn::make('tanggal_arsip')
                ->label('Tanggal')
                ->visibleFrom('md')
                ->wrap(),
            $toggleableColumn('tingkat_perkembangan')
                ->label('Tk. perkembangan')
                ->visibleFrom('md')
                ->searchable()
                ->wrap(),
            $toggleableColumn('keadaan')
                ->label('Keadaan')
                ->state(fn (DataTerpilah $record): ?string => $record->keadaan ?? $record->kondisi)
                ->visibleFrom('md')
                ->searchable()
                ->wrap(),
            $toggleableColumn('jumlah_fisik')
                ->label('Jumlah')
                ->state(fn (DataTerpilah $record): ?string => $record->jumlah_fisik
                    ?? trim(($record->jumlah ?? '').' '.($record->satuan ?? '')))
                ->visibleFrom('md')
                ->wrap(),
            TextColumn::make('no_boks')
                ->label('No. Boks')
                ->state(fn (DataTerpilah $record): ?string => $record->no_boks ?? $record->box)
                ->visibleFrom('md')
                ->searchable()
                ->wrap(),
            $toggleableColumn('tempat_simpan')
                ->label('Tempat simpan')
                ->visibleFrom('md')
                ->wrap(),
            TextColumn::make('status_arsip')
                ->label('Status JRA')
                ->formatStateUsing(fn (?string $state): string => match ($state) {
                    'aktif' => 'Aktif',
                    'inaktif' => 'Inaktif',
                    'usul_musnah' => 'Usul Musnah',
                    default => 'Belum ditentukan',
                })
                ->visibleFrom('md')
                ->badge(),
            $toggleableColumn('rute_arsip')
                ->label('Rute arsip')
                ->visibleFrom('md')
                ->wrap(),
            $toggleableColumn('nomor_arsip')
                ->label('Nomor arsip (data lama)')
                ->searchable(),
            $toggleableColumn('kode_arsip')
                ->label('Kode arsip (data lama)')
                ->searchable(),
            $toggleableColumn('arsipAsli.file_name_original')
                ->label('Berkas sumber')
                ->visibleFrom('md')
                ->searchable()
                ->wrap(),
            $toggleableColumn('uploader.name')
                ->label('Pengunggah')
                ->visibleFrom('md')
                ->searchable()
                ->sortable(),
        ];

        return $table
            ->columns([
                Grid::make(['default' => 2])->schema([
                    TextColumn::make('mobile_archive_identifier')
                        ->label('Nomor arsip')
                        ->state(fn (DataTerpilah $record): string => $record->nomor_berkas ?? $record->nomor_arsip ?? 'Belum diisi')
                        ->prefix('No.: ')
                        ->weight(FontWeight::Bold)
                        ->description(fn (DataTerpilah $record): ?string => collect([
                            filled($record->no_urut) ? 'No. urut: '.$record->no_urut : null,
                            filled($record->kode_klasifikasi ?? $record->kode_arsip) ? 'Kode klasifikasi: '.($record->kode_klasifikasi ?? $record->kode_arsip) : null,
                        ])->filter()->implode(' · ') ?: null)
                        ->wrap()
                        ->extraAttributes($mobileCardFieldAttributes),
                    TextColumn::make('mobile_archive_description')
                        ->label('Uraian arsip')
                        ->state(fn (DataTerpilah $record): string => $record->judul_arsip ?? $record->indeks ?? 'Indeks belum diisi')
                        ->prefix('Indeks: ')
                        ->description(fn (DataTerpilah $record): string => 'Isi ringkas: '.($record->isi_ringkas ?? 'Belum diisi'))
                        ->weight(FontWeight::Medium)
                        ->wrap()
                        ->columnSpanFull()
                        ->extraAttributes($mobileCardFieldAttributes),
                    TextColumn::make('mobile_archive_period')
                        ->label('Tanggal / tahun')
                        ->state(fn (DataTerpilah $record): string => $record->tanggal_arsip ?? (string) ($record->tahun ?? $record->kurun_waktu ?? 'Belum diisi'))
                        ->prefix(fn (DataTerpilah $record): string => filled($record->tanggal_arsip) ? 'Tanggal: ' : 'Tahun: ')
                        ->description(fn (DataTerpilah $record): ?string => filled($record->jumlah_fisik ?? $record->jumlah)
                            ? 'Jumlah: '.($record->jumlah_fisik ?? trim(($record->jumlah ?? '').' '.($record->satuan ?? '')))
                            : null)
                        ->wrap()
                        ->extraAttributes($mobileCardFieldAttributes),
                    TextColumn::make('mobile_archive_condition')
                        ->label('Status arsip')
                        ->state(fn (DataTerpilah $record): string => match ($record->status_arsip) {
                            'aktif' => 'Aktif',
                            'inaktif' => 'Inaktif',
                            'usul_musnah' => 'Usul Musnah',
                            default => 'Belum ditentukan',
                        })
                        ->prefix('Status JRA: ')
                        ->description(fn (DataTerpilah $record): ?string => collect([
                            filled($record->no_boks ?? $record->box) ? 'No. Boks: '.($record->no_boks ?? $record->box) : null,
                            filled($record->keadaan ?? $record->kondisi) ? 'Keadaan: '.($record->keadaan ?? $record->kondisi) : null,
                        ])->filter()->implode(' · ') ?: null)
                        ->badge()
                        ->color(fn (?string $state): string => match ($state) {
                            'Aktif' => 'success',
                            'Inaktif' => 'warning',
                            'Usul Musnah' => 'danger',
                            default => 'gray',
                        })
                        ->wrap()
                        ->extraAttributes($mobileCardFieldAttributes),
                    TextColumn::make('mobile_archive_storage')
                        ->label('Tempat simpan')
                        ->state(fn (DataTerpilah $record): string => $record->tempat_simpan ?? 'Belum diisi')
                        ->prefix('Tempat simpan: ')
                        ->wrap()
                        ->extraAttributes($mobileCardFieldAttributes),
                    TextColumn::make('mobile_archive_source')
                        ->label('Berkas sumber')
                        ->state(fn (DataTerpilah $record): string => $record->arsipAsli?->file_name_original ?? 'Berkas sumber tidak tersedia')
                        ->prefix('Berkas sumber: ')
                        ->description(fn (DataTerpilah $record): ?string => $record->uploader?->name === null ? null : 'Pengunggah: '.$record->uploader->name)
                        ->wrap()
                        ->columnSpanFull()
                        ->extraAttributes($mobileCardFieldAttributes),
                ])->extraAttributes(['class' => 'md:hidden']),
                Grid::make(['default' => 1, 'md' => 4, '2xl' => 6])
                    ->schema($desktopColumns)
                    ->extraAttributes(['class' => 'hidden md:block']),
            ])
            ->header(fn () => view('filament.tables.data-terpilah-column-headers', [
                'columns' => array_values(array_filter(
                    $desktopColumns,
                    fn (TextColumn $column): bool => $column->isVisible() && ! $column->isToggledHidden(),
                )),
            ]))
            ->striped()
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
                SelectFilter::make('tahun')
                    ->label('Tahun')
                    ->options(fn (): array => DataTerpilah::query()
                        ->whereNotNull('tahun')
                        ->distinct()
                        ->orderByDesc('tahun')
                        ->pluck('tahun', 'tahun')
                        ->mapWithKeys(static fn (int|string $year): array => [(string) $year => (string) $year])
                        ->all()),
                SelectFilter::make('no_boks')
                    ->label('No. Boks')
                    ->options(fn (): array => DataTerpilah::query()
                        ->whereNotNull('no_boks')
                        ->distinct()
                        ->orderBy('no_boks')
                        ->pluck('no_boks', 'no_boks')
                        ->all()),
                SelectFilter::make('kode_klasifikasi')
                    ->label('Kode Klasifikasi')
                    ->options(fn (): array => DataTerpilah::query()
                        ->whereNotNull('kode_klasifikasi')
                        ->distinct()
                        ->orderBy('kode_klasifikasi')
                        ->pluck('kode_klasifikasi', 'kode_klasifikasi')
                        ->all()),
                SelectFilter::make('status_arsip')
                    ->label('Status Arsip')
                    ->options([
                        'aktif' => 'Aktif',
                        'inaktif' => 'Inaktif',
                        'usul_musnah' => 'Usul Musnah',
                    ]),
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
                        TextInput::make('nomor_berkas')
                            ->label('No.')
                            ->maxLength(100),
                        TextInput::make('tahun')
                            ->label('Tahun')
                            ->numeric()
                            ->integer()
                            ->minValue(1900)
                            ->maxValue(2200),
                        TextInput::make('unit_kerja')
                            ->label('Unit kerja')
                            ->default('BKSDA Jakarta')
                            ->maxLength(255),
                        TextInput::make('kode_klasifikasi')
                            ->label('Kode klasifikasi')
                            ->maxLength(100),
                        Textarea::make('judul_arsip')
                            ->label('Indeks')
                            ->required()
                            ->rows(2),
                        Textarea::make('isi_ringkas')
                            ->label('Isi ringkas')
                            ->rows(2),
                        TextInput::make('tanggal_arsip')
                            ->label('Tanggal')
                            ->maxLength(100),
                        TextInput::make('tingkat_perkembangan')
                            ->label('Tingkat perkembangan')
                            ->maxLength(100),
                        TextInput::make('keadaan')
                            ->label('Keadaan')
                            ->default('Baik')
                            ->maxLength(100),
                        TextInput::make('jumlah_fisik')
                            ->label('Jumlah')
                            ->maxLength(50),
                        TextInput::make('no_boks')
                            ->label('No. boks')
                            ->maxLength(100),
                        TextInput::make('tempat_simpan')
                            ->label('Tempat simpan')
                            ->default('Ruang Arsip BKSDA Jakarta')
                            ->maxLength(255),
                        TextInput::make('rute_arsip')
                            ->label('Rute arsip')
                            ->maxLength(255),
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
                                'nomor_berkas' => filled($data['nomor_berkas'] ?? null) ? trim($data['nomor_berkas']) : null,
                                'tahun' => filled($data['tahun'] ?? null) ? (int) $data['tahun'] : null,
                                'unit_kerja' => filled($data['unit_kerja'] ?? null) ? trim($data['unit_kerja']) : 'BKSDA Jakarta',
                                'kode_klasifikasi' => filled($data['kode_klasifikasi'] ?? null) ? trim($data['kode_klasifikasi']) : null,
                                'judul_arsip' => trim($data['judul_arsip']),
                                'isi_ringkas' => filled($data['isi_ringkas'] ?? null) ? trim($data['isi_ringkas']) : null,
                                'tanggal_arsip' => filled($data['tanggal_arsip'] ?? null) ? trim($data['tanggal_arsip']) : null,
                                'tingkat_perkembangan' => filled($data['tingkat_perkembangan'] ?? null) ? trim($data['tingkat_perkembangan']) : null,
                                'keadaan' => filled($data['keadaan'] ?? null) ? trim($data['keadaan']) : 'Baik',
                                'jumlah_fisik' => filled($data['jumlah_fisik'] ?? null) ? trim($data['jumlah_fisik']) : null,
                                'no_boks' => filled($data['no_boks'] ?? null) ? trim($data['no_boks']) : null,
                                'tempat_simpan' => filled($data['tempat_simpan'] ?? null)
                                    ? trim($data['tempat_simpan'])
                                    : 'Ruang Arsip BKSDA Jakarta',
                                'rute_arsip' => filled($data['rute_arsip'] ?? null) ? trim($data['rute_arsip']) : null,
                                'status_arsip' => app(ArchiveRetentionService::class)->statusForYear(
                                    filled($data['tahun'] ?? null) ? (int) $data['tahun'] : null,
                                ),
                                'is_lengkap' => filled($data['isi_ringkas'] ?? null),
                                'nomor_arsip' => filled($data['nomor_berkas'] ?? null) ? trim($data['nomor_berkas']) : null,
                                'kode_arsip' => filled($data['kode_klasifikasi'] ?? null) ? trim($data['kode_klasifikasi']) : null,
                                'indeks' => trim($data['judul_arsip']),
                                'kurun_waktu' => filled($data['tahun'] ?? null) ? (string) $data['tahun'] : null,
                                'kondisi' => filled($data['keadaan'] ?? null) ? trim($data['keadaan']) : 'Baik',
                                'jumlah' => filled($data['jumlah_fisik'] ?? null) ? trim($data['jumlah_fisik']) : null,
                                'box' => filled($data['no_boks'] ?? null) ? trim($data['no_boks']) : null,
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
                BulkAction::make('exportPdf')
                    ->label('Export to PDF')
                    ->icon('heroicon-o-document-arrow-down')
                    ->color('warning')
                    ->action(function (Collection $records) {
                        app(ArchiveActionRateLimiter::class)->ensureAllowed('export');

                        return app(SelectedArchiveDataExporter::class)->downloadPdf($records);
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
