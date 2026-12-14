/**
 * Tipe kontrak API modul Disiplin Terintegrasi (`api/v1/disiplin`, README `backend/app/Controllers/Api/Disiplin/README.md`,
 * MAKE-503/MAKE-504 + keputusan K-29..K-34). Interceptor `@/lib/axios` sudah membuka amplop `{status, data}`.
 */
export type PeranPetugas = 'pic' | 'keuangan'
export type Keadaan = 'berjalan' | 'selesai' | 'tidak_dilanjutkan'
export type PelaporJenis = 'pegawai' | 'manual' | 'anonim'
export type HasilVerifikasi = 'lanjut' | 'hentikan' | 'alihkan' | 'gabung'
export type Saring = 'aktif' | 'lewat' | 'selesai' | 'tidak' | 'semua'

/** `GET saya` (role 1–7). */
export interface SayaDisiplin {
  peran: PeranPetugas[]
  menu_petugas: boolean
  menu_pegawai: boolean
  menu_pengaturan: boolean
  jumlah_tugas: number
}

export interface OpsiKode<K = string | number> {
  kode: K
  label: string
}

export interface KodeAlasan {
  kode: string
  alasan: string
  kelompok: string
  status: number
}

export interface JenisDokumen {
  kode: string
  nama: string
  tahap: number | null
  jalur: string
  status: number
}

/** `GET referensi` (P, K) — hanya bagian yang dipakai irisan 1. */
export interface ReferensiDisiplin {
  sumber: OpsiKode<number>[]
  pola: OpsiKode<number>[]
  kewenangan: OpsiKode<string>[]
  kode_alasan: KodeAlasan[]
  jenis_dokumen: JenisDokumen[]
}

export interface Terlapor {
  nip: string
  nama: string
  jabatan: string | null
  unit: string | null
  satker: string | null
  pangkat_gol: string | null
  nama_atasan: string | null
  jenis_asn: 'PNS' | 'PPPK'
  penempatan: string
  /** Hanya dari `GET disiplin/pegawai/{nip}` (CR-263): CPNS dari master `pangkat.cpns`; snapshot kasus tidak memuatnya. */
  status_kepegawaian?: 'PNS' | 'CPNS' | 'PPPK'
}

/** Item daftar kasus (PIC); item Biro Keuangan memuat sebagian kolom saja. */
export interface KasusItem {
  id: number
  nomor: string
  jalur?: string
  tahap: number
  keadaan: Keadaan
  mode: string
  terlapor: Terlapor
  sumber?: number
  tgl_diterima?: string
  tahap_mulai?: string
  batas_tahap?: string | null
  lewat_hari?: number
  /** CR-262: sisa hari kerja sampai batas (null bila lewat/tidak berjalan). */
  sisa_hari_kerja?: number | null
  nomor_arsip: string | null
  dibuat_pada?: string
  dibatalkan?: boolean
}

export interface Halaman<T> {
  items: T[]
  total: number
  page: number
  per_page: number
}

export interface Tugas extends Halaman<KasusItem> {
  kpi: { perlu_ditindak: number; lewat_tenggat: number; koreksi_data: number }
}

export interface Dokumen {
  id: number
  id_kasus: number
  kode: string
  versi: number
  nomor: string | null
  tanggal: string | null
  penandatangan: string | null
  kode_alasan: string | null
  nama_berkas: string
  ukuran: number
  mime: string
  diunggah_peran: string
  dibuat_pada: string
}

export interface DokumenKasus {
  kode: string
  nama: string
  aktif: Dokumen | null
  versi: Dokumen[]
}

export interface Verifikasi {
  hasil: HasilVerifikasi | null
  kewenangan: string | null
  pola_perkiraan: number | null
  kode_alasan: string | null
  tujuan_pengalihan: string | null
  benturan: 'tidak' | 'ada' | null
  benturan_pihak: string | null
  benturan_uraian: string | null
  benturan_tindak: string | null
  diubah_pada: string | null
}

export interface Kurang {
  isian: string[]
  dokumen: string[]
}

export interface Kasus {
  id: number
  nomor: string
  tahun?: number
  jalur?: string
  tahap: number
  keadaan: Keadaan
  mode: string
  tahap_mulai?: string
  batas_tahap?: string | null
  lewat_hari?: number
  /** CR-262: sisa hari kerja sampai batas (null bila lewat/tidak berjalan). */
  sisa_hari_kerja?: number | null
  terlapor: Terlapor
  sumber?: number
  nomor_sumber?: string | null
  tgl_diterima?: string
  asal_bukti?: string | null
  pelapor_jenis?: PelaporJenis
  uraian?: string
  kasus_induk?: { id: number; nomor: string } | null
  kasus_tergabung?: { id: number; nomor: string }[]
  itikad_buruk?: boolean
  itikad_buruk_catatan?: string | null
  nomor_arsip: string | null
  dibatalkan?: boolean
  dibuat_pada?: string
  diubah_pada?: string
}

/** `GET kasus/{id}` — PIC lengkap; Biro Keuangan hanya `kasus` (DTO terbatas) + `dokumen`. */
export interface DetailKasus {
  kasus: Kasus
  isian?: { verifikasi: Verifikasi | null }
  kelengkapan?: { kurang: Kurang; galat: Record<string, string> } | null
  dokumen: DokumenKasus[]
  pemeriksaan_otomatis?: {
    terlapor_terdaftar: boolean
    jenis_asn: string
    penempatan: string
    kasus_aktif_lain: { id: number; nomor: string; tahap: number }[]
  }
}

export interface Pelapor {
  jenis: PelaporJenis
  nip: string | null
  nama: string | null
  kontak: string | null
}

export interface RiwayatTahap {
  id: number
  jenis: 'tahap' | 'buka_kembali' | 'tidak_lanjut' | 'koreksi'
  tahap: number | null
  mulai: string
  selesai: string | null
  hari_kerja: number | null
  batas_hari: number | null
  lewat: boolean
  oleh: string | null
  catatan: string | null
  dibuat_pada: string
}

export interface RiwayatKasus {
  tahap: RiwayatTahap[]
  dokumen: (Dokumen & { oleh?: string | null })[]
}

/** `GET pegawai?q=` (K-35): hasil pencarian terlapor/pelapor pegawai — hanya empat kolom. */
export interface PegawaiRingkas {
  nip: string
  nama: string
  jabatan: string | null
  unit: string | null
}

/** Body `POST kasus` (registrasi Tahap 1). */
export interface IsianRegistrasi {
  sumber: number | null
  nomor_sumber: string
  tgl_diterima: string
  pelapor_jenis: PelaporJenis
  nip_pelapor: string
  pelapor_nama: string
  pelapor_kontak: string
  asal_bukti: string
  nip_terlapor: string
  uraian: string
}

export interface UnggahDokumen {
  kode: string
  nomor: string
  tanggal: string
  penandatangan: string
  alasan_versi: string
  berkas: File
}

/** Baris daftar dokumen tahap berjalan (jenis dokumen + versi aktif). */
export interface BarisDokumen {
  kode: string
  nama: string
  aktif: Dokumen | null
}
