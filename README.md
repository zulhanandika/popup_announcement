# Popup Pengumuman OPAC

> Plugin SLiMS 9 untuk menampilkan **popup pengumuman berjadwal** di halaman OPAC —
> tampil **sekali per sesi browser**, mendukung banyak pengumuman (carousel),
> teks kaya (rich text), dan gambar banner.

- **Plugin Name:** Popup Pengumuman OPAC
- **Version:** 1.0.0
- **Author:** Zulhan Andika
- **Requires:** SLiMS 9 (v9.6.1+), PHP 8.1+
- **License:** GPL-3.0-or-later (mengikuti lisensi SLiMS)

---

## ✨ Fitur

- **Popup sekali per sesi** — pengunjung hanya melihat popup satu kali per sesi
  browser. Token disimpan di `sessionStorage`; bila isi pengumuman berubah,
  popup tampil kembali otomatis pada sesi yang sama.
- **Banyak pengumuman & penjadwalan** — atur `tanggal mulai`, `tanggal selesai`,
  `prioritas`, dan status `aktif`. Bila lebih dari satu pengumuman sedang tayang,
  popup tampil sebagai **carousel** (‹ 1/N ›).
- **Teks kaya (rich text)** — isi pengumuman diedit dengan CKEditor 5
  (DecoupledEditor bawaan admin SLiMS).
- **Gambar banner opsional** — unggah gambar (`jpg, jpeg, png, webp, gif`,
  maks **2 MB**) yang tampil di dalam popup.
- **Aman terhadap XSS** — seluruh isi dibersihkan dengan **HTMLPurifier**
  sebelum disimpan, dan di-encode ulang saat dirender di OPAC.
- **Mandiri & bersih** — seluruh data berada di tabel milik plugin
  (`popup_announcement`) dan gambar di folder plugin. Menonaktifkan plugin dengan
  opsi *run-down* akan menghapus tabel beserta seluruh gambar — tidak
  meninggalkan sisa.

---

## 📦 Persyaratan

| Komponen | Versi |
|----------|-------|
| SLiMS    | 9 (Bulian, v9.6.1 ke atas) |
| PHP      | 8.1+ (ekstensi `gd`, `mbstring`, `mysqli`, `pdo_mysql`) |
| Database | MySQL 5.7+ / MariaDB 10.3+ |

Plugin memanfaatkan komponen inti SLiMS yang sudah tersedia
(`SLiMS\DB`, `SLiMS\Plugins`, `SLiMS\Table\Schema`, `SLiMS\Cache`, HTMLPurifier,
dan CKEditor 5) sehingga **tanpa dependensi eksternal tambahan**.

---

## 🚀 Pemasangan

1. Unduh / clone plugin ini.
2. Salin folder `popup_announcement/` ke dalam direktori `plugins/` pada instalasi
   SLiMS Anda sehingga menjadi `plugins/popup_announcement/`.
3. Masuk ke **Admin → System → Plugins**.
4. Temukan **"Popup Pengumuman OPAC"** lalu klik **aktifkan**. Saat diaktifkan,
   plugin otomatis menjalankan *migration* dan membuat tabel `popup_announcement`.

> Struktur folder setelah terpasang:
>
> ```
> plugins/popup_announcement/
> ├── popup_announcement.plugin.php     # bootstrap plugin (menu + hook OPAC)
> ├── migration/
> │   └── 1_CreatePopupAnnouncementTable.php
> ├── pages/
> │   └── index.php                    # panel admin (list / form / hapus)
> ├── src/
> │   └── Announcement.php             # logika: data, purify, render, cache
> ├── tests/                           # uji CLI (tanpa PHPUnit)
> ├── uploads/                         # gambar banner (index.html sebagai guard)
> └── README.md
> ```

---

## 🖥️ Cara pakai

### Mengelola pengumuman (admin)

1. Buka **Admin → System → Pengumuman OPAC**.
2. Klik **Tambah Pengumuman**, lalu isi:
   - **Judul** (wajib)
   - **Isi** — teks kaya via editor
   - **Gambar Banner** — opsional, maks 2 MB
   - **Tanggal Mulai / Selesai** — kosongkan untuk tanpa batas
   - **Prioritas** — angka lebih kecil tampil lebih dulu
   - **Aktif** — centang agar pengumuman ikut tayang
3. **Simpan**. Kolom **Status** pada daftar menunjukkan:
   `Tayang`, `Terjadwal`, `Kadaluarsa`, atau `Non-aktif`.

### Pengaturan tampilan

Klik tombol **Pengaturan** pada daftar untuk mengatur **warna latar (background)
kotak pop up** di OPAC. Nilai disimpan pada `settings.json` di folder plugin dan
divalidasi sebagai kode warna heksadesimal (mis. `#ffffff`).

### Yang dilihat pengunjung (OPAC)

- Saat membuka OPAC, semua pengumuman yang sedang **tayang** ditampilkan sebagai
  popup. Bila lebih dari satu, muncul navigasi carousel (di atas dan di bawah).
- Popup hanya muncul **sekali per sesi browser**. Menutup popup menyimpan token;
  refresh tidak memunculkannya lagi. Sesi/incognito baru → popup muncul lagi.
- Jika isi pengumuman diperbarui, token berubah sehingga popup tampil ulang.

---

## 🗄️ Model data

Tabel `popup_announcement` (MyISAM, `utf8mb4`):

| Kolom | Tipe | Keterangan |
|-------|------|------------|
| `id` | INT, auto-increment | Primary key |
| `title` | VARCHAR(255) | Judul (wajib) |
| `content` | TEXT | Isi (sudah dibersihkan HTMLPurifier) |
| `image` | VARCHAR(255) | Nama berkas gambar saja (di folder `uploads/`) |
| `start_date` | DATE | Awal tayang (nullable = terbuka) |
| `end_date` | DATE | Akhir tayang (nullable = terbuka) |
| `is_active` | TINYINT | 1 = aktif |
| `priority` | INT | Urutan tampil (ASC) |
| `input_date` | DATETIME | Waktu dibuat |
| `last_update` | DATETIME | Waktu diperbarui (dasar token sesi) |

---

## 🧩 Cara kerja sebagai plugin SLiMS

Plugin ini adalah **plugin SLiMS 9 yang utuh** — bukan mod inti — dan mengikuti
kontrak sistem plugin SLiMS sepenuhnya:

1. **Penemuan (discovery).** SLiMS memindai folder `plugins/` dan mengenali berkas
   `*.plugin.php` yang memiliki docblock header. Header pada
   `popup_announcement.plugin.php` mendefinisikan identitas plugin:

   ```php
   /**
    * Plugin Name: Popup Pengumuman OPAC
    * Description: Menampilkan popup pengumuman berjadwal di OPAC ...
    * Version: 1.0.0
    * Author: Zulhan Andika
    */
   ```

2. **Aktivasi & migration.** Plugin tidak berjalan sampai diaktifkan di
   **System → Plugins**. Karena terdapat subfolder `migration/`, SLiMS
   menjalankan `up()` saat aktivasi (membuat tabel `popup_announcement`) dan
   `down()` saat dinonaktifkan dengan *run-down* (menghapus tabel + gambar).
   Nama kelas migration mengikuti aturan runner SLiMS: berkas `1_CreatePopup…`
   → kelas `CreatePopupAnnouncementTable`.

3. **Dua peran plugin sekaligus.** Bootstrap mendaftarkan diri lewat
   `SLiMS\Plugins`:

   ```php
   $plugin = Plugins::getInstance();

   // (a) MENU PLUGIN — menambah submenu pada modul System
   $plugin->registerMenu('system', __('Pengumuman OPAC'), __DIR__ . '/pages/index.php');

   // (b) HOOKING PLUGIN — berjalan pada hook siklus hidup OPAC
   $plugin->register(Plugins::CONTENT_BEFORE_LOAD, function ($opac) {
       $script = PopupAnnouncement::renderCached();
       if ($script !== '') $opac->js .= $script;
   });
   ```

4. **Injeksi ke OPAC.** Hook `before_content_load` dipanggil oleh `index.php`
   OPAC sebelum konten dirender. Menyetel `$opac->js` menaruh nilai pada
   `definedVariable['js']`, yang di-`extract()` menjadi `$js` dan dicetak oleh
   template aktif (`template/default/parts/header.php`). Jadi popup hadir di
   setiap halaman OPAC **tanpa mengubah satu pun berkas inti**.

5. **Memakai layanan inti SLiMS.** Data lewat `SLiMS\DB` (bound parameter),
   render di-cache dengan `SLiMS\Cache` dan di-*flush* setiap kali data berubah,
   skema tabel dibangun dengan `SLiMS\Table\Schema`/`Blueprint`, sanitasi HTML
   memakai HTMLPurifier bawaan, dan editor teks kaya memakai CKEditor 5
   (`DecoupledEditor`) yang sudah dimuat template admin. **Tanpa dependensi
   eksternal tambahan.**

Konsekuensinya, plugin bersifat *drop-in*: cukup salin folder ke `plugins/`,
aktifkan, dan seluruh jejaknya (tabel + gambar) bisa dihapus bersih lewat
*run-down* — persis seperti yang diharapkan dari sebuah plugin SLiMS.

---

## 🔒 Keamanan

- Setiap halaman admin memeriksa `INDEX_AUTH`, memuat session guard SLiMS, dan
  hak akses `utility::havePrivilege('system', 'r'|'w')`.
- Isi pengumuman selalu melewati **HTMLPurifier** sebelum disimpan (menghapus
  `<script>`, atribut event, dsb.).
- Unggahan gambar dibatasi whitelist ekstensi + ukuran maksimum, disimpan dengan
  nama unik di dalam folder plugin (bukan path dari input pengguna).
- Seluruh query menggunakan **bound parameter** (`SLiMS\DB`).

---

## 🧹 Menghapus (uninstall)

Nonaktifkan plugin di **System → Plugins** dengan opsi **run-down**. Migration
`down()` akan **menghapus tabel `popup_announcement`** dan **membersihkan seluruh
gambar** di `uploads/` (menyisakan hanya `index.html`).

---

## 🧪 Pengujian

SLiMS tidak menyertakan PHPUnit, sehingga logika murni diuji lewat skrip CLI:

```bash
php plugins/popup_announcement/tests/test_token_predicate.php   # token sesi + predikat tayang
php plugins/popup_announcement/tests/test_purify_image.php      # purify HTML + validasi gambar
```

Keduanya mencetak `ALL PASS` dan keluar dengan kode 0 bila sukses.

---

## 📝 Changelog

### 1.0.0
- Rilis awal: popup sekali per sesi, banyak pengumuman + penjadwalan,
  editor teks kaya, gambar banner, purify HTML, cache render, dan
  migration create/drop mandiri.

---

## 👤 Developer

**Zulhan Andika**

---

## 📄 Lisensi

Dirilis di bawah **GNU General Public License v3.0 atau versi setelahnya**
(GPL-3.0-or-later), mengikuti lisensi SLiMS.

---

<details>
<summary><strong>English summary</strong></summary>

**OPAC Announcement Popup** is a SLiMS 9 plugin that shows scheduled announcement
popups on the public catalog (OPAC), displayed **once per browser session**. It
supports multiple announcements (shown as a carousel), rich-text content
(CKEditor 5), and an optional banner image. Content is sanitized with
HTMLPurifier and re-encoded on render for XSS safety.

All data lives in a plugin-owned `popup_announcement` table (created by the
plugin's own migration) and images live inside the plugin's `uploads/` folder.
Deactivating the plugin with the *run-down* option drops the table and removes
all images, leaving nothing behind.

**Install:** copy `popup_announcement/` into `plugins/`, then activate it under
**Admin → System → Plugins**. Manage announcements under
**Admin → System → Pengumuman OPAC**.

Developer: **Zulhan Andika** · License: **GPL-3.0-or-later**.

</details>
