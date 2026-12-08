/**
 * Route Modul F — laporan statistik F-03 (MAKE-036, CR-225). Diimpor sekali dari `router/index.ts`. Role mengikuti
 * Matriks v2 (`types.ts`); guard FE hanya UX (ADR-024), backend tetap menegakkan role + lingkup.
 */
import type { RouteRecordRaw } from 'vue-router'

import { LAPORAN_CETAK, LAPORAN_ROLES, LAPORAN_TIPE } from './types'

export const laporanRoutes: RouteRecordRaw[] = [
  {
    // CR-225: halaman cetak terpisah (K-1, ikut legacy `format=print`) hanya untuk 8 laporan ber-cetak; tanpa layout
    // aplikasi. Didaftarkan sebelum `/laporan/:tipe` agar `/cetak` tidak dianggap tipe.
    path: `/laporan/:tipe(${LAPORAN_CETAK.join('|')})/cetak`,
    name: 'laporan-cetak',
    component: () => import('./views/LaporanCetakPage.vue'),
    meta: { roles: LAPORAN_ROLES, title: 'Laporan' },
  },
  {
    // hr/chart/* = role 1, 3, 4, 5, 8; satu halaman untuk 11 tipe (PRD Fase 7 §7.1.7, CR-224/CR-225).
    path: `/laporan/:tipe(${LAPORAN_TIPE.join('|')})`,
    name: 'laporan',
    component: () => import('./views/LaporanPage.vue'),
    meta: { roles: LAPORAN_ROLES, title: 'Laporan' },
  },
]
