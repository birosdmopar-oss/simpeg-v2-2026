/**
 * CR-256: kolom berkas baris riwayat/usulan dikirim server sebagai penanda `{ ada, format }` — path berkas tidak pernah
 * sampai ke klien. Unduh tetap lewat `GET pegawai/{nip}/riwayat/{jenis}/{id}/berkas/{kolom}`.
 *
 * Nilai selain penanda (mis. teks dari server lama saat peralihan rilis) TIDAK ditafsirkan sebagai path: teks tak kosong
 * hanya dianggap "ada" tanpa format, sehingga tidak ada potongan path yang dipakai untuk nama berkas atau tampilan.
 */
export interface PenandaBerkas {
  ada: boolean
  format: string | null
}

export function penandaBerkas(nilai: unknown): PenandaBerkas {
  if (typeof nilai === 'object' && nilai !== null && !Array.isArray(nilai)) {
    const p = nilai as Record<string, unknown>
    const format = typeof p.format === 'string' && /^[a-z0-9]{1,8}$/.test(p.format) ? p.format : null
    return { ada: p.ada === true, format: p.ada === true ? format : null }
  }
  return { ada: typeof nilai === 'string' && nilai.trim() !== '', format: null }
}

export const adaBerkas = (nilai: unknown): boolean => penandaBerkas(nilai).ada
