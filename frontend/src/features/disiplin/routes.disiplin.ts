/**
 * Route modul Disiplin Terintegrasi irisan 1 (PRD v1.2 §6.2, MAKE-505). Diimpor sekali dari `router/index.ts`.
 * - `meta.roles` = gerbang kasar role akun petugas (role 2, K-19 = A); global guard memeriksanya lebih dulu.
 * - `beforeEnter` = gerbang peran petugas dari `GET disiplin/saya` (AC-D04.1, FD-30): akun tanpa penugasan aktif yang sesuai
 *   dialihkan ke halaman 403. Guard FE hanya UX (ADR-024); backend tetap menegakkan peran (403 `bukan_petugas_aktif`).
 * Layar lain (Keputusan Saya, Dashboard, Pengaturan, dst.) menyusul task berikutnya.
 */
import type { NavigationGuard, RouteRecordRaw } from 'vue-router'

import { DISIPLIN_PETUGAS_ROLES } from './constants'
import { disiplinState, muatSaya } from './stores/disiplin'
import type { PeranPetugas } from './types'

/** Guard: lolos bila akun punya salah satu `peran` aktif; selain itu ke 403. */
export function wajibPeran(...peran: PeranPetugas[]): NavigationGuard {
  return async () => {
    await muatSaya()
    const punya = disiplinState.saya?.peran ?? []
    return peran.some((p) => punya.includes(p)) ? true : { name: 'forbidden' }
  }
}

/** `:id` yang lolos pola `\d+` → angka positif; selain itu `null`. */
export function idKasusDariParam(param: unknown): number | null {
  const n = Number(Array.isArray(param) ? param[0] : param)
  return Number.isSafeInteger(n) && n > 0 ? n : null
}

export const disiplinRoutes: RouteRecordRaw[] = [
  {
    // CR-260: satu induk tanpa nama = RedesignShell untuk semua layar Disiplin; /disiplin → Daftar Kasus (PIC & keuangan).
    path: '/disiplin',
    component: () => import('./views/DisiplinLayout.vue'),
    children: [
      { path: '', redirect: { name: 'disiplin-kasus' } },
      {
        path: 'tugas',
        name: 'disiplin-tugas',
        component: () => import('./views/TugasSayaView.vue'),
        beforeEnter: wajibPeran('pic'),
        meta: { roles: DISIPLIN_PETUGAS_ROLES, title: 'Tugas Saya · Disiplin' },
      },
      {
        path: 'kasus',
        name: 'disiplin-kasus',
        component: () => import('./views/DaftarKasusView.vue'),
        beforeEnter: wajibPeran('pic', 'keuangan'),
        meta: { roles: DISIPLIN_PETUGAS_ROLES, title: 'Daftar Kasus · Disiplin' },
      },
      {
        path: 'kasus/:id(\\d+)',
        name: 'disiplin-kasus-detail',
        component: () => import('./views/DetailKasusView.vue'),
        props: (route) => ({ idKasus: idKasusDariParam(route.params.id) }),
        beforeEnter: wajibPeran('pic', 'keuangan'),
        meta: { roles: DISIPLIN_PETUGAS_ROLES, title: 'Detail Kasus · Disiplin' },
      },
      {
        path: 'registrasi',
        name: 'disiplin-registrasi',
        component: () => import('./views/RegistrasiView.vue'),
        beforeEnter: wajibPeran('pic'),
        meta: { roles: DISIPLIN_PETUGAS_ROLES, title: 'Registrasi Temuan · Disiplin' },
      },
    ],
  },
]
