
CREATE DATABASE IF NOT EXISTS db_ptsp_surat;
USE db_ptsp_surat;

-- Tabel Users
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(100) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    nama VARCHAR(200) NOT NULL,
    jabatan VARCHAR(100) NOT NULL,
    bagian VARCHAR(100) NOT NULL,
    level ENUM('admin','petugas','pejabat') NOT NULL DEFAULT 'petugas',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Tabel Surat Masuk
CREATE TABLE IF NOT EXISTS surat_masuk (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nomor_surat VARCHAR(100) NOT NULL,
    tanggal_surat DATE NOT NULL,
    tanggal_terima DATE NOT NULL,
    pengirim VARCHAR(200) NOT NULL,
    perihal TEXT NOT NULL,
    file_surat VARCHAR(255),
    status ENUM('baru','disposisi','selesai') DEFAULT 'baru',
    user_input INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_input) REFERENCES users(id)
);

-- Tabel Disposisi
CREATE TABLE IF NOT EXISTS disposisi (
    id INT AUTO_INCREMENT PRIMARY KEY,
    surat_masuk_id INT NOT NULL,
    dari_user INT NOT NULL,
    kepada_user INT NOT NULL,
    instruksi TEXT,
    catatan TEXT,
    status ENUM('dikirim','dibaca','diproses','selesai') DEFAULT 'dikirim',
    tanggal_disposisi TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    tanggal_baca TIMESTAMP NULL,
    tanggal_selesai TIMESTAMP NULL,
    FOREIGN KEY (surat_masuk_id) REFERENCES surat_masuk(id),
    FOREIGN KEY (dari_user) REFERENCES users(id),
    FOREIGN KEY (kepada_user) REFERENCES users(id)
);

-- Tabel Surat Keluar
CREATE TABLE IF NOT EXISTS surat_keluar (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nomor_surat VARCHAR(100) NOT NULL,
    tanggal_surat DATE NOT NULL,
    kepada VARCHAR(200) NOT NULL,
    perihal TEXT NOT NULL,
    isi_surat TEXT,
    file_surat VARCHAR(255),
    status ENUM('draft','review','approved','sent') DEFAULT 'draft',
    pembuat INT NOT NULL,
    penyetuju INT,
    tanggal_approved TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (pembuat) REFERENCES users(id),
    FOREIGN KEY (penyetuju) REFERENCES users(id)
);

-- Tabel Template Surat
CREATE TABLE IF NOT EXISTS template_surat (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nama_template VARCHAR(200) NOT NULL,
    jenis VARCHAR(100) NOT NULL,
    content TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Insert default users
INSERT INTO users (username, password, nama, jabatan, bagian, level) VALUES 
('admin', MD5('admin123'), 'Administrator', 'Administrator', 'IT', 'admin'),
('petugas1', MD5('petugas123'), 'Petugas Surat', 'Staff', 'Tata Usaha', 'petugas'),
('pejabat1', MD5('pejabat123'), 'Kepala Sekolah', 'Kepala Sekolah', 'Pimpinan', 'pejabat');

-- Insert default templates
INSERT INTO template_surat (nama_template, jenis, content) VALUES 
('Surat Keterangan', 'Keterangan', 'Dengan ini kami menerangkan bahwa:

Nama: [NAMA]
NIK: [NIK]

Demikian surat keterangan ini dibuat untuk dapat dipergunakan sebagaimana mestinya.'),
('Surat Undangan', 'Undangan', 'Dengan hormat,

Kami mengundang Bapak/Ibu untuk menghadiri:

Acara: [ACARA]
Hari/Tanggal: [TANGGAL]
Waktu: [WAKTU]
Tempat: [TEMPAT]

Demikian undangan ini kami sampaikan, atas perhatiannya diucapkan terima kasih.');
