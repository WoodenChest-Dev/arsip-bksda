<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Exception as SpreadsheetReaderException;

class ValidArchiveFile implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || ! $this->hasValidContents($value)) {
            $fail('Isi berkas harus berupa PDF, XLS, atau XLSX yang valid.');
        }
    }

    private function hasValidContents(UploadedFile $file): bool
    {
        $extension = mb_strtolower($file->getClientOriginalExtension());
        $path = $file->getRealPath();

        if (! \is_string($path)) {
            return false;
        }

        if ($extension === 'pdf') {
            return file_get_contents($path, false, null, 0, 5) === '%PDF-';
        }

        $readerType = match ($extension) {
            'xls' => IOFactory::READER_XLS,
            'xlsx' => IOFactory::READER_XLSX,
            default => null,
        };

        if ($readerType === null) {
            return false;
        }

        try {
            return IOFactory::identify($path, [$readerType]) === $readerType;
        } catch (SpreadsheetReaderException) {
            return false;
        }
    }
}
