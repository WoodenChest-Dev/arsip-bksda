#### 1. Skema Tabel (Database Migrations)

**Tabel `users` (Bawaan Laravel + Kustomisasi)** _Menyimpan data akun karyawan._

- `id` (bigint, primary key, auto increment)
    
- `name` (varchar 255)
    
- `email` (varchar 255, unique)
    
- `password` (varchar 255)
    
- `avatar_url` (varchar 255, nullable) -> _Tambahan untuk foto profil._
    
- `remember_token` (varchar 100, nullable)
    
- `created_at` (timestamp)
    
- `updated_at` (timestamp)
    

**Tabel `kredensial_ai`** _Menyimpan API Key untuk mekanisme sistem cadangan cerdas (Fallback/Switcher)._

- `id` (bigint, primary key, auto increment)
    
- `provider_name` (varchar 50) -> _Contoh: 'Gemini 1.5 Flash', 'Groq Llama 3'._
    
- `api_key` (text) -> _Wajib dienkripsi pakai `Crypt::encryptString()`._
    
- `priority` (integer) -> _Urutan pemakaian (1, 2, 3)._
    
- `status` (enum: 'active', 'exhausted') -> _Default: 'active'._
    
- `created_at` (timestamp)
    
- `updated_at` (timestamp)
    

**Tabel `arsip_asli` (Arsip Mentah)** _Menyimpan referensi file fisik (Excel/PDF) yang diunggah._

- `id` (bigint, primary key, auto increment)
    
- `uploader_id` (bigint, foreign key references `id` on `users`)
    
- `file_name_original` (varchar 255) -> _Nama asli file._
    
- `file_path` (varchar 255) -> _Path lokasi file di storage._
    
- `mime_type` (varchar 50) -> _Contoh: 'application/pdf', 'application/vnd.ms-excel'._
    
- `file_size_kb` (integer) -> _Ukuran file._
    
- `scan_status` (enum: 'pending', 'success', 'failed') -> _Default: 'pending'._
    
- `created_at` (timestamp)
    
- `updated_at` (timestamp)
    

**Tabel `data_terpilah` (Data Terpilah / Hasil Scan)** _Menyimpan baris data yang diekstrak oleh AI dari `arsip_asli`._

- `id` (bigint, primary key, auto increment)
    
- `file_id` (bigint, foreign key references `id` on `arsip_asli` on delete cascade)
    
- `uploader_id` (bigint, foreign key references `id` on `users`) -> _Redundansi disengaja agar validasi hak akses lebih cepat tanpa perlu join tabel._
    
- `nama` (varchar 255, nullable) -> _Kolom fleksibel hasil ekstrak._
    
- `tanggal` (date, nullable)
    
- `wilayah` (varchar 255, nullable)
    
- `raw_json` (json, nullable) -> _Opsional: Menyimpan data cadangan jika hasil ekstrak AI ada yang tidak masuk ke kolom standar._
    
- `created_at` (timestamp)
    
- `updated_at` (timestamp)
    

#### 2. Relasi Model (Eloquent Relationships)

- **Model `User`**
    
    - `hasMany(ArsipAsli::class, 'uploader_id')`
        
    - `hasMany(DataTerpilah::class, 'uploader_id')`
        
- **Model `ArsipAsli`**
    
    - `belongsTo(User::class, 'uploader_id')`
        
    - `hasMany(DataTerpilah::class, 'file_id')`
        
- **Model `DataTerpilah`**
    
    - `belongsTo(User::class, 'uploader_id')`
        
    - `belongsTo(ArsipAsli::class, 'file_id')`
        

#### 3. Logika Akses (Ownership Policy)

- **Create/Read:** `return true;` (Semua user _login_ bisa membuat dan melihat).
    
- **Update/Delete:** Hanya bisa diubah/dihapus jika ID pengguna cocok dengan `uploader_id` pada baris data `arsip_asli` atau `data_terpilah`.
- `uploader_id` pada `data_terpilah` wajib sama dengan pemilik `arsip_asli` sumbernya; database menjaga konsistensi tersebut dengan composite foreign key.