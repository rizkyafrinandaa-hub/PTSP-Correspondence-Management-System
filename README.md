# Aplikasi Surat Menyurat PTSP

Aplikasi web berbasis PHP untuk mengelola surat menyurat di lingkungan PTSP (Pelayanan Terpadu Satu Pintu).

## Fitur Lengkap

### 1. Menu Surat Masuk Digital
- ✅ Input data surat masuk - Memasukkan detail surat yang diterima secara online
- ✅ Upload file surat - Mengunggah dokumen surat dalam format digital
- ✅ Penomoran otomatis - Sistem memberikan nomor surat secara otomatis
- ✅ Notifikasi masuk - Dashboard real-time untuk pemberitahuan

### 2. Disposisi Elektronik
- ✅ Disposisi surat - Meneruskan surat ke pejabat/bagian yang tepat secara digital
- ✅ Tracking disposisi - Melacak perjalanan surat dari satu bagian ke bagian lain
- ✅ Status real-time - Melihat progres disposisi secara langsung
- ✅ Kolaborasi disposisi - Bekerja sama dalam menangani surat

### 3. Menu Surat Keluar Digital
#### Pembuatan Surat
- ✅ Draft surat online - Membuat konsep surat langsung di aplikasi
- ✅ Template surat - Menggunakan format surat yang sudah tersedia
- ✅ Kolaborasi draft - Bekerja sama dalam menyusun surat
- ✅ Revisi dan approval - Proses persetujuan secara digital
- ✅ Penomoran otomatis - Mencegah duplikasi nomor surat

#### Pengiriman Digital
- ✅ Kirim surat elektronik - Mengirim surat tanpa harus datang ke PTSP
- ✅ Upload dokumen pendukung - Melampirkan file tambahan
- ✅ Tracking pengiriman - Memantau status pengiriman surat

### 4. Menu Monitoring & Laporan
#### Pelacakan Surat
- ✅ Tracking real-time - Melacak posisi surat kapan saja dan dimana saja
- ✅ Status surat - Mengetahui apakah surat sudah dibaca, dibalas, atau masih dalam proses
- ✅ Riwayat surat - Melihat histori lengkap perjalanan surat
- ✅ Search & filter - Mencari surat dengan cepat berdasarkan kriteria tertentu

#### Laporan Digital
- ✅ Laporan surat masuk/keluar - Rekapitulasi surat dalam periode tertentu
- ✅ Statistik disposisi - Data kinerja penanganan surat
- ✅ Dashboard monitoring - Tampilan ringkasan aktivitas surat menyurat

## Teknologi

- **Backend**: PHP 5+ Compatible
- **Database**: MySQL (via XAMPP)
- **Frontend**: Bootstrap 5, HTML5, CSS3, JavaScript
- **Charts**: Chart.js untuk visualisasi data
- **Icons**: Font Awesome 6

## Instalasi

### 1. Persiapan XAMPP
- Download dan install XAMPP
- Jalankan Apache dan MySQL dari XAMPP Control Panel

### 2. Setup Database
- Buka phpMyAdmin (http://localhost/phpmyadmin)
- Import file `database.sql` atau jalankan script SQL
- Database `db_ptsp_surat` akan terbuat otomatis

### 3. Setup Aplikasi
- Extract semua file ke folder `htdocs/nama_aplikasi/`
- Pastikan folder `uploads/` dapat ditulis (chmod 755)
- Akses aplikasi melalui browser: `http://localhost/nama_aplikasi/`

## Login Default

| Username | Password | Level |
|----------|----------|--------|
| admin | admin123 | Administrator |
| petugas1 | petugas123 | Petugas |
| pejabat1 | pejabat123 | Pejabat |

## Struktur File

```
aplikasi_surat_ptsp_lengkap/
├── config.php              # Konfigurasi database dan fungsi helper
├── database.sql             # Script database dan data default
├── index.php               # Redirect ke login
├── login.php               # Halaman login
├── logout.php              # Logout handler
├── dashboard.php           # Dashboard utama
├── surat_masuk.php         # Modul surat masuk
├── disposisi.php           # Modul disposisi elektronik
├── surat_keluar.php        # Modul surat keluar
├── monitoring.php          # Dashboard monitoring dengan charts
├── laporan.php             # Modul laporan dan export
├── uploads/                # Folder penyimpanan file
└── README.md               # Dokumentasi ini
```

## Fitur Unggulan

### 🚀 User Interface Modern
- Desain responsive dengan Bootstrap 5
- Sidebar navigation yang intuitif
- Dashboard dengan visualisasi charts
- Interface yang user-friendly

### 🔐 Sistem Keamanan
- Multi-level user access (Admin, Petugas, Pejabat)
- Session management yang aman
- File upload dengan validasi tipe dan ukuran

### 📊 Dashboard & Monitoring
- Real-time statistics
- Charts interaktif dengan Chart.js
- Monitoring aktivitas terbaru
- Auto-refresh untuk data terkini

### 📄 Manajemen Surat Lengkap
- Penomoran otomatis dengan format custom
- Upload dan manajemen file dokumen
- Template surat yang dapat disesuaikan
- Workflow approval untuk surat keluar

### 📈 Laporan & Export
- Laporan berdasarkan periode tanggal
- Export ke format CSV
- Print-friendly layout
- Statistik komprehensif

## Pengembangan Lanjutan

Aplikasi ini siap dikembangkan lebih lanjut dengan:
- Integrasi email notifications
- Tanda tangan elektronik
- API untuk integrasi sistem lain
- Mobile app companion
- Advanced search & filtering
- Workflow yang lebih kompleks

## Support

Aplikasi ini kompatibel dengan:
- PHP 5.6+ hingga PHP 8.x
- MySQL 5.7+
- Browser modern (Chrome, Firefox, Safari, Edge)
- Responsive untuk desktop dan mobile

---

**Developed with ❤️ for PTSP Digital Transformation**
