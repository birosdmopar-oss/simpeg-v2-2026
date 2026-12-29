/**
 * Rentang tanggal ringkas (CR-248, putusan D-5 "Cuti: rentang ringkas"): `YYYY-MM-DD` dibaca sebagai tanggal kalender lokal
 * (tanpa `Date`/`toISOString`, jadi tidak bergeser zona waktu).
 *
 * - sama hari            → "14 Des 2026"
 * - bulan & tahun sama   → "14–18 Des 2026"
 * - tahun sama           → "28 Nov – 2 Des 2026"
 * - beda tahun           → "30 Des 2026 – 2 Jan 2027"
 *
 * `bulan: 'pendek'` (tabel) memakai "Des"; `'panjang'` (detail) memakai "Desember". Nilai tak terbaca dikembalikan apa adanya.
 */
import { MONTH_NAMES } from '@/shared/ui/dateUtils'

const PENDEK = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'] as const

interface Tgl {
  t: number
  b: number
  h: number
}

function urai(v: string): Tgl | null {
  const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(v ?? '')
  if (!m) return null
  const [t, b, h] = [Number(m[1]), Number(m[2]), Number(m[3])]
  return b >= 1 && b <= 12 && h >= 1 && h <= 31 ? { t, b, h } : null
}

export function rentangTanggalRingkas(mulai: string, akhir: string, bulan: 'pendek' | 'panjang' = 'pendek'): string {
  const a = urai(mulai)
  const z = urai(akhir)
  if (!a) return mulai || '—'
  const nama = (x: Tgl): string => (bulan === 'pendek' ? PENDEK[x.b - 1] : MONTH_NAMES[x.b - 1])
  const penuh = (x: Tgl): string => `${x.h} ${nama(x)} ${x.t}`
  if (!z || (a.t === z.t && a.b === z.b && a.h === z.h)) return penuh(a)
  if (a.t === z.t && a.b === z.b) return `${a.h}–${z.h} ${nama(z)} ${z.t}`
  if (a.t === z.t) return `${a.h} ${nama(a)} – ${z.h} ${nama(z)} ${z.t}`
  return `${penuh(a)} – ${penuh(z)}`
}
