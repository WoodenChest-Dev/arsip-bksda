# Product Requirements Document (PRD) v2.0
## Sistem Arsip Pintar & Otomatisasi Ekstraksi Dokumen (Edisi Upgrade BKSDA Jakarta)

---

### 1. Ringkasan & Tujuan Pembaruan (Executive Summary)

- **Latar Belakang Pembaruan (v1.0 $\rightarrow$ v2.0):** Sistem arsip berbasis Laravel 12 dan Filament PHP V3 telah berjalan pada fondasi dasar. Namun, dibutuhkan penyesuaian menyeluruh agar selaras dengan standar baku pengarsipan **Balai Konservasi Sumber Daya Alam (BKSDA) Jakarta / KLHK**, mampu mengolah **ratusan ribu berkas tanpa ketergantungan penuh pada token API AI** maupun LLM lokal yang berat, serta mengakomodasi dokumen hasil *scan* yang memiliki tulisan tangan dan stempel basah.
- **Problem Statement:**
  1. Arsip Excel dan PDF tersebar secara lokal dengan struktur folder yang rumit sehingga menghambat pencarian dan akses jarak jauh.
  2. File rekapitulasi Excel existing memiliki ratusan baris template kosong dan ratusan baris dengan data tidak lengkap (`ISI RINGKAS` kosong) yang harus difilter secara cerdas saat migrasi.
  3. Dokumen PDF kedinasan memiliki tata letak dinamis, nomor surat tulisan tangan, dan tanggal tanda tangan yang sering tertutup stempel basah.
  4. Penggunaan API AI untuk seluruh dokumen berisiko terkena *rate limit* $env:PROCESSOR_ARCHITECTUREdan pembengkakan biaya pada skala ratusan ribu berkas.
- **Target User:** Pegawai / Arsiparis internal BKSDA Jakarta yang terdaftar (sistem bersifat *strictly internal*).
- **Success Metrics:**
  - Sistem mampu mengekstrak dan memetakan dokumen PDF maupun Excel ke dalam **13 kolom baku arsip BKSDA** dengan **0 token API** untuk $>90\%$ dokumen.
  - Operator dapat memverifikasi dan mengoreksi hasil ekstraksi dokumen hasil *scan*/tulisan tangan dalam hitungan detik melalui antarmuka *Split-Screen*.
  - Fitur *Custom Export* menghasilkan file Excel dan PDF ber-*watermark* yang 100% presisi mengikuti format standar kantor.

---

### 2. Arsitektur Mesin Pemroses Dokumen (Hybrid Zero-Token Engine)

Menggantikan pendekatan API-first pada v1.0, sistem menggunakan arsitektur pemrosesan bertingkat berbasis aturan lokal (*Rule-Based Engine*) yang ringan dan tanpa batas kuota:

#### A. Jalur Pemrosesan File Excel (`ExcelImporterService`)
Digunakan untuk mengimpor file rekapitulasi arsip (seperti sheet `DAFTAR ARSIP FIX` dengan header pada baris ke-4):
1. **Filter Baris Template Kosong (Auto-Skip):** Jika kolom `TAHUN`, `KODE KLASIFIKASI`, `INDEKS`, `ISI RINGKAS`, dan `TGL` kosong bersamaan (hanya berisi nomor urut, keadaan, dan tempat simpan default), baris langsung diabaikan (`continue`).
2. **Penanganan Data Setengah Bolong:** Baris yang memiliki metadata fisik (`NO. BOKS`, `KODE KLASIFIKASI`, `JUMLAH`) namun kolom `ISI RINGKAS`-nya kosong tetap disimpan ke database dengan penanda `is_lengkap = false` agar jejak fisik boks tetap terlacak dan dapat dilengkapi kemudian.
3. **Normalisasi Otomatis:** Menyeragamkan variasi penulisan (`BKSDA JAKARTA` $\rightarrow$ `BKSDA Jakarta`, `OTL 2,5` $\rightarrow$ `OTL. 2.5`, `copy` $\rightarrow$ `Copy`) serta menyimpan kolom tanggal sebagai teks fleksibel agar mendukung format campuran (`Desember 2019`, `02 Juli 2020`, maupun tanggal penuh).

#### B. Jalur Pemrosesan File PDF Digital & Scan (`PdfScanEngineService`)
1. **Hitung Fisik Dokumen Otomatis (`JUMLAH`):**
   - Sistem menghitung total halaman PDF menggunakan `smalot/pdfparser` atau `pdfinfo`.
   - **Aturan Bisnis:** Jika halaman $\le 8$, disimpan sebagai `"[X] Lembar"`. Jika halaman $> 8$, otomatis dikonversi menjadi `"1 Jilid"`.
2. **Tingkat 1 — Ekstraksi Teks Lokal & OCR:**
   - Mencoba menarik teks langsung menggunakan `smalot/pdfparser`.
   - Jika hasil teks kosong/minim (PDF hasil *scan*/foto), sistem otomatis menjalankan **Tesseract OCR CLI** (`tesseract file.pdf stdout -l ind`) melalui Laravel Queue di latar belakang.
3. **Tingkat 2 — Ekstraksi 4 Warna Atribut BKSDA (Regex & Keyword Parser - 0 Token):**
   - **Kode Arsip (Merah):** Menangkap pola nomor surat kedinasan KLHK menggunakan Regex (contoh: `S. 1009/K.13/SKW-II/12/2019` atau `ST. 1029/K.13/TU/Peg/12/2020`).
   - **Judul Arsip / Indeks (Ungu):** Mengambil baris huruf kapital tepat di atas nomor surat (contoh: `SURAT PERNYATAAN`, `SURAT TUGAS`, `BERITA ACARA`).
   - **Ringkasan Isi (Kuning) & Deskripsi Gabungan (`ISI RINGKAS`):**
     - Mengekstrak inti perihal surat berdasarkan jenis dokumen (misal: mengambil poin `"Untuk : 1. ..."` pada *Surat Tugas*, atau blok `"bahwa pegawai ... Telah ..."` pada *Surat Pernyataan*).
     - Menggabungkan hasil ekstraksi menjadi format baku: **`[Ringkasan Kuning] bernomor [Kode Merah]`**.
   - **Tanggal Arsip (Hijau — 3 Lapis Prioritas):**
     - *Prioritas 1 (Zona Tanda Tangan):* Memindai khusus **35% bagian terbawah dokumen** (atau setelah kata kunci `Ditetapkan di`, `Jakarta,`, `Kepala Balai`, `Kepala Seksi`) untuk mencari pola tanggal (`DD Bulan YYYY` atau `Bulan YYYY`). Tanggal pada bagian *Menimbang* atau *Dasar* diabaikan sepenuhnya.
     - *Prioritas 2 (Fallback Kode Arsip):* Jika tanggal di area tanda tangan kosong atau tertutup stempel basah, sistem membedah dua segmen terakhir pada **Kode Arsip** (misal `.../12/2019` $\rightarrow$ `Desember 2019`) dan mengaktifkan flag `butuh_verifikasi = true`.
     - *Prioritas 3 (Tahun Terdekat):* Jika kode arsip tidak mencantumkan angka bulan, sistem mencari tanggal di dalam badan surat yang tahunnya sama persis dengan tahun pada kode arsip.
   - **Status Arsip Otomatis:** Dihitung dari selisih tahun dokumen terhadap Jadwal Retensi Arsip (JRA) menjadi `Aktif`, `Inaktif`, atau `Usul Musnah`.
4. **Tingkat 3 — AI API Pooling (`kredensial_ai` sebagai Fallback Opsional):**
   - Modul `kredensial_ai` (Gemini/Groq dengan rotasi *Try-Catch* terenkripsi) **hanya dipanggil** jika Tingkat 2 gagal mengekstrak `kode_arsip` atau `isi_ringkas` pada dokumen dengan format yang sangat tidak standar, atau dipicu secara manual oleh user melalui tombol **"Bantu Rapikan dengan AI"** di halaman *Smart Preview*.

---

### 3. Skema Database Terpadu (Upgrade Tabel `data_terpilah` / `arsips`)

Tabel utama hasil ekstraksi dan impor Excel disesuaikan dengan **13 kolom standar BKSDA** ditambah kolom kontrol sistem:

| No | Nama Kolom DB | Mapping Header Excel | Tipe Data & Aturan |
| :--- | :--- | :--- | :--- |
| 1 | `id` | — | `bigint` Primary Key (Auto Increment) |
| 2 | `arsip_asli_id` | — | `foreignId` (`nullable`, relasi ke file fisik PDF/Excel) |
| 3 | `uploader_id` | — | `foreignId` (relasi ke `users`, untuk kontrol RBAC) |
| 4 | `no_urut` | `NO. URUT` | `integer` (`nullable`) |
| 5 | `nomor_berkas` | `NO.` | `string` (`nullable`, contoh: `00001/KSDA DKI/26`) |
| 6 | `tahun` | `TAHUN` | `integer` (`nullable`, diindeks untuk filter cepat) |
| 7 | `unit_kerja` | `UNIT KERJA` | `string` (default: `BKSDA Jakarta`) |
| 8 | `kode_klasifikasi` | `KODE KLASIFIKASI` | `string` (`nullable`, contoh: `KSA`, `OTL. 2.5`) |
| 9 | `judul_arsip` | `INDEKS` | `string` (`nullable`, hasil ekstraksi warna Ungu) |
| 10 | `isi_ringkas` | `ISI RINGKAS` | `text` (`nullable`, format: `[Kuning] bernomor [Merah]`) |
| 11 | `tanggal_arsip` | `TGL` | `string` (`nullable`, hasil 3 lapis prioritas Hijau) |
| 12 | `tingkat_perkembangan` | `TK. PERKEMBANGAN` | `string` (`Asli`, `Copy`, `Asli dan Copy`) |
| 13 | `keadaan` | `KEADAAN` | `string` (default: `Baik`) |
| 14 | `jumlah_fisik` | `JUMLAH` | `string` (`X Lembar` jika $\le 8$ hal, `1 Jilid` jika $> 8$ hal) |
| 15 | `no_boks` | `NO. BOKS` | `string` (`nullable`, contoh: `BOKS 1` s/d `BOKS 6`) |
| 16 | `tempat_simpan` | `TEMPAT SIMPAN` | `string` (default: `Ruang Arsip BKSDA Jakarta`) |
| 17 | `rute_arsip` | *(Tambahan Rute)* | `string` (`nullable`, jalur/klasifikasi penyimpanan) |
| 18 | `status_arsip` | *(Status JRA)* | `enum` (`aktif`, `inaktif`, `usul_musnah` — default `inaktif`) |
| 19 | `is_lengkap` | *(Kontrol Bolong)* | `boolean` (`true` jika terisi penuh, `false` jika `isi_ringkas` kosong) |
| 20 | `butuh_verifikasi` | *(Kontrol OCR)* | `boolean` (`true` jika tanggal/nomor menggunakan fallback atau OCR scan) |
| 21 | `sumber_ekstraksi` | — | `string` (`Excel Import`, `Regex Lokal`, `Tesseract OCR`, `AI Fallback`) |

---

### 4. Pembaruan Kebutuhan Antarmuka (UI/UX Upgrade - Filament V3)

Mengikuti panduan tema **Emerald Green (`#10B981`)** dan **Amber Gold (`#F59E0B`)** dengan dukungan *Dark Mode*:

1. **Smart Preview Split-Screen (Halaman Review Livewire):**
   - **Tampilan Desktop:** Layar dibagi menjadi **2 kolom sejajar (50% Kiri / 50% Kanan)**.
     - **Panel Kiri:** *Embedded PDF / Image Viewer* interaktif (mendukung *zoom* dan *scroll*) agar operator dapat langsung melihat nomor surat tulisan tangan dan tanggal di bawah stempel basah tanpa membuka tab baru.
     - **Panel Kanan:** Formulir terstruktur berisi 13 kolom BKSDA yang sudah terisi otomatis oleh *Regex/OCR Engine*.
   - **Tampilan Mobile:** *Viewer* dokumen diletakkan di bagian atas dalam komponen *collapsible accordion* ("Lihat Dokumen Asli") di atas *Card Form*.
   - **Indikator Peringatan (Amber Badge):** Field yang diisi menggunakan metode *Fallback* (misalnya tanggal hanya terbaca bulan dan tahun karena tertutup stempel) otomatis diberi sorotan bingkai berwarna Emas/Amber dengan label *"Perlu Cek Fisik"*.
   - **Tombol Aksi Bawah:** Tersedia tombol **"Rapikan dengan AI (Cadangan)"** (opsional jika teks terlalu acak), **"Simpan Draft"**, dan **"Submit ke Arsip"** (dengan validasi anti-duplikasi nomor surat).

2. **Tabel Data Terpilah (Filament Resource):**
   - **Quick Filter Tabs di Atas Tabel:**
     - `Semua Arsip`
     - `Lengkap` (`is_lengkap = true`)
     - `Data Belum Lengkap` (`is_lengkap = false` — memudahkan operator melengkapi baris Excel yang bolong)
     - `Perlu Verifikasi OCR` (`butuh_verifikasi = true`)
   - **Advanced Filters:** Filter berdasarkan `Tahun`, `No. Boks` (`BOKS 1`–`BOKS 6`), `Kode Klasifikasi`, `Status Arsip` (`Aktif/Inaktif/Usul Musnah`), dan `Uploader`.
   - **Bulk Action Custom Export:**
     - **Export to Excel:** Menghasilkan file `.xlsx` dengan struktur header 13 kolom mulai baris ke-4 yang identik dengan template `DAFTAR ARSIP FIX` BKSDA Jakarta.
     - **Export to PDF:** Menghasilkan laporan daftar arsip berorientasi *Landscape* lengkap dengan kop/watermark instansi di bagian atas.

---

### 5. Hak Akses & Keamanan (RBAC & Security)

- **Ownership-Based Access Control (Laravel Policy):**
  - **Read & Export:** Seluruh karyawan yang berhasil login dapat melihat, memfilter, mengunduh file asli, dan mengekspor data arsip.
  - **Update & Delete:** Hanya pemilik unggahan (`user_id === uploader_id`) atau *Super Admin* yang dapat mengubah atau menghapus arsip.
- **Keamanan & Performa:**
  - Validasi ketat MIME Type pada unggahan (`application/pdf`, `application/vnd.ms-excel`, `application/vnd.openxmlformats-officedocument.spreadsheetml.sheet`).
  - *Rate Limiting* pada endpoint unggah dan ekspor massal.
  - Seluruh proses OCR Tesseract dan parsing ribuan baris Excel berjalan melalui **Laravel Queue Worker** (`database` driver) agar antarmuka tetap responsif.

---

### 6. Rencana Refactoring Tahap Akhir (Migration Path dari v1.0 ke v2.0)

Karena aplikasi v1.0 sudah berjalan, eksekusi upgrade dilakukan secara bertahap tanpa membangun ulang proyek dari awal:

1. **Tahap 1 — Migrasi Skema Database:** Membuat file migrasi `alter_data_terpilah_to_bksda_standard` untuk menambahkan kolom standar BKSDA (`no_urut`, `nomor_berkas`, `kode_klasifikasi`, `judul_arsip`, `isi_ringkas`, `tanggal_arsip`, `tingkat_perkembangan`, `keadaan`, `jumlah_fisik`, `no_boks`, `tempat_simpan`, `rute_arsip`, `status_arsip`, `is_lengkap`, `butuh_verifikasi`).
2. **Tahap 2 — Implementasi Service Parser Lokal:**
   - Membangun `ExcelImporterService` untuk menangani unggahan `.xlsx` (termasuk aturan *skip* baris kosong dan *flagging* baris tanpa `ISI RINGKAS`).
   - Memperbarui `PdfScanEngineService` dengan hitung halaman (`<= 8` lembar vs `1 Jilid`), integrasi CLI `tesseract -l ind`, Regex kode surat KLHK, serta fungsi 3 lapis prioritas tanggal tanda tangan.
   - Memindahkan modul `kredensial_ai` (API Switcher) menjadi metode `fallbackAiExtraction()` yang hanya dipanggil saat ekstraksi lokal gagal.
3. **Tahap 3 — Upgrade Livewire Smart Preview:** Mengubah tampilan *Smart Preview* menjadi tata letak *Split-Screen* (Viewer PDF di kiri, Form 13 kolom di kanan) lengkap dengan indikator peringatan Amber.
4. **Tahap 4 — Penyesuaian Filament Resource & Exporter:** Memperbarui kolom tabel, menambahkan *Filter Tabs* (`Lengkap`, `Bolong`, `Perlu Verifikasi`), serta menyesuaikan template *Custom Export* Excel dan PDF ber-*watermark*.