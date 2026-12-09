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
