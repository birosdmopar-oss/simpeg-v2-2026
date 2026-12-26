# DB Validator Review: DBV-041, kolom `news.gambar` (CR-392)

**Key review:** `DBV-041` (kode `CR-392`).
**Branch:** `fix/cr-392-gambar-berita-r1` dari `main` (26-12-2026: disamakan dengan CR-398).

**Alur `[CR]+[DBV]`:** reviewer CR membuka PR, DB Validator me-review dan memberi approve, reviewer CR me-merge.

**Status:** APPROVE DB Validator (WS-2) 26-12-2026 pada `d5326f93`, tanpa temuan yang memblok; catatan C-1 dan C-2 sudah ditindaklanjuti.

**Dasar:** putusan Horii 25-12-2026 atas temuan K-24 laporan QA-UAT-SIMPEGV2-ALL-2026-003: form Berita diberi isian Gambar.

**Label sumber:** **[K]** perilaku kode/DDL yang sudah ada; **[V2]** keputusan v2 di PR ini; **[I]** inferensi, perlu konfirmasi DB Validator.

## 1. Keadaan sekarang [K]

- Kartu berita di Beranda dan portal, serta kepala halaman berita, sudah punya tempat gambar, tetapi API selalu mengirim `foto_url = null`.
- `news` hanya punya `lampiran` (JPG/JPEG/PNG/GIF/PDF). Lampiran tidak dipakai sebagai gambar karena bisa berupa PDF dan dibuka sebagai dokumen.

## 2. Perubahan skema [V2]

```sql
ALTER TABLE `news` ADD COLUMN `gambar` VARCHAR(255) NULL DEFAULT NULL
  COMMENT 'CR-392: kunci storage gambar berita (pola lampiran, Q7-14); NULL = tanpa gambar' AFTER `lampiran`;
-- down(): ALTER TABLE `news` DROP COLUMN `gambar`;
```

| Hal | Isi |
|---|---|
| Tipe | Sama dengan `news.lampiran`. Isi: kunci relatif `berita/<hex32>.<ext>`, bukan path atau URL. |
| Indeks, CHECK, FK | Tidak ada. Kolom tidak dipakai menyaring atau mengurutkan [I]. |
| Data lama | Tidak diubah. NULL = ikon bawaan seperti sebelumnya. |
| Impor legacy | Tidak diisi. Legacy tidak punya kolom gambar berita, jadi hasil impor NULL. |
| Migration | `2026-12-25-100000_AlterNewsGambarDbv041.php`. Migration lama tidak diedit. |
| Rollback | `down()` menghapus kolom. Berkas gambar di storage tidak ikut terhapus dan perlu dibersihkan terpisah. Sebelum `down()` di lingkungan berisi data, simpan dulu daftar `id_news, gambar` untuk pembersihan atau pemulihan. Jangan menghapus isi folder `berita/` sekaligus, karena lampiran ada di sana (C-1). |
| Urutan rilis | Migration dijalankan sebelum kode baru menerima unggahan gambar. Berita tanpa gambar tetap bisa disimpan sebelum migration. |

## 3. Aturan aplikasi

- JPG/JPEG/PNG/GIF, batas ukuran unggah global, tipe diperiksa dari isi berkas, sisi 200–4000 px (`Config\Konten`).
- Disimpan privat dan dibaca lewat `GET /konten/berita/{id}/gambar` dengan aturan visibilitas yang sama dengan detail berita.
- Mengganti gambar atau menghapus berita menghapus berkas lama setelah commit.

Uji: `NewsGambarDbv041MigrationTest` (kolom, `down()` lalu `up()`, baris berita dan lampiran tetap) dan `BeritaGambarTest`.

## 4. Yang diminta dari DB Validator

1. Tipe, nullability, posisi, dan komentar kolom.
2. Setuju tanpa indeks dan tanpa CHECK.
