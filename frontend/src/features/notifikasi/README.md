# features/notifikasi — F-08 Pusat Notifikasi (MAKE-085)

Kontrak API: `backend/app/Controllers/Api/Notifikasi/README.md`. PRD Fase 7 v2.0 §5.9, §7.

## Isi
| Berkas | Fungsi |
|---|---|
| `services/notifikasi.service.ts` | Klien `notifikasi*`. `api` sudah membuka amplop, jadi dibaca `res.data` (CR-059); nilai dinormalkan |
| `composables/useRingkasanNotifikasi.ts` | Ringkasan lonceng: SATU instance bersama, polling 60 detik saat tab terlihat, berhenti saat pemakai terakhir dilepas; galat mempertahankan nilai terakhir; `null` sumber ≠ 0 |
| `views/NotifikasiPage.vue` | `/notifikasi` = daftar notifikasi (role 2, 3, 6, 7); di atasnya entri "Tiket Halo Simpeg (n)" (H8-15 (b), MAKE-073): angka `tiket_belum_dibaca`, tujuan `tujuanEntriTiket` (`features/halo-simpeg/entriTiket.ts`), hanya `NOTIFIKASI_ROLES` dan bila > 0 |
| `views/ButuhApprovalPage.vue` | `/notifikasi/butuh-approval` (CR-240): kartu grup non-antrean (`grup`: Konket/Berita/LKH/cuti/TB/IB/PMK, menaut `url_fe`) + tabel terpadu untuk role 1/3; role 2 hanya kartu |
| `views/DetailApprovalPage.vue` | CR-241: Detail Review `/notifikasi/butuh-approval/:jenis/:id` (`meta.mode` `review`) dan Detail History hanya-baca `/notifikasi/histori-approval/:jenis/:id` (`histori`); role 1/3 (`NOTIFIKASI_DETAIL_APPROVAL_ROLES`). `GET notifikasi/approval/{jenis}/{id}` (bentuk datar sejajar CR-242 + `aksi.proses`, `versi`, `tahap`, `tautan{api_proses, fe_sumber}`): Informasi Pengajuan (`UiDescriptionList`), penanda "Pengajuan Sendiri", stepper chip dari `tahap`, `PerubahanApprovalTabel` (biodata Menunggu: Sekarang ↔ Diajukan; selain itu Diajukan saja, tanpa snapshot), Dokumen Pendukung (`UiBarisBerkas`, unduh `url_unduh` berlingkup proses), alert hasil + alasan. Setujui/Tolak = `ApprovalDialog` → `POST tautan.api_proses {aksi, reason_note, versi}`; 409/404 → toast + muat ulang; sukses → toast + kembali ke antrean |
| `views/HistoriApprovalPage.vue` | `/notifikasi/histori-approval`: isi `HistoriApprovalTab` (P-23; CR-241: + kolom Approver/Alasan dan satu ikon "Lihat detail"/"Buka" per baris) |
| `components/AntreanApprovalTabel.vue` | Tabel antrean terpadu `GET notifikasi/butuh-approval/antrean` (kolom legacy UPDATED AT/JENIS DATA/KETERANGAN/NIP/NAMA/SATUAN KERJA/Aksi), filter Unit/Satker + Jenis + cari disinkron ke URL, paginasi server, ekspor XLSX, state V5; aksi baris = tombol ikon "Proses" |
| `components/DaftarNotifikasiTab.vue`, `HistoriApprovalTab.vue` | Daftar (tombol ikon Buka → Tandai dibaca → Hapus + ConfirmDialog); Histori (bulan, kolom Approver + Alasan, satu ikon "Lihat detail" atau "Buka" per baris) |
| `roles.ts` | Role ikut legacy, sama dengan filter route backend |
| `index.ts` | Ekspor publik untuk modul lain |

## Ekspor publik (kontrak C → D)
- `useRingkasanNotifikasi()` → `{ ringkasan, total, muatUlang }`.
- `NOTIFIKASI_ROUTE` (`notifikasi`), `BUTUH_APPROVAL_ROUTE` (`notifikasi-butuh-approval`), `HISTORI_APPROVAL_ROUTE` (`notifikasi-histori-approval`).
- `BUTUH_APPROVAL_ROLES` [1, 2, 3], `NOTIFIKASI_DAFTAR_ROLES` [2, 3, 6, 7], `NOTIFIKASI_ROLES` [1, 2, 3, 6, 7].

## Titik sambung di berkas bersama
- `shared/layouts/RedesignShell.vue`: memasang `useRingkasanNotifikasi`.
  - Mengisi `AppTopbar :unread`.
  - Memuat ulang ringkasan tiap pindah rute.
  - Klik lonceng membuka `/notifikasi` untuk role yang punya halamannya.
  - Logout memanggil `resetRingkasanNotifikasi`.
- `shared/layouts/AppTopbar.vue`: event `open-notifikasi`.
- `shared/layouts/nav.config.ts`: grup `notifikasi` `phase: FASE_LONCENG` (7); tampil sejak rilis menu Fase 8 (CR-135,
  ACTIVE_PHASE 8). CR-240: grup ber-submenu per role — role 1 Butuh + Histori; role 2 Butuh + Histori hanya bila
  `ringkasan.akses_approval` (`saringAksesApproval`, `shared/layouts/navBadge.ts`) lalu Notifikasi; role 3 ketiganya; role 6/7
  Notifikasi saja. Badge submenu Butuh Approval = `ringkasan.butuh_approval` (`NavChild.badge`, `sisipBadgeAnak`); badge induk
  tetap total lonceng (notifikasi + butuh approval + berita), sehingga angka Butuh Approval tampil di induk dan di submenu.
- `routes.notifikasi.ts`: `?tab=butuh-approval|histori-approval` lama → path baru; role 1 yang membuka `/notifikasi` (lonceng)
  → Butuh Approval; role 2 tanpa `akses_approval` → 403 (guard FE hanya UX; ringkasan gagal dimuat = fail-open, karena server menerima role 2 di
  endpoint itu dan hanya mengembalikan data miliknya). `/biodata/pengajuan` (kepegawaian) →
  `/notifikasi/butuh-approval?jenis=biodata`; menu "Pengajuan Data Umum" dihapus.
- Lonceng (angka, polling, klik) bergerbang `ACTIVE_PHASE ≥ FASE_LONCENG` (keputusan reviewer 10-11-2026, pola F7-14), aktif
  sejak CR-135; sebelum gerbang tampil polos tanpa titik merah (diuji `loncengNonaktif.spec.ts`, ACTIVE_PHASE dimock 6).
- `router/index.ts`: `notifikasiRoutes`.

## Catatan
- Tab Histori Approval mengikuti Figma Flow 14 (CR-232): tabel V5 (header abu sticky, badge ber-titik, `UiPagination`),
  `table-fill` di dalam `UiCard fill`, kosong/galat/jaringan = `UiStateMessage` (`no-data` / `error` + "Muat Ulang" /
  `offline` + "Coba Lagi"). CR-241: kolom Approver + Alasan dan satu ikon per baris ("Lihat detail" bila `url_detail_fe`, selain itu "Buka"). Filter jenis/status/satker/tanggal Figma belum ada (di luar P-6). Halaman lain
  (Notifikasi, Butuh Approval) tanpa frame Figma: mengikuti pola halaman daftar lain (AGENTS.md §3.6).
- "Buka" menandai dibaca lalu membuka `url_fe` (Q7-31). Hapus hanya untuk notifikasi riwayat (`dapat_dihapus`, Q7-33).
- **CR-242 History Pengajuan (P-7, role 2/6/7, Figma Flow 08)** — kontrak `GET notifikasi/pengajuan*` di
  `backend/app/Controllers/Api/Notifikasi/README.md`:
  - Tab `?tab=pengajuan` di `/notifikasi` (Notifikasi | History Pengajuan, `HistoryPengajuanTab.vue`); submenu CR-240 tidak
    berubah, role 3 tanpa tab. Jenis Semua · Biodata · Riwayat · Kartu Pegawai · Karis/Karsu (role 6 tanpa kartu, K-6),
    filter Status + cari + halaman di URL, 10 per halaman, aksi tombol ikon "Lihat detail" (MAKE-098), tanpa Hapus.
  - Detail `/notifikasi/pengajuan/:jenis/:id` (`DetailPengajuanPage.vue`, = `url_fe`): badge + alasan tolak, Informasi
    Pengajuan (jenis, tanggal, approver), perubahan biodata Menunggu (`PerubahanBiodataTabel`) atau nilai yang diajukan,
    Dokumen Pendukung (`UiBarisBerkas`, unduh lewat `url_unduh`). Membuka item belum dibaca → `POST notifikasi/baca`.
    Tanpa Nomor `#PGJ`, Pengaju, alur/Riwayat Status, "Sudah Dilihat Admin", "Digantikan", "Lihat di Arsip" (data tidak ada).
  - Panel lonceng (`LoncengPengajuanPanel.vue` di slot `panel` `AppTopbar`, dipasang RedesignShell hanya role 2/6/7):
    `GET notifikasi/pengajuan?per_page=5` saat dibuka (K-5 c, badge tidak berubah), "Tandai semua dibaca" = `baca {ids}` hanya item panel belum dibaca (R1 F-1, putusan Horii),
    klik item → Detail, "Lihat semua · History Pengajuan" → tab. Role lain: klik lonceng tetap ke `/notifikasi`.

Catatan: `berita_belum_dibaca` kini angka (sumber berita F-07 aktif). `tiket_belum_dibaca` diisi BE sejak MAKE-071 (binding
`RingkasanTiketInterface`) = `Ringkasan.total` helpdesk (`belum_dibaca_saya + belum_dibaca_petugas`, AC-E06.9; role 8 = 0);
`null` hanya bila sumber tidak tersedia. Lonceng tetap memuat ulang sendiri (polling + pindah halaman); badge menu Halo Simpeg
memakai `Ringkasan.badge` dari `features/halo-simpeg/composables/useRingkasanHalo.ts`, bukan angka lonceng.
