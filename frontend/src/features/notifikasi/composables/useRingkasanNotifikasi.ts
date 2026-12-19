/**
 * Ringkasan lonceng F-08 (kontrak PRD Fase 7 v2.0 §7 C → D) — SATU instance bersama untuk semua pemakai (topbar,
 * dashboard Jalur D). Polling 60 detik selama tab terlihat; berhenti saat pemakai terakhir dilepas. Galat jaringan tidak
 * dilempar: ringkasan terakhir dipertahankan (lonceng tidak boleh mengganggu halaman).
 *
 * Pemakaian: `const { ringkasan, total, muatUlang } = useRingkasanNotifikasi()` di dalam setup komponen.
 */
import { computed, getCurrentScope, onScopeDispose, readonly, ref, type ComputedRef, type DeepReadonly, type Ref } from 'vue'

import { notifikasiService } from '../services/notifikasi.service'
import type { RingkasanNotifikasi } from '../types'

// CR-310: 60 dtk → 180 dtk (beban server); jeda saat tab tersembunyi dan muat segera saat terlihat lagi tetap.
export const INTERVAL_POLLING_MS = 180_000
/** CR-324 (N5): tab kembali terlihat → muat hanya bila muat terakhir lebih tua dari ini. */
export const SEGAR_SAAT_TERLIHAT_MS = 60_000

const ringkasan = ref<RingkasanNotifikasi | null>(null)
let pemakai = 0
let timer: ReturnType<typeof setInterval> | null = null
let berjalan: Promise<void> | null = null
/** `Date.now()` saat muat terakhir dimulai (0 = belum pernah). */
let terakhirMuat = 0

function terlihat(): boolean {
  return typeof document === 'undefined' || document.visibilityState !== 'hidden'
}

async function muatUlang(): Promise<void> {
  if (berjalan) return berjalan

  terakhirMuat = Date.now()
  berjalan = (async () => {
    try {
      ringkasan.value = await notifikasiService.ringkasan()
    } catch {
      // Dipertahankan nilai terakhir; percobaan berikutnya pada siklus polling.
    } finally {
      berjalan = null
    }
  })()

  return berjalan
}

function saatTerlihat(): void {
  if (terlihat() && Date.now() - terakhirMuat > SEGAR_SAAT_TERLIHAT_MS) void muatUlang()
}

function mulai(): void {
  if (timer !== null) return
  void muatUlang()
  timer = setInterval(() => {
    if (terlihat()) void muatUlang()
  }, INTERVAL_POLLING_MS)
  if (typeof document !== 'undefined') document.addEventListener('visibilitychange', saatTerlihat)
}

function berhenti(): void {
  if (timer !== null) clearInterval(timer)
  timer = null
  if (typeof document !== 'undefined') document.removeEventListener('visibilitychange', saatTerlihat)
}

/**
 * Angka lonceng & menu Notifikasi: notifikasi belum dibaca + butuh approval + berita belum dibaca; `null` dihitung 0.
 * CR-212 R2 (putusan Horii 02-12): `tiket_belum_dibaca` TIDAK dihitung di sini — tiket Halo hanya dihitung di menu
 * Halo Simpeg (`Ringkasan.badge`), supaya tidak dobel.
 */
export function totalRingkasan(r: RingkasanNotifikasi | null): number {
  if (!r) return 0
  return r.notifikasi_belum_dibaca + r.butuh_approval + (r.berita_belum_dibaca ?? 0)
}

export function useRingkasanNotifikasi(): {
  ringkasan: DeepReadonly<Ref<RingkasanNotifikasi | null>>
  total: ComputedRef<number>
  muatUlang: () => Promise<void>
} {
  pemakai += 1
  mulai()

  if (getCurrentScope()) {
    onScopeDispose(() => {
      pemakai = Math.max(0, pemakai - 1)
      if (pemakai === 0) berhenti()
    })
  }

  return { ringkasan: readonly(ringkasan), total: computed(() => totalRingkasan(ringkasan.value)), muatUlang }
}

/**
 * CR-325: segarkan angka lonceng sekarang (mis. sesudah menyetujui/menolak pengajuan, supaya "Butuh approval" turun tanpa
 * menunggu polling). Aman dipanggil dari mana saja (bukan dari setup): tidak mendaftarkan pemakai/polling baru.
 */
export function segarkanRingkasanNotifikasi(): Promise<void> {
  return muatUlang()
}

/** Hanya untuk test & saat logout: lupakan ringkasan dan hentikan polling. */
export function resetRingkasanNotifikasi(): void {
  berhenti()
  pemakai = 0
  ringkasan.value = null
  berjalan = null
  terakhirMuat = 0
}
