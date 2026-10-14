### UI/UX Design Guidelines - Sistem Arsip Pintar

Dokumen ini adalah panduan desain antarmuka dan pengalaman pengguna (UI/UX). Aplikasi ini dibangun menggunakan antarmuka **Filament PHP V3**. Semua kustomisasi harus memanfaatkan _theme_ bawaan Filament (Tailwind CSS) agar tetap responsif.

#### 1. Color Palette (Sistem Warna)

Tema aplikasi menggunakan kombinasi Hijau (Utama) dan Emas (Aksen) dengan transisi mode gelap (_Dark Mode_) yang mulus.

- **Primary Color (Hijau Elegan):** Digunakan untuk tombol utama (Submit, Upload), _links_, dan _active state_ di Sidebar.
    
    - Hex: `#10B981` (Emerald) atau `#059669` (Green 600).
        
- **Accent/Warning Color (Emas/Gold):** Digunakan untuk tombol _Export_, _badge_ notifikasi, atau penanda _pending/warning_.
    
    - Hex: `#F59E0B` (Amber) atau `#D97706` (Amber 600).
        
- **Background (Light Mode):**
    
    - Latar Belakang Utama: `#F3F4F6` (Abu-abu sangat muda/bersih).
        
    - Card / Form / Tabel: `#FFFFFF` (Putih murni).
        
- **Background (Dark Mode):**
    
    - Latar Belakang Utama: `#111827` (Gray 900 - Bawaan Filament).
        
    - Card / Form / Tabel: `#1F2937` (Gray 800).
        
    - _Teks di Dark Mode:_ Putih kontras (`#F9FAFB`) dan Abu-abu terang untuk _subtitle_.
        

#### 2. Layout & Responsiveness (Desktop vs Mobile)

Karena tujuan utama adalah mempermudah akses arsip (terutama saat di luar kantor tanpa laptop), antarmuka harus 100% responsif (_Mobile-First Approach_ dalam kustomisasi).

- **Navigation & Sidebar:**
    
    - **Desktop:** Sidebar tetap (_fixed_) di kiri. Navbar di atas menampilkan _Search Bar_ global, Avatar Profil, dan tombol _Dark Mode Toggle_.
        
    - **Mobile:** Sidebar otomatis tersembunyi menjadi menu _Hamburger_. Navbar harus tetap rapi, Avatar Profil bisa di-klik untuk _dropdown_ menu (Ganti Nama, Foto, Password, Logout).
        
- **Tabel Data (Arsip & Data Terpilah):**
    
    - **Desktop:** Tabel horizontal penuh dengan kolom yang lebar.
        
    - **Mobile:**
        
        - Gunakan fitur _Stacked Layout_ pada Filament jika memungkinkan, agar baris tabel berubah menjadi "Card" di layar kecil.
            
        - Jika tetap berupa tabel, pastikan ada fitur _horizontal scroll_ pada tabel, dan kolom paling kiri (contoh: Nama Dokumen) dibuat _Sticky_ agar tidak hilang saat di-scroll.
            
        - _Checkbox_ untuk fitur _Custom Export_ harus cukup besar agar mudah di-tap dengan jari (ukuran minimal `44x44px` secara area sentuh).
            

#### 3. Tampilan Halaman Inti (Key Interfaces)

**A. Dashboard (Halaman Utama)**

- **Desktop:** Menampilkan 3 _Widget Card_ Statistik di atas (berjajar ke samping). Di bawahnya terdapat Tabel "Aktivitas Terkini".
    
- **Mobile:** _Widget Card_ berjejer ke bawah (1 kolom). Tabel aktivitas di-scroll secara horizontal. Tombol **"Upload Arsip Baru"** harus besar dan mencolok (warna Primary Hijau) di area atas _dashboard_.
    

**B. Smart Preview (Halaman Review Hasil Scan AI)**

- Karena halaman ini dibuat kustom (Livewire), desainnya tidak boleh menggunakan tabel kaku.
    
- Gunakan desain **Card-based Form**. Setiap baris data hasil scan AI ditampilkan dalam satu kotak (Card) berwarna putih yang berisi _input field_ (Nama, Tanggal, Wilayah).
    
- Di dalam setiap Card, berikan tombol aksen (warna merah/abu-abu) untuk "Hapus Baris" jika AI salah membaca.
    
- Sediakan tombol besar di bagian bawah layar: **"Tambah Baris Manual"** (Warna sekunder) dan **"Submit Data"** (Warna Hijau Utama).
    

**C. Custom Export Flow (Sub-menu Data Terpilah)**

- Di atas tabel, berikan panel _Advanced Filter_ (Kolom pencarian, rentang tanggal). Tombol _Filter_ berwarna Hijau.
    
- Saat _user_ mencentang beberapa data, tombol _Bulk Action_ harus melayang (_sticky_ atau sangat jelas) dengan opsi: **"Export to Excel"** (Ikon warna Hijau) dan **"Export to PDF"** (Ikon warna Emas/Gold).
    

#### 4. Instruksi Implementasi untuk AI Agent

Saat mengonfigurasi tampilan, ikuti langkah berikut di Laravel Filament:

1. Daftarkan warna _Primary_ dan _Accent_ di file `app/Providers/Filament/AdminPanelProvider.php` pada bagian `->colors([...])`.
    
2. Pastikan `->darkMode(true)` diaktifkan.
    
3. Gunakan class utility Tailwind bawaan Filament (`sm:`, `md:`, `lg:`) pada halaman _Smart Preview custom Livewire_ agar otomatis menyesuaikan dari layar HP ke Monitor.