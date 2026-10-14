### 1. Ringkasan & Tujuan (Executive Summary)

- **Problem Statement:** Di kantor saat mengarsipkan data masih menggunakan Excel dan PDF yang disimpan secara lokal di laptop. Karyawan kesulitan mencari file karena _path_ yang rumit dan tersimpan dalam banyak folder. Akses data terhambat jika karyawan sedang berada di luar dan tidak membawa laptop. Selain itu, karyawan kesulitan menyesuaikan data yang dibutuhkan karena tersebar di berbagai file Excel yang berbeda (misal, butuh data A dari Excel A dan data B dari Excel B) dan mereka ingin menggabungkannya ke dalam satu file.
    
- **Target User:** Karyawan kantor yang terdaftar (bukan untuk umum).
    
- **Success Metrics:** Sistem dapat mempermudah pencarian, penggabungan, dan pengaksesan data arsip. Sistem mampu membaca file Excel yang diunggah dan secara otomatis memasukkannya ke tabel yang sesuai. Sistem juga mampu memindai PDF untuk mengekstrak informasi penting saja, mengabaikan teks yang tidak relevan.
    

### 2. Kebutuhan Fitur & Alur (Feature Requirements)

- **MVP (Minimum Viable Product):**
    
    1. Fitur login dan autentikasi yang aman dari serangan _brute-force_ dan _SQL injection_.
        
    2. Fitur upload file dokumen arsip dengan dukungan format Excel dan PDF.
        
    3. **Hybrid Scan Engine (Core Feature):** Sistem otomatis untuk mengekstrak data penting dengan alur bertingkat:
        
        - **Tingkat 1:** Ekstraksi teks mentah menggunakan _library open-source_ gratis.
            
        - **Tingkat 2:** Pemrosesan teks mentah menggunakan AI API yang hemat biaya (seperti Gemini) untuk menyusun data acak (Nama, Tanggal, Wilayah, dll) menjadi rapi.
            
    4. **Smart Preview & Feedback Loop:** Tampilan _preview_ hasil ekstraksi AI sebelum dimasukkan ke database. User diwajibkan untuk me-review, bisa mengedit, dan menambah data yang kurang. Hasil revisi tersebut akan disimpan sebagai "bahan ajar" (pola) untuk AI ke depannya agar semakin akurat.
        
    5. Fitur pencegahan data ganda (_duplicate entry prevention_) saat melakukan _submit_ form dari hasil scan.
        
    6. Fitur _Advanced Search_ arsip berdasarkan parameter spesifik seperti Nama, Tanggal, Wilayah, dan Uploader.
        
    7. Fitur _Custom Export_ data di mana user bisa menyeleksi baris data tertentu untuk diekspor menjadi satu file baru.
        
    8. Dukungan format export menjadi Excel atau PDF.
        
    9. Fitur penambahan _watermark_ logo/nama perusahaan secara otomatis di bagian atas file export PDF.
        
    10. Fitur _Download Original File_ untuk mengunduh arsip fisik utuh tanpa kustomisasi.
        
    11. UI/UX yang modern, _clean_, dan responsif (_mobile-friendly_).
        
    12. Fitur _Rate Limiting_ (pembatasan request per detik) pada saat upload dan export untuk mencegah server down atau _spam_.
        
    13. Manajemen Profil Pengguna untuk mengubah nama, foto avatar, password, serta mengganti tema Terang/Gelap.
        
- **User Flow:** User membuka web, melakukan login, dan diarahkan ke dashboard jika berhasil. User melihat ringkasan data di dashboard, lalu masuk ke menu upload file di sidebar. User memilih file dari perangkat, sistem otomatis memindai, dan mengeluarkan hasil scan. User mereview, mengedit, atau menambah data hasil scan sebelum klik submit. AI mempelajari pilihan user, lalu muncul _popup_ sukses. User menuju menu data arsip untuk melihat dan mencari data. User bisa mengekspor data tanpa _custom_ atau mengekspor data _custom_ dengan mencentang data yang dipilih beserta formatnya (Excel/PDF). Sistem akan merapikan dan memberikan file untuk diunduh, lalu mengarahkan user kembali ke dashboard. User dapat mengklik profil di navbar untuk mengedit foto avatar, mengganti tema, mengubah nama dan password, serta melakukan _logout_ untuk kembali ke halaman login.
    
- **Panel Admin:** Struktur Panel Admin dibangun dengan pendekatan **Ownership-Based Access Control** untuk kolaborasi tanpa hierarki yang rumit.
    
    - **A. Struktur Role-Based Access Control (RBAC):**
        
        - **Hak Akses Global (Read & Download):** Semua karyawan yang berhasil _login_ memiliki hak penuh untuk melihat (_View_), mencari, dan mendownload semua data/file arsip tanpa memedulikan siapa pengunggahnya.
            
        - **Hak Akses Terbatas (Update & Delete):** Hak untuk mengedit dan menghapus HANYA bisa dilakukan oleh karyawan berstatus sebagai Uploader dari data tersebut, diverifikasi dengan mencocokkan `user_id` dan `uploader_id`.
            
    - **B. Pemetaan Modul CRUD (Filament Resources):**
        
        - **1. Data Arsip (Group Navigation):** Modul ini dipecah menjadi 2 sub-menu.
            
            - _Sub-menu 1: File Original._ Tabel manajemen file fisik (Excel/PDF) yang berisi Nama File, Tanggal Upload, Nama Uploader, Ukuran, dan Status Scan. Memiliki aksi untuk _Download Original_ dan _Delete_ (khusus Uploader).
                
            - _Sub-menu 2: Data Terpilah (Hasil Scan)._ Tabel yang menampilkan baris data hasil ekstraksi (Nama, Tanggal, Wilayah, Sumber File, Uploader). Memiliki fitur _Advanced Filters_, _Edit/Delete_ (khusus Uploader), serta _Bulk Action_ untuk _Custom Export_ dengan penambahan _watermark_ untuk format PDF.
                
        - **2. Manajemen Karyawan (User Resource):** Mengelola Nama, Email/Username, Password Hashed, dan Foto Profil. User biasa hanya berinteraksi melalui menu _Profile_ untuk mengedit datanya sendiri, sedangkan pembuatan akun baru melalui _Super Admin_ atau _invite link_.
            
    - **C. Kebutuhan Widget Laporan (Dashboard Overview):**
        
        - **Statistik Utama:** Menampilkan Total File Diunggah, Total Data Terekstrak, dan Total Karyawan Aktif.
            
        - **Aktivitas Terkini:** Menampilkan tabel 5 hingga 10 riwayat dokumen terakhir yang diunggah beserta nama pengunggahnya.
            
        - **Grafik (Opsional):** Menunjukkan tren jumlah dokumen yang diarsipkan setiap minggu.
            

### 3. Spesifikasi Teknis (Tech Stack & Security)

- **A. Infrastruktur & Core System:**
    
    - Menggunakan bahasa pemrograman PHP (Minimal versi 8.2) dan framework Laravel 12.
        
    - Database menggunakan MySQL dengan _engine_ InnoDB.
        
    - Implementasi _Background Processing_ melalui Laravel Queue & Jobs agar halaman web tidak _timeout_ saat memproses scan AI.
        
- **B. Keamanan (Security & Data Protection):**
    
    - Menggunakan sistem autentikasi Laravel/Filament dengan perlindungan _Brute-force_.
        
    - Proteksi _Route_ menggunakan Middleware RBAC yang mengecek `user_id` untuk aksi _Update_ atau _Delete_.
        
    - Melakukan sanitasi input melalui Laravel Form Request serta memvalidasi _MIME Type_ pada file upload (hanya PDF, XLS, XLSX).
        
    - API Key disimpan di database dan dienkripsi secara ketat menggunakan fungsi `Crypt::encryptString()`.
        
- **C. Integrasi & Mekanisme AI API Pooling (Sistem Cadangan Cerdas):**
    
    1. **Manajemen API Key Terpusat:** Menggunakan tabel `kredensial_ai` yang menyimpan Nama Provider, API Key, Prioritas, dan Status (Active/Exhausted).
        
    2. **Standarisasi (Adapter Pattern):** Menyamakan format _request_ dan _response_ berbagai layanan AI agar _output_ yang diterima sistem tetap menjadi JSON yang seragam.
        
    3. **Sistem Try-Catch:** Jika API Prioritas 1 terkena _limit_ (Error 429/403), sistem akan otomatis mengubah statusnya menjadi _Exhausted_ dan memutar _request_ ke API Prioritas 2 secara _real-time_. Semua status API di-reset menjadi _Active_ kembali melalui _cron job_ harian.
        

### 4. Batasan & Target (Constraints & Timeline)

- **A. Out of Scope (Di Luar Cakupan Rilis Awal):**
    
    - Tidak menggunakan hierarki _role_ kompleks (seperti Supervisor/Auditor), hanya fokus pada _Ownership-Based Access Control_ di mana semua user setara.
        
    - Tidak membuat atau melatih (_training_) model AI dari awal, tetapi mengandalkan API pihak ketiga (Gemini, Groq) dengan _Few-Shot Prompting_.
        
    - Tidak membuat aplikasi _native mobile_ (.apk/.ipa), berfokus pada sistem berbasis web responsif.
        
    - Tidak ada proses pemindaian gambar/foto dengan OCR kompleks, fokus awal hanya pada file berformat teks PDF standar dan Excel.
        
    - Tidak menyediakan halaman registrasi untuk umum karena sistem strictly internal.
        
- **B. Milestones & Task Breakdown (Optimasi AI Agent):**
    
    - **Fase 1: Fondasi Proyek & Autentikasi (Target: Hari 1-2)**
        
        - _Task 1.1:_ Melakukan instalasi Laravel 12 dan koneksi database MySQL InnoDB.
            
        - _Task 1.2:_ Melakukan instalasi Filament PHP dan menyiapkan panel admin dasar.
            
        - _Task 1.3:_ Mengustomisasi model User (menambah kolom avatar) dan fitur Manajemen Profil.
            
        - _Task 1.4:_ Mengimplementasikan perlindungan _Brute-force_ pada _login_.
            
    - **Fase 2: Skema Database & Ownership Policy (Target: Hari 3-4)**
        
        - _Task 2.1:_ Membuat _migration_ untuk tabel `kredensial_ai`.
            
        - _Task 2.2:_ Membuat _migration_ untuk tabel `arsip_asli` dan `data_terpilah`.
            
        - _Task 2.3:_ Menyiapkan Laravel Policy untuk validasi `user_id` dengan `uploader_id`.
            
    - **Fase 3: Mesin API Switcher & Background Job (Target: Hari 5-7)**
        
        - _Task 3.1:_ Menyusun modul CRUD untuk API Key beserta enkripsi `Crypt::encryptString()`.
            
        - _Task 3.2:_ Membangun struktur _Adapter Pattern_ AI.
            
        - _Task 3.3:_ Mengimplementasikan sistem _Try-Catch fallback_ otomatis.
            
        - _Task 3.4:_ Melakukan _setup_ Laravel Queue untuk memproses tugas secara _background_.
            
    - **Fase 4: Hybrid Scan Engine & Upload Flow (Target: Hari 8-10)**
        
        - _Task 4.1:_ Merancang halaman upload lengkap dengan validasi _MIME Type_.
            
        - _Task 4.2:_ Mengintegrasikan pengekstrakan teks mentah (Tingkat 1).
            
        - _Task 4.3:_ Memproses teks ke AI API untuk menjadi format JSON terstruktur (Tingkat 2).
            
        - _Task 4.4:_ Menyiapkan UI _Smart Preview_ dengan Livewire agar user bisa melakukan penyesuaian.
            
        - _Task 4.5:_ Menerapkan logika pencegahan data ganda.
            
    - **Fase 5: Manajemen Arsip & Custom Export (Target: Hari 11-12)**
        
        - _Task 5.1:_ Menyiapkan Filament Resource untuk File Original.
            
        - _Task 5.2:_ Menyiapkan Filament Resource untuk Data Terpilah beserta _Advanced Filter_.
            
        - _Task 5.3:_ Membuat fungsi _Bulk Action Custom Export_.
            
        - _Task 5.4:_ Memprogram logika ekspor ke Excel dan PDF (lengkap dengan _watermark_).
            
    - **Fase 6: Dashboard & Finishing (Target: Hari 13-14)**
        
        - _Task 6.1:_ Membangun _widget_ statistik utama dan tabel "Aktivitas Terkini".
            
        - _Task 6.2:_ Menerapkan _Rate Limiting_ menggunakan _middleware_ pada fungsi upload/export.
            
        - _Task 6.3:_ Melakukan _testing_ UI/UX responsif dan _bug fixing_.