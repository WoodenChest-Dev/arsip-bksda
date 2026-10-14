<x-filament-panels::page>
    <div class="mb-6 rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
        <p class="text-sm text-gray-500 dark:text-gray-400">Berkas arsip</p>
        <p class="font-semibold text-gray-950 dark:text-white">{{ $fileName }}</p>
    </div>

    @if ($alreadySubmitted)
        <div class="rounded-xl border border-success-300 bg-success-50 p-4 text-success-800 dark:border-success-700 dark:bg-success-400/10 dark:text-success-300">
            Data dari arsip ini sudah dikirim dan disimpan.
        </div>
    @elseif ($scanStatus === 'pending')
        <div class="rounded-xl border border-warning-300 bg-warning-50 p-4 text-warning-800 dark:border-warning-700 dark:bg-warning-400/10 dark:text-warning-300">
            Arsip sedang diproses. Muat ulang halaman ini setelah pemindaian selesai.
        </div>
    @elseif ($scanStatus === 'failed')
        <div class="rounded-xl border border-danger-300 bg-danger-50 p-4 text-danger-800 dark:border-danger-700 dark:bg-danger-400/10 dark:text-danger-300">
            Pemindaian arsip gagal. Periksa berkas dan unggah ulang untuk mencoba kembali.
        </div>
    @else
        <x-filament-panels::form wire:submit="submit">
            {{ $this->form }}

            <div class="mt-6 flex flex-col gap-3 sm:flex-row sm:justify-end">
                <x-filament::button
                    type="submit"
                    color="primary"
                    icon="heroicon-o-check"
                >
                    Simpan Data
                </x-filament::button>
            </div>

            @if ($showDuplicateConfirmation)
                <div
                    class="mt-6 rounded-xl border border-warning-300 bg-warning-50 p-4 text-warning-800 dark:border-warning-700 dark:bg-warning-400/10 dark:text-warning-300"
                    role="alert"
                >
                    <p class="font-semibold">Kemungkinan data duplikat ditemukan.</p>
                    <p class="mt-1 text-sm">Nama, tanggal, dan wilayah pada baris berikut cocok dengan data yang sudah tersimpan:</p>
                    <ul class="mt-2 list-inside list-disc text-sm">
                        @foreach ($duplicateWarnings as $row)
                            <li>Baris {{ $row }}</li>
                        @endforeach
                    </ul>
                    <p class="mt-2 text-sm">Pastikan data memang berbeda sebelum melanjutkan.</p>
                    <div class="mt-4">
                        <x-filament::button
                            type="button"
                            color="warning"
                            icon="heroicon-o-exclamation-triangle"
                            wire:click="confirmDuplicateSubmission"
                        >
                            Tetap Simpan Data
                        </x-filament::button>
                    </div>
                </div>
            @endif
        </x-filament-panels::form>
    @endif
</x-filament-panels::page>
