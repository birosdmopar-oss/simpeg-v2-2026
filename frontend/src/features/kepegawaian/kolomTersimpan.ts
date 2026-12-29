/**
 * CR-356 (K-11, putusan Horii 22-12): pilihan "Filter Kolom" Daftar Pegawai diingat di browser, terpisah per akun. Yang
 * disimpan hanya kunci kolom. localStorage tidak tersedia / isinya rusak → kolom bawaan.
 */
import { COLUMNS, DEFAULT_COLUMN_KEYS } from './columns'

const kunci = (idPengguna: number): string => `simpeg:pegawai-kolom:${idPengguna}`
const BOLEH = new Set(COLUMNS.filter((c) => !c.skp).map((c) => c.key))

export function bacaKolomTersimpan(idPengguna: number | undefined): string[] {
  if (idPengguna === undefined) return [...DEFAULT_COLUMN_KEYS]
  try {
    const isi: unknown = JSON.parse(window.localStorage.getItem(kunci(idPengguna)) ?? 'null')
    if (!Array.isArray(isi)) return [...DEFAULT_COLUMN_KEYS]
    // Kolom yang sudah tidak ada di versi baru dibuang.
    const sah = isi.filter((k): k is string => typeof k === 'string' && BOLEH.has(k))
    return sah.length > 0 || isi.length === 0 ? sah : [...DEFAULT_COLUMN_KEYS]
  } catch {
    return [...DEFAULT_COLUMN_KEYS]
  }
}

export function simpanKolom(idPengguna: number | undefined, kolom: readonly string[]): void {
  if (idPengguna === undefined) return
  try {
    window.localStorage.setItem(kunci(idPengguna), JSON.stringify(kolom))
  } catch {
    // Penyimpanan penuh/diblokir: pilihan tetap berlaku selama halaman terbuka.
  }
}
