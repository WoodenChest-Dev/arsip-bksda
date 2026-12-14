# Product Requirements Document (PRD) v4
# Keselarasan Tabel Arsip, OCR, Import Excel, dan Ekspor Excel

- **Dokumen acuan:** `DAFTAR ARSIP USUL MUSNAH BALAI KSDA JAKARTA 2026 hal belakang.xls`
- **Lembar acuan:** `Usul Musnah`
- **Versi:** 4.0
- **Status:** Disetujui untuk perencanaan implementasi bertahap
- **Batas implementasi:** Belum ada perubahan kode pada PRD ini

## 1. Latar Belakang

Tabel **Data Terpilah**, proses impor Excel/PDF, OCR Tesseract, dan ekspor Excel saat ini belum konsisten dengan format daftar arsip acuan. Kesalahan yang wajib diperbaiki meliputi pemetaan `INDEX`, `JENIS / SERIES ARSIP`, `KODE KLASIFIKASI`, dan `NOMOR ARSIP`, serta format header dan tabel yang belum mengikuti workbook referensi.

PRD v4 menjadikan worksheet `Usul Musnah` pada file XLS referensi sebagai satu-satunya kontrak format utama untuk:

- tampilan tabel Data Terpilah;
- modal Lihat dan Edit;
- proses Excel Import;
- ekstraksi PDF melalui Poppler dan Tesseract OCR;
- ekspor Excel;
- validasi ketepatan mapping dan format.

## 2. Tujuan

Membuat seluruh alur arsip menghasilkan dan menampilkan tabel **DAFTAR ARSIP INAKTIF USUL MUSNAH TH 2026** yang persis sesuai worksheet referensi, baik dari segi urutan kolom, header, pemetaan nilai, tata letak judul, border, dan hasil ekspor.

## 3. Ruang Lingkup

### 3.1 Dalam Ruang Lingkup

1. Skema dan migration tabel `data_terpilah`.
2. Excel Importer untuk format XLS dan XLSX.
3. Pemrosesan PDF:
   - konversi halaman menggunakan Poppler `pdftoppm`;
   - pengenalan teks menggunakan Tesseract;
   - koreksi baris dan pemetaan kolom.
4. Tampilan dan aksi pada `DataTerpilahResource`.
5. Modal View dan Edit.
6. Ekspor Excel dengan format identik dengan worksheet acuan.
7. PDF export yang dibuat bila ditentukan pada tahap implementasi harus mengikuti struktur tabel yang sama.

### 3.2 Di Luar Ruang Lingkup

- Mengubah isi atau struktur worksheet `Sheet1` pada file referensi.
- Mengubah arsip sumber atau data historis diluar modul Data Terpilah.
- Mengganti library OCR/Poppler yang sudah digunakan.
- Membuat format baru yang berbeda dari workbook referensi.
- Menghapus atau mengubah data tanpa perintah eksplisit melalui alur aplikasi.

## 4. Format Tabel Wajib

### 4.1 Judul dan Header

Judul tabel pada baris atas export dan tampilan cetak wajib:

1. `DAFTAR ARSIP INAKTIF USUL MUSNAH TH 2026`
2. `BALAI KSDA JAKARTA`

Worksheet acuan menggunakan dua baris judul yang digabungkan pada rentang `B:N`, diikuti:

- satu baris header nama kolom;
- satu baris nomor urut kolom 1 sampai 11.

Tabel memiliki 11 header logis yang menempati 14 kolom fisik (`B:O`). Header `NOMOR ARSIP` dan nomor kolomnya masing-masing digabung di `C:E`, sedangkan `JUMLAH` dan nomor kolomnya masing-masing digabung di `K:L`. Isi `C` menyimpan nomor tambahan seperti `02111`, `E` menyimpan nomor arsip resmi seperti `UM/KSDA DKI/2001`, dan `D` tetap kosong.

### 4.2 Urutan Kolom Persis

| No | Header wajib | Posisi fisik | Field penyimpanan |
|---:|---|---|---|
| 1 | `NO URUT` | `B` | `no_urut` |
| 2 | `NOMOR ARSIP` | `C:E` (merge) | `nomor_berkas` di `C`, `nomor_arsip` di `E` |
| 3 | `KODE KLASIFIKASI` | `F` | `kode_klasifikasi` |
| 4 | `INDEX` | `G` | `indeks` |
| 5 | `JENIS / SERIES ARSIP` | `H` | `jenis_series_arsip` dan `uraian_informasi` |
| 6 | `TK PERKEMBANGAN` | `I` | `tingkat_perkembangan` |
| 7 | `KURUN WAKTU` | `J` | `kurun_waktu` |
| 8 | `JUMLAH` | `K:L` (merge) | `jumlah` di `K`, `satuan` di `L` |
| 9 | `KONDISI` | `M` | `kondisi` |
| 10 | `BOX` | `N` | `box` |
| 11 | `KETERANGAN NASIB AKHIR` | `O` | `keterangan_nasib_akhir` |

### 4.3 Karakteristik Visual

Ekspor harus mempertahankan:

- posisi fisik tabel di `B:O`, termasuk subkolom `C:E` dan `K:L`;
- merged title block `B1:N1` dan `B2:N2`;
- merged header dan nomor header `C3:E3`, `K3:L3`, `C4:E4`, dan `K4:L4`;
- warna kuning pada dua baris header;
- header dua tingkat;
- teks header rata tengah;
- border/garis tabel pada seluruh area data;
- pengulangan header pada cetak/print view;
- pembungkus teks pada `INDEX`, `JENIS / SERIES ARSIP`, `BOX`, dan `KETERANGAN NASIB AKHIR`;
- ukuran kolom dan orientasi landscape yang mendekati workbook referensi;
- `KETERANGAN NASIB AKHIR` bernilai `MUSNAH` untuk data pada worksheet acuan.

## 5. Pemetaan Kolom Excel

Pemetaan yang benar dari worksheet referensi:

| Kolom Excel | Nilai contoh | Field |
|---|---|---|
| `B` | `1` | `no_urut` |
| `C` | `02111` | `nomor_berkas` |
| `E` | `UM/KSDA DKI/2001` | `nomor_arsip` |
| `F` | `KSA 03.02` | `kode_klasifikasi` |
| `G` | `Rencana Kerja Tahunan CV. FALCON` | `indeks` |
| `H` | Uraian panjang arsip | `jenis_series_arsip` |
| `I` | `Asli` | `tingkat_perkembangan` |
| `J` | `2001` | `kurun_waktu` |
| `K` | `1` | `jumlah` |
| `L` | `Jilid` | `satuan` |
| `M` | `Baik` | `kondisi` |
| `N` | `Box 203/Ruang Arsip BKSDA Jakarta` | `box` |
| `O` | `MUSNAH` | `keterangan_nasib_akhir` |

Nilai pada kolom Excel `JENIS / SERIES ARSIP` tidak boleh diambil dari `INDEX`. Untuk kompatibilitas kode lama, kolom `uraian_informasi` dapat menjadi alias tampilan dari `jenis_series_arsip`, tetapi nilai sumber utamanya adalah kolom Excel `JENIS / SERIES ARSIP`.

### 5.1 Aturan Normalisasi

- `kode_klasifikasi` disimpan dan ditampilkan apa adanya setelah trim, dengan format titik/spasi yang berasal dari hasil sumber yang sah. Contoh referensi utama adalah `KSA 03.02`, sedangkan data lain dapat menggunakan bentuk setara yang sudah tersimpan dan tidak boleh dipindahkan ke kolom lain.
- Header dikenali case-insensitive dan whitespace-insensitive.
- Header dengan nama turunannya seperti `TK. PERKEMBANGAN`, `INDEKS`, atau `NO URUT` wajib dikenali sebagai alias yang sah.
- `nomor_arsip` wajib mengambil kolom `NOMOR ARSIP`, bukan nomor urut atau kode klasifikasi.
- `nomor_berkas` menyimpan nomor tambahan dari kolom `C`, bukan pengganti nilai resmi `nomor_arsip` dari kolom `E`.
- `judul_arsip`, `isi_ringkas`, dan `kode_arsip` hanya boleh menjadi fallback lama; tidak boleh menimpa nilai baru `indeks`, `jenis_series_arsip`, atau `kode_klasifikasi`.
- Nilai kosong tidak boleh dipakai untuk menciptakan baris baru.

## 6. Skema Database

Field database pada tabel `data_terpilah` harus memuat:

- `no_urut`;
- `nomor_arsip`;
- `kode_klasifikasi`;
- `indeks`;
- `jenis_series_arsip`;
- `uraian_informasi`;
- `tingkat_perkembangan`;
- `kurun_waktu`;
- `jumlah`;
- `satuan`;
- `kondisi`;
- `box`;
- `keterangan_nasib_akhir`.

Field `indeks`, `jenis_series_arsip`, `uraian_informasi`, `nomor_arsip`, dan `kode_klasifikasi` wajib ada, nullable, dan dapat diisi dari Excel Import maupun edit manual.

Migration baru hanya diperlukan jika field tersebut belum tersedia di database aktif. Migration tidak boleh mengubah atau menghapus field lama secara destruktif.

## 7. Excel Importer

Importer Excel harus:

1. mengenali worksheet `Usul Musnah` meskipun terdapat spasi akhir pada nama sheet;
2. mencari header pada beberapa baris awal tanpa bergantung pada posisi baris tetap;
3. mendukung worksheet dan data XLS serta XLSX;
4. membaca merged header pada judul dan mengabaikannya saat mencari baris data;
5. menghentikan pemrosesan pada footer atau baris non-data;
6. melindungi baris dengan keterangan tanpa nomor arsip agar tidak dianggap arsip;
7. menghasilkan record hanya untuk baris dengan field identitas dan isi arsip yang lengkap sesuai aturan verifikasi;
8. menyimpan sumber ekstraksi sebagai `Excel Import`.

Worksheet `Sheet1` tidak boleh diproses sebagai daftar arsip.

## 8. OCR Tesseract dan Poppler

### 8.1 Konversi PDF

Proses PDF harus:

- menggunakan Poppler `pdftoppm` pada resolusi cukup tinggi;
- mempertahankan urutan halaman;
- menjaga orientasi dan halaman landscape;
- menghasilkan gambar sementara yang dapat dibaca Tesseract.

### 8.2 OCR Tesseract

Tesseract harus:

- mengenali teks dengan bahasa Indonesia yang dikonfigurasi proyek;
- mendeteksi row berdasarkan garis/posisi vertikal;
- mempertahankan urutan 11 kolom;
- tidak menjadikan token `INDEX` sebagai `uraian_informasi`;
- tidak memindahkan kode klasifikasi ke field nomor arsip;
- menggabungkan teks kolom panjang menjadi satu field;
- memisahkan baris ketika nomor urut berubah;
- menyimpan hasil mentah atau verifikasi yang tersedia untuk koreksi pengguna.

Nilai OCR yang ambigu harus ditandai untuk verifikasi, bukan disimpan sebagai benar tanpa koreksi.

## 9. Tampilan `DataTerpilahResource`

Tabel utama wajib menampilkan `indeks` sebagai teks utama dan `jenis_series_arsip` atau `uraian_informasi` sebagai deskripsi di bawahnya.

Aturan tampilan:

- teks utama adalah `indeks`;
- deskripsi bawah adalah `jenis_series_arsip`, dengan fallback `uraian_informasi`;
- deskripsi dibatasi 80 karakter;
- teks deskripsi yang dipotong memiliki tooltip berisi teks penuh;
- teks tidak boleh berasal dari `judul_arsip` atau `isi_ringkas`;
- `kode_klasifikasi` ditampilkan sebagai teks kode, misalnya `KSA 03.02`;
- `nomor_arsip` ditampilkan terpisah dari kode klasifikasi;
- tampilan tabel tetap horizontal dan dapat digeser secara `overflow-x-auto`.

Modal View dan Edit wajib menampilkan dan mengedit field sesuai mapping referensi:

- Nomor Arsip;
- Kode Klasifikasi;
- Indeks;
- Jenis / Series Arsip;
- Tingkat Perkembangan;
- Kurun Waktu;
- Jumlah;
- Satuan;
- Kondisi;
- Box;
- Keterangan Nasib Akhir.

## 10. Ekspor Excel

Ekspor harus:

- menghasilkan workbook Excel yang dapat dibuka oleh `.xlsx`;
- menggunakan nama worksheet `Usul Musnah`;
- menggunakan dua baris judul dan dua baris header;
- menggunakan rentang fisik `B:O` beserta merge header sumber;
- mengisi nomor tambahan dari `nomor_berkas` di kolom `C` dan nomor arsip resmi di kolom `E`;
- mengisi jumlah dan satuan terpisah di kolom `K` dan `L`;
- tidak menggunakan format lama 13 kolom `NO URUT/NO./TAHUN/...`;
- menampilkan `MUSNAH` pada kolom nasib akhir;
- menerapkan font, rata teks, border, merged cells, freeze pane, dan print settings yang konsisten;
- membuat row data berukuran cukup untuk teks yang dibungkus;
- membekukan header agar dapat discroll;
- mengulang header judul pada pencetakan bila sesuai format workbook.

Setiap ekspor harus diuji terhadap contoh workbook referensi dan tidak boleh menghasilkan kolom blank atau pergeseran kolom.

## 11. Export PDF

Jika PDF export tetap disediakan, layout PDF harus menggunakan urutan kolom dan judul yang sama dengan Excel. PDF bukan output fallback yang boleh menggunakan daftar kolom lama.

## 12. Acceptance Criteria

### 12.1 Database dan Import

- [ ] Semua field v4 tersedia di tabel aktif.
- [ ] Import workbook referensi mengenali worksheet utama dan header.
- [ ] `NOMOR ARSIP` tersimpan ke `nomor_arsip`.
- [ ] `KODE KLASIFIKASI` tersimpan ke `kode_klasifikasi`.
- [ ] `INDEX` tersimpan ke `indeks`.
- [ ] `JENIS / SERIES ARSIP` tersimpan ke `jenis_series_arsip` dan `uraian_informasi`.
- [ ] Nilai kolom H tidak pernah berasal dari kolom G.
- [ ] Nilai `KSA 03.02` ditampilkan secara utuh.

### 12.2 Tampilan

- [ ] Tabel utama menampilkan indeks sebagai teks utama.
- [ ] Jenis/series arsip tampil sebagai deskripsi terbatas 80 karakter.
- [ ] Tooltip menampilkan uraian lengkap.
- [ ] Modal View menampilkan field yang benar.
- [ ] Modal Edit menyimpan perubahan ke field yang benar.

### 12.3 Ekspor

- [ ] Workbook menggunakan layout fisik `B:O` dan 11 header logis yang sama dengan referensi.
- [ ] Nomor tambahan seperti `02111` di kolom `C` dan nomor arsip resmi di `E` keduanya dipertahankan.
- [ ] Header `NOMOR ARSIP` digabung `C:E` dan `JUMLAH` digabung `K:L`.
- [ ] Judul workbook sama persis dengan worksheet referensi.
- [ ] Header nomor urut kolom 1 sampai 11 tersedia.
- [ ] Border, alignment, wrapping, freeze pane, dan print area berfungsi.
- [ ] Tidak ada header lama `NO.`, `TAHUN`, `UNIT KERJA`, `ISI RINGKAS`, atau `TEMPAT SIMPAN` pada ekspor v4.
- [ ] Kolom nasib akhir berisi `MUSNAH`.

### 12.4 OCR

- [ ] Poppler berhasil merender PDF pada resolusi OCR.
- [ ] Tesseract menghasilkan teks per halaman.
- [ ] Mapping OCR menghasilkan 11 field yang sama dengan Excel.
- [ ] Ambiguitas OCR tidak dianggap valid tanpa verifikasi.

### 12.5 Data Referensi

- [ ] Workbook referensi dapat dibaca secara end-to-end tanpa record bergeser.
- [ ] Workbook referensi berisi sekitar 7.367 record data di worksheet utama.
- [ ] Worksheet `Sheet1` tidak menjadi sumber tabel arsip.

## 13. Strategi Implementasi Bertahap

Implementasi wajib dilakukan satu tahap pada satu waktu dan dihentikan untuk konfirmasi user setelah tahap selesai.

1. **Tahap 1 — Validasi dan PRD**
   - finalisasi mapping dan acceptance criteria;
   - tidak mengubah kode.
2. **Tahap 2 — Skema database**
   - migration dan model yang dibutuhkan;
   - rollback migration tervalidasi.
3. **Tahap 3 — Excel Importer**
   - mapping dan parser workbook referensi;
   - test data.
4. **Tahap 4 — OCR Tesseract/Poppler**
   - konversi PDF, OCR, koreksi field dan row.
5. **Tahap 5 — Data Terpilah UI**
   - tabel, View, Edit.
6. **Tahap 6 — Ekspor Excel**
   - format, nilai, dan layout.
7. **Tahap 7 — Verifikasi end-to-end**
   - import, OCR, edit, export, dan pembandingan hasil.

## 14. Pengujian

Pengujian minimal:

- test parser header XLS/XLSX;
- test mapping kolom E/F/G/H pada data acuan;
- test baris footer dan merged header;
- test model dan migration field baru;
- test tampilan tabel dan modal;
- test ekspor workbook struktur, header, dan data;
- test proses OCR pada PDF dengan halaman tabel;
- test bahwa `Sheet1` tidak diproses sebagai arsip.

## 15. Definisi Selesai

Fitur dianggap selesai bila hasil import, OCR, tabel, modal, dan ekspor:

- memakai urutan 11 kolom yang sama;
- memakai nama field dan header referensi;
- tidak mencampur `indeks` dengan `jenis_series_arsip`;
- menampilkan `kode_klasifikasi` sebagai `KSA 03.02` pada data yang relevan;
- menghasilkan Excel dengan struktur workbook `Usul Musnah`;
- dapat diuji ulang menggunakan workbook `.xls` referensi.
