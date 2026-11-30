/**
 * Antrean toast V5 (CR-195, keputusan K4): satu kalimat pesan hasil aksi tabel (hapus, aktifkan, nonaktifkan, simpan
 * dari dialog), judul opsional. Ditampilkan oleh `<UiToastViewport>` yang dipasang SEKALI di shell (CR-196).
 *
 * - Maksimal 3 toast tampil bersamaan; yang tertua dibuang saat toast ke-4 masuk.
 * - success/info hilang sendiri (5 detik), warning 6 detik; error tetap tampil sampai ditutup (× atau Esc).
 *   Hitung mundur berhenti sementara selama toast di-hover/difokus (`pause`/`resume`, CR-196).
 * - State bersifat modul (satu antrean untuk seluruh aplikasi) supaya halaman cukup memanggil `useToast().success(...)`.
 * - Timer hilang-sendiri dikelola di sini (bukan radix Toast: radix-vue 1.9.17 mengumumkan teks toast sebagai larik
 *   mentah `["…"]` ke pembaca layar, lihat UiToastViewport).
 */
import { readonly, ref } from 'vue'

export type ToastType = 'success' | 'error' | 'warning' | 'info'

export interface ToastItem {
  id: number
  type: ToastType
  message: string
  title?: string
  /** Milidetik; `Infinity` = tidak hilang sendiri. */
  duration: number
}

export const TOAST_MAX = 3

const DURASI: Record<ToastType, number> = { success: 5000, info: 5000, warning: 6000, error: Number.POSITIVE_INFINITY }

const items = ref<ToastItem[]>([])
const timer = new Map<number, ReturnType<typeof setTimeout>>()
/** Sisa waktu (ms) dan saat timer terakhir dimulai — untuk jeda saat hover/fokus (CR-196). */
const sisa = new Map<number, number>()
const mulai = new Map<number, number>()
let urut = 0

function jalankan(id: number, ms: number): void {
  sisa.set(id, ms)
  mulai.set(id, Date.now())
  timer.set(id, setTimeout(() => tutup(id), ms))
}

function tampil(type: ToastType, message: string, opts: { title?: string; duration?: number } = {}): number {
  const id = ++urut
  const next = [...items.value, { id, type, message, title: opts.title, duration: opts.duration ?? DURASI[type] }]
  for (const lama of next.slice(0, Math.max(0, next.length - TOAST_MAX))) buang(lama.id)
  items.value = next.slice(-TOAST_MAX)
  const durasi = opts.duration ?? DURASI[type]
  if (Number.isFinite(durasi) && durasi > 0) jalankan(id, durasi)
  return id
}

function hentikan(id: number): void {
  const t = timer.get(id)
  if (t !== undefined) clearTimeout(t)
  timer.delete(id)
}

/** CR-196: hentikan sementara hitung mundur (hover/fokus pada toast); toast menetap tidak terpengaruh. */
function jeda(id: number): void {
  const t = timer.get(id)
  if (t === undefined) return
  clearTimeout(t)
  timer.delete(id)
  sisa.set(id, Math.max(0, (sisa.get(id) ?? 0) - (Date.now() - (mulai.get(id) ?? Date.now()))))
}

/** CR-196: lanjutkan hitung mundur dengan sisa waktu. */
function lanjut(id: number): void {
  if (timer.has(id) || !sisa.has(id) || !items.value.some((t) => t.id === id)) return
  jalankan(id, Math.max(1000, sisa.get(id) ?? 0))
}

/** Hentikan timer dan hapus state jeda satu toast (dipakai saat ditutup maupun tergusur toast ke-4, R1 P2). */
function buang(id: number): void {
  hentikan(id)
  sisa.delete(id)
  mulai.delete(id)
}

function tutup(id: number): void {
  buang(id)
  items.value = items.value.filter((t) => t.id !== id)
}

function bersihkan(): void {
  for (const id of [...timer.keys()]) hentikan(id)
  sisa.clear()
  mulai.clear()
  items.value = []
}

/** Hanya untuk test (R1 P2): jumlah entri timer/state jeda yang masih tersimpan. */
export function ukuranStateToast(): { timer: number; sisa: number; mulai: number } {
  return { timer: timer.size, sisa: sisa.size, mulai: mulai.size }
}

export function useToast() {
  return {
    items: readonly(items),
    show: tampil,
    success: (message: string, opts?: { title?: string; duration?: number }) => tampil('success', message, opts),
    error: (message: string, opts?: { title?: string; duration?: number }) => tampil('error', message, opts),
    warning: (message: string, opts?: { title?: string; duration?: number }) => tampil('warning', message, opts),
    info: (message: string, opts?: { title?: string; duration?: number }) => tampil('info', message, opts),
    dismiss: tutup,
    pause: jeda,
    resume: lanjut,
    clear: bersihkan,
  }
}
