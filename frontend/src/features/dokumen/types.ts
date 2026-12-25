/**
 * Generator dokumen F-09 (Fase 7, MAKE-037) — kontrak `api/v1/dokumen/*` (`backend/app/Controllers/Api/Dashboard/README.md`
 * bagian F-09; PRD Fase 7 §6.2, §7.2).
 */
import { LAPORAN_ROLES, type LingkupStatistik } from '@/features/laporan/types'
import { Role, type RoleCode } from '@/features/auth/types'

/**
 * Menu induk Dokumen = gabungan role semua jenis = role 1, 3, 4, 5, 8 (sama dengan laporan statistik); role 3 dibatasi
 * satker/unit akun. Hak per jenis: {@link DOKUMEN_ROLES_JENIS}.
 */
export const DOKUMEN_ROLES: readonly RoleCode[] = LAPORAN_ROLES

/**
 * Sembilan jenis dokumen = segmen `{jenis}` endpoint, urutan menu legacy (`sidebar_menu/super_admin.php:40-64`): 4 jenis
 * F-09 + 5 jenis CR-226/CR-227 (slug K-6).
 */
export const DOKUMEN_JENIS = ['duk', 'nominatif', 'kp', 'pensiun', 'kgb', 'tanda-jasa', 'alamat-struktural', 'ulang-tahun', 'baperjakat'] as const
export type DokumenJenis = (typeof DOKUMEN_JENIS)[number]

const PIMPINAN_DAN_ADMIN: readonly RoleCode[] = [Role.SUPER_ADMIN, Role.ADMIN_VIEW_ESELON1, Role.MENTERI, Role.PIMPINAN]

/**
 * CR-223 (putusan Horii 03-12 + 08-12 opsi (a)): role per jenis ikut legacy `controllers/hr/Document.php` `userAuth` — DUK
 * :12, Nominatif :36, Baperjakat :237 = 1, 4, 5, 8; Pensiun :84 = 1, 3, 4, 5, (7), 8 → v2 1, 3, 4, 5, 8 (role 7 tidak dibuka).
 * Sama dengan `DokumenService::ROLE_PER_JENIS` (backend yang menegakkan; ini hanya menu + guard UX).
 */
export const DOKUMEN_ROLES_JENIS: Readonly<Record<DokumenJenis, readonly RoleCode[]>> = {
  duk: PIMPINAN_DAN_ADMIN,
  nominatif: PIMPINAN_DAN_ADMIN,
  // CR-227 (= `ROLE_PER_JENIS` CR-226): KP :60, KGB :108 (legacy juga 7, tidak dibuka), Tanda Jasa :132, Ulang Tahun :204 =
  // 1, 3, 4, 5, 8; Alamat Struktural :180 = 1, 4, 5, 8 (Admin Satker tanpa Alamat, `sidebar_menu/pegawai_admin.php`).
  kp: LAPORAN_ROLES,
  pensiun: LAPORAN_ROLES,
  kgb: LAPORAN_ROLES,
  'tanda-jasa': LAPORAN_ROLES,
  'alamat-struktural': PIMPINAN_DAN_ADMIN,
  'ulang-tahun': LAPORAN_ROLES,
  baperjakat: PIMPINAN_DAN_ADMIN,
}

/** Label submenu per jenis; 5 jenis CR-227 = label menu legacy (K-7), 4 jenis lama tetap label v2. */
export const DOKUMEN_LABEL: Record<DokumenJenis, string> = {
  duk: 'DUK',
  nominatif: 'Nominatif',
  kp: 'Daftar Kenaikan Pangkat', // CR-397 (U-38): sama dengan menu
  pensiun: 'Proyeksi Pensiun',
  kgb: 'Daftar KGB',
  'tanda-jasa': 'Tanda Jasa',
  'alamat-struktural': 'Alamat Struktural',
  'ulang-tahun': 'Ulang Tahun',
  baperjakat: 'Baperjakat',
}

/** K-1/K-2: lima jenis CR-226 hanya XLSX (legacy Excel + CSV; CSV tidak dibawa), tanpa PDF/cetak. */
export const DOKUMEN_HANYA_XLSX: readonly DokumenJenis[] = ['kp', 'kgb', 'tanda-jasa', 'alamat-struktural', 'ulang-tahun']

export interface OpsiFilter {
  value: string
  label: string
}

/** K-9: Periode KP (`views/hr/document/kp.php:19-24`, putusan Horii: "Oktober"). Param `periode_kp`. */
export const OPSI_PERIODE_KP: readonly OpsiFilter[] = [
  { value: 'april', label: 'April' },
  { value: 'oktober', label: 'Oktober' },
]
/** Jenis Pegawai KGB (`kgb.php:14-21`; v2 PNS/PPPK sesuai populasi CR-226). Param `jenis_pegawai`. */
export const OPSI_JENIS_PEGAWAI_KGB: readonly OpsiFilter[] = [
  { value: '1', label: 'PNS' },
  { value: '6', label: 'PPPK' },
]
/** Eselon Alamat Struktural (`alamat_st.php:45-52`). Param `eselon`. */
export const OPSI_ESELON_ALAMAT: readonly OpsiFilter[] = [
  { value: '1', label: 'Eselon I' },
  { value: '2', label: 'Eselon II' },
  { value: '3', label: 'Koordinator' },
  { value: '4', label: 'Subkoordinator' },
]
/** Bulan Ulang Tahun (`bday.php:19-25`, nama bulan Indonesia; bawaan bulan berjalan). Param `bulan`. */
export const OPSI_BULAN: readonly OpsiFilter[] = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'].map(
  (label, i) => ({ value: String(i + 1), label }),
)

/**
 * Kolom inti tabel halaman (key `items`); label diambil dari `kolom` respons. Kolom lengkap (37 / 11) ada di XLSX. Jenis
 * tanpa entri (5 jenis CR-227, 7–13 kolom legacy) menampilkan semua `kolom` respons apa adanya (XLSX = JSON).
 */
export const KOLOM_INTI: Partial<Record<DokumenJenis, readonly string[]>> = {
  duk: ['nama', 'nip', 'gol_ruang', 'tmtsk_pangkat', 'jabatan', 'satker', 'tmtsk_cpns', 'tgl_lahir'],
  nominatif: ['nama', 'nip', 'gol_ruang', 'jabatan', 'satker', 'strata', 'tgl_lahir', 'jenis_kelamin'],
  pensiun: ['nama', 'nip', 'tgl_lahir', 'jabatan', 'satker', 'eselon', 'tgl_pensiun', 'usia_th'],
  baperjakat: ['nama', 'nip', 'gol_ruang', 'jabatan', 'satker', 'eselon', 'strata'],
}

/** Batas PDF backend (`DokumenService::PDF_MAKS_BARIS`, fallback F7-15 / ADR-034): PDF per unit/satker, maks 1.700 baris. */
export const PDF_MAKS_BARIS = 1700

/** Batas NIP Baperjakat (`BaperjakatInput::NIP_MAKS`) dan panjang teks. */
export const BAPERJAKAT_NIP_MAKS = 2000
export const BAPERJAKAT_JUDUL_MAKS = 150
export const BAPERJAKAT_TEKS_MAKS = 1000

export type DokumenFormat = 'pdf' | 'xlsx'

/** `boleh_drh` (CR-364): false = pegawai di luar lingkup, tombol Lihat DRH tidak ditampilkan. */
export type DokumenItem = { no: number; boleh_drh?: boolean } & Record<string, string | number | boolean | undefined>

/** `GET dokumen/{jenis}` → `data`. */
export interface DokumenData {
  jenis: DokumenJenis
  judul: string
  lingkup: LingkupStatistik
  /** Pensiun: `{tahun, sampai}`; CR-226: filter kanonik (`{periode_kp}`, `{bulan}`, …); jenis lain kosong. */
  parameter: Record<string, string | number> | unknown[]
  /** CR-226 (aditif): subjudul legacy (Tanda Jasa menyebut tahun acuan). */
  subjudul?: string
  /** key → label kolom lengkap (37 atau 11). */
  kolom: Record<string, string>
  items: DokumenItem[]
  total: number
  page: number
  per_page: number
  periode: string
}

export interface DokumenQuery {
  search?: string
  page?: number
  per_page?: number
  tahun?: string
  sampai?: string
  /** CR-227 filter per jenis (K-9). */
  periode_kp?: string
  jenis_pegawai?: string
  eselon?: string
  bulan?: string
}

/** Body `POST dokumen/baperjakat/{pdf|xlsx}`. */
export interface BaperjakatBody {
  nip: string[]
  judul: string
  subjudul?: string
  teks?: string
}
