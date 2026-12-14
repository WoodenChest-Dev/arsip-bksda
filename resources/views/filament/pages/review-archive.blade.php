<x-filament-panels::page>
    <div class="mb-6 rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
        <p class="text-sm text-gray-500 dark:text-gray-400">Berkas arsip</p>
        <p class="break-all font-semibold text-gray-950 dark:text-white">{{ $fileName }}</p>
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
        <div class="grid gap-6 lg:grid-cols-2 lg:items-start">
            <details class="overflow-hidden rounded-xl border border-gray-200 bg-white dark:border-gray-700 dark:bg-gray-900 lg:hidden">
                <summary class="cursor-pointer px-4 py-3 font-semibold text-gray-950 dark:text-white">
                    Lihat Dokumen Asli
                </summary>
                @if ($isPdf)
                    <iframe
                        title="Pratinjau PDF {{ $fileName }}"
                        src="{{ $previewUrl }}"
                        class="h-[65vh] min-h-96 w-full bg-white"
                        loading="lazy"
                    ></iframe>
                @else
                    <div class="border-t border-gray-200 p-4 dark:border-gray-700">
                        <p class="text-sm text-gray-600 dark:text-gray-300">Pratinjau langsung tersedia untuk berkas PDF.</p>
                        <a
                            href="{{ $previewUrl }}"
                            class="mt-3 inline-flex items-center gap-2 font-medium text-primary-600 hover:underline dark:text-primary-400"
                        >
                            Unduh berkas asli
                        </a>
                    </div>
                @endif
            </details>

            <section class="hidden overflow-hidden rounded-xl border border-gray-200 bg-white dark:border-gray-700 dark:bg-gray-900 lg:block" aria-label="Dokumen asli">
                <h2 class="border-b border-gray-200 px-4 py-3 font-semibold text-gray-950 dark:border-gray-700 dark:text-white">
                    Dokumen Asli
                </h2>
                @if ($isPdf)
                    <iframe
                        title="Pratinjau PDF {{ $fileName }}"
                        src="{{ $previewUrl }}"
                        class="h-[calc(100vh-14rem)] min-h-[40rem] w-full bg-white"
                    ></iframe>
                @else
                    <div class="p-6">
                        <p class="text-sm text-gray-600 dark:text-gray-300">Pratinjau langsung tersedia untuk berkas PDF.</p>
                        <a
                            href="{{ $previewUrl }}"
                            class="mt-3 inline-flex items-center gap-2 font-medium text-primary-600 hover:underline dark:text-primary-400"
                        >
                            Unduh berkas asli
                        </a>
                    </div>
                @endif
            </section>

            <div class="min-w-0">
                <x-filament-panels::form wire:submit="submit">
                    {{ $this->form }}

                    <div class="mt-6 flex flex-col gap-3 sm:flex-row sm:justify-end">
                        @if ($canUseAi)
                            <x-filament::button
                                type="button"
                                color="gray"
                                icon="heroicon-o-sparkles"
                                wire:click="reprocessWithAi"
                                wire:loading.attr="disabled"
                                wire:target="reprocessWithAi"
                            >
                                Rapikan dengan AI
                            </x-filament::button>
                        @endif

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
            </div>
        </div>
    @endif
</x-filament-panels::page>
