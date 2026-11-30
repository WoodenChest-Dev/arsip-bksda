<x-filament-panels::page>
    <div class="grid gap-4 md:grid-cols-2">
        <section class="rounded-xl border border-gray-200 bg-white p-5 dark:border-gray-700 dark:bg-gray-900">
            <h2 class="text-base font-semibold text-gray-950 dark:text-white">Unggah arsip</h2>
            <ol class="mt-3 list-inside list-decimal space-y-2 text-sm text-gray-600 dark:text-gray-300">
                <li>Pilih PDF, XLS, atau XLSX (maksimal 20 MB).</li>
                <li>Centang impor terstruktur hanya untuk register XLS/XLSX yang siap diimpor.</li>
                <li>Tanpa centang, berkas disimpan saja. Isi datanya nanti di Data Terpilah.</li>
            </ol>
        </section>

        <section class="rounded-xl border border-gray-200 bg-white p-5 dark:border-gray-700 dark:bg-gray-900">
            <h2 class="text-base font-semibold text-gray-950 dark:text-white">Data Terpilah</h2>
            <p class="mt-3 text-sm text-gray-600 dark:text-gray-300">
                Lihat dan kelola data register. Gunakan “Tambah data manual” untuk memasukkan data dan memilih berkas sumber.
            </p>
        </section>

        <section class="rounded-xl border border-gray-200 bg-white p-5 dark:border-gray-700 dark:bg-gray-900">
            <h2 class="text-base font-semibold text-gray-950 dark:text-white">Arsip Original</h2>
            <p class="mt-3 text-sm text-gray-600 dark:text-gray-300">
                Lihat daftar berkas asli dan unduh salinannya.
            </p>
        </section>

        <section class="rounded-xl border border-gray-200 bg-white p-5 dark:border-gray-700 dark:bg-gray-900">
            <h2 class="text-base font-semibold text-gray-950 dark:text-white">Kredensial AI</h2>
            <p class="mt-3 text-sm text-gray-600 dark:text-gray-300">
                Atur provider dan API key untuk fitur AI. API tidak diperlukan untuk mengimpor spreadsheet.
            </p>
        </section>
    </div>
</x-filament-panels::page>
