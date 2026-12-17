import type { InjectionKey } from 'vue'

import type { Crumb } from '@/shared/ui'

/**
 * CR-310 — penghubung antara kerangka aplikasi yang dipasang sekali (`ShellKerangka`, lewat layout rute `AppLayout`) dan
 * `<RedesignShell>` di tiap halaman. Halaman tetap menulis `<RedesignShell :breadcrumbs="…">`; bila sudah berada di dalam
 * kerangka, pembungkus itu hanya mendaftarkan jejak halamannya ke kerangka induk dan merender isinya.
 */
export interface KonteksKerangka {
  /** Daftarkan/perbarui jejak halaman milik satu pembungkus (`undefined`/kosong = pakai judul rute). */
  setJejak: (id: symbol, jejak: Crumb[] | undefined) => void
  lepasJejak: (id: symbol) => void
}

export const KUNCI_KERANGKA: InjectionKey<KonteksKerangka> = Symbol('kerangka-aplikasi')
