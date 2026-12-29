/**
 * Route Notifikasi (CR-240): path baru, redirect `?tab=` lama, role 1 tanpa daftar → Butuh Approval, guard
 * `akses_approval` role 2 (K-5), redirect `/biodata/pengajuan` → `?jenis=biodata`, dan role pada meta.
 */
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter, type RouteRecordRaw } from 'vue-router'

vi.mock('../services/notifikasi.service', () => ({ notifikasiService: { ringkasan: vi.fn() } }))

import { useAuthStore } from '@/features/auth/stores/auth.store'
import { Role, type RoleCode } from '@/features/auth/types'
import { pegawaiRoutes } from '@/features/kepegawaian/routes.pegawai'

import { NOTIFIKASI_APPROVAL_ROLES, NOTIFIKASI_ROLES } from '../roles'
import { notifikasiRoutes } from '../routes.notifikasi'
import { notifikasiService } from '../services/notifikasi.service'

const stub = { render: () => null }
const ringkasan = vi.mocked(notifikasiService.ringkasan)

function routerUji() {
  return createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/403', name: 'forbidden', component: stub },
      ...notifikasiRoutes.map((r) => ({ ...r, component: stub }) as RouteRecordRaw),
      ...pegawaiRoutes.filter((r) => r.path === '/biodata/pengajuan'),
    ],
  })
}

function masuk(role: RoleCode) {
  const auth = useAuthStore()
  auth.setSession({ id_pengguna: 1, nip: null, username: 'u', name: 'U', email: null, user_level: role, id_unit: null, id_satker: null, status: '1', last_login_at: null, created_at: null, updated_at: null })
}

const dasar = { notifikasi_belum_dibaca: 0, butuh_approval: 0, akses_approval: false, berita_belum_dibaca: null, tiket_belum_dibaca: null, pengajuan_belum_dibaca: null, diperbarui_at: 'x' }

beforeEach(() => {
  setActivePinia(createPinia())
  ringkasan.mockReset()
})

describe('route Notifikasi (CR-240)', () => {
  it('path baru ada dengan role sama seperti menu (meta.roles)', () => {
    const peta = Object.fromEntries(notifikasiRoutes.map((r) => [r.path, r.meta?.roles]))
    expect(peta['/notifikasi']).toEqual(NOTIFIKASI_ROLES)
    expect(peta['/notifikasi/butuh-approval']).toEqual(NOTIFIKASI_APPROVAL_ROLES)
    expect(peta['/notifikasi/histori-approval']).toEqual(NOTIFIKASI_APPROVAL_ROLES)
  })

  it.each([
    ['/notifikasi?tab=butuh-approval', '/notifikasi/butuh-approval'],
    ['/notifikasi?tab=histori-approval', '/notifikasi/histori-approval'],
    ['/notifikasi?tab=butuh-approval&jenis=biodata', '/notifikasi/butuh-approval?jenis=biodata'],
  ])('role 1: %s → %s', async (dari, ke) => {
    masuk(Role.SUPER_ADMIN)
    const router = routerUji()
    await router.push(dari)
    expect(router.currentRoute.value.fullPath).toBe(ke)
  })

  it('?tab=butuh-approval juga dialihkan untuk role 3 (tanpa mengecek ringkasan)', async () => {
    masuk(Role.ADMIN_SATKER)
    const router = routerUji()
    await router.push('/notifikasi?tab=butuh-approval')
    expect(router.currentRoute.value.path).toBe('/notifikasi/butuh-approval')
  })

  it('role 1 membuka /notifikasi (mis. lonceng) → Butuh Approval; role 2/3/6/7 tetap di daftar', async () => {
    masuk(Role.SUPER_ADMIN)
    const a = routerUji()
    await a.push('/notifikasi')
    expect(a.currentRoute.value.path).toBe('/notifikasi/butuh-approval')
    for (const role of [Role.PEGAWAI, Role.ADMIN_SATKER, Role.PTT, Role.PPPK]) {
      masuk(role)
      const r = routerUji()
      await r.push('/notifikasi')
      expect(r.currentRoute.value.path, `role ${role}`).toBe('/notifikasi')
    }
  })

  it.each(['/notifikasi/butuh-approval', '/notifikasi/histori-approval'])('role 2 %s: tanpa akses_approval → 403; dengan akses → boleh', async (path) => {
    masuk(Role.PEGAWAI)
    ringkasan.mockResolvedValue({ ...dasar, akses_approval: false })
    const tolak = routerUji()
    await tolak.push(path)
    expect(tolak.currentRoute.value.name).toBe('forbidden')

    ringkasan.mockResolvedValue({ ...dasar, akses_approval: true })
    const izin = routerUji()
    await izin.push(path)
    expect(izin.currentRoute.value.path).toBe(path)
  })

  it('role 2: ringkasan gagal dimuat → fail-open di guard FE (akses_approval hanya mengatur menu; server mengembalikan data milik sendiri)', async () => {
    masuk(Role.PEGAWAI)
    ringkasan.mockRejectedValue(new Error('jaringan'))
    const router = routerUji()
    await router.push('/notifikasi/butuh-approval')
    expect(router.currentRoute.value.path).toBe('/notifikasi/butuh-approval')
  })

  it('role 1/3 tidak memanggil ringkasan di guard', async () => {
    for (const role of [Role.SUPER_ADMIN, Role.ADMIN_SATKER]) {
      masuk(role)
      const router = routerUji()
      await router.push('/notifikasi/histori-approval')
      expect(router.currentRoute.value.path).toBe('/notifikasi/histori-approval')
    }
    expect(ringkasan).not.toHaveBeenCalled()
  })
})

describe('redirect /biodata/pengajuan (CR-240)', () => {
  it('→ /notifikasi/butuh-approval?jenis=biodata', async () => {
    masuk(Role.ADMIN_SATKER)
    const router = routerUji()
    await router.push('/biodata/pengajuan')
    expect(router.currentRoute.value.fullPath).toBe('/notifikasi/butuh-approval?jenis=biodata')
  })
})

describe('route Detail Review / Detail History (CR-241)', () => {
  it('path, nama, mode, dan role [1, 3] (bukan role 2)', () => {
    const peta = Object.fromEntries(notifikasiRoutes.map((r) => [r.path, r]))
    const review = peta['/notifikasi/butuh-approval/:jenis/:id']
    const hist = peta['/notifikasi/histori-approval/:jenis/:id']
    expect(review.name).toBe('notifikasi-detail-review')
    expect(hist.name).toBe('notifikasi-detail-histori')
    expect(review.meta?.mode).toBe('review')
    expect(hist.meta?.mode).toBe('histori')
    expect(review.meta?.roles).toEqual([Role.SUPER_ADMIN, Role.ADMIN_SATKER])
    expect(hist.meta?.roles).toEqual([Role.SUPER_ADMIN, Role.ADMIN_SATKER])
    expect(review.meta?.roles).not.toContain(Role.PEGAWAI)
    expect(review.beforeEnter).toBeUndefined()
  })
})
