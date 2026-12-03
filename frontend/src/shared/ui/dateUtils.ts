/**
 * Helper tanggal/waktu murni untuk UiDatePicker / UiTimePicker / UiMonthPicker (AGENTS.md bagian 3, CR-060).
 *
 * Nilai komponen selalu string: tanggal `YYYY-MM-DD`, waktu `HH:mm`, bulan `YYYY-MM` — sama dengan input native
 * sebelumnya, jadi skema/zod dan API tidak berubah. Semua perhitungan memakai komponen kalender LOKAL (y, m, d);
 * `toISOString()` TIDAK dipakai karena menggeser tanggal ke UTC (Asia/Jakarta jam 00:00 menjadi hari sebelumnya).
 * Tanpa dependensi tanggal; nama bulan/hari ditulis tetap (id-ID) agar deterministik di semua lingkungan.
 */

export interface YMD {
  y: number
  m: number // 1-12
  d: number
}

export const MONTH_NAMES = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'] as const
/** Awal pekan = Senin (kebiasaan id-ID). */
export const WEEKDAYS_SHORT = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'] as const
export const WEEKDAYS_LONG = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'] as const

export const pad = (n: number, width = 2): string => String(n).padStart(width, '0')

export function daysInMonth(y: number, m: number): number {
  return new Date(y, m, 0).getDate()
}

export function isValidYmd(y: number, m: number, d: number): boolean {
  return Number.isInteger(y) && Number.isInteger(m) && Number.isInteger(d) && y >= 1 && y <= 9999 && m >= 1 && m <= 12 && d >= 1 && d <= daysInMonth(y, m)
}

export function toIso({ y, m, d }: YMD): string {
  return `${pad(y, 4)}-${pad(m)}-${pad(d)}`
}

/** `YYYY-MM-DD` ketat (tanggal kalender yang benar); selain itu null. */
export function parseIso(value: unknown): YMD | null {
  if (typeof value !== 'string') return null
  const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value.trim())
  if (!match) return null
  const [y, m, d] = [Number(match[1]), Number(match[2]), Number(match[3])]
  return isValidYmd(y, m, d) ? { y, m, d } : null
}

/**
 * Teks ketikan manual → YMD. Diterima: `dd/mm/yyyy`, `dd-mm-yyyy`, `dd.mm.yyyy` (hari/bulan boleh satu digit),
 * `yyyy-mm-dd`, dan `ddmmyyyy` (8 digit). Tahun wajib 4 digit; tanggal harus ada di kalender.
 */
export function parseTyped(text: string): YMD | null {
  const t = text.trim()
  const iso = parseIso(t)
  if (iso) return iso
  const match = /^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})$/.exec(t) ?? /^(\d{2})(\d{2})(\d{4})$/.exec(t)
  if (!match) return null
  const [d, m, y] = [Number(match[1]), Number(match[2]), Number(match[3])]
  return isValidYmd(y, m, d) ? { y, m, d } : null
}

/** `YYYY-MM-DD` → `dd/mm/yyyy` untuk tampilan; nilai yang bukan tanggal valid dikembalikan apa adanya. */
export function formatDisplay(value: string): string {
  const p = parseIso(value)
  return p ? `${pad(p.d)}/${pad(p.m)}/${pad(p.y, 4)}` : value
}

/** "20 Oktober 2026" (label aksesibel sel kalender). */
export function formatLong({ y, m, d }: YMD): string {
  return `${d} ${MONTH_NAMES[m - 1]} ${y}`
}

/** Urutan: negatif bila a < b, 0 sama, positif bila a > b. */
export function compareYmd(a: YMD, b: YMD): number {
  return a.y - b.y || a.m - b.m || a.d - b.d
}

export function addDays({ y, m, d }: YMD, n: number): YMD {
  const date = new Date(y, m - 1, d + n)
  return { y: date.getFullYear(), m: date.getMonth() + 1, d: date.getDate() }
}

/** Tambah bulan; hari dijepit ke akhir bulan tujuan (31 Jan + 1 bulan = 28/29 Feb). */
export function addMonths({ y, m, d }: YMD, n: number): YMD {
  const index = y * 12 + (m - 1) + n
  const ny = Math.floor(index / 12)
  const nm = (index % 12) + 1
  return { y: ny, m: nm, d: Math.min(d, daysInMonth(ny, nm)) }
}

/** 0 = Senin … 6 = Minggu. */
export function weekdayMon0({ y, m, d }: YMD): number {
  return (new Date(y, m - 1, d).getDay() + 6) % 7
}

/** Hari ini menurut jam lokal perangkat. */
export function today(): YMD {
  const now = new Date()
  return { y: now.getFullYear(), m: now.getMonth() + 1, d: now.getDate() }
}

/** Matriks bulan (6 baris × 7 kolom, Senin dulu); sel di luar bulan memakai `inMonth: false`. */
export function monthMatrix(y: number, m: number): Array<Array<YMD & { inMonth: boolean }>> {
  const lead = weekdayMon0({ y, m, d: 1 })
  const start = addDays({ y, m, d: 1 }, -lead)
  return Array.from({ length: 6 }, (_, row) =>
    Array.from({ length: 7 }, (_, col) => {
      const cell = addDays(start, row * 7 + col)
      return { ...cell, inMonth: cell.m === m && cell.y === y }
    }),
  )
}

// ---------------------------------------------------------------- waktu

export interface HM {
  h: number
  min: number
}

/** `HH:mm` (juga `HH:mm:ss`, detik diabaikan) ketat 00:00–23:59. */
export function parseTime(value: unknown): HM | null {
  if (typeof value !== 'string') return null
  const match = /^(\d{2}):(\d{2})(?::\d{2})?$/.exec(value.trim())
  if (!match) return null
  const [h, min] = [Number(match[1]), Number(match[2])]
  return h <= 23 && min <= 59 ? { h, min } : null
}

/** Ketikan manual: `HH:mm`, `H:mm`, `HH.mm`, `HHmm`. */
export function parseTimeTyped(text: string): HM | null {
  const t = text.trim()
  const match = /^(\d{1,2})[:.](\d{2})$/.exec(t) ?? /^(\d{2})(\d{2})$/.exec(t)
  if (!match) return null
  const [h, min] = [Number(match[1]), Number(match[2])]
  return h <= 23 && min <= 59 ? { h, min } : null
}

export const toTime = ({ h, min }: HM): string => `${pad(h)}:${pad(min)}`

// ---------------------------------------------------------------- bulan

export interface YM {
  y: number
  m: number
}

/** `YYYY-MM` ketat. */
export function parseMonth(value: unknown): YM | null {
  if (typeof value !== 'string') return null
  const match = /^(\d{4})-(\d{2})$/.exec(value.trim())
  if (!match) return null
  const [y, m] = [Number(match[1]), Number(match[2])]
  return y >= 1 && m >= 1 && m <= 12 ? { y, m } : null
}

/** Ketikan manual: `mm/yyyy`, `m/yyyy`, `mm-yyyy`, `yyyy-mm`. */
export function parseMonthTyped(text: string): YM | null {
  const t = text.trim()
  const iso = parseMonth(t)
  if (iso) return iso
  const match = /^(\d{1,2})[/.-](\d{4})$/.exec(t)
  if (!match) return null
  const [m, y] = [Number(match[1]), Number(match[2])]
  return m >= 1 && m <= 12 && y >= 1 ? { y, m } : null
}

export const toMonth = ({ y, m }: YM): string => `${pad(y, 4)}-${pad(m)}`
export const formatMonthDisplay = (value: string): string => {
  const p = parseMonth(value)
  return p ? `${pad(p.m)}/${pad(p.y, 4)}` : value
}

/**
 * CR-212: masker ketik tanggal `dd/mm/yyyy` untuk `UiDatePicker`.
 * - Digit masuk ke segmen hari (2) → bulan (2) → tahun (4); garis miring disisipkan otomatis begitu segmen penuh
 *   (mengetik `23` → `23/`), kecuali saat menghapus (`hapus`), supaya Backspace tidak "terpantul".
 * - Pemisah yang diketik (`/`, `-`, `.`, spasi) menutup segmen; segmen 1 digit diberi nol depan (`2/3/2026` → `02/03/2026`).
 * - Teks ISO `yyyy-mm-dd` (mis. ditempel) dikenali dan diubah ke `dd/mm/yyyy`.
 * - Kelebihan digit (> 8) dibuang.
 */
export function maskTanggal(raw: string, hapus = false): string {
  const t = raw.trim()
  const iso = /^(\d{4})[-/.](\d{1,2})[-/.](\d{1,2})$/.exec(t)
  if (iso) return `${iso[3].padStart(2, '0')}/${iso[2].padStart(2, '0')}/${iso[1]}`

  const PANJANG = [2, 2, 4]
  const seg: string[] = ['']
  for (const ch of t) {
    const i = seg.length - 1
    if (/\d/.test(ch)) {
      if (seg[i].length >= PANJANG[i]) {
        if (i === 2) break
        seg.push(ch)
      } else seg[i] += ch
    } else if (/[/.\-\s]/.test(ch) && seg[i] !== '' && i < 2) {
      seg[i] = seg[i].padStart(2, '0')
      seg.push('')
    }
  }
  while (seg.length > 1 && seg[seg.length - 1] === '' && hapus && !/[/.\-\s]$/.test(t)) seg.pop()
  let hasil = seg.join('/')
  const i = seg.length - 1
  if (!hapus && i < 2 && seg[i].length === PANJANG[i]) hasil += '/'
  return hasil
}

/** Posisi kursor sesudah masker: sesudah digit ke-`n` (jumlah digit di kiri kursor sebelum masker). */
export function posisiSesudahDigit(masked: string, n: number): number {
  if (n <= 0) return 0
  let hitung = 0
  for (let i = 0; i < masked.length; i += 1) {
    if (/\d/.test(masked[i])) hitung += 1
    if (hitung === n) {
      // Lompati garis miring otomatis tepat sesudah digit itu.
      return masked[i + 1] === '/' ? i + 2 : i + 1
    }
  }
  return masked.length
}

/**
 * CR-212 R1 (review T1/S1): penyuntingan teks tanggal `dd/mm/yyyy` per SEGMEN (hari 2, bulan 2, tahun 4), dipanggil dari
 * `beforeinput` `UiDatePicker`. Digit tidak pernah meluber ke segmen berikut:
 * - segmen penuh → digit MENIMPA digit di posisi kursor (kursor di ujung segmen penuh → lompat ke segmen berikut);
 * - segmen belum penuh → disisipkan di dalam segmen itu saja; segmen jadi penuh di ujung → `/` otomatis;
 * - Backspace sesudah `/` / Delete sebelum `/` melompati `/` lalu menghapus digit (`/` di ujung teks dihapus sendiri);
 * - pemisah (`/ - .` spasi) di ujung segmen hari/bulan → segmen diberi nol depan lalu pindah ke segmen berikut.
 * Mengembalikan teks + posisi kursor baru, atau `null` bila aksi ditolak (tidak ada perubahan).
 */
export type HasilEditTanggal = { teks: string; kursor: number }
export type AksiEditTanggal = { jenis: 'sisip'; data: string } | { jenis: 'hapus-mundur' } | { jenis: 'hapus-maju' }

const PANJANG_SEGMEN = [2, 2, 4]

function awalSegmen(segs: string[], i: number): number {
  let pos = 0
  for (let k = 0; k < i; k += 1) pos += segs[k].length + 1
  return pos
}

function segmenDiKursor(segs: string[], c: number): number {
  for (let i = 0; i < segs.length; i += 1) if (c <= awalSegmen(segs, i) + segs[i].length) return i
  return segs.length - 1
}

/** `/` sisa di ujung tanpa isi sesudahnya dirapikan ("23//" → "23/", "//" → ""). */
function rapikanUjung(teks: string): string {
  let t = teks
  while (t.endsWith('/') && (t.length === 1 || t[t.length - 2] === '/')) t = t.slice(0, -1)
  return t
}

function hapusRentang(teks: string, a: number, b: number): string {
  return teks.slice(0, a) + teks.slice(a, b).replace(/[^/]/g, '') + teks.slice(b)
}

function sisipDigit(teks: string, c: number, d: string): HasilEditTanggal | null {
  const segs = teks === '' ? [''] : teks.split('/')
  if (segs.length > 3) return null
  let i = segmenDiKursor(segs, c)
  let akhir = awalSegmen(segs, i) + segs[i].length
  if (c === akhir && segs[i].length >= PANJANG_SEGMEN[i]) {
    if (i >= 2) return null
    if (segs.length === i + 1) segs.push('')
    i += 1
    c = awalSegmen(segs, i)
    akhir = c + segs[i].length
  }
  const o = c - awalSegmen(segs, i)
  const seg = segs[i]
  segs[i] = seg.length >= PANJANG_SEGMEN[i] ? seg.slice(0, o) + d + seg.slice(o + 1) : seg.slice(0, o) + d + seg.slice(o)
  c += 1
  // Segmen jadi penuh dan kursor di ujungnya → `/` otomatis (bila belum ada) dan kursor melompatinya.
  if (i < 2 && segs[i].length === PANJANG_SEGMEN[i] && c === awalSegmen(segs, i) + segs[i].length) {
    if (segs.length === i + 1) segs.push('')
    c += 1
  }
  return { teks: segs.join('/'), kursor: c }
}

function sisipPemisah(teks: string, c: number): HasilEditTanggal | null {
  const segs = teks === '' ? [''] : teks.split('/')
  const i = segmenDiKursor(segs, c)
  if (i >= 2 || segs[i] === '' || c !== awalSegmen(segs, i) + segs[i].length) return null
  segs[i] = segs[i].padStart(2, '0')
  if (segs.length === i + 1) segs.push('')
  return { teks: segs.join('/'), kursor: awalSegmen(segs, i + 1) }
}

export function editTanggal(teks: string, mulai: number, akhir: number, aksi: AksiEditTanggal): HasilEditTanggal | null {
  let t = teks
  let c = mulai
  const adaSeleksi = akhir > mulai
  if (adaSeleksi) {
    if (mulai === 0 && akhir >= teks.length) t = ''
    else t = hapusRentang(teks, mulai, akhir)
  }

  if (aksi.jenis === 'sisip') {
    const data = aksi.data
    // Tempel tanggal utuh (mis. "2026-12-23", "23/12/2026") menggantikan isi bila kotak kosong / seluruhnya terpilih.
    if (data.length > 1 && t === '') {
      const m = maskTanggal(data)
      return m === '' ? null : { teks: m, kursor: m.length }
    }
    let hasil: HasilEditTanggal | null = adaSeleksi ? { teks: t, kursor: c } : null
    for (const ch of data) {
      const r = /\d/.test(ch) ? sisipDigit(t, c, ch) : /[/.\-\s]/.test(ch) ? sisipPemisah(t, c) : null
      if (r) {
        t = r.teks
        c = r.kursor
        hasil = r
      }
    }
    return hasil ? { teks: hasil.teks, kursor: hasil.kursor } : null
  }

  if (adaSeleksi) return { teks: rapikanUjung(t), kursor: Math.min(c, rapikanUjung(t).length) }

  if (aksi.jenis === 'hapus-mundur') {
    if (c === 0) return null
    if (t[c - 1] === '/') {
      if (c === t.length) return { teks: t.slice(0, c - 1), kursor: c - 1 }
      if (c - 2 < 0 || t[c - 2] === '/') return { teks: t, kursor: c - 1 }
      const baru = rapikanUjung(t.slice(0, c - 2) + t.slice(c - 1))
      return { teks: baru, kursor: Math.min(c - 2, baru.length) }
    }
    const baru = rapikanUjung(t.slice(0, c - 1) + t.slice(c))
    return { teks: baru, kursor: Math.min(c - 1, baru.length) }
  }

  // hapus-maju
  if (c >= t.length) return null
  if (t[c] === '/') {
    if (c + 1 >= t.length || t[c + 1] === '/') return { teks: t, kursor: c + 1 }
    const baru = rapikanUjung(t.slice(0, c + 1) + t.slice(c + 2))
    return { teks: baru, kursor: Math.min(c + 1, baru.length) }
  }
  const baru = rapikanUjung(t.slice(0, c) + t.slice(c + 1))
  return { teks: baru, kursor: Math.min(c, baru.length) }
}

/** Teks tanggal lengkap `dd/mm/yyyy` (semua segmen penuh) — hanya teks lengkap yang boleh memperbarui model. */
export function tanggalLengkap(teks: string): boolean {
  return /^\d{2}\/\d{2}\/\d{4}$/.test(teks)
}
