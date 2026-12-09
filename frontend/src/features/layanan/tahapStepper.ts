/**
 * `tahap[]` dari server → langkah `UiStepper`. Tidak ada logika tahap di FE (PRD §6.11, ADR-025): label dan state
 * dipakai apa adanya; nada stepper mengikuti nada badge (menunggu = oranye, selainnya biru).
 */
import type { Step } from '@/shared/ui'
import { formatApiDateTime } from '@/shared/utils/dateTime'

import type { NadaStatus, TahapLayanan } from './types'

/**
 * CR-248: caption Stepper chip (`nama · waktu`) hanya dari data server — `nama_petugas` dan `waktu` (Cuti: hanya tahap
 * Diajukan = `created_at`, CR-253 K-4); tahap tanpa data tanpa caption. Varian lingkaran mengabaikan kedua kolom ini.
 */
export function tahapKeSteps(tahap: readonly TahapLayanan[]): Step[] {
  return tahap.map((t) => ({ label: t.label, state: t.state, nama: t.nama_petugas, waktu: t.waktu ? (formatApiDateTime(t.waktu) ?? null) : null }))
}

export function nadaStepper(nada: NadaStatus): 'info' | 'primary' | 'warning' {
  if (nada === 'warning') return 'warning'
  if (nada === 'primary') return 'primary'
  return 'info'
}
