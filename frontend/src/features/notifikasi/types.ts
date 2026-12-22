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
  /** CR-356 (K-16): hasil pengajuan belum dibaca = angka lonceng role 2/6/7; null untuk role tanpa panel. */
  pengajuan_belum_dibaca: number | null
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
  /** CR-241 (aditif): jenis/id baris, approver, alasan, dan tautan Detail History (null = hanya "Buka" halaman sumber). */
  jenis: string | null
  id_baris: number | null
  approver: { nama: string } | null
  reason_note: string | null
  url_detail_fe: string | null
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
  /** CR-296: kategori jenis (dengan saringan lain kecuali jenis) + opsi Unit/Satker (role 1/3; kosong = terkunci/tidak ada). */
  jumlah_per_jenis: Record<string, number>
  opsi_jenis: OpsiJenisAntrean[]
  opsi_lingkup: OpsiLingkupAntrean[]
}

/** CR-296: saringan Histori Approval (`GET notifikasi/histori-approval`). */
export interface QueryHistori {
  bulan?: string
  jenis?: string
  status?: string
  unit?: number
  satker?: number
  tgl_mulai?: string
  tgl_akhir?: string
  page?: number
  per_page?: number
}

export type StatusDaftar = 'semua' | 'belum'

/**
 * CR-242 History Pengajuan pegawai (role 2/6/7, `GET notifikasi/pengajuan*`). Status kontrak sudah dinormalkan server:
 * 0 Menunggu, 1 Disetujui, 2 Ditolak, 3 Diproses (flag Diproses). `dibaca` null untuk Menunggu.
 */
export type StatusPengajuan = 0 | 1 | 2 | 3
export type FilterStatusPengajuan = '' | 'menunggu' | 'disetujui' | 'ditolak'

export interface ItemPengajuan {
  /** `<jenis>:<id>` — juga id untuk `POST notifikasi/baca`. */
  id: string
  jenis: string
  kelompok: string
  label_jenis: string
  ringkasan: string | null
  status: StatusPengajuan
  status_label: string
  tanggal_pengajuan: string | null
  tanggal_diproses: string | null
  reason_note: string | null
  dibaca: boolean | null
  url_fe: string
}

export interface DaftarPengajuan {
  items: ItemPengajuan[]
  total: number
  page: number
  per_page: number
  jumlah_per_status: { menunggu: number; disetujui: number; ditolak: number }
}

export interface QueryPengajuan {
  jenis?: string
  status?: FilterStatusPengajuan
  q?: string
  page?: number
  per_page?: number
}

export interface NilaiPengajuan {
  field: string
  label: string
  nilai: unknown
  /** CR-241 (aditif): teks siap tampil dari server (REF → nama master, SELECT → label, dst.); null = pakai `nilai`. */
  nilai_tampil?: string | null
}

export interface PerubahanPengajuan {
  field: string
  label: string
  lama: unknown
  baru: unknown
  /** CR-241 (aditif): teks siap tampil; null = pakai `lama`/`baru`. */
  lama_tampil?: string | null
  baru_tampil?: string | null
}

export interface BerkasPengajuan {
  label: string
  nama_berkas: string
  /** CR-241 (aditif): ekstensi huruf kecil. */
  format?: string | null
  /** Path relatif `api/v1` (baseURL axios). */
  url_unduh: string
}

export interface DetailPengajuan extends ItemPengajuan {
  approver: { nama: string } | null
  nilai_diajukan: NilaiPengajuan[]
  /** Hanya biodata Menunggu; selain itu null. */
  perubahan: PerubahanPengajuan[] | null
  berkas: BerkasPengajuan[]
  url_kelola_data: string
}

/**
 * CR-241 Detail Review / Detail History (role 1/3, `GET notifikasi/approval/{jenis}/{id}`). Bentuk datar sejajar CR-242
 * (`DetailPengajuan`) + kunci tambahan; `*_tampil` = teks siap tampil dari server (nilai mentah tetap dikirim).
 */
export interface NilaiApproval {
  field: string
  label: string
  nilai: unknown
  nilai_tampil: string | null
}

export interface PerubahanApproval {
  field: string
  label: string
  lama: unknown
  baru: unknown
  lama_tampil: string | null
  baru_tampil: string | null
}

export interface BerkasApproval {
  label: string
  nama_berkas: string
  /** Ekstensi huruf kecil; tanpa path/nama penyimpanan. */
  format: string | null
  /** Path relatif `api/v1` dengan `/` di depan → `GET notifikasi/approval/{jenis}/{id}/berkas/{kunci}`. */
  url_unduh: string
}

export type StateTahapApproval = 'done' | 'current' | 'todo' | 'rejected'

export interface TahapApproval {
  kode: string
  label: string
  state: StateTahapApproval
  nama_petugas: string | null
  waktu: string | null
}

export interface DetailApproval {
  /** `<jenis>:<id>`. */
  id: string
  id_baris: number
  jenis: string
  kelompok: string
  label_jenis: string
  ringkasan: string | null
  status: StatusPengajuan
  status_label: string
  tanggal_pengajuan: string | null
  tanggal_diproses: string | null
  reason_note: string | null
  approver: { nama: string } | null
  nip: string
  nama: string
  satker: string | null
  milik_sendiri: boolean
  /** `updated_at` mentah baris — dikirim sebagai `versi` saat proses (409 bila berubah). */
  versi: string | null
  nilai_diajukan: NilaiApproval[]
  /** Hanya biodata Menunggu; selain itu null. */
  perubahan: PerubahanApproval[] | null
  berkas: BerkasApproval[]
  tahap: TahapApproval[]
  aksi: { proses: boolean }
  tautan: { api_proses: string | null; fe_sumber: string | null }
}
