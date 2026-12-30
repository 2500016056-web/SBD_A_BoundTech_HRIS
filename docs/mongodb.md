# Percobaan MongoDB

Percobaan ini menyalin data kandidat, lamaran, dan lowongan dari MySQL ke MongoDB, lalu membandingkan kecepatan JOIN di MySQL dengan pembacaan dokumen di MongoDB.

MySQL tetap menjadi sumber data utama. Data di MongoDB hanya salinan dan tidak ikut berubah saat data MySQL berubah. Untuk memperbaruinya, jalankan ulang migrasi.

## Kebutuhan

| Komponen | Versi yang dipakai |
| --- | --- |
| PHP | 8.3.30 |
| Ekstensi PHP `mongodb` | 2.5.10 |
| `mongodb/laravel-mongodb` | 5.13.1 |
| MongoDB Server | 9.0.9 |

MySQL juga harus menyala, karena ketiga command di bagian "Urutan menjalankan" membaca data dari sana.

## Setup

1. Aktifkan ekstensi `mongodb` di `php.ini`, lalu pastikan sudah terbaca:

   ```bash
   php --ri mongodb
   ```

2. Pasang dependensi:

   ```bash
   composer install
   ```

3. Pastikan pengaturan berikut ada di `.env` (contohnya sudah ada di `.env.example`).

   ```dotenv
   MONGODB_HOST=127.0.0.1
   MONGODB_PORT=27017
   MONGODB_DATABASE=mongo_hris
   ```

   Jika server memakai autentikasi, isi juga `MONGODB_USERNAME`, `MONGODB_PASSWORD`, dan `MONGODB_AUTHENTICATION_DATABASE` (bawaannya `admin`).

4. Cek koneksi:

   ```bash
   php artisan mongo:ping
   ```

   Jika berhasil, muncul `MongoDB tersambung: mongo_hris`.

## Urutan menjalankan

### 1. Migrasi data

```bash
php artisan mongo:migrasi-kandidat
```

> **Perhatian:** command ini menghapus collection `kandidat` di MongoDB tanpa konfirmasi, lalu mengisinya dari awal. Data MySQL hanya dibaca.

Dokumen dimasukkan per 1.000. Setelah itu command membuat index dan mencocokkan empat jumlah antara MySQL dan MongoDB: kandidat, lamaran, lamaran diterima, dan lowongan berbeda yang dilamar. Jika ada yang tidak sama, command berakhir dengan status gagal.

### 2. Melihat satu kandidat

```bash
php artisan mongo:tampilkan-kandidat 55
```

Menampilkan hasil JOIN 6 tabel dan dokumen MongoDB untuk kandidat yang sama. Jika ID tidak diisi, yang dipakai adalah 55.

### 3. Membandingkan kecepatan

```bash
php artisan mongo:bandingkan-kecepatan
```

| Opsi | Bawaan | Kegunaan |
| --- | --- | --- |
| `--ulang` | `20` | Berapa kali tiap query diukur |
| `--id` | `55` | Kandidat untuk skenario riwayat |
| `--cabang` | `Cabang Jakarta` | Cabang untuk skenario penerimaan |

## Struktur dokumen

Satu kandidat menjadi satu dokumen di collection `kandidat`. Semua lamarannya, beserta data lowongan masing-masing, disimpan di dalam dokumen itu. Nilai di bawah hanya contoh.

```json
{
  "_id": 1,
  "nama": "Nama Kandidat",
  "nik": "0000000000000000",
  "email": "kandidat@example.com",
  "telepon": "080000000000",
  "jumlah_lamaran": 2,
  "diterima_di": {
    "id_lamaran": 102,
    "posisi": "Web Developer",
    "cabang": "Cabang Jakarta",
    "tanggal_lamaran": "2026-03-10"
  },
  "lamaran": [
    {
      "id_lamaran": 101,
      "tanggal_lamaran": "2026-02-01",
      "sumber": "website",
      "status": "ditolak",
      "penolakan": {
        "tanggal": "2026-02-15",
        "alasan": "Pengalaman kerja belum mencukupi"
      },
      "lowongan": {
        "id": 11,
        "posisi": "IT Support",
        "departemen": "Teknologi Informasi",
        "cabang": "Cabang Bandung",
        "jumlah_kursi": 2,
        "status": "ditutup",
        "tanggal_buka": "2026-01-15",
        "tanggal_tutup": "2026-02-28"
      }
    },
    {
      "id_lamaran": 102,
      "tanggal_lamaran": "2026-03-10",
      "sumber": "website",
      "status": "diterima",
      "penolakan": null,
      "lowongan": {
        "id": 12,
        "posisi": "Web Developer",
        "departemen": "Teknologi Informasi",
        "cabang": "Cabang Jakarta",
        "jumlah_kursi": 3,
        "status": "ditutup",
        "tanggal_buka": "2026-03-01",
        "tanggal_tutup": "2026-03-31"
      }
    }
  ]
}
```

- `_id` sama dengan `id_kandidat` di MySQL.
- Tanggal disimpan sebagai tipe tanggal BSON, tengah malam UTC. Di contoh ditulis sebagai teks supaya mudah dibaca.
- `lamaran` diurutkan dari tanggal paling awal. Kandidat tanpa lamaran tetap punya dokumen dengan `lamaran` kosong.
- `penolakan` bernilai `null` kecuali statusnya `ditolak`.
- `diterima_di` bernilai `null` jika kandidat belum diterima. Isinya mengulang sebagian data lamaran supaya pencarian orang yang diterima tidak perlu membuka daftar `lamaran`.

Konsekuensinya, data lowongan tersalin di setiap lamaran. Jika nama posisi atau status lowongan berubah, semua dokumen yang memuatnya harus ikut diperbarui.

### Index

| Field | Unik |
| --- | --- |
| `_id` | Ya (bawaan) |
| `nik` | Ya |
| `email` | Ya |
| `lamaran.status` | Tidak |
| `lamaran.lowongan.id` | Tidak |

`diterima_di.cabang` belum punya index, padahal dipakai di skenario kedua di bawah. MongoDB harus memeriksa seluruh collection untuk skenario itu.

## Perbandingan kecepatan

### Skenario

| Skenario | MySQL | MongoDB |
| --- | --- | --- |
| Riwayat satu kandidat | JOIN 5 tabel | `findOne` berdasarkan `_id` |
| Orang yang diterima di satu cabang | JOIN 5 tabel | `find` pada `diterima_di.cabang` |
| Jumlah lamaran per cabang | JOIN 3 tabel, `GROUP BY` | `$unwind`, lalu `$group` |
| Seluruh isi collection | JOIN 6 tabel, disusun menjadi dokumen di PHP | `find` semua dokumen |

### Cara mengukur

- Tiap query dijalankan sekali sebagai pemanasan, lalu diukur sebanyak `--ulang`. Waktu yang ditampilkan adalah median.
- Jumlah hasil kedua database dibandingkan di setiap skenario.
- Setelah pengukuran, isi seluruh dokumen dicocokkan field demi field. Jika ada yang berbeda, command berakhir dengan status gagal karena perbandingannya tidak adil.

Waktu diukur dari sisi PHP, jadi termasuk pengiriman dan pengolahan hasil. Pada skenario terakhir, waktu MySQL juga mencakup penyusunan dokumen di PHP, jadi angkanya bukan kecepatan query saja.

### Hasil

Belum diukur untuk dokumentasi ini, karena MySQL sedang tidak menyala saat dokumen ditulis (28 Desember 2026). Nyalakan MySQL, jalankan `php artisan mongo:bandingkan-kecepatan`, lalu salin tabelnya ke sini beserta tanggal dan spesifikasi komputernya.

## File terkait

| File | Isi |
| --- | --- |
| `config/database.php` | Koneksi `mongodb` |
| `routes/console.php` | Command `mongo:ping` |
| `app/Support/DokumenKandidat.php` | Query JOIN dan penyusunan dokumen |
| `app/Console/Commands/MigrasiKandidatMongo.php` | Command migrasi |
| `app/Console/Commands/TampilkanDokumenKandidat.php` | Command untuk melihat satu kandidat |
| `app/Console/Commands/BandingkanKecepatanQuery.php` | Command pengukuran |
| `app/Models/Pelamar.php` | Model untuk collection `pelamar`, tidak dipakai oleh command di atas |
| `tests/Unit/DokumenKandidatTest.php` | Test penyusunan dokumen |

Jalankan test dengan:

```bash
php artisan test --compact tests/Unit/DokumenKandidatTest.php
```

## Masalah umum

| Gejala | Penyebab dan solusi |
| --- | --- |
| `SQLSTATE[HY000] [2002]` pada koneksi `mysql` | MySQL belum menyala. Nyalakan lewat Laragon. |
| `mongo:ping` gagal | MongoDB belum menyala, atau host dan port di `.env` salah. |
| `Kandidat ... tidak ada di MongoDB` | Migrasi belum dijalankan, atau ID tersebut memang tidak ada. |
| `Isi dokumen kandidat ... berbeda` | Data MySQL berubah setelah migrasi. Jalankan ulang `mongo:migrasi-kandidat`. |
