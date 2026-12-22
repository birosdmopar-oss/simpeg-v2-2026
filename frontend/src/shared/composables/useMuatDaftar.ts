/**
 * CR-317 (optimasi beban, audit `frontend.md` #4–#7): pola bersama halaman daftar berpaginasi supaya SATU perubahan filter
 * menghasilkan SATU request, dan respons lama tidak menimpa yang baru.
 *
 * - `filter`: sumber filter (ref/getter). Perubahan → halaman kembali ke 1 secara SINKRON, lalu satu pemantau gabungan
 *   `[...filter, cariBerlaku, page]` memanggil `muat()` sekali. Mengubah filter saat halaman > 1 tidak lagi memicu dua muat
 *   (dulu: `page = 1` → watch(page) → muat, lalu `muat()` lagi).
 * - `cari`: isian kotak cari mentah (per ketik). Nilainya berlaku (`cariBerlaku`, sudah di-trim) sesudah jeda
 *   (bawaan 300 ms); ketikan beruntun hanya menghasilkan satu muat. Halaman mengirim `cariBerlaku` ke API.
 * - Muat pertama tetap dipanggil halaman sendiri (mis. di `onMounted`).
 * - Penanda respons basi: `mulai()` di awal `muat()`, lalu `terkini(token)` sebelum menulis hasil/galat/`memuat`.
 *   `batalkan()` membuang respons yang sedang berjalan (mis. saat halaman berpindah mode).
 * - Filter yang saling bergantung (mis. Unit → Satker dikosongkan) direset dalam pemantau `flush: 'sync'` oleh halaman,
 *   supaya keduanya jatuh di tick yang sama dan tetap satu muat.
 */
import { onBeforeUnmount, ref, watch, type Ref, type WatchSource } from 'vue'

/**
 * CR-363: halaman terakhir yang sudah habis (baris terakhirnya dihapus/diproses) → mundur ke halaman terakhir yang masih
 * berisi. `true` = `page` diubah; pemantau halaman (atau pemanggil) yang memuat ulang.
 */
export function mundurBilaKosong(page: Ref<number>, hasil: { jumlah: number; total: number; perPage: number }): boolean {
  const terakhir = Math.max(1, Math.ceil(hasil.total / hasil.perPage))
  if (hasil.jumlah > 0 || page.value <= terakhir) return false
  page.value = terakhir
  return true
}

export interface OpsiMuatDaftar {
  page: Ref<number>
  filter?: WatchSource[]
  cari?: Ref<string>
  /** Jeda debounce cari (ms). */
  jedaCari?: number
  muat: () => unknown
  /** Syarat muat; `false` → perubahan filter/halaman tidak memicu request (mis. sedang di mode detail). */
  aktif?: () => boolean
}

export function useMuatDaftar(opsi: OpsiMuatDaftar) {
  const cariBerlaku = ref((opsi.cari?.value ?? '').trim())
  let timer: ReturnType<typeof setTimeout> | undefined
  let token = 0

  if (opsi.cari) {
    const cari = opsi.cari
    watch(cari, (v) => {
      clearTimeout(timer)
      if (v.trim() === cariBerlaku.value) return
      timer = setTimeout(() => {
        cariBerlaku.value = v.trim()
      }, opsi.jedaCari ?? 300)
    })
  }

  const sumberFilter: WatchSource[] = [...(opsi.filter ?? []), cariBerlaku]
  // Reset halaman SINKRON supaya pemantau gabungan di bawah hanya berjalan sekali per perubahan filter.
  watch(
    sumberFilter,
    () => {
      if (opsi.page.value !== 1) opsi.page.value = 1
    },
    { flush: 'sync' },
  )
  watch(
    [...sumberFilter, opsi.page],
    () => {
      if (opsi.aktif && !opsi.aktif()) return
      void opsi.muat()
    },
  )

  onBeforeUnmount(() => {
    clearTimeout(timer)
    token++
  })

  return {
    /** Kata kunci cari yang sudah berlaku (sesudah jeda, di-trim) — kirim ini ke API. */
    cariBerlaku,
    /** Awal sebuah muat: kembalikan token permintaan ini. */
    mulai: (): number => ++token,
    /** Benar bila token masih milik permintaan terakhir. */
    terkini: (t: number): boolean => t === token,
    /**
     * Setel kotak cari SEKALIGUS nilai berlakunya tanpa jeda (mis. reset saat ganti tab), supaya reset tidak memicu muat
     * kedua sesudah debounce.
     */
    setelCari: (v: string): void => {
      clearTimeout(timer)
      cariBerlaku.value = v.trim()
      if (opsi.cari) opsi.cari.value = v
    },
    /** Buang respons yang sedang berjalan. */
    batalkan: (): void => {
      token++
    },
  }
}
