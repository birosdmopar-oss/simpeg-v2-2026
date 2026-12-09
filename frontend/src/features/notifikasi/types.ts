/**
 * Tipe F-08 Pusat Notifikasi (MAKE-085) — kontrak `backend/app/Controllers/Api/Notifikasi/README.md`.
 */

/** Kontrak lonceng (PRD Fase 7 v2.0 §7 C → D). `null` = sumber belum tersedia, bukan 0. */
export interface RingkasanNotifikasi {
  notifikasi_belum_dibaca: number
  butuh_approval: number
  /** CR-240 (K-5): menu Butuh/Histori Approval tampil. Role 1/3 true; role 2 hanya atasan LKH / petugas layanan. */
  akses_approval: boolean
  berita_belum_dibaca: number | null
  tiket_belum_dibaca: number | null
  diperbarui_at: string
}

export interface ItemNotifikasi {
  /** Id gabungan `<sumber>:<id>`. */
  id: string
  sumber: string
  judul: string
  keterangan: string
  status_label: string | null
  reason_note: string | null
  url_fe: string
  dibaca: boolean
  /** UTC ISO; null bila tidak diketahui. */
  waktu: string | null
  dapat_dihapus: boolean
}

export interface DaftarNotifikasi {
  items: ItemNotifikasi[]
  total: number
  belum_dibaca: number
  page: number
  per_page: number
}

export interface ItemApproval {
  id: string
  sumber: string
  judul: string
  keterangan: string
  status_label: string | null
  nip: string | null
  nama: string | null
  url_fe: string
  waktu: string | null
}

export interface GrupApproval {
  kode: string
  label: string
  jumlah: number
  url_fe: string | null
}

export interface ButuhApproval {
  total: number
  grup: GrupApproval[]
  riwayat: { items: ItemApproval[]; total: number; page: number; per_page: number } | null
}

/** CR-240: satu baris antrean terpadu `GET notifikasi/butuh-approval/antrean` (role 1/3). */
export interface ItemAntrean {
  /** `<jenis>:<id>`. */
  ref: string
  jenis: string
  label_jenis: string
  id: number
  nip: string
  nama: string
  satker: string | null
  id_unit: number | null
  id_satker: number | null
  keterangan: string
  status: number
  status_label: string
  /** UTC ISO. */
  waktu: string | null
  /** `updated_at` mentah baris — dikirim sebagai `versi` saat proses (409 bila berubah). */
  versi: string | null
  milik_sendiri: boolean
  tautan: { fe: string | null; api_detail: string | null; api_proses: string | null }
}

export interface OpsiJenisAntrean {
  kode: string
  label: string
}

export interface OpsiLingkupAntrean {
  tipe: 'unit'
  id: number
  label: string
  satker: { id: number; label: string }[]
}

export interface AntreanApproval {
  items: ItemAntrean[]
  total: number
  page: number
  per_page: number
  jumlah_per_jenis: Record<string, number>
  opsi_jenis: OpsiJenisAntrean[]
  opsi_lingkup: OpsiLingkupAntrean[]
}

export interface QueryAntrean {
  jenis?: string
  unit?: number
  satker?: number
  search?: string
  page?: number
  per_page?: number
}

export interface HistoriApproval {
  bulan: string
  pilihan_bulan: string[]
  items: ItemApproval[]
  total: number
  page: number
  per_page: number
}

export type StatusDaftar = 'semua' | 'belum'
