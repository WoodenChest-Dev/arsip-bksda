<?php

namespace App\Filament\Pages;

use App\Jobs\ExtractArchiveText;
use App\Models\ArsipAsli;
use App\Rules\ValidArchiveFile;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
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
            ])
            ->statePath('data');
    }

    public function saveArchive(): void
    {
        $file = $this->form->getState()['file'] ?? null;

        if (! $file instanceof TemporaryUploadedFile) {
            throw new \RuntimeException('Berkas arsip tidak tersedia untuk disimpan.');
        }

        $originalName = mb_strcut($file->getClientOriginalName(), 0, 255, 'UTF-8');
        $extension = mb_strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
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

        try {
            $archive = DB::transaction(fn (): ArsipAsli => ArsipAsli::create([
                'uploader_id' => auth()->id(),
                'file_name_original' => $originalName,
                'file_path' => $path,
                'mime_type' => $mimeType,
                'file_size_kb' => $fileSizeKb,
                'scan_status' => 'pending',
            ]));

            ExtractArchiveText::dispatch($archive->id);
        } catch (Throwable $exception) {
            $archive?->delete();
            Storage::disk('local')->delete($path);

            throw $exception;
        }

        $this->form->fill();

        Notification::make()
            ->title('Arsip berhasil diunggah')
            ->success()
            ->send();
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
