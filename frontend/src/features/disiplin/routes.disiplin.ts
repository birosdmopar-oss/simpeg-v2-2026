/**
 * Route modul Disiplin Terintegrasi (PRD v1.11 §6.2; MAKE-505, MAKE-509). Diimpor sekali dari `router/index.ts`.
 * - `meta.roles` = gerbang kasar role: akun petugas (role 2, K-19 = A) atau menu pegawai (role 2/6/7, MAKE-516 `saya/*`);
 *   global guard memeriksanya lebih dulu.
 * - `beforeEnter` = gerbang dari `GET disiplin/saya` (AC-D04.1, FD-30): peran petugas aktif (`peran`) atau `menu_pegawai`;
 *   selain itu ke halaman 403. Guard FE hanya UX (ADR-024); backend tetap menegakkan (403 `bukan_petugas_aktif`/`bukan_pegawai`).
 * - `/disiplin` mengarah ke Daftar Kasus untuk petugas, Beranda untuk pegawai (PRD §7.8 [I]).
 * MAKE-511 (PRD §6.2, §7.10): Dashboard (G/P/K), Unduh Laporan + Laporan Semester + Validasi (P), Kasus Berdampak Keuangan (K,
 * menu pertama K), Pengaturan + Jejak Audit (A = role 1, `saya.menu_pengaturan`).
 */
import type { NavigationGuard, RouteRecordRaw } from 'vue-router'

import { DISIPLIN_ADMIN_ROLES, DISIPLIN_PEGAWAI_ROLES, DISIPLIN_PETUGAS_ROLES } from './constants'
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

/** Guard menu pegawai (MAKE-516 `saya/*`): lolos bila `saya.menu_pegawai` (role 2/6/7 ber-NIP); selain itu ke 403. */
export function wajibPegawai(): NavigationGuard {
  return async () => {
    await muatSaya()
    return disiplinState.saya?.menu_pegawai === true ? true : { name: 'forbidden' }
  }
}

/** Guard Dashboard (G/P/K): petugas aktif (peran apa pun) atau menu pegawai; selain itu 403. */
export function wajibPetugasAtauPegawai(): NavigationGuard {
  return async () => {
    await muatSaya()
    const saya = disiplinState.saya
    return (saya?.peran.length ?? 0) > 0 || saya?.menu_pegawai === true ? true : { name: 'forbidden' }
  }
}

/** Guard Pengaturan & Jejak Audit (A): `saya.menu_pengaturan` (role 1); selain itu 403. */
export function wajibPengaturan(): NavigationGuard {
  return async () => {
    await muatSaya()
    return disiplinState.saya?.menu_pengaturan === true ? true : { name: 'forbidden' }
  }
}

/**
 * `/disiplin`: menu pertama per peran [P `MENU`] v31 — PIC → Daftar Kasus (CR-260), Biro Keuangan → Kasus Berdampak Keuangan
 * (K-50), pegawai → Beranda (PRD §7.8), Super Admin → Pengaturan; selain itu 403.
 */
export const arahAwalDisiplin: NavigationGuard = async () => {
  await muatSaya()
  const saya = disiplinState.saya
  if (saya?.peran.includes('pic')) return { name: 'disiplin-kasus' }
  if (saya?.peran.includes('keuangan')) return { name: 'disiplin-keuangan' }
  if (saya?.menu_pegawai) return { name: 'disiplin-beranda' }
  if (saya?.menu_pengaturan) return { name: 'disiplin-pengaturan', params: { tab: 'parameter' } }
  return { name: 'forbidden' }
}

const TAB_PENGATURAN = ['parameter', 'petugas', 'hukuman', 'matriks', 'kode'] as const

/** `:tab` Pengaturan yang dikenal; selain itu (atau kosong) → `parameter`. */
export function tabPengaturanDariParam(param: unknown): (typeof TAB_PENGATURAN)[number] {
  const v = String(Array.isArray(param) ? param[0] : (param ?? ''))
  return (TAB_PENGATURAN as readonly string[]).includes(v) ? (v as (typeof TAB_PENGATURAN)[number]) : 'parameter'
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
      { path: '', name: 'disiplin', component: () => import('./views/BerandaView.vue'), beforeEnter: arahAwalDisiplin },
      {
        path: 'beranda',
        name: 'disiplin-beranda',
        component: () => import('./views/BerandaView.vue'),
        beforeEnter: wajibPegawai(),
        meta: { roles: DISIPLIN_PEGAWAI_ROLES, title: 'Beranda Disiplin' },
      },
      {
        path: 'keputusan',
        name: 'disiplin-keputusan',
        component: () => import('./views/KeputusanSayaView.vue'),
        beforeEnter: wajibPegawai(),
        meta: { roles: DISIPLIN_PEGAWAI_ROLES, title: 'Keputusan Saya · Disiplin' },
      },
      {
        path: 'keputusan/:id(\\d+)/upaya',
        name: 'disiplin-keputusan-upaya',
        component: () => import('./views/CatatUpayaView.vue'),
        props: (route) => ({ idKasus: idKasusDariParam(route.params.id) }),
        beforeEnter: wajibPegawai(),
        meta: { roles: DISIPLIN_PEGAWAI_ROLES, title: 'Catat Pengajuan · Disiplin' },
      },
      {
        path: 'koreksi-data',
        name: 'disiplin-koreksi-data',
        component: () => import('./views/KoreksiDataView.vue'),
        beforeEnter: wajibPegawai(),
        meta: { roles: DISIPLIN_PEGAWAI_ROLES, title: 'Koreksi Data · Disiplin' },
      },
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
      // ------------------------------------------------------------ irisan 4 (MAKE-511)
      {
        path: 'dashboard',
        name: 'disiplin-dashboard',
        component: () => import('./views/DashboardView.vue'),
        beforeEnter: wajibPetugasAtauPegawai(),
        meta: { roles: DISIPLIN_PEGAWAI_ROLES, title: 'Dashboard Disiplin' },
      },
      {
        path: 'laporan',
        name: 'disiplin-laporan',
        component: () => import('./views/LaporanAnonimView.vue'),
        beforeEnter: wajibPeran('pic'),
        meta: { roles: DISIPLIN_PETUGAS_ROLES, title: 'Unduh Laporan · Disiplin' },
      },
      {
        path: 'laporan-semester',
        name: 'disiplin-laporan-semester',
        component: () => import('./views/LaporanSemesterView.vue'),
        beforeEnter: wajibPeran('pic'),
        meta: { roles: DISIPLIN_PETUGAS_ROLES, title: 'Laporan Semester · Disiplin' },
      },
      {
        path: 'validasi',
        name: 'disiplin-validasi',
        component: () => import('./views/ValidasiView.vue'),
        beforeEnter: wajibPeran('pic'),
        meta: { roles: DISIPLIN_PETUGAS_ROLES, title: 'Validasi Promosi/Mutasi · Disiplin' },
      },
      {
        path: 'keuangan',
        name: 'disiplin-keuangan',
        component: () => import('./views/KeuanganView.vue'),
        beforeEnter: wajibPeran('keuangan'),
        meta: { roles: DISIPLIN_PETUGAS_ROLES, title: 'Kasus Berdampak Keuangan · Disiplin' },
      },
      {
        path: 'pengaturan/:tab(parameter|petugas|hukuman|matriks|kode)?',
        name: 'disiplin-pengaturan',
        component: () => import('./views/PengaturanView.vue'),
        props: (route) => ({ tab: tabPengaturanDariParam(route.params.tab) }),
        beforeEnter: wajibPengaturan(),
        meta: { roles: DISIPLIN_ADMIN_ROLES, title: 'Pengaturan · Disiplin' },
      },
      {
        path: 'audit',
        name: 'disiplin-audit',
        component: () => import('./views/AuditView.vue'),
        beforeEnter: wajibPengaturan(),
        meta: { roles: DISIPLIN_ADMIN_ROLES, title: 'Jejak Audit · Disiplin' },
      },
    ],
  },
]
