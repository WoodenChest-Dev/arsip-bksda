<?php

namespace App\Filament\Pages;

use App\Models\ArsipAsli;
use App\Rules\ValidArchiveFile;
use App\Services\Archives\ArchiveActionRateLimiter;
use App\Services\Archives\ArchiveRegisterImporter;
use App\Services\Archives\ArchiveRegisterSpreadsheetReader;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Throwable;

class UploadArchive extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-arrow-up-tray';

    protected static ?string $navigationLabel = 'Unggah Arsip';

    protected static ?string $navigationGroup = 'Manajemen Arsip';

    protected static ?string $title = 'Unggah Arsip';

    protected static string $view = 'filament.pages.upload-archive';

    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill();
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                FileUpload::make('file')
                    ->label('Berkas arsip')
                    ->required()
                    ->extraInputAttributes(['accept' => '.pdf,.xls,.xlsx'])
                    ->rules([
                        'required',
                        'file',
                        'extensions:pdf,xls,xlsx',
                        'max:20480',
                        new ValidArchiveFile,
                    ])
                    ->maxSize(20480)
                    ->validationMessages([
                        'required' => 'Pilih berkas yang akan diunggah.',
                        'extensions' => 'Ekstensi berkas harus PDF, XLS, atau XLSX.',
                        'max' => 'Ukuran berkas tidak boleh melebihi 20 MB.',
                    ])
                    ->disk('local')
                    ->directory('arsip')
                    ->storeFiles(false)
                    ->helperText('Format PDF, XLS, atau XLSX; ukuran maksimum 20 MB. Spreadsheet hingga sekitar 250.000 sel biasanya lebih cepat diproses.'),
                Checkbox::make('structured_data')
                    ->label('Data sudah rapi dan terstruktur')
                    ->default(false)
                    ->helperText('Centang hanya untuk XLS/XLSX dengan kolom register arsip yang sudah rapi. Sistem akan membaca dan menyimpan baris ke Data Terpilah langsung saat unggah. Jika tidak dicentang, berkas disimpan saja agar datanya dapat Anda masukkan secara manual.'),
            ])
            ->statePath('data');
    }

    public function saveArchive(
        ArchiveActionRateLimiter $rateLimiter,
        ArchiveRegisterSpreadsheetReader $spreadsheetReader,
        ArchiveRegisterImporter $spreadsheetImporter,
    ): void {
        $rateLimiter->ensureAllowed('upload');

        $formState = $this->form->getState();
        $file = $formState['file'] ?? null;
        $isStructured = (bool) ($formState['structured_data'] ?? false);

        if (! $file instanceof TemporaryUploadedFile) {
            throw new \RuntimeException('Berkas arsip tidak tersedia untuk disimpan.');
        }

        $originalName = mb_strcut($file->getClientOriginalName(), 0, 255, 'UTF-8');
        $extension = mb_strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

        if ($isStructured && ! \in_array($extension, ['xls', 'xlsx'], true)) {
            throw ValidationException::withMessages([
                'data.file' => 'Impor langsung hanya tersedia untuk spreadsheet XLS atau XLSX.',
            ]);
        }

        $mimeType = match ($extension) {
            'pdf' => 'application/pdf',
            'xls' => 'application/vnd.ms-excel',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            default => throw new \RuntimeException('Ekstensi berkas arsip tidak didukung.'),
        };
        $fileSizeKb = (int) ceil($file->getSize() / 1024);
        $path = $file->store('arsip', 'local');

        if (! \is_string($path)) {
            throw new \RuntimeException('Berkas arsip gagal disimpan ke penyimpanan privat.');
        }

        $archive = null;
        $importedCount = null;

        try {
            $archive = DB::transaction(fn (): ArsipAsli => ArsipAsli::create([
                'uploader_id' => auth()->id(),
                'file_name_original' => $originalName,
                'file_path' => $path,
                'mime_type' => $mimeType,
                'file_size_kb' => $fileSizeKb,
                'scan_status' => 'success',
            ]));

            if ($isStructured) {
                $records = $spreadsheetReader->read($archive);

                if ($records === null) {
                    throw ValidationException::withMessages([
                        'data.file' => 'Kolom spreadsheet tidak sesuai format register arsip yang didukung.',
                    ]);
                }

                if ($records === []) {
                    throw ValidationException::withMessages([
                        'data.file' => 'Spreadsheet register tidak berisi baris data untuk disimpan.',
                    ]);
                }

                $importedCount = $spreadsheetImporter->import($archive, $records);
            }
        } catch (Throwable $exception) {
            $archive?->delete();
            Storage::disk('local')->delete($path);

            throw $exception;
        }

        $this->form->fill();

        $notification = Notification::make()
            ->title($isStructured ? 'Data spreadsheet berhasil disimpan' : 'Arsip berhasil diunggah');

        if ($importedCount !== null) {
            $notification->body(number_format($importedCount, 0, ',', '.').' baris langsung masuk ke Data Terpilah.');
        } else {
            $notification->body('Berkas disimpan tanpa pemindaian AI. Buka Data Terpilah lalu pilih “Tambah data manual” untuk memasukkan datanya.');
        }

        $notification->success()->send();
    }

    /**
     * @return Collection<int, ArsipAsli>
     */
    public function getRecentArchives(): Collection
    {
        return ArsipAsli::query()
            ->with('uploader:id,name')
            ->withCount('dataTerpilah')
            ->latest()
            ->limit(10)
            ->get();
    }

    public function getView(): string
    {
        return static::$view;
    }
}
