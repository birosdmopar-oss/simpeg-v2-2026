/** Fungsi murni modul Disiplin: teks kelengkapan, validasi berkas klien, langkah 1–9, tenggat. */
import type { Step } from '@/shared/ui'

import { BERKAS_EKSTENSI, BERKAS_MAKS_MB, LABEL_ISIAN, NAMA_TAHAP } from './constants'
import type { Keadaan, Kurang } from './types'

export const kurangKosong = (k: Kurang | null | undefined): boolean => !k || (k.isian.length === 0 && k.dokumen.length === 0)

/** Butir "Lengkapi: …" (prototipe `stagePanel`): dokumen lebih dulu, lalu isian berlabel. */
export function butirLengkapi(k: Kurang | null | undefined): string[] {
  if (!k) return []
  const butir: string[] = []
  if (k.dokumen.length > 0) butir.push(`dokumen ${k.dokumen.join(', ')}`)
  for (const isian of k.isian) butir.push(LABEL_ISIAN[isian] ?? isian)
  return butir
}

/** Validasi klien sebelum unggah (AC-D04.3): ekstensi pdf/jpg/jpeg/png, ≤ 10 MB, alasan versi saat mengganti. */
export function galatBerkas(berkas: File | null, mengganti: boolean, alasanVersi: string): Record<string, string> {
  const galat: Record<string, string> = {}
  if (!berkas) {
    galat.berkas = 'Pilih berkas yang akan diunggah.'
  } else {
    const ext = berkas.name.includes('.') ? (berkas.name.split('.').pop() ?? '').toLowerCase() : ''
    if (!BERKAS_EKSTENSI.includes(ext)) galat.berkas = `Jenis berkas tidak diizinkan (hanya ${BERKAS_EKSTENSI.join(', ')}).`
    else if (berkas.size > BERKAS_MAKS_MB * 1024 * 1024) galat.berkas = `Ukuran berkas melebihi ${BERKAS_MAKS_MB} MB.`
    else if (berkas.size === 0) galat.berkas = 'Berkas kosong.'
  }
  if (mengganti && alasanVersi === '') galat.alasan_versi = 'Alasan versi baru wajib dipilih.'
  return galat
}

/** Langkah 1–9 (prototipe `steps`): kasus tidak dilanjutkan berhenti di tahap terakhirnya. */
export function langkahKasus(tahap: number, keadaan: Keadaan): Step[] {
  return Object.entries(NAMA_TAHAP).map(([n, nama]) => {
    const i = Number(n)
    let state: Step['state'] = 'todo'
    if (keadaan === 'selesai' || i < tahap) state = 'done'
    else if (i === tahap) state = keadaan === 'berjalan' ? 'current' : 'done'
    return { label: `${i} ${nama}`, state }
  })
}

/** Teks tenggat: "Lewat n HK" (tanda, bukan penghalang — FD-19) atau tanggal batas. */
export function teksTenggat(batas: string | null | undefined, lewatHari: number | null | undefined): string {
  if (!batas) return '—'
  if (lewatHari && lewatHari > 0) return `Lewat ${lewatHari} HK`
  return formatTanggal(batas)
}

const BULAN = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des']

/** `YYYY-MM-DD` → "5 Jan 2026" tanpa konversi zona waktu. */
export function formatTanggal(tgl: string | null | undefined): string {
  if (!tgl) return '—'
  const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(tgl)
  if (!m) return tgl
  return `${Number(m[3])} ${BULAN[Number(m[2]) - 1] ?? m[2]} ${m[1]}`
}

/** Waktu ISO UTC → "5 Jan 2026 14.03" waktu lokal peramban. */
export function formatWaktu(iso: string | null | undefined): string {
  if (!iso) return '—'
  const d = new Date(iso)
  if (Number.isNaN(d.getTime())) return iso
  const pad = (n: number) => String(n).padStart(2, '0')
  return `${d.getDate()} ${BULAN[d.getMonth()]} ${d.getFullYear()} ${pad(d.getHours())}.${pad(d.getMinutes())}`
}

/** Ukuran berkas manusiawi. */
export function formatUkuran(bytes: number): string {
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1).replace('.', ',')} KB`
  return `${(bytes / (1024 * 1024)).toFixed(1).replace('.', ',')} MB`
}

/** Tanggal hari ini (kalender lokal peramban) `YYYY-MM-DD`, tanpa `toISOString()`. */
export function hariIniLokal(d: Date = new Date()): string {
  const pad = (n: number) => String(n).padStart(2, '0')
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`
}
