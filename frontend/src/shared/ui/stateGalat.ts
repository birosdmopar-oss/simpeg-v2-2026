/**
 * CR-229 (P8 fondasi V5 Fase 3, Flow 16 State Gallery): pemetaan galat muat ke tipe `UiStateMessage` yang seragam di
 * semua halaman — galat jaringan (tanpa respons) = `offline` ("Tidak ada koneksi"), selain itu = `error`.
 * `tipeStateKegagalan` untuk halaman yang sudah meringkas galat menjadi `ApiFailureKind` (mis. `describeApiError`):
 * `network` → `offline`, `unavailable` (501, fitur belum ada) → `no-data`, lainnya → `error`.
 */
import { isApiError } from '@/lib/axios'

import type { StateMessageType } from './UiStateMessage.vue'

export function tipeStateGalat(err: unknown): 'offline' | 'error' {
  return isApiError(err) && err.isNetworkError ? 'offline' : 'error'
}

export function tipeStateKegagalan(kind: string | null | undefined): StateMessageType {
  if (kind === 'network') return 'offline'
  if (kind === 'unavailable') return 'no-data'
  return 'error'
}
