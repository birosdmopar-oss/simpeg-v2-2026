/**
 * Ekspor publik F-08 Pusat Notifikasi (PRD Fase 7 v2.0 §7 C → D). Modul lain (dashboard Jalur D, topbar) hanya memakai
 * ekspor di sini.
 */
export { useRingkasanNotifikasi, totalRingkasan, resetRingkasanNotifikasi, segarkanRingkasanNotifikasi, INTERVAL_POLLING_MS } from './composables/useRingkasanNotifikasi'
export { notifikasiRoutes, NOTIFIKASI_ROUTE, BUTUH_APPROVAL_ROUTE, HISTORI_APPROVAL_ROUTE, DETAIL_PENGAJUAN_ROUTE, DETAIL_REVIEW_ROUTE, DETAIL_HISTORI_ROUTE } from './routes.notifikasi'
export {
  BUTUH_APPROVAL_ROLES,
  FASE_LONCENG,
  NOTIFIKASI_APPROVAL_ROLES,
  NOTIFIKASI_DAFTAR_ROLES,
  NOTIFIKASI_HAPUS_ROLES,
  NOTIFIKASI_PENGAJUAN_ROLES,
  NOTIFIKASI_ROLES,
} from './roles'
// CR-330: `LoncengPengajuanPanel` (isi panel lonceng pegawai, CR-242) sengaja TIDAK diekspor dari sini — kerangka memuatnya
// secara malas langsung dari berkasnya; ekspor statis di barrel ini akan menariknya kembali ke chunk kerangka/dashboard.
export type { RingkasanNotifikasi } from './types'
