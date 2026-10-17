<x-filament-panels::page>
    <p class="mb-4 rounded-lg bg-warning-50 p-4 text-sm text-warning-700 dark:bg-warning-400/10 dark:text-warning-400">
        Berkas yang tidak ditandai terstruktur hanya akan disimpan, tanpa pemindaian AI. Setelah mengunggahnya, masukkan datanya secara manual melalui halaman Data Terpilah. Centang pilihan terstruktur hanya untuk XLS/XLSX register dengan kolom yang rapi.
    </p>

    <x-filament-panels::form wire:submit="saveArchive">
        {{ $this->form }}

        <x-filament::button type="submit" icon="heroicon-o-arrow-up-tray">
            Unggah arsip
        </x-filament::button>
    </x-filament-panels::form>

    <section class="mt-10 space-y-4">
        <h2 class="text-lg font-semibold text-gray-950 dark:text-white">Arsip terbaru</h2>

        @forelse ($this->getRecentArchives() as $archive)
            <article class="flex flex-col gap-3 rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-900 sm:flex-row sm:items-center sm:justify-between">
                <div class="min-w-0">
                    <p class="truncate font-medium text-gray-950 dark:text-white">{{ $archive->file_name_original }}</p>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                        Diunggah {{ $archive->created_at->format('d-m-Y H:i') }}
                        · {{ $archive->uploader->name }}
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    @if ($archive->scan_status === 'pending')
                        <span class="text-sm text-warning-600 dark:text-warning-400">Sedang diproses</span>
                    @elseif ($archive->scan_status === 'failed')
                        <span class="text-sm text-danger-600 dark:text-danger-400">Pemindaian gagal</span>
                    @endif

                    @if ($archive->data_terpilah_count > 0)
                        <span class="text-sm text-success-600 dark:text-success-400">Data sudah disimpan</span>
                    @elseif ((int) $archive->uploader_id === (int) auth()->id() && $archive->hasil_pemindaian !== null)
                        <x-filament::button
                            :href="\App\Filament\Pages\ReviewArchive::getUrl(['archive' => $archive])"
                            tag="a"
                            size="sm"
                        >
                            Tinjau hasil
                        </x-filament::button>
                    @elseif ((int) $archive->uploader_id === (int) auth()->id())
                        <x-filament::button
                            :href="\App\Filament\Resources\DataTerpilahResource::getUrl()"
                            tag="a"
                            size="sm"
                        >
                            Tambah data manual
                        </x-filament::button>
                    @else
                        <span class="text-sm text-success-600 dark:text-success-400">Hasil siap ditinjau pemilik arsip</span>
                    @endif
                </div>
            </article>
        @empty
            <p class="rounded-xl border border-dashed border-gray-300 p-6 text-center text-sm text-gray-500 dark:border-gray-700 dark:text-gray-400">
                Belum ada arsip yang diunggah.
            </p>
        @endforelse
    </section>
</x-filament-panels::page>
