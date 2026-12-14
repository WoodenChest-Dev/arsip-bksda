<?php

namespace App\Filament\Resources;

use App\Filament\Resources\DataTerpilahResource\Pages;
use App\Models\ArsipAsli;
use App\Models\DataTerpilah;
use App\Services\Archives\ArchiveActionRateLimiter;
use App\Services\Archives\ArchiveRetentionService;
use App\Services\Archives\SelectedArchiveDataExporter;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Tables\Actions\BulkAction;
use Filament\Tables\Actions\CreateAction;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Actions\ViewAction;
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
                TextColumn::make('nomor_berkas')
                    ->label('No. Berkas')
                    ->state(fn (DataTerpilah $record): ?string => $record->nomor_berkas ?? $record->nomor_arsip)
                    ->description(fn (DataTerpilah $record): ?string => $record->kode_klasifikasi ?? $record->kode_arsip)
                    ->sortable()
                    ->searchable(),
                TextColumn::make('nomor_arsip')
                    ->label('Nomor Surat / Arsip')
                    ->extraAttributes(['class' => 'font-mono'])
                    ->searchable()
                    ->sortable(),
                TextColumn::make('indeks')
                    ->label('Indeks')
                    ->state(fn (DataTerpilah $record): ?string => $record->indeks
                        ?? $record->judul_arsip)
                    ->description(function (DataTerpilah $record): ?string {
                        $value = $record->jenis_series_arsip
                            ?? $record->uraian_informasi
                            ?? $record->isi_ringkas;

                        return $value === null ? null : mb_strimwidth($value, 0, 80, '...');
                    })
                    ->tooltip(fn (DataTerpilah $record): ?string => $record->jenis_series_arsip
                        ?? $record->uraian_informasi
                        ?? $record->isi_ringkas)
                    ->searchable()
                    ->wrap(),
                TextColumn::make('tahun')
                    ->label('Tahun')
                    ->state(fn (DataTerpilah $record): ?string => $record->tahun === null ? $record->kurun_waktu : (string) $record->tahun)
                    ->sortable()
                    ->alignCenter(),
                TextColumn::make('lokasi_simpan')
                    ->label('Lokasi Simpan')
                    ->state(fn (DataTerpilah $record): ?string => collect([
                        filled($record->no_boks ?? $record->box) ? 'Box '.ltrim((string) ($record->no_boks ?? $record->box), 'Box ') : null,
                        filled($record->tempat_simpan) ? $record->tempat_simpan : null,
                    ])->filter()->implode(' / ') ?: null)
                    ->limit(25)
                    ->tooltip(fn (DataTerpilah $record): ?string => collect([
                        filled($record->no_boks ?? $record->box) ? 'Box '.ltrim((string) ($record->no_boks ?? $record->box), 'Box ') : null,
                        filled($record->tempat_simpan) ? $record->tempat_simpan : null,
                    ])->filter()->implode(' / ') ?: null)
                    ->wrap(),
                TextColumn::make('status_arsip')
                    ->label('Status')
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        'aktif' => 'Aktif',
                        'inaktif' => 'Inaktif',
                        'usul_musnah' => 'Usul Musnah',
                        default => 'Belum ditentukan',
                    })
                    ->badge()
                    ->color(fn (?string $state): string => match ($state) {
                        'aktif' => 'success',
                        'inaktif' => 'warning',
                        'usul_musnah' => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('kode_klasifikasi')
                    ->label('Kode Klasifikasi')
                    ->state(fn (DataTerpilah $record): ?string => $record->kode_klasifikasi ?? $record->kode_arsip)
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->searchable()
                    ->sortable()
                    ->wrap(),
                TextColumn::make('unit_kerja')
                    ->label('Unit Pengolah')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->searchable()
                    ->wrap(),
                TextColumn::make('tingkat_perkembangan')
                    ->label('Tingkat Perkembangan')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->searchable()
                    ->wrap(),
                TextColumn::make('keadaan')
                    ->label('Kondisi Fisik')
                    ->state(fn (DataTerpilah $record): ?string => $record->keadaan ?? $record->kondisi)
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->searchable()
                    ->wrap(),
                TextColumn::make('jumlah_fisik')
                    ->label('Jumlah')
                    ->state(fn (DataTerpilah $record): ?string => $record->jumlah_fisik
                        ?? trim(($record->jumlah ?? '').' '.($record->satuan ?? '')))
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->wrap(),
                TextColumn::make('kode_arsip')
                    ->label('Kode Tambahan')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->searchable()
                    ->extraAttributes(['class' => 'font-mono']),
                TextColumn::make('arsipAsli.file_name_original')
                    ->label('File Sumber')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->limit(30)
                    ->tooltip(fn (DataTerpilah $record): ?string => $record->arsipAsli?->file_name_original)
                    ->searchable()
                    ->wrap(),
                TextColumn::make('uploader.name')
                    ->label('Pengunggah')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->searchable()
                    ->sortable(),
            ])
            ->actions([
                ViewAction::make()
                    ->label('Lihat')
                    ->icon('heroicon-o-eye')
                    ->iconButton()
                    ->slideOver()
                    ->modalHeading('Detail arsip')
                    ->mutateRecordDataUsing(fn (DataTerpilah $record): array => [
                        'nomor_berkas' => $record->nomor_berkas ?? $record->nomor_arsip,
                        'nomor_arsip' => $record->nomor_arsip ?? $record->nomor_berkas,
                        'indeks' => $record->indeks ?? $record->judul_arsip,
                        'uraian_informasi' => $record->jenis_series_arsip ?? $record->uraian_informasi ?? $record->isi_ringkas,
                        'kode_klasifikasi' => $record->kode_klasifikasi,
                        'tahun' => $record->tahun ?? $record->kurun_waktu,
                        'lokasi_simpan' => collect([
                            filled($record->no_boks ?? $record->box) ? 'Box '.ltrim((string) ($record->no_boks ?? $record->box), 'Box ') : null,
                            filled($record->tempat_simpan) ? $record->tempat_simpan : null,
                        ])->filter()->implode(' / ') ?: null,
                        'status_arsip' => $record->status_arsip,
                        'unit_kerja' => $record->unit_kerja,
                        'tingkat_perkembangan' => $record->tingkat_perkembangan,
                        'kondisi_fisik' => $record->keadaan ?? $record->kondisi,
                        'jumlah' => $record->jumlah_fisik ?? trim(($record->jumlah ?? '').' '.($record->satuan ?? '')),
                        'kode_arsip' => $record->kode_arsip,
                        'source_file' => $record->arsipAsli?->file_name_original,
                        'uploader.name' => $record->uploader?->name,
                        'keterangan_nasib_akhir' => $record->keterangan_nasib_akhir,
                    ])
                    ->form([
                        TextInput::make('nomor_berkas')->label('No. Berkas')->disabled(),
                        TextInput::make('nomor_arsip')->label('Nomor Surat / Arsip')->disabled(),
                        Textarea::make('indeks')->label('Indeks')->disabled()->columnSpanFull(),
                        Textarea::make('uraian_informasi')->label('Jenis / Series Arsip')->disabled()->columnSpanFull(),
                        TextInput::make('kode_klasifikasi')->label('Kode Klasifikasi')->disabled(),
                        TextInput::make('tahun')->label('Tahun')->disabled(),
                        TextInput::make('lokasi_simpan')->label('Lokasi Simpan')->disabled(),
                        TextInput::make('status_arsip')->label('Status')->disabled(),
                        TextInput::make('unit_kerja')->label('Unit Pengolah')->disabled(),
                        TextInput::make('tingkat_perkembangan')->label('Tingkat Perkembangan')->disabled(),
                        TextInput::make('kondisi_fisik')->label('Kondisi Fisik')->disabled(),
                        TextInput::make('jumlah')->label('Jumlah')->disabled(),
                        TextInput::make('kode_arsip')->label('Kode Tambahan')->disabled(),
                        TextInput::make('source_file')->label('File Sumber')->disabled(),
                        TextInput::make('uploader.name')->label('Pengunggah')->disabled(),
                        Textarea::make('keterangan_nasib_akhir')->label('Keterangan Nasib Akhir')->disabled()->columnSpanFull(),
                    ]),
                EditAction::make()
                    ->label('Edit')
                    ->icon('heroicon-o-pencil-square')
                    ->iconButton()
                    ->form([
                        TextInput::make('nomor_berkas')->label('Nomor berkas'),
                        TextInput::make('nomor_arsip')->label('Nomor surat / arsip'),
                        TextInput::make('kode_klasifikasi')->label('Kode klasifikasi'),
                        Textarea::make('indeks')->label('Indeks')->rows(2),
                        Textarea::make('jenis_series_arsip')->label('Jenis / series arsip')->rows(3),
                        TextInput::make('tahun')->numeric()->integer()->label('Tahun'),
                        TextInput::make('no_boks')->label('Nomor boks'),
                        TextInput::make('tempat_simpan')->label('Lokasi simpan'),
                        Select::make('status_arsip')
                            ->label('Status')
                            ->options([
                                'aktif' => 'Aktif',
                                'inaktif' => 'Inaktif',
                                'usul_musnah' => 'Usul Musnah',
                            ]),
                    ]),
                DeleteAction::make()
                    ->label('Hapus')
                    ->icon('heroicon-o-trash')
                    ->iconButton(),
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
            ->striped()
            ->selectCurrentPageOnly();
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListDataTerpilahs::route('/'),
        ];
    }
}
