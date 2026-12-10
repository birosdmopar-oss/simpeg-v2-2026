/**
 * Helper tampilan History Pengajuan (CR-242): nada badge per status kontrak dan format tanggal ringkas. Label status
 * tetap dari server (`status_label`); FE hanya memilih warna.
 */
import { formatApiDateTime } from '@/shared/utils/dateTime'

import type { StatusPengajuan } from './types'

/** 0 Menunggu = kuning, 1 Disetujui = hijau, 2 Ditolak = merah, 3 Diproses = biru (sama dengan `StatusBadge`). */
export const NADA_STATUS_PENGAJUAN: Record<StatusPengajuan, 'warning' | 'success' | 'danger' | 'info'> = {
  0: 'warning',
  1: 'success',
  2: 'danger',
  3: 'info',
}

/** Waktu ISO UTC → "30 Nov 2026" (zona browser); kosong/tak terbaca → "—". */
export function formatTanggalPengajuan(iso: string | null): string {
  return formatApiDateTime(iso, { day: 'numeric', month: 'short', year: 'numeric' }) ?? '—'
}

/** Waktu ISO UTC → "30 Nov 2026, 09.12" (Detail & panel lonceng). */
export function formatWaktuPengajuan(iso: string | null): string {
  return formatApiDateTime(iso, { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' }) ?? '—'
}

/**
 * CR-242 R1 (F-4): URL dari server (`url_fe`, `url_kelola_data`, `url_unduh`) hanya dipakai bila path relatif aman —
 * diawali satu "/" (bukan "//"), tanpa skema (`http:`, `javascript:` dst.) dan tanpa backslash. Selain itu `null` (aksi
 * disembunyikan / diabaikan), supaya unduhan tidak pernah dikirim ke host lain lewat axios.
 */
export function pathAman(url: string | null | undefined): string | null {
  if (typeof url !== 'string') return null
  const u = url.trim()
  if (!u.startsWith('/') || u.startsWith('//') || u.includes('\\') || /^[a-z][a-z0-9+.-]*:/i.test(u)) return null
  return u
}

/**
 * CR-241 (CR-256 b): kolom berkas dikirim sebagai penanda `{ada, format}` (tanpa path). Selain bentuk itu → null.
 * Teks: "Ada berkas (PDF)" / "Ada berkas" / "Tidak ada berkas" (usulan teks baru).
 */
export function teksPenandaBerkas(v: unknown): string | null {
  if (typeof v !== 'object' || v === null || Array.isArray(v) || !('ada' in v)) return null
  const { ada, format } = v as { ada?: unknown; format?: unknown }
  if (ada !== true) return 'Tidak ada berkas'
  return typeof format === 'string' && format !== '' ? `Ada berkas (${format.toUpperCase()})` : 'Ada berkas'
}

/** CR-242 R1 (F-7): nilai perubahan apa pun → teks tampilan (`null`/'' tetap null; boolean/angka → String). */
export function teksNilai(v: unknown): string | null {
  if (v === null || v === undefined || v === '') return null
  const penanda = teksPenandaBerkas(v)
  if (penanda !== null) return penanda
  if (typeof v === 'object') return null
  return typeof v === 'string' ? v : String(v)
}
