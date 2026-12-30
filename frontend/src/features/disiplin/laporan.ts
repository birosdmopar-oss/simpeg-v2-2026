/**
 * Fungsi murni irisan 4 (MAKE-511, PRD §7.10; kontrak MAKE-510): opsi saringan periode, teks periode potongan Kasus Berdampak
 * Keuangan, label pola dipendekkan, dan ringkasan before/after Jejak Audit.
 */
import { TAHUN_PERIODE_AWAL } from './constants'
import { formatBulan } from './kasus'
import type { BarisAudit, KasusKeuangan } from './types'

export interface OpsiPeriode {
  value: string
  label: string
}

/**
 * Opsi saringan periode (kontrak MAKE-510: `semua` | `tahun-YYYY` | `semester-1-YYYY` | `semester-2-YYYY`, 2020..tahun berjalan).
 * Urutan mengikuti [P `perOpts()`] v31: tahun berjalan, Semester II, Semester I, lalu tahun-tahun sebelumnya (MAKE-510 asumsi 1:
 * G/K boleh memilih tahun mana pun dalam rentang). `semua` hanya untuk PIC (G/K → 422, K-54 butir 9).
 */
export function opsiPeriode(tahunSekarang: number, termasukSemua: boolean): OpsiPeriode[] {
  const hasil: OpsiPeriode[] = termasukSemua ? [{ value: 'semua', label: 'Semua periode' }] : []
  hasil.push(
    { value: `tahun-${tahunSekarang}`, label: `Tahun ${tahunSekarang}` },
    { value: `semester-2-${tahunSekarang}`, label: `Semester II ${tahunSekarang}` },
    { value: `semester-1-${tahunSekarang}`, label: `Semester I ${tahunSekarang}` },
  )
  for (let y = tahunSekarang - 1; y >= TAHUN_PERIODE_AWAL; y--) {
    hasil.push(
      { value: `tahun-${y}`, label: `Tahun ${y}` },
      { value: `semester-2-${y}`, label: `Semester II ${y}` },
      { value: `semester-1-${y}`, label: `Semester I ${y}` },
    )
  }
  return hasil
}

/** Opsi tahun laporan semester (2020..tahun berjalan, terbaru dulu). */
export function opsiTahun(tahunSekarang: number): OpsiPeriode[] {
  const hasil: OpsiPeriode[] = []
  for (let y = tahunSekarang; y >= TAHUN_PERIODE_AWAL; y--) hasil.push({ value: String(y), label: String(y) })
  return hasil
}

/** Semester yang sedang berjalan (kalender lokal). */
export const semesterBerjalan = (d: Date = new Date()): 1 | 2 => (d.getMonth() < 6 ? 1 : 2)

/** Label pola dipendekkan untuk batang (teks lengkap lewat tooltip, AC-D10.7). */
export function pendekkan(teks: string, maks = 40): string {
  return teks.length > maks ? `${teks.slice(0, maks - 2).trimEnd()}…` : teks
}

/** "Januari 2027 – Juni 2027" / "Januari 2027 dan seterusnya" / "—" ([P `vKeu()`]). */
export function teksPeriodeKeuangan(p: KasusKeuangan['periode']): string {
  if (!p || !p.mulai) return '—'
  if (p.seterusnya || !p.akhir) return `${formatBulan(p.mulai)} dan seterusnya`
  return p.mulai === p.akhir ? formatBulan(p.mulai) : `${formatBulan(p.mulai)} – ${formatBulan(p.akhir)}`
}

/** "Pemotongan … · potongan tunkin 25% · 6 bulan" (CR-270 pola Biro Keuangan). */
export function teksHukumanKeuangan(h: KasusKeuangan['hukuman']): string {
  if (!h) return '—'
  const bagian = [h.nama]
  if (h.persen_tunkin) bagian.push(`potongan tunkin ${h.persen_tunkin}%`)
  if (h.masa_bulan) bagian.push(`${h.masa_bulan} bulan`)
  return bagian.join(' · ')
}

const LABEL_EVENT: Record<string, string> = { create: 'Membuat', update: 'Mengubah', delete: 'Menghapus', download: 'Mengunduh', view: 'Membuka' }
export const labelEvent = (e: string): string => LABEL_EVENT[e] ?? e

/** Ringkas before/after audit (server sudah memotong & menyamarkan) → "kolom: nilai" per baris, maks `batas` baris. */
export function ringkasPerubahan(baris: Pick<BarisAudit, 'sebelum' | 'sesudah'>, batas = 4): string[] {
  const sesudah = baris.sesudah ?? {}
  const sebelum = baris.sebelum ?? {}
  const kunci = Object.keys(sesudah).length > 0 ? Object.keys(sesudah) : Object.keys(sebelum)
  const teks = (v: unknown): string => (v === null || v === undefined ? '—' : typeof v === 'object' ? JSON.stringify(v) : String(v))
  const hasil = kunci.slice(0, batas).map((k) => (k in sebelum && k in sesudah ? `${k}: ${teks(sebelum[k])} → ${teks(sesudah[k])}` : `${k}: ${teks(sesudah[k] ?? sebelum[k])}`))
  if (kunci.length > batas) hasil.push(`+${kunci.length - batas} kolom lain`)
  return hasil
}
