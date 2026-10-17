<?php

namespace App\Filament\Pages;

use App\Models\ArsipAsli;
use App\Models\DataTerpilah;
use Filament\Forms\Components\Actions\Action;
use Filament\Forms\Components\Fieldset;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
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
    public string $scanStatus;

    #[Locked]
    public bool $alreadySubmitted = false;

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
        $this->scanStatus = $record->scan_status;
        $this->alreadySubmitted = $record->dataTerpilah()->exists();
        $this->form->fill([
            'records' => $record->scan_status === 'success' && ! $this->alreadySubmitted
                ? ($record->hasil_pemindaian ?? [])
                : [],
        ]);
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Repeater::make('records')
                    ->label('Hasil ekstraksi')
                    ->schema([
                        TextInput::make('no_urut')
                            ->label('No. urut')
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->maxValue(4294967295),
                        Fieldset::make('Nomor Arsip')
                            ->schema([
                                TextInput::make('nomor_arsip')
                                    ->label('Nomor')
                                    ->maxLength(100),
                                TextInput::make('kode_arsip')
                                    ->label('Kode')
                                    ->maxLength(100),
                            ])
                            ->columns([
                                'default' => 1,
                                'md' => 2,
                            ]),
                        TextInput::make('indeks')
                            ->label('Index')
                            ->maxLength(65535),
                        TextInput::make('jenis_series_arsip')
                            ->label('Jenis / series arsip')
                            ->maxLength(65535),
                        TextInput::make('tingkat_perkembangan')
                            ->label('Tk. perkembangan')
                            ->maxLength(100),
                        TextInput::make('kurun_waktu')
                            ->label('Kurun waktu')
                            ->maxLength(100),
                        Fieldset::make('Jumlah')
                            ->schema([
                                TextInput::make('jumlah')
                                    ->label('Jumlah')
                                    ->maxLength(50),
                                TextInput::make('satuan')
                                    ->label('Satuan')
                                    ->maxLength(50),
                            ])
                            ->columns([
                                'default' => 1,
                                'md' => 2,
                            ]),
                        TextInput::make('kondisi')
                            ->label('Kondisi')
                            ->maxLength(100),
                        TextInput::make('box')
                            ->label('Box')
                            ->maxLength(65535),
                        TextInput::make('keterangan_nasib_akhir')
                            ->label('Keterangan nasib akhir')
                            ->maxLength(65535),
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
                    'nomor_arsip' => filled($record['nomor_arsip'] ?? null) ? trim($record['nomor_arsip']) : null,
                    'kode_arsip' => filled($record['kode_arsip'] ?? null) ? trim($record['kode_arsip']) : null,
                    'indeks' => filled($record['indeks'] ?? null) ? trim($record['indeks']) : null,
                    'jenis_series_arsip' => filled($record['jenis_series_arsip'] ?? null) ? trim($record['jenis_series_arsip']) : null,
                    'tingkat_perkembangan' => filled($record['tingkat_perkembangan'] ?? null) ? trim($record['tingkat_perkembangan']) : null,
                    'kurun_waktu' => filled($record['kurun_waktu'] ?? null) ? trim($record['kurun_waktu']) : null,
                    'jumlah' => filled($record['jumlah'] ?? null) ? trim($record['jumlah']) : null,
                    'satuan' => filled($record['satuan'] ?? null) ? trim($record['satuan']) : null,
                    'kondisi' => filled($record['kondisi'] ?? null) ? trim($record['kondisi']) : null,
                    'box' => filled($record['box'] ?? null) ? trim($record['box']) : null,
                    'keterangan_nasib_akhir' => filled($record['keterangan_nasib_akhir'] ?? null)
                        ? trim($record['keterangan_nasib_akhir'])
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
                'nomor_arsip' => $this->normalizeForDuplicateCheck($record['nomor_arsip'] ?? null),
                'kode_arsip' => $this->normalizeForDuplicateCheck($record['kode_arsip'] ?? null),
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
