/**
 * Route F-08 Pusat Notifikasi (MAKE-085; CR-240 P5-b submenu): `/notifikasi` = daftar notifikasi (role 2, 3, 6, 7),
 * `/notifikasi/butuh-approval` dan `/notifikasi/histori-approval` = halaman sendiri (role 1, 2, 3; role 2 hanya bila
 * `ringkasan.akses_approval`, K-5). `?tab=butuh-approval|histori-approval` lama dialihkan ke path baru; role 1 (tanpa daftar
 * notifikasi) yang membuka `/notifikasi` (mis. lonceng topbar) diarahkan ke Butuh Approval. Guard FE hanya UX (ADR-024).
 * CR-242: `/notifikasi?tab=pengajuan` (History Pengajuan) dan `/notifikasi/pengajuan/:jenis/:id` (Detail) untuk role 2/6/7.
 */
import type { NavigationGuard, RouteRecordRaw } from 'vue-router'

import { useAuthStore } from '@/features/auth/stores/auth.store'
import { Role } from '@/features/auth/types'

import { NOTIFIKASI_APPROVAL_ROLES, NOTIFIKASI_DAFTAR_ROLES, NOTIFIKASI_DETAIL_APPROVAL_ROLES, NOTIFIKASI_PENGAJUAN_ROLES, NOTIFIKASI_ROLES } from './roles'
import { notifikasiService } from './services/notifikasi.service'

export const NOTIFIKASI_ROUTE = 'notifikasi' as const
export const BUTUH_APPROVAL_ROUTE = 'notifikasi-butuh-approval' as const
export const HISTORI_APPROVAL_ROUTE = 'notifikasi-histori-approval' as const
export const DETAIL_REVIEW_ROUTE = 'notifikasi-detail-review' as const
export const DETAIL_HISTORI_ROUTE = 'notifikasi-detail-histori' as const
export const DETAIL_PENGAJUAN_ROUTE = 'notifikasi-detail-pengajuan' as const

/** `/notifikasi`: alihkan `?tab=` lama; role tanpa daftar notifikasi (role 1) → Butuh Approval. */
const alihkanNotifikasi: NavigationGuard = (to) => {
  const { tab, ...sisa } = to.query
  const t = Array.isArray(tab) ? tab[0] : tab
  if (t === 'butuh-approval') return { name: BUTUH_APPROVAL_ROUTE, query: sisa, replace: true }
  if (t === 'histori-approval') return { name: HISTORI_APPROVAL_ROUTE, query: sisa, replace: true }
  const auth = useAuthStore()
  if (auth.role !== null && !NOTIFIKASI_DAFTAR_ROLES.includes(auth.role)) return { name: BUTUH_APPROVAL_ROUTE, replace: true }
  return true
}

/**
 * Role 2 hanya boleh membuka Butuh/Histori Approval bila `ringkasan.akses_approval` (atasan LKH / petugas layanan). Gagal
 * memuat ringkasan → izinkan (fail-open): `akses_approval` hanya mengatur menu; server menerima role 2 di endpoint
 * `butuh-approval` / `histori-approval` dan hanya mengembalikan data miliknya (tidak ada kebocoran), ADR-024.
 */
const wajibAksesApproval: NavigationGuard = async () => {
  const auth = useAuthStore()
  if (auth.role !== Role.PEGAWAI) return true
  try {
    const ringkasan = await notifikasiService.ringkasan()
    return ringkasan.akses_approval ? true : { name: 'forbidden' }
  } catch {
    return true
  }
}

export const notifikasiRoutes: RouteRecordRaw[] = [
  {
    path: '/notifikasi',
    name: NOTIFIKASI_ROUTE,
    component: () => import('./views/NotifikasiPage.vue'),
    beforeEnter: alihkanNotifikasi,
    meta: { roles: NOTIFIKASI_ROLES, title: 'Notifikasi' },
  },
  {
    path: '/notifikasi/butuh-approval',
    name: BUTUH_APPROVAL_ROUTE,
    component: () => import('./views/ButuhApprovalPage.vue'),
    beforeEnter: wajibAksesApproval,
    meta: { roles: NOTIFIKASI_APPROVAL_ROLES, title: 'Butuh Approval' },
  },
  {
    path: '/notifikasi/histori-approval',
    name: HISTORI_APPROVAL_ROUTE,
    component: () => import('./views/HistoriApprovalPage.vue'),
    beforeEnter: wajibAksesApproval,
    meta: { roles: NOTIFIKASI_APPROVAL_ROLES, title: 'Histori Approval' },
  },
  {
    path: '/notifikasi/butuh-approval/:jenis/:id',
    name: DETAIL_REVIEW_ROUTE,
    component: () => import('./views/DetailApprovalPage.vue'),
    meta: { roles: NOTIFIKASI_DETAIL_APPROVAL_ROLES, title: 'Detail Review', mode: 'review' },
  },
  {
    path: '/notifikasi/histori-approval/:jenis/:id',
    name: DETAIL_HISTORI_ROUTE,
    component: () => import('./views/DetailApprovalPage.vue'),
    meta: { roles: NOTIFIKASI_DETAIL_APPROVAL_ROLES, title: 'Detail Pengajuan', mode: 'histori' },
  },
  {
    // CR-242: Detail Pengajuan pegawai (= `url_fe` server); daftarnya tab `?tab=pengajuan` di `/notifikasi`.
    path: '/notifikasi/pengajuan/:jenis/:id',
    name: DETAIL_PENGAJUAN_ROUTE,
    component: () => import('./views/DetailPengajuanPage.vue'),
    meta: { roles: NOTIFIKASI_PENGAJUAN_ROLES, title: 'Detail Pengajuan' },
  },
]
