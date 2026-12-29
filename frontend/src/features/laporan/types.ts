/**
 * Laporan statistik kepegawaian F-03 (Fase 7, MAKE-036) — kontrak `GET api/v1/statistik/*`
 * (`backend/app/Controllers/Api/Dashboard/README.md`; PRD Fase 7 §6.1, §7.1.2).
 */
import { Role, type RoleCode } from '@/features/auth/types'

/** `hr/chart/*` Matriks v2 = role 1, 3, 4, 5, 8; role 3 dibatasi satker/unit akun oleh backend (PegawaiScope). */
export const LAPORAN_ROLES: readonly RoleCode[] = [Role.SUPER_ADMIN, Role.ADMIN_SATKER, Role.ADMIN_VIEW_ESELON1, Role.MENTERI, Role.PIMPINAN]

/**
 * Sebelas jenis statistik = segmen `{jenis}` endpoint. CR-225: urutan = menu Laporan legacy
 * (`views/template/sidebar_menu/super_admin.php:75-105`); 4 jenis baru CR-224 (fungsional, detail-jf, agama, kinerja).
 */
export const LAPORAN_TIPE = [
  'unit-kerja',
  'jenis-kelamin',
  'eselon',
  'golongan',
  'pendidikan',
  'usia',
  'jabatan',
  'fungsional',
  'detail-jf',
  'agama',
  'kinerja',
] as const
export type LaporanTipe = (typeof LAPORAN_TIPE)[number]

/** Label submenu/judul pendek per tipe = label menu legacy (CR-225, teks disetujui Horii 08-12). */
export const LAPORAN_LABEL: Record<LaporanTipe, string> = {
  'unit-kerja': 'Unit Kerja',
  'jenis-kelamin': 'Jenis Kelamin',
  eselon: 'Struktural',
  golongan: 'Golongan',
  pendidikan: 'Strata Pendidikan',
  usia: 'Usia',
  jabatan: 'Jabatan',
  fungsional: 'Fungsional',
  'detail-jf': 'Detail JF',
  agama: 'Agama',
  kinerja: 'Kinerja',
}

/**
 * K-1 (putusan Horii 08-12): PDF dan Cetak hanya untuk 8 laporan yang di legacy punya tombolnya
 * (`views/hr/chart/<v>.php:14-15`); Golongan, Usia, Fungsional = Excel saja. Excel dan Unduh semua = 11 laporan.
 */
export const LAPORAN_PDF: readonly LaporanTipe[] = ['unit-kerja', 'jenis-kelamin', 'eselon', 'pendidikan', 'jabatan', 'detail-jf', 'agama', 'kinerja']
export const LAPORAN_CETAK = LAPORAN_PDF
export type LaporanTipeCetak = (typeof LAPORAN_CETAK)[number]
/** Halaman cetak bergrafik batang (legacy `print/<v>.php` ber-`#chart`); Strata Pendidikan & Detil JF tanpa grafik. */
export const CETAK_BERGRAFIK: readonly LaporanTipe[] = ['unit-kerja', 'jenis-kelamin', 'eselon', 'jabatan', 'agama', 'kinerja']
/** Strata Pendidikan dicetak A4 lanskap (legacy `print/education.php:168`). */
export const CETAK_LANSKAP: readonly LaporanTipe[] = ['pendidikan']
/** Q2 (ikut legacy): Detil JF tidak cetak otomatis (`print/detail_jf.php:265-268`); 7 lainnya cetak otomatis sekali. */
export const CETAK_TANPA_OTOMATIS: readonly LaporanTipe[] = ['detail-jf']

/**
 * Header grup kolom halaman cetak (CR-225 R1) = teks literal legacy `views/hr/chart/print/<v>.php` (baris kedua thead,
 * colspan = seri + TOTAL): unit_kerja.php:193, gender.php:193, eselon.php:193, education.php:189, jabatan.php:193,
 * agama.php:193, kinerja.php:193. Detil JF tanpa header grup (detail_jf.php:210-214).
 */
export const CETAK_HEADER_GRUP: Partial<Record<LaporanTipeCetak, string>> = {
  'unit-kerja': 'JENIS PEGAWAI',
  'jenis-kelamin': 'JENIS KELAMIN',
  eselon: 'JABATAN STRUKTURAL',
  pendidikan: 'STRATA PENDIDIKAN',
  jabatan: 'JABATAN PEGAWAI',
  agama: 'AGAMA',
  kinerja: 'NILAI KINERJA',
}

export type LingkupTipe = 'kementerian' | 'unit' | 'satker'

export interface LingkupStatistik {
  tipe: LingkupTipe
  id: number | null
  nama: string
}

/** `GET statistik/lingkup`: lingkup yang boleh dipilih akun (kementerian null untuk role 3). */
export interface LingkupTersedia {
  kementerian: { nama: string } | null
  /** `pilih_unit` false: unit hanya pembungkus satker akun (admin satker) — unitnya sendiri tidak boleh dipilih (403). */
  unit: Array<{ id: number; nama: string; pilih_unit?: boolean; satker: Array<{ id: number; nama: string }> }>
}

export interface StatistikSeri {
  key: string
  label: string
}

export interface StatistikBaris {
  kategori_id: string
  label: string
  /** Satu angka per seri (urutan sama dengan `seri`). */
  nilai: number[]
  total: number
}

/** `GET statistik/{jenis}` → `data`. */
export interface StatistikData {
  jenis: Exclude<LaporanTipe, 'detail-jf'>
  judul: string
  lingkup: LingkupStatistik
  /** Judul kolom pertama tabel ("Unit Kerja Eselon I" / "Satuan Kerja"). */
  label_kategori: string
  kategori: Array<{ id: string; label: string }>
  seri: StatistikSeri[]
  baris: StatistikBaris[]
  subtotal: number[]
  total: number
  /** Tanggal data (Y-m-d). */
  periode: string
  cache: { hit: boolean; ttl: number }
  /** Kinerja (CR-224): persen per predikat + total (2 desimal; 0 bila total 0). */
  persentase?: number[]
  /** Kinerja: periode BKN bulan berjalan; null = belum ada (tabel nol, ikut legacy — tanpa teks tambahan). */
  periode_bkn?: { id: string; nama: string } | null
}

/** Detil JF (CR-224 §7.2, bentuk pohon): kelompok sub golongan → jabatan. */
export interface DetailJfAngka {
  label: string
  pns: number
  pppk: number
  total: number
}
export interface DetailJfData {
  jenis: 'detail-jf'
  judul: string
  lingkup: LingkupStatistik
  kolom: string[]
  kelompok: Array<DetailJfAngka & { jabatan: DetailJfAngka[] }>
  grand_total: { pns: number; pppk: number; total: number }
  periode: string
  cache: { hit: boolean; ttl: number }
}

export type LaporanData = StatistikData | DetailJfData
export const isDetailJf = (d: LaporanData | null): d is DetailJfData => d?.jenis === 'detail-jf'

/**
 * Kop halaman cetak = kop seragam CR-191 (`KopDokumen::data`, sama dengan kop PDF statistik), dari
 * `GET statistik/kop` (CR-238): teks sudah huruf besar seperti tercetak, `baris2` kosong untuk kementerian, logo
 * data-URI `data:image/png|jpeg;base64,…` atau null.
 */
export interface KopLaporan {
  baris1: string
  baris2: string
  alamat: string[]
  logo_kiri: string | null
  logo_kanan: string | null
}

/** `GET statistik/kop` → `data`. */
export interface KopResponse {
  lingkup: LingkupStatistik
  kop: KopLaporan
}

/** Nilai pemilih lingkup di halaman: '' = bawaan server, `kementerian`, `unit:<id>`, `satker:<id>`. */
export type LingkupPilihan = '' | 'kementerian' | `unit:${number}` | `satker:${number}`

export interface LingkupQuery {
  lingkup?: LingkupTipe
  id?: string
}

/** Palet seri (batang/donat): monoton kebiruan lalu aksen, sesuai anotasi "Pewarnaan Grafik" (Gambar 16). */
export const SERI_PALET = [
  '#1e3a8a', '#0ea5e9', '#6366f1', '#14b8a6', '#f59e0b', '#ef4444', '#8b5cf6', '#db2777',
  '#65a30d', '#78350f', '#155e75', '#ea580c', '#a21caf', '#166534', '#7dd3fc', '#881337',
] as const
/** CR-386 (U-22): "Tanpa data" selalu abu-abu, tidak pernah sewarna dengan seri berdata. */
export const WARNA_TANPA_DATA = '#94a3b8'
/**
 * CR-386 (U-21): Golongan bisa 17+ seri, jadi warna mengikuti golongannya: satu rona per golongan, makin gelap makin tinggi
 * ruangnya (PPPK: satu rona per empat tingkat). Tetap sama di lingkup mana pun, tidak tergantung urutan kolom.
 */
const RONA_PNS: Record<string, readonly string[]> = {
  I: ['#2dd4bf', '#14b8a6', '#0f766e', '#134e4a'],
  II: ['#84cc16', '#22c55e', '#15803d', '#14532d'],
  III: ['#38bdf8', '#0284c7', '#1d4ed8', '#1e3a8a'],
  IV: ['#fbbf24', '#f97316', '#c2410c', '#92400e', '#451a03'],
}
const ROMAWI = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII', 'XIII', 'XIV', 'XV', 'XVI', 'XVII']
const RONA_PPPK = [
  '#e879f9', '#c026d3', '#86198f', '#4a044e',
  '#f87171', '#dc2626', '#991b1b', '#450a0a',
  '#a78bfa', '#7c3aed', '#5b21b6', '#2e1065',
  '#f472b6', '#db2777', '#9d174d', '#500724', '#0f172a',
]
/** Warna satu seri grafik laporan (batang, donat, legenda). */
export function warnaSeri(seri: StatistikSeri, indeks: number): string {
  if (seri.label === 'Tanpa data') return WARNA_TANPA_DATA
  const cadangan = SERI_PALET[indeks % SERI_PALET.length] ?? SERI_PALET[0]
  const pns = seri.key.startsWith('pns_') ? /^(I|II|III|IV)\/([a-e])$/.exec(seri.label) : null
  if (pns) return RONA_PNS[pns[1] ?? '']?.['abcde'.indexOf(pns[2] ?? '')] ?? cadangan
  if (seri.key.startsWith('pppk_')) return RONA_PPPK[ROMAWI.indexOf(seri.label)] ?? cadangan
  return cadangan
}
export const DONAT_PALET = ['#1e3a8a', '#2563eb', '#0ea5e9', '#38bdf8', '#7dd3fc', '#6366f1', '#a5b4fc', '#14b8a6', '#f59e0b', '#64748b'] as const
export const PROGRES_TONE = ['primary', 'info', 'violet', 'success', 'warning', 'danger'] as const
