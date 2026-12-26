# DB Validator Review: DBV-042, kolom `news.keterangan_gambar` (CR-399)

**Key review:** `DBV-042` (kode `CR-399`).
**Branch:** `feat/cr-399-keterangan-foto-berita` dari `main`.

**Alur `[CR]+[DBV]`:** reviewer CR membuka PR, DB Validator me-review dan memberi approve, reviewer CR me-merge.

**Status:** disetujui DB Validator (WS-2) 26-12-2026 pada `6b96307a`, tanpa temuan yang memblok.

**Dasar:** putusan Horii 26-12-2026: keterangan foto di halaman Detail Berita dibuat sesuai Figma Flow 49 (`3315:314388`).

**Label sumber:** **[K]** perilaku kode/DDL yang sudah ada; **[V2]** keputusan v2 di PR ini; **[I]** inferensi, perlu konfirmasi DB Validator.

## 1. Keadaan sekarang [K]

- `news.gambar` (DBV-041) menyimpan kunci berkas gambar. Belum ada tempat untuk teks keterangannya.
- Figma menampilkan satu baris teks kecil di bawah gambar pada halaman detail.

## 2. Perubahan skema [V2]

```sql
ALTER TABLE `news` ADD COLUMN `keterangan_gambar` VARCHAR(255) NULL DEFAULT NULL
  COMMENT 'CR-399: keterangan di bawah gambar berita (teks polos); NULL = tanpa keterangan' AFTER `gambar`;
-- down(): ALTER TABLE `news` DROP COLUMN `keterangan_gambar`;
```

| Hal | Isi |
|---|---|
| Tipe | Teks polos satu baris, maksimal 255 karakter [I]. |
| Indeks, CHECK, FK | Tidak ada. Kolom tidak dipakai menyaring, mengurutkan, atau mencari [I]. |
| Data lama | Tidak diubah. NULL = tanpa keterangan. |
| Impor legacy | Tidak diisi. Legacy tidak punya gambar berita, jadi hasil impor NULL. |
| Migration | `2026-12-26-100000_AlterNewsKeteranganGambarDbv042.php`. Migration lama tidak diedit. |
| Rollback | `down()` menghapus kolom beserta teksnya. Bila sudah berisi, simpan dulu daftar `id_news, keterangan_gambar`. Jalankan sebelum rollback DBV-041. |
| Urutan rilis | Migration dijalankan sebelum kode baru menerima keterangan. Berita tanpa keterangan tetap bisa disimpan sebelum migration. |

## 3. Aturan aplikasi

- Opsional. Teks polos UTF-8 tanpa karakter kontrol, maksimal 255 karakter.
- Hanya disimpan bila beritanya bergambar. Tanpa gambar, nilainya NULL.
- Permintaan ubah yang tidak mengirim isian ini mempertahankan nilai lama; isian kosong atau null menghapusnya; tipe selain teks ditolak (422).
- Hanya dikirim di detail berita, dengan aturan visibilitas yang sama.

## 4. Yang diminta dari DB Validator

1. Nama, tipe, panjang, nullability, posisi, dan komentar kolom.
2. Setuju tanpa indeks dan tanpa CHECK (tidak ada CHECK "keterangan hanya bila ada gambar"; aturannya di aplikasi).
