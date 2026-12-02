/**
 * CR-206 (permintaan Horii 02-12): muat lebih dulu (prefetch) chunk JS halaman tujuan supaya klik menu terasa instan.
 * Hanya memanggil pemuat komponen rute (`() => import(...)`) — tidak ada request API. Modul yang sudah diminta di-cache
 * oleh bundler, jadi saat router berpindah komponen itu tidak diunduh ulang. Gagal (mis. jaringan putus) diabaikan diam-diam
 * dan boleh dicoba lagi pada hover/idle berikutnya.
 */
import type { RouteComponent, RouteLocationRaw, Router } from 'vue-router'

type Pemuat = () => Promise<unknown>

/** Kunci rute (gabungan path record) yang sudah/sedang dimuat. */
const sudahDimuat = new Set<string>()

/** Komponen lazy = fungsi biasa tanpa tanda komponen Vue (pola `isRouteComponent` vue-router). */
function pemuatLazy(c: RouteComponent | (() => unknown) | undefined): c is Pemuat {
  if (typeof c !== 'function') return false
  return !('displayName' in c) && !('props' in c) && !('emits' in c) && !('__vccOpts' in c)
}

/**
 * Prefetch chunk komponen rute `to` (sekali per rute). Aman dipanggil berulang dan tidak pernah melempar; janji yang
 * dikembalikan selesai (tidak pernah ditolak) saat semua chunk rute itu selesai/gagal diunduh.
 */
export function prefetchRute(router: Router, to: RouteLocationRaw): Promise<void> {
  let matched
  try {
    matched = router.resolve(to).matched
  } catch {
    return Promise.resolve()
  }
  const kunci = matched.map((r) => r.path).join('|')
  if (!kunci || sudahDimuat.has(kunci)) return Promise.resolve()
  sudahDimuat.add(kunci)
  const unduhan: Promise<unknown>[] = []
  for (const record of matched) {
    for (const komponen of Object.values(record.components ?? {})) {
      if (!pemuatLazy(komponen)) continue
      try {
        unduhan.push(Promise.resolve(komponen()).catch(() => sudahDimuat.delete(kunci)))
      } catch {
        sudahDimuat.delete(kunci)
      }
    }
  }
  return Promise.all(unduhan).then(() => undefined)
}

/**
 * CR-206 R1 (putusan Horii 02-12, opsi c): prefetch idle hanya bila Network Information API ada, `effectiveType` '4g',
 * dan `saveData` tidak aktif. API tidak ada (Safari/Firefox), koneksi lebih lambat, atau hemat data → idle mati;
 * prefetch hover/fokus tetap selalu aktif.
 */
export function bolehPrefetchIdle(): boolean {
  const conn = (navigator as Navigator & { connection?: { saveData?: boolean; effectiveType?: string } }).connection
  if (!conn) return false
  return conn.effectiveType === '4g' && conn.saveData !== true
}

type JadwalIdle = (cb: () => void) => number
type BatalIdle = (id: number) => void

function jadwalIdle(): { jadwal: JadwalIdle; batal: BatalIdle } {
  const w = window as Window & {
    requestIdleCallback?: (cb: () => void, opts?: { timeout: number }) => number
    cancelIdleCallback?: (id: number) => void
  }
  if (typeof w.requestIdleCallback === 'function' && typeof w.cancelIdleCallback === 'function') {
    const ric = w.requestIdleCallback.bind(w)
    const cic = w.cancelIdleCallback.bind(w)
    return { jadwal: (cb) => ric(cb, { timeout: 4000 }), batal: cic }
  }
  return { jadwal: (cb) => window.setTimeout(cb, 1500), batal: (id) => window.clearTimeout(id) }
}

/**
 * Prefetch saat peramban idle, hanya untuk daftar tujuan yang diberikan pemanggil (menu yang terlihat sesuai peran).
 * Berurutan: tujuan berikutnya baru dijadwalkan sesudah unduhan sebelumnya selesai, jadi paling banyak SATU unduhan
 * prefetch berjalan — klik menu (termasuk di koneksi lambat) tidak mengantre di belakang banyak unduhan prefetch.
 * Antrean baru dimulai `mulaiSetelah` ms (bawaan 2500) sesudah dipasang, supaya klik pertama sesudah halaman tampil
 * tidak berebut bandwidth dengan prefetch (diukur CR-206: tanpa jeda, klik segera di 4G lambat justru lebih lambat).
 * Mengembalikan fungsi pembatal.
 */
export const JEDA_PREFETCH_IDLE = 2500

export function prefetchSaatIdle(router: Router, daftar: RouteLocationRaw[], mulaiSetelah = JEDA_PREFETCH_IDLE): () => void {
  if (!bolehPrefetchIdle() || daftar.length === 0) return () => {}
  const { jadwal, batal } = jadwalIdle()
  const antre = [...daftar]
  let id: number | null = null
  let dibatalkan = false
  const lanjut = (): void => {
    id = null
    const to = antre.shift()
    if (to === undefined || dibatalkan) return
    void prefetchRute(router, to).then(() => {
      if (!dibatalkan) id = jadwal(lanjut)
    })
  }
  const jeda = window.setTimeout(() => {
    if (!dibatalkan) id = jadwal(lanjut)
  }, mulaiSetelah)
  return () => {
    dibatalkan = true
    window.clearTimeout(jeda)
    if (id !== null) batal(id)
    id = null
    antre.length = 0
  }
}

/** Hanya untuk test. */
export function resetPrefetchRute(): void {
  sudahDimuat.clear()
}
