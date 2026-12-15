/**
 * CR-309 — urut kolom tabel Data Riwayat menurut jenis nilainya (fungsi murni; dipakai `RiwayatListSection`).
 *
 * Jenis nilai (`ColumnDef.sort`, bawaan `date` untuk kolom `format: 'date'`, selain itu `text`):
 * - `date`     nilai mentah ISO (`YYYY-MM-DD…`), bukan teks tampilan "1 Januari 2026";
 * - `number`   angka, termasuk yang berformat ("4.500.000", "85,5", "85.5");
 * - `golongan` golongan/ruang PNS I/a < I/b < … < IV/e;
 * - `text`     teks tampilan, `localeCompare('id')`.
 * Nilai kosong selalu di akhir (naik maupun turun). Nilai yang tidak bisa dibaca sebagai jenisnya (mis. golongan PPPK
 * pada kolom `golongan`) ditaruh sesudah nilai yang terbaca dan dibandingkan sebagai teks.
 */
export type JenisUrut = 'date' | 'number' | 'golongan' | 'text'
export type ArahUrut = 'ascending' | 'descending'

/** Siklus klik header: naik → turun → kembali ke urutan bawaan server (null). */
export function arahBerikut(sekarang: ArahUrut | null): ArahUrut | null {
  if (sekarang === null) return 'ascending'
  return sekarang === 'ascending' ? 'descending' : null
}

const ROMAWI: Record<string, number> = { I: 0, II: 1, III: 2, IV: 3 }

/** Peringkat golongan/ruang PNS ("III/a" → 10); null bila bukan pola itu. */
export function peringkatGolongan(teks: string): number | null {
  const m = /^\s*(IV|III|II|I)\s*\/\s*([a-e])\s*$/i.exec(teks)
  if (!m) return null
  return ROMAWI[m[1]!.toUpperCase()]! * 5 + (m[2]!.toLowerCase().charCodeAt(0) - 97)
}

/** Angka dari nilai mentah atau teks berformat Indonesia ("4.500.000", "1.234,5") / desimal titik ("85.5"); null bila bukan angka. */
export function bacaAngka(nilai: unknown): number | null {
  if (typeof nilai === 'number') return Number.isFinite(nilai) ? nilai : null
  const teks = String(nilai ?? '').trim().replace(/^Rp\.?\s*/i, '').replace(/\s/g, '')
  if (teks === '') return null
  const normal = /^-?\d{1,3}(\.\d{3})+(,\d+)?$/.test(teks) ? teks.replace(/\./g, '').replace(',', '.') : teks.replace(',', '.')
  if (!/^-?\d+(\.\d+)?$/.test(normal)) return null
  return Number(normal)
}

interface Kunci {
  /** 0 = terbaca sebagai jenisnya, 1 = tidak terbaca (dibandingkan sebagai teks), 2 = kosong. */
  kelas: 0 | 1 | 2
  angka: number
  teks: string
}

const KOSONG: Kunci = { kelas: 2, angka: 0, teks: '' }

function kunci(jenis: JenisUrut, mentah: unknown, tampil: string): Kunci {
  if (mentah === null || mentah === undefined || String(mentah).trim() === '') return KOSONG
  if (jenis === 'date') {
    const iso = String(mentah).slice(0, 10)
    const waktu = Date.parse(`${iso}T00:00:00Z`)
    return Number.isNaN(waktu) ? { kelas: 1, angka: 0, teks: tampil } : { kelas: 0, angka: waktu, teks: '' }
  }
  if (jenis === 'number') {
    const angka = bacaAngka(mentah)
    return angka === null ? { kelas: 1, angka: 0, teks: tampil } : { kelas: 0, angka, teks: '' }
  }
  if (jenis === 'golongan') {
    const peringkat = peringkatGolongan(String(mentah))
    return peringkat === null ? { kelas: 1, angka: 0, teks: tampil } : { kelas: 0, angka: peringkat, teks: '' }
  }
  return { kelas: 1, angka: 0, teks: tampil }
}

export interface KolomUrut<T> {
  jenis: JenisUrut
  /** Nilai mentah baris (kolom DDL). */
  mentah: (baris: T) => unknown
  /** Teks tampilan sel (untuk `text` dan nilai yang tidak terbaca). */
  tampil: (baris: T) => string
}

/** Salinan `baris` terurut; urutan asal dipertahankan untuk nilai yang sama (stabil). */
export function urutkanBaris<T>(baris: readonly T[], kolom: KolomUrut<T>, arah: ArahUrut): T[] {
  const faktor = arah === 'ascending' ? 1 : -1
  return baris
    .map((b, i) => ({ b, i, k: kunci(kolom.jenis, kolom.mentah(b), kolom.tampil(b)) }))
    .sort((x, y) => {
      // Kosong selalu di akhir; nilai terbaca sebelum yang tidak terbaca — keduanya tidak ikut dibalik.
      if (x.k.kelas !== y.k.kelas) return x.k.kelas - y.k.kelas
      const banding = x.k.kelas === 0 ? x.k.angka - y.k.angka : x.k.kelas === 1 ? x.k.teks.localeCompare(y.k.teks, 'id', { numeric: true, sensitivity: 'base' }) : 0
      return banding !== 0 ? banding * faktor : x.i - y.i
    })
    .map((x) => x.b)
}
