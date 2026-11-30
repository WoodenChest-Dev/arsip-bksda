<?php

namespace App\Filament\Pages;

use App\Models\ArsipAsli;
use App\Models\DataTerpilah;
use App\Services\Archives\ArchiveRetentionService;
use App\Jobs\ProcessArchiveExtraction;
use Filament\Forms\Components\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;

class ReviewArchive extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $slug = 'review-archive/{archive}';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Tinjau Hasil Pemindaian';

    protected static string $view = 'filament.pages.review-archive';

    #[Locked]
    public int $archiveId;

    #[Locked]
    public string $fileName;

    #[Locked]
    public string $previewUrl;

    #[Locked]
    public bool $isPdf;

    #[Locked]
    public string $scanStatus;

    #[Locked]
    public bool $alreadySubmitted = false;

    #[Locked]
    public bool $canUseAi = false;

    #[Locked]
    public bool $showDuplicateConfirmation = false;

    /**
     * @var list<int>
     */
    #[Locked]
    public array $duplicateWarnings = [];

    public ?array $data = [];

    public function mount(int $archive): void
    {
        $record = $this->findOwnedArchive($archive);
        $this->archiveId = $record->id;
        $this->fileName = $record->file_name_original;
        $this->previewUrl = route('archives.preview', ['archive' => $record]);
        $this->isPdf = $record->mime_type === 'application/pdf';
        $this->scanStatus = $record->scan_status;
        $this->alreadySubmitted = $record->dataTerpilah()->exists();
        $this->canUseAi = $record->scan_status === 'success'
            && ! $this->alreadySubmitted
            && mb_strtolower(pathinfo($record->file_name_original, PATHINFO_EXTENSION)) === 'pdf'
            && filled($record->teks_mentah);

        $records = $record->scan_status === 'success' && ! $this->alreadySubmitted
            ? ($record->hasil_pemindaian ?? [])
            : [];
        $records = array_map(static function (array $result): array {
            $result['sumber_ekstraksi'] ??= data_get($result, 'raw_json.sumber_ekstraksi', 'AI Fallback');
            $result['butuh_verifikasi'] ??= in_array(
                $result['sumber_ekstraksi'],
                ['Tesseract OCR', 'AI Fallback'],
                true,
            );
            $result['nomor_berkas'] ??= $result['nomor_arsip'] ?? null;
            $result['tahun'] ??= isset($result['kurun_waktu']) && ctype_digit((string) $result['kurun_waktu'])
                ? (int) $result['kurun_waktu']
                : null;
            $result['unit_kerja'] ??= 'BKSDA Jakarta';
            $result['kode_klasifikasi'] ??= $result['kode_arsip'] ?? null;
            $result['judul_arsip'] ??= $result['indeks'] ?? null;
            $result['keadaan'] ??= $result['kondisi'] ?? 'Baik';
            $result['jumlah_fisik'] ??= trim(implode(' ', array_filter([
                $result['jumlah'] ?? null,
                $result['satuan'] ?? null,
            ]))) ?: null;
            $result['no_boks'] ??= $result['box'] ?? null;
            $result['tempat_simpan'] ??= 'Ruang Arsip BKSDA Jakarta';

            return $result;
        }, $records);

        $this->form->fill([
            'records' => $records,
        ]);
    }

    public function form(Form $form): Form
    {
        $verificationInputAttributes = static fn (Get $get): array => (bool) $get('butuh_verifikasi')
            ? ['class' => 'border-amber-500 ring-1 ring-amber-500']
            : [];

        return $form
            ->schema([
                Repeater::make('records')
                    ->label('Hasil ekstraksi')
                    ->schema([
                        Placeholder::make('verification_warning')
                            ->label('Peringatan')
                            ->content('Perlu Cek Fisik')
                            ->extraAttributes([
                                'class' => 'rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-sm font-medium text-amber-900 dark:border-amber-700 dark:bg-amber-400/10 dark:text-amber-200',
                            ])
                            ->visible(fn (Get $get): bool => (bool) $get('butuh_verifikasi')),
                        TextInput::make('no_urut')
                            ->label('No. urut')
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->maxValue(4294967295)
                            ->extraInputAttributes($verificationInputAttributes, merge: true),
                        TextInput::make('nomor_berkas')
                            ->label('No. berkas')
                            ->maxLength(100)
                            ->extraInputAttributes($verificationInputAttributes, merge: true),
                        TextInput::make('tahun')
                            ->label('Tahun')
                            ->numeric()
                            ->integer()
                            ->minValue(1900)
                            ->maxValue(2200)
                            ->extraInputAttributes($verificationInputAttributes, merge: true),
                        TextInput::make('unit_kerja')
                            ->label('Unit kerja')
                            ->maxLength(255)
                            ->extraInputAttributes($verificationInputAttributes, merge: true),
                        TextInput::make('kode_klasifikasi')
                            ->label('Kode klasifikasi')
                            ->maxLength(100)
                            ->extraInputAttributes($verificationInputAttributes, merge: true),
                        TextInput::make('judul_arsip')
                            ->label('Indeks')
                            ->maxLength(255)
                            ->extraInputAttributes($verificationInputAttributes, merge: true),
                        Textarea::make('isi_ringkas')
                            ->label('Isi ringkas')
                            ->rows(3)
                            ->extraInputAttributes($verificationInputAttributes, merge: true),
                        TextInput::make('tanggal_arsip')
                            ->label('Tanggal')
                            ->maxLength(100)
                            ->extraInputAttributes($verificationInputAttributes, merge: true),
                        TextInput::make('tingkat_perkembangan')
                            ->label('Tk. perkembangan')
                            ->maxLength(100)
                            ->extraInputAttributes($verificationInputAttributes, merge: true),
                        TextInput::make('keadaan')
                            ->label('Keadaan')
                            ->maxLength(100)
                            ->extraInputAttributes($verificationInputAttributes, merge: true),
                        TextInput::make('jumlah_fisik')
                            ->label('Jumlah')
                            ->maxLength(50)
                            ->extraInputAttributes($verificationInputAttributes, merge: true),
                        TextInput::make('no_boks')
                            ->label('No. boks')
                            ->maxLength(100)
                            ->extraInputAttributes($verificationInputAttributes, merge: true),
                        TextInput::make('tempat_simpan')
                            ->label('Tempat simpan')
                            ->maxLength(255)
                            ->extraInputAttributes($verificationInputAttributes, merge: true),
                        Hidden::make('nomor_arsip'),
                        Hidden::make('kode_arsip'),
                        Hidden::make('indeks'),
                        Hidden::make('jenis_series_arsip'),
                        Hidden::make('kurun_waktu'),
                        Hidden::make('jumlah'),
                        Hidden::make('satuan'),
                        Hidden::make('kondisi'),
                        Hidden::make('box'),
                        Hidden::make('keterangan_nasib_akhir'),
                        Hidden::make('rute_arsip'),
                        Hidden::make('sumber_ekstraksi')
                            ->rules([
                                'nullable',
                                'string',
                                Rule::in(['Regex Lokal', 'Tesseract OCR', 'AI Fallback', 'Excel Import']),
                            ]),
                        Hidden::make('butuh_verifikasi')
                            ->default(false)
                            ->rules(['boolean']),
                        Hidden::make('raw_json')
                            ->rules(['nullable', 'array']),
                    ])
                    ->columns([
                        'default' => 1,
                        'md' => 3,
                    ])
                    ->minItems(1)
                    ->addActionLabel('Tambah Baris Manual')
                    ->deleteAction(fn (Action $action) => $action->label('Hapus Baris')),
            ])
            ->statePath('data');
    }

    public function submit(): void
    {
        $this->saveReviewedRecords(confirmDuplicates: false);
    }

    public function reprocessWithAi(): void
    {
        $archive = $this->findOwnedArchive($this->archiveId);

        if (
            mb_strtolower(pathinfo($archive->file_name_original, PATHINFO_EXTENSION)) !== 'pdf'
            || blank($archive->teks_mentah)
        ) {
            Notification::make()
                ->title('Teks PDF belum tersedia untuk dirapikan dengan AI')
                ->warning()
                ->send();

            return;
        }

        $usedOcr = collect($archive->hasil_pemindaian ?? [])
            ->contains(static fn (array $record): bool => ($record['sumber_ekstraksi'] ?? null) === 'Tesseract OCR');

        $queued = DB::transaction(function () use ($usedOcr): bool {
            $archive = $this->findOwnedArchive($this->archiveId, lock: true);

            if (
                $archive->scan_status !== 'success'
                || $archive->dataTerpilah()->exists()
                || $archive->hasil_pemindaian === null
            ) {
                return false;
            }

            $archive->update(['scan_status' => 'pending']);
            ProcessArchiveExtraction::dispatch($archive->id, $usedOcr, true);

            return true;
        });

        if (! $queued) {
            Notification::make()
                ->title('Hasil arsip tidak lagi tersedia untuk diproses ulang')
                ->warning()
                ->send();

            return;
        }

        $this->scanStatus = 'pending';
        $this->canUseAi = false;

        Notification::make()
            ->title('Pemrosesan ulang dengan AI dimulai')
            ->body('Hasil terbaru akan tersedia setelah antrean selesai.')
            ->success()
            ->send();

        $this->redirect(UploadArchive::getUrl(), navigate: true);
    }

    public function confirmDuplicateSubmission(): void
    {
        if (! $this->showDuplicateConfirmation) {
            return;
        }

        $this->saveReviewedRecords(confirmDuplicates: true);
    }

    public function updatedData(): void
    {
        $this->showDuplicateConfirmation = false;
        $this->duplicateWarnings = [];
    }

    private function saveReviewedRecords(bool $confirmDuplicates): void
    {
        $archive = $this->findOwnedArchive($this->archiveId);

        if ($archive->scan_status !== 'success') {
            Notification::make()
                ->title('Hasil pemindaian belum siap ditinjau')
                ->warning()
                ->send();

            return;
        }

        if ($archive->dataTerpilah()->exists() || $archive->hasil_pemindaian === null) {
            $this->alreadySubmitted = true;

            Notification::make()
                ->title('Hasil arsip ini sudah pernah dikirim')
                ->warning()
                ->send();

            return;
        }

        $records = $this->form->getState()['records'] ?? [];

        if (! $confirmDuplicates) {
            $this->duplicateWarnings = $this->findDuplicateRows($archive->id, $records);

            if ($this->duplicateWarnings !== []) {
                $this->showDuplicateConfirmation = true;

                Notification::make()
                    ->title('Kemungkinan data duplikat ditemukan')
                    ->body('Periksa peringatan sebelum memilih untuk tetap menyimpan.')
                    ->warning()
                    ->send();

                return;
            }
        }

        $saved = DB::transaction(function () use ($records): bool {
            $archive = $this->findOwnedArchive($this->archiveId, lock: true);

            if (
                $archive->scan_status !== 'success'
                || $archive->dataTerpilah()->exists()
                || $archive->hasil_pemindaian === null
            ) {
                return false;
            }

            $archive->dataTerpilah()->createMany(array_map(
                static fn (array $record): array => [
                    'uploader_id' => $archive->uploader_id,
                    'no_urut' => filled($record['no_urut'] ?? null) ? (int) $record['no_urut'] : null,
                    'nomor_berkas' => filled($record['nomor_berkas'] ?? $record['nomor_arsip'] ?? null)
                        ? trim($record['nomor_berkas'] ?? $record['nomor_arsip'])
                        : null,
                    'tahun' => filled($record['tahun'] ?? $record['kurun_waktu'] ?? null)
                        && is_numeric($record['tahun'] ?? $record['kurun_waktu'])
                        ? (int) ($record['tahun'] ?? $record['kurun_waktu'])
                        : null,
                    'unit_kerja' => filled($record['unit_kerja'] ?? null) ? trim($record['unit_kerja']) : 'BKSDA Jakarta',
                    'kode_klasifikasi' => filled($record['kode_klasifikasi'] ?? $record['kode_arsip'] ?? null)
                        ? trim($record['kode_klasifikasi'] ?? $record['kode_arsip'])
                        : null,
                    'judul_arsip' => filled($record['judul_arsip'] ?? $record['indeks'] ?? null)
                        ? trim($record['judul_arsip'] ?? $record['indeks'])
                        : null,
                    'isi_ringkas' => filled($record['isi_ringkas'] ?? null) ? trim($record['isi_ringkas']) : null,
                    'tanggal_arsip' => filled($record['tanggal_arsip'] ?? null) ? trim($record['tanggal_arsip']) : null,
                    'keadaan' => filled($record['keadaan'] ?? $record['kondisi'] ?? null)
                        ? trim($record['keadaan'] ?? $record['kondisi'])
                        : 'Baik',
                    'jumlah_fisik' => filled($record['jumlah_fisik'] ?? null)
                        ? trim($record['jumlah_fisik'])
                        : (trim(implode(' ', array_filter([
                            $record['jumlah'] ?? null,
                            $record['satuan'] ?? null,
                        ]))) ?: null),
                    'no_boks' => filled($record['no_boks'] ?? $record['box'] ?? null)
                        ? trim($record['no_boks'] ?? $record['box'])
                        : null,
                    'tempat_simpan' => filled($record['tempat_simpan'] ?? null)
                        ? trim($record['tempat_simpan'])
                        : 'Ruang Arsip BKSDA Jakarta',
                    'rute_arsip' => filled($record['rute_arsip'] ?? null) ? trim($record['rute_arsip']) : null,
                    'status_arsip' => app(ArchiveRetentionService::class)->statusForYear(
                        filled($record['tahun'] ?? $record['kurun_waktu'] ?? null)
                            && is_numeric($record['tahun'] ?? $record['kurun_waktu'])
                            ? (int) ($record['tahun'] ?? $record['kurun_waktu'])
                            : null,
                    ),
                    'is_lengkap' => filled($record['isi_ringkas'] ?? null),
                    'nomor_arsip' => filled($record['nomor_berkas'] ?? $record['nomor_arsip'] ?? null)
                        ? trim($record['nomor_berkas'] ?? $record['nomor_arsip'])
                        : null,
                    'kode_arsip' => filled($record['kode_klasifikasi'] ?? $record['kode_arsip'] ?? null)
                        ? trim($record['kode_klasifikasi'] ?? $record['kode_arsip'])
                        : null,
                    'indeks' => filled($record['judul_arsip'] ?? $record['indeks'] ?? null)
                        ? trim($record['judul_arsip'] ?? $record['indeks'])
                        : null,
                    'jenis_series_arsip' => filled($record['jenis_series_arsip'] ?? null) ? trim($record['jenis_series_arsip']) : null,
                    'tingkat_perkembangan' => filled($record['tingkat_perkembangan'] ?? null) ? trim($record['tingkat_perkembangan']) : null,
                    'kurun_waktu' => filled($record['tahun'] ?? $record['kurun_waktu'] ?? null)
                        ? (string) ($record['tahun'] ?? $record['kurun_waktu'])
                        : null,
                    'jumlah' => filled($record['jumlah'] ?? null) ? trim($record['jumlah']) : null,
                    'satuan' => filled($record['satuan'] ?? null) ? trim($record['satuan']) : null,
                    'kondisi' => filled($record['keadaan'] ?? $record['kondisi'] ?? null)
                        ? trim($record['keadaan'] ?? $record['kondisi'])
                        : null,
                    'box' => filled($record['no_boks'] ?? $record['box'] ?? null)
                        ? trim($record['no_boks'] ?? $record['box'])
                        : null,
                    'keterangan_nasib_akhir' => filled($record['keterangan_nasib_akhir'] ?? null)
                        ? trim($record['keterangan_nasib_akhir'])
                        : null,
                    'butuh_verifikasi' => (bool) ($record['butuh_verifikasi'] ?? false),
                    'sumber_ekstraksi' => filled($record['sumber_ekstraksi'] ?? null)
                        ? trim($record['sumber_ekstraksi'])
                        : null,
                    'raw_json' => \is_array($record['raw_json'] ?? null) ? $record['raw_json'] : null,
                ],
                $records,
            ));

            $archive->update(['hasil_pemindaian' => null]);

            return true;
        });

        if (! $saved) {
            $this->alreadySubmitted = true;

            Notification::make()
                ->title('Hasil arsip ini sudah pernah dikirim')
                ->warning()
                ->send();

            return;
        }

        Notification::make()
            ->title('Data hasil tinjauan berhasil disimpan')
            ->success()
            ->send();

        $this->showDuplicateConfirmation = false;
        $this->duplicateWarnings = [];
        $this->redirect(UploadArchive::getUrl(), navigate: true);
    }

    /**
     * @param  array<int, array<string, mixed>>  $records
     * @return list<int>
     */
    private function findDuplicateRows(int $archiveId, array $records): array
    {
        $normalizedRecords = [];

        foreach ($records as $index => $record) {
            $normalizedRecords[] = [
                'row' => $index + 1,
                'nomor_arsip' => $this->normalizeForDuplicateCheck($record['nomor_berkas'] ?? $record['nomor_arsip'] ?? null),
                'kode_arsip' => $this->normalizeForDuplicateCheck($record['kode_klasifikasi'] ?? $record['kode_arsip'] ?? null),
            ];
        }

        $numbers = array_values(array_unique(array_filter(
            array_column($normalizedRecords, 'nomor_arsip'),
            static fn (string $number): bool => $number !== '',
        )));

        if ($numbers === []) {
            return [];
        }

        $existingRecords = DataTerpilah::query()
            ->where('file_id', '<>', $archiveId)
            ->whereIn(DB::raw('LOWER(TRIM(nomor_arsip))'), $numbers)
            ->get(['nomor_arsip', 'kode_arsip']);

        $existingSignatures = [];

        foreach ($existingRecords as $record) {
            $existingSignatures[$this->duplicateSignature(
                $this->normalizeForDuplicateCheck($record->nomor_arsip),
                $this->normalizeForDuplicateCheck($record->kode_arsip),
            )] = true;
        }

        $seenSignatures = [];
        $duplicateRows = [];

        foreach ($normalizedRecords as $record) {
            if ($record['nomor_arsip'] === '') {
                continue;
            }

            $signature = $this->duplicateSignature(
                $record['nomor_arsip'],
                $record['kode_arsip'],
            );

            if (isset($existingSignatures[$signature]) || isset($seenSignatures[$signature])) {
                $duplicateRows[] = $record['row'];
            }

            $seenSignatures[$signature] = true;
        }

        return $duplicateRows;
    }

    private function normalizeForDuplicateCheck(?string $value): string
    {
        $collapsedWhitespace = preg_replace('/[\s\p{Z}]+/u', ' ', trim($value ?? ''));

        return mb_strtolower(trim($collapsedWhitespace ?? $value ?? ''));
    }

    private function duplicateSignature(string $archiveNumber, string $archiveCode): string
    {
        return json_encode([$archiveNumber, $archiveCode], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    private function findOwnedArchive(int $archiveId, bool $lock = false): ArsipAsli
    {
        $query = ArsipAsli::query();

        if ($lock) {
            $query->lockForUpdate();
        }

        $archive = $query->findOrFail($archiveId);
        Gate::authorize('update', $archive);

        return $archive;
    }
}
