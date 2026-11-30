/**
 * Antrean toast V5 (CR-195, keputusan K4): satu kalimat pesan hasil aksi tabel (hapus, aktifkan, nonaktifkan, simpan
 * dari dialog), judul opsional. Ditampilkan oleh `<UiToastViewport>` yang dipasang SEKALI di shell (CR-196).
 *
 * - Maksimal 3 toast tampil bersamaan; yang tertua dibuang saat toast ke-4 masuk.
 * - success/info hilang sendiri (5 detik), warning 6 detik; error tetap tampil sampai ditutup (× atau Esc).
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
let urut = 0

function tampil(type: ToastType, message: string, opts: { title?: string; duration?: number } = {}): number {
  const id = ++urut
  const next = [...items.value, { id, type, message, title: opts.title, duration: opts.duration ?? DURASI[type] }]
  for (const lama of next.slice(0, Math.max(0, next.length - TOAST_MAX))) hentikan(lama.id)
  items.value = next.slice(-TOAST_MAX)
  const durasi = opts.duration ?? DURASI[type]
  if (Number.isFinite(durasi) && durasi > 0) timer.set(id, setTimeout(() => tutup(id), durasi))
  return id
}

function hentikan(id: number): void {
  const t = timer.get(id)
  if (t !== undefined) clearTimeout(t)
  timer.delete(id)
}

function tutup(id: number): void {
  hentikan(id)
  items.value = items.value.filter((t) => t.id !== id)
}

function bersihkan(): void {
  for (const id of timer.keys()) hentikan(id)
  items.value = []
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
    clear: bersihkan,
  }
}
