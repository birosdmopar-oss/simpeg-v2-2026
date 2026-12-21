# Modul F — Dashboard & News (Fase 7)

Struktur feature-based (ADR-019):

- `views/` — halaman (dipetakan di `src/router`, meta `{ requiresAuth, roles }` — ADR-024)
- `components/` — komponen khusus modul ini
- `composables/` — logic UI; hanya format/decorate data dari backend (ADR-025)
- `services/` — pemanggilan API modul ini lewat `@/lib/axios` (ADR-022)
- `stores/` — Pinia store domain modul ini (ADR-021)
- `schemas/` — skema Zod untuk VeeValidate (ADR-026)

Komponen yang dipakai modul kedua dipindah ke `src/shared/`.

## Beranda per role (F-13, MAKE-087, Jalur D)

- `views/HomeView.vue` (route `home`): sapaan + `data-testid="home-role"` (MTC-001), lalu `AdminDashboard` (role 1/3/4/5/8)
  atau `PegawaiDashboard` (role 2/6/7) sesuai `ADMIN_DASHBOARD_ROLES` (`types.ts`). Data `services/beranda.service.ts`
  (`GET /dashboard/ringkasan`); galat tampil sebagai pesan tanpa merusak halaman.
- `components/KomposisiPegawaiCard.vue` — saklar Q7-36 dari backend: `donut` (donut jenis pegawai + tile status hari ini)
  atau `angka` (11 tile berurutan legacy + bar persen, tanpa chart). Rollback ke tampilan legacy cukup lewat
  `Config\Dashboard::$tampilanKomposisi` di backend.
- M2a: `PengingatCards` (4 kartu bertaut, Q7-37 + CR-227 K-8: Pensiun → `/dokumen/pensiun`, KP → `/dokumen/kp`,
  TJ → `/dokumen/tanda-jasa`, KGB → `/dokumen/kgb`), `ButuhApprovalCard` (role 1/3 di
  keluarga admin; angka dari `useRingkasanNotifikasi()` `@/features/notifikasi`, tautan ke `/notifikasi/butuh-approval`;
  ikut aturan lonceng Jalur C: "—" tanpa tautan/polling selama `ACTIVE_PHASE < FASE_LONCENG`), `DirekturCard` (role 1/4, `GET /dashboard/direktur`).
- M2b: `PegawaiDashboard` → `PrediksiCards` (teks view legacy: "-" bila kosong, "Sudah di Pangkat Puncak", JF "AK / target"
  + "Kurang N AK") dan `ButuhApprovalCard` untuk role 2; `BawahanCards` (presensi & AK bawahan) bila akun atasan.
- `KelengkapanCards` (role 2 PNS): kartu kelengkapan < 100% (persen + bar merah < 50 / hijau ≥ 50), tautan ke tab Detail
  Pegawai milik sendiri `/pegawai/{nip}?tab=<kode>`; tooltip legacy menjadi `aria-label`.
- `UlangTahunCard` (hari ini / besok, semua role) di atas `UiCarouselPanel` (baru di `shared/ui`: pola WAI-ARIA carousel,
  ←/→/Home/End, Jeda/Putar, berhenti saat hover/fokus & `prefers-reduced-motion`); foto lewat blob
  `GET /dashboard/ulang-tahun/{kunci}/foto`, cadangan avatar inisial. `PresensiSayaCard` = tautan Presensi Saya (Q7-42).
- Kerangka M1: slot banner/popup/berita (Jalur A `@/features/konten`), Butuh Approval (Jalur C `@/features/notifikasi`),
  pengingat/prediksi/ulang tahun/direktur diisi M2–M3. Figma beranda belum ada; tata letak mengikuti mockup redesign.
- M3 (Jalur A): `HomeView` memasang `BannerCarousel` di bawah sapaan untuk semua role (Q7-39; sasaran disaring BE) dan
  `PopupAktifDialog` di akar halaman (sekali per sesi login, lewat antrean dialog `form-digital → pengingat-cuti →
  popup-konten → skl`); `BeritaTerbaruWidget` (5 berita) di `AdminDashboard` (sesudah direktur) dan `PegawaiDashboard`
  (paling bawah). Ketiganya memuat data sendiri dan tidak merender bila kosong/403/galat, juga saat ringkasan gagal.
  Gerbang fase (`fase.ts`, `FASE_KONTEN = 7`, pola lonceng/`InteraksiPopupHost`): selama `ACTIVE_PHASE < 7` ketiganya tidak
  dipasang sama sekali (tanpa request `konten/*`); komponen Jalur A tidak diubah.
  Popup form digital/SKL dipasang Jalur B di shell (`InteraksiPopupHost`), bukan di beranda.
- M3 bagian B: `SklRingkasanCard` (role 1, Q7-26 [V2]) paling bawah `AdminDashboard`, `GET survei-layanan/ringkasan`
  (endpoint F-11 Jalur B; bawaan 12 bulan terakhir): rata-rata total (dibobot jumlah) + tabel lima jenis layanan, satu
  desimal koma, "—" bila jenis belum dinilai; total 0 → "Belum ada penilaian"; galat/403 → kartu tidak dirender; `sebaran`
  tidak ditampilkan; digerbang `FASE_KONTEN`. Figma kartu belum ada (pola `DirekturCard`).

## CR-343 — Beranda Opsi 4 (Figma `3164:223786`, putusan Horii 21-12)

- Pegawai (role 2/6/7): dua kolom. Utama = banner, `PrediksiCards` (ubin berwarna `UbinBeranda`), `KelengkapanCards`,
  `BawahanCards`, ulang tahun, berita (kartu bergambar geser mendatar). Kanan = `KartuSapaan` (navy, teks tetap teks main,
  `home-role`), `PresensiSayaCard`, `ButuhApprovalCard`. Di bawah `xl` kolom kanan tampil lebih dulu.
- `PresensiSayaCard` HANYA-BACA: `presensi/saya/hari-ini` + `presensi/saya?bulan=` (cache 1 menit); tombol besar = tautan ke
  Presensi Saya ("Rekam Masuk" / "Rekam Pulang" / "Presensi Saya" mengikuti status). Tidak merekam dari Beranda. "Kehadiran
  bulan ini" di frame tidak ditampilkan (riwayat tanpa field status).
- Admin (role 1/3/4/5/8): satu kolom tanpa kartu sapaan; sapaan + `home-role` tetap ada sebagai teks `sr-only` (MTC-001).
  `PengingatCards` ubin berwarna, `DirekturCard` = kartu berhalaman (3 per halaman) menggantikan tabel, berita dengan kartu
  pengantar (`pengantar`).
- Tidak dibuat (frame bertanda data contoh, tanpa data di API): Indeks Profesionalitas ASN, Pegawai per Unit Kerja + Ekspor
  Excel, Demografi Pegawai bertab, donut Jenis kelamin. CR terpisah bila diminta.
- Banner: pembingkai navy, gambar utuh (`object-contain`); Popup Aktif: panel sudut 30 + navigasi `UiButton` (`3113:220064`).
