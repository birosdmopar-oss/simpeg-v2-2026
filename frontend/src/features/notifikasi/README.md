# features/notifikasi — F-08 Pusat Notifikasi (MAKE-085)

Kontrak API: `backend/app/Controllers/Api/Notifikasi/README.md`. PRD Fase 7 v2.0 §5.9, §7.

## Isi
| Berkas | Fungsi |
|---|---|
| `services/notifikasi.service.ts` | Klien `notifikasi*`. `api` sudah membuka amplop, jadi dibaca `res.data` (CR-059); nilai dinormalkan |
| `composables/useRingkasanNotifikasi.ts` | Ringkasan lonceng: SATU instance bersama, polling 60 detik saat tab terlihat, berhenti saat pemakai terakhir dilepas; galat mempertahankan nilai terakhir; `null` sumber ≠ 0 |
| `views/NotifikasiPage.vue` | `/notifikasi?tab=notifikasi\|butuh-approval\|histori-approval`; tab per role (`roles.ts`, Q7-29); di atas tab entri "Tiket Halo Simpeg (n)" (H8-15 (b), MAKE-073): angka `tiket_belum_dibaca`, tujuan `tujuanEntriTiket` (`features/halo-simpeg/entriTiket.ts`: tab antrean bila sisi petugas `Ringkasan` helpdesk > 0, selain itu `/halo-simpeg`), hanya `NOTIFIKASI_ROLES` dan bila > 0 |
| `components/*Tab.vue` | Daftar (tombol ikon Buka → Tandai dibaca → Hapus + ConfirmDialog), Butuh Approval (grup + riwayat, ikon Proses), Histori (bulan, ikon Buka) |
| `roles.ts` | Role ikut legacy, sama dengan filter route backend |
| `index.ts` | Ekspor publik untuk modul lain |

## Ekspor publik (kontrak C → D)
- `useRingkasanNotifikasi()` → `{ ringkasan, total, muatUlang }`.
- `NOTIFIKASI_ROUTE` (`notifikasi`; tab lewat `query.tab`).
- `BUTUH_APPROVAL_ROLES` [1, 2, 3], `NOTIFIKASI_DAFTAR_ROLES` [2, 3, 6, 7], `NOTIFIKASI_ROLES` [1, 2, 3, 6, 7].

## Titik sambung di berkas bersama
- `shared/layouts/RedesignShell.vue`: memasang `useRingkasanNotifikasi`.
  - Mengisi `AppTopbar :unread`.
  - Memuat ulang ringkasan tiap pindah rute.
  - Klik lonceng membuka `/notifikasi` untuk role yang punya halamannya.
  - Logout memanggil `resetRingkasanNotifikasi`.
- `shared/layouts/AppTopbar.vue`: event `open-notifikasi`.
- `shared/layouts/nav.config.ts`: item `notifikasi` `phase: FASE_LONCENG` (7); tampil sejak rilis menu Fase 8 (CR-135,
  ACTIVE_PHASE 8).
- Lonceng (angka, polling, klik) bergerbang `ACTIVE_PHASE ≥ FASE_LONCENG` (keputusan reviewer 10-11-2026, pola F7-14), aktif
  sejak CR-135; sebelum gerbang tampil polos tanpa titik merah (diuji `loncengNonaktif.spec.ts`, ACTIVE_PHASE dimock 6).
- `router/index.ts`: `notifikasiRoutes`.

## Catatan
- Tab Histori Approval mengikuti Figma Flow 14 (CR-232): tabel V5 (header abu sticky, badge ber-titik, `UiPagination`),
  `table-fill` di dalam `UiCard fill`, kosong/galat/jaringan = `UiStateMessage` (`no-data` / `error` + "Muat Ulang" /
  `offline` + "Coba Lagi"). Filter jenis/status, kolom approver, dan detail hanya-baca (P-6) belum ada. Halaman lain
  (Notifikasi, Butuh Approval) tanpa frame Figma: mengikuti pola halaman daftar lain (AGENTS.md §3.6).
- "Buka" menandai dibaca lalu membuka `url_fe` (Q7-31). Hapus hanya untuk notifikasi riwayat (`dapat_dihapus`, Q7-33).

Catatan: `berita_belum_dibaca` kini angka (sumber berita F-07 aktif). `tiket_belum_dibaca` diisi BE sejak MAKE-071 (binding
`RingkasanTiketInterface`) = `Ringkasan.total` helpdesk (`belum_dibaca_saya + belum_dibaca_petugas`, AC-E06.9; role 8 = 0);
`null` hanya bila sumber tidak tersedia. Lonceng tetap memuat ulang sendiri (polling + pindah halaman); badge menu Halo Simpeg
memakai `Ringkasan.badge` dari `features/halo-simpeg/composables/useRingkasanHalo.ts`, bukan angka lonceng.
