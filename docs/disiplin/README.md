# Modul Sistem Disiplin Terintegrasi — SIMPEG v2

Folder ini memuat dokumen pengembangan modul disiplin pegawai di SIMPEG v2.

## Tujuan modul

Menyediakan satu alur kerja terintegrasi bagi PIC Disiplin untuk menangani laporan dan temuan pelanggaran disiplin
pegawai, mulai dari registrasi temuan, verifikasi, pemeriksaan, analisis, keputusan, penyampaian, eksekusi SDM dan
keuangan, sampai penutupan dan pengarsipan kasus. Modul ini juga:

- mencatat riwayat hukuman disiplin ke SIMPEG secara otomatis dari data keputusan;
- memblokir KGB, kenaikan pangkat, dan promosi/mutasi selama hukuman berjalan;
- menyediakan validasi promosi/mutasi, dashboard, laporan semester, dan jejak audit;
- memberi pegawai (terlapor) akses ke keputusan yang menyangkut dirinya.

## Dasar dan ruang lingkup

Acuan lingkup utama adalah **SK Sesmen No. SK/116/2026 tentang Kepatuhan Integritas** (perdagangan pengaruh, Diktum
KEDUA a–f, Lampiran huruf C, E, F). Fitur yang tidak diminta SK tersebut masuk backlog. Rujukan pendukung lainnya
tercantum di [RINGKASAN_KEPUTUSAN.md](RINGKASAN_KEPUTUSAN.md) bagian 2.

## Rujukan

| Hal | Tautan / nilai |
|---|---|
| Ringkasan keputusan (konteks utama) | [RINGKASAN_KEPUTUSAN.md](RINGKASAN_KEPUTUSAN.md) |
| Prototipe (acuan alur dan isi, versi data v28) | https://claude.ai/artifact/89KFxVdNjM8CcPRc4qqTBj |
| Backlog terpisah | https://claude.ai/artifact/LQJyowHrC894LHTQHXKvuG |
| Desain | Tidak ada Figma; tampilan mengikuti pola halaman SIMPEG v2 dan komponen `frontend/src/shared/ui` (dicatat di laporan sesuai `AGENTS.md` §3.6) |

Bila ada yang bertentangan dengan prototipe, `RINGKASAN_KEPUTUSAN.md` yang berlaku; bila bertentangan dengan arahan
pemilik produk terbaru, arahan terbaru yang berlaku.

## Identitas pekerjaan

| Hal | Nilai |
|---|---|
| Pemilik produk dan reviewer (CR + DB Validator) | Sahisnu (Biro SDMO) |
| Branch kerja | `fitur/disiplin` (dari `main`; tidak digabung ke `main` sampai siap direview) |
| Blok nomor pekerjaan | `MAKE-501` s.d. `MAKE-599` |
| Blok nomor skema (DB Validator) | `DBV-501` s.d. `DBV-549` |
| Aturan commit, quality gate, dan alur merge | Mengikuti [`AGENTS.md`](../../AGENTS.md) |

## Isi folder

| Berkas | Keterangan |
|---|---|
| [README.md](README.md) | Berkas ini |
| [RINGKASAN_KEPUTUSAN.md](RINGKASAN_KEPUTUSAN.md) | Ringkasan keputusan modul per 9 Desember 2026 |
| [PRD_Disiplin.md](PRD_Disiplin.md) | PRD modul **v1.0 BERLAKU** (disetujui Sahisnu 09-12-2026) |
| [M0_Laporan_Pemahaman.md](M0_Laporan_Pemahaman.md) | Laporan pemahaman M0 (disetujui Sahisnu 09-12-2026) |
| [`backend/docs/db-review/DBV-501-skema-disiplin.md`](../../backend/docs/db-review/DBV-501-skema-disiplin.md) | Dokumen review skema DBV-501 (menunggu persetujuan DB Validator) |
| [prototipe/prototipe-disiplin-v28.html](prototipe/prototipe-disiplin-v28.html) | Salinan prototipe versi data v28 (acuan alur dan isi; buka di peramban) |

Dokumen berikutnya (rancangan database di `backend/docs/db-review/`, laporan per irisan) ditambahkan sesuai
rencana tahap di `RINGKASAN_KEPUTUSAN.md` bagian 8.
