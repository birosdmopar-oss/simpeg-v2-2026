/**
 * Kolom tabel Daftar Pegawai (§4.1.5) — sumber tunggal untuk header, isi sel, filter per kolom, dan popup
 * "Filter Kolom" (Gambar 20/21: daftar kolom dikelompokkan per huruf awal, bisa dicari).
 * Kolom `nama_nip` (avatar + nama + NIP) selalu tampil dan tidak muncul di popup. Nilai kolom = kolom respons
 * `GET pegawai` (MAKE-010): biodata `pegawai` + snapshot jabatan (`pegawai_mutasi_jabatan`) + pangkat (`pegawai_kp`).
 * Kolom legacy lain (90 kolom `L_employee::list`) belum dibawa (kartu lanjutan); ekspor memakai kolom yang sama (MAKE-014).
 */
import { formatTanggalIndonesia } from '@/shared/utils/dateTime'

import type { PegawaiListItem, PegawaiListQuery } from './types'

export type KunciUrut = NonNullable<PegawaiListQuery['sort']>

export interface PegawaiColumn {
  key: string
  label: string
  /** Kunci `sort` server untuk kolom ini (CR-218); tanpa nilai = kolom tidak bisa diurutkan (judul tanpa tombol). */
  sort?: KunciUrut
  /** Kolom terkunci selalu tampil dan tidak ada di popup Filter Kolom. */
  locked?: boolean
  /** CR-308: kolom SKP Periodik — tidak ada di popup Filter Kolom; tampil bila filter Periode SKP Periodik diisi. */
  skp?: boolean
  /** Teks yang dipakai untuk filter kolom & isi sel. */
  value: (row: PegawaiListItem) => string
}

export const fullName = (row: Pick<PegawaiListItem, 'glr_awal' | 'nama' | 'glr_akhir'>): string =>
  [row.glr_awal, row.nama].filter(Boolean).join(' ') + (row.glr_akhir ? `, ${row.glr_akhir}` : '')

const JENIS_KELAMIN: Record<number, string> = { 1: 'Laki-laki', 2: 'Perempuan' }

const text = (value: string | null | undefined): string => value ?? ''

export const COLUMNS: PegawaiColumn[] = [
  { key: 'nama_nip', label: 'Nama/NIP', locked: true, sort: 'nama', value: (r) => `${fullName(r)} ${r.nip}` },
  { key: 'nip_lama', label: 'NIP Lama', value: (r) => text(r.nip_lama) },
  { key: 'jabatan', label: 'Jabatan', sort: 'jabatan', value: (r) => text(r.jabatan) },
  { key: 'satker', label: 'Satuan Kerja', sort: 'satker', value: (r) => text(r.satker) },
  { key: 'unit', label: 'Unit Kerja', sort: 'unit', value: (r) => text(r.unit) },
  { key: 'gol_ruang', label: 'KP (Gol)', sort: 'gol_ruang', value: (r) => text(r.gol_ruang) },
  { key: 'pangkat', label: 'Pangkat', value: (r) => text(r.pangkat) },
  { key: 'jenis_pegawai', label: 'Jenis Pegawai', value: (r) => text(r.jenis_pegawai) },
  { key: 'jenis_status', label: 'Jenis Status', value: (r) => text(r.jenis_status) },
  { key: 'tmt_status', label: 'TMT Status', value: (r) => text(r.tmt_status) },
  { key: 'jenis_kelamin', label: 'Jenis Kelamin', value: (r) => JENIS_KELAMIN[r.jenis_kelamin] ?? '' },
  { key: 'agama', label: 'Agama', value: (r) => text(r.agama) },
  // CR-308 (K-5, label legacy `L_employee.php:6251`): tampil otomatis bila filter Periode SKP Periodik diisi (bukan pilihan Filter Kolom).
  { key: 'skp_periode_awal', label: 'Periode Awal SKP Periodik', skp: true, value: (r) => text(formatTanggalIndonesia(r.skp_periode_awal)) },
  { key: 'skp_periode_akhir', label: 'Periode Akhir SKP Periodik', skp: true, value: (r) => text(formatTanggalIndonesia(r.skp_periode_akhir)) },
  { key: 'skp_hasil_kerja', label: 'Nilai Sasaran Kerja Periodik', skp: true, value: (r) => text(r.skp_hasil_kerja) },
  { key: 'skp_perilaku_kerja', label: 'Nilai Perilaku Kerja Periodik', skp: true, value: (r) => text(r.skp_perilaku_kerja) },
  { key: 'skp_hasil_akhir', label: 'Nilai Akhir SKP Periodik', skp: true, value: (r) => text(r.skp_hasil_akhir) },
]

/**
 * Warna badge jenis pegawai (kartu QAUI-003, CR-049 D-F8; CR-051 R1D-F1) dari `id_jenis_pegawai` [K] legacy
 * (`L_employee.php:158` 2 → PTT, 6 → PPPK; 1 = PNS): 1 PNS biru, 2 PTT kuning, 6 PPPK tosca, lainnya netral. Bukan dari
 * nama jenis (nama master bisa panjang, mis. "Pegawai Negeri Sipil"). API mengirim angka sebagai string → dinormalkan.
 */
export function nadaJenisPegawai(idJenis: number | string | null | undefined): 'primary' | 'info' | 'secondary' | 'neutral' {
  switch (Number(idJenis)) {
    case 1:
      return 'primary'
    case 2:
      return 'secondary'
    case 6:
      return 'info'
    default:
      return 'neutral'
  }
}

/** Kolom bawaan. */
export const DEFAULT_COLUMN_KEYS: string[] = ['nama_nip', 'jabatan', 'satker', 'gol_ruang', 'jenis_pegawai']

/** CR-308: kunci kolom SKP Periodik (urut tampil). */
export const SKP_COLUMN_KEYS: string[] = ['skp_periode_awal', 'skp_periode_akhir', 'skp_hasil_kerja', 'skp_perilaku_kerja', 'skp_hasil_akhir']

export const COLUMN_BY_KEY: Record<string, PegawaiColumn> = Object.fromEntries(COLUMNS.map((c) => [c.key, c]))

/** Kolom yang boleh dipilih di popup, dikelompokkan per huruf awal label (A, E, J, K, N, S, U…). */
export function groupPickableColumns(query = ''): Array<{ letter: string; columns: PegawaiColumn[] }> {
  const needle = query.trim().toLowerCase()
  const groups = new Map<string, PegawaiColumn[]>()

  COLUMNS.filter((c) => !c.locked && !c.skp && c.label.toLowerCase().includes(needle))
    .sort((a, b) => a.label.localeCompare(b.label, 'id'))
    .forEach((column) => {
      const letter = column.label[0].toUpperCase()
      groups.set(letter, [...(groups.get(letter) ?? []), column])
    })

  return [...groups.entries()].map(([letter, columns]) => ({ letter, columns }))
}
