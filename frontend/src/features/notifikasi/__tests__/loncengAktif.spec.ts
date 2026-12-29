/**
 * Lonceng topbar F-08 saat dibuka (ACTIVE_PHASE ≥ FASE_LONCENG, penutup Fase 7): angka hitung (CR-212) + label jumlah dari ringkasan,
 * klik membuka Pusat Notifikasi untuk role yang punya halamannya. ACTIVE_PHASE dimock 7.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { h } from 'vue'

vi.mock('@/lib/axios', () => ({
  api: { get: vi.fn(), post: vi.fn(), delete: vi.fn() },
  isApiError: (v: unknown) => typeof v === 'object' && v !== null && 'isNetworkError' in v && 'original' in v,
}))
vi.mock('@/features/auth/services/auth.service', () => ({
  authService: { me: vi.fn(), login: vi.fn(), logout: vi.fn().mockResolvedValue(undefined), changePassword: vi.fn() },
}))
vi.mock('@/shared/layouts/nav.config', async (asli) => ({ ...(await asli<typeof import('@/shared/layouts/nav.config')>()), ACTIVE_PHASE: 7 }))

import { Role, type RoleCode } from '@/features/auth/types'
import { api } from '@/lib/axios'
import RedesignShell from '@/shared/layouts/RedesignShell.vue'
import { createShellRouter, loginAs } from '@/shared/layouts/__tests__/shellTestUtils'

import { resetRingkasanNotifikasi } from '../composables/useRingkasanNotifikasi'
import { tungguKomponenMalas } from '@/test/komponenMalas'

const get = vi.mocked(api.get)
const stub = { render: () => h('div') }
const RINGKASAN = { notifikasi_belum_dibaca: 2, butuh_approval: 1, berita_belum_dibaca: null, tiket_belum_dibaca: null, pengajuan_belum_dibaca: 1, diperbarui_at: '2026-11-10T08:00:00Z' }

beforeEach(() => {
  resetRingkasanNotifikasi()
  get.mockReset().mockResolvedValue({ data: RINGKASAN } as never)
})
afterEach(() => {
  resetRingkasanNotifikasi()
  document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)

describe('Lonceng topbar (RedesignShell) — ACTIVE_PHASE ≥ FASE_LONCENG', () => {
  async function mountShell(role: RoleCode) {
    loginAs(role)
    const router = createShellRouter()
    router.addRoute({ path: '/notifikasi', name: 'notifikasi', component: stub })
    await router.push('/')
    await router.isReady()
    const wrapper = mount(RedesignShell, { global: { plugins: [router] }, attachTo: document.body })
    await flushPromises()
    return { wrapper, router }
  }

  it('angka hitung + label jumlah dari ringkasan; klik membuka Pusat Notifikasi (role 3, tanpa panel)', async () => {
    const { wrapper, router } = await mountShell(Role.ADMIN_SATKER)
    const bell = wrapper.get('[data-testid="topbar-bell"]')
    expect(bell.attributes('aria-label')).toBe('Notifikasi, 3 perlu perhatian')
    expect(bell.get('[data-testid="topbar-bell-badge"]').text()).toBe('3')

    await bell.trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.path).toBe('/notifikasi')
  })

  it('CR-242: role 2 — klik lonceng membuka panel History Pengajuan (tetap di halaman); CR-356: angka = isi panel, bukan total', async () => {
    get.mockReset().mockImplementation(async (path: string) =>
      ({ data: path === '/notifikasi/pengajuan' ? { items: [], total: 0, page: 1, per_page: 5, jumlah_per_status: {} } : RINGKASAN }) as never,
    )
    const { wrapper, router } = await mountShell(Role.PEGAWAI)
    const bell = wrapper.get('[data-testid="topbar-bell"]')
    expect(bell.attributes('aria-label')).toBe('Notifikasi, 1 perlu perhatian')
    await bell.trigger('click')
    // CR-330: panel lonceng dimuat malas saat pertama dibuka.
    await tungguKomponenMalas()
    expect(router.currentRoute.value.path).toBe('/')
    expect(document.querySelector('[data-testid="lonceng-panel"]')).not.toBeNull()
    expect(get).toHaveBeenCalledWith('/notifikasi/pengajuan', { params: { per_page: 5 } })
  })

  it('CR-212: menu Notifikasi di sidebar memakai angka yang sama dengan lonceng (penuh & ciut), aria-label berjumlah', async () => {
    const { wrapper } = await mountShell(Role.PEGAWAI)
    expect(wrapper.get('[data-testid="nav-notifikasi-badge"]').text()).toBe('3')
    expect(wrapper.get('[data-testid="nav-notifikasi"]').attributes('aria-label')).toBe('Notifikasi, 3 perlu perhatian')
  })

  it.each([
    [0, null],
    [99, '99'],
    [100, '99+'],
  ])('CR-212: total %i → lonceng & menu "%s" (0 → tanpa badge)', async (n, teks) => {
    get.mockReset().mockResolvedValue({ data: { ...RINGKASAN, notifikasi_belum_dibaca: n, butuh_approval: 0, pengajuan_belum_dibaca: n } } as never)
    const { wrapper } = await mountShell(Role.PEGAWAI)
    for (const id of ['topbar-bell-badge', 'nav-notifikasi-badge']) {
      const el = wrapper.find(`[data-testid="${id}"]`)
      if (teks === null) expect(el.exists()).toBe(false)
      else expect(el.text()).toBe(teks)
    }
    expect(wrapper.get('[data-testid="topbar-bell"]').attributes('aria-label')).toBe(n > 0 ? `Notifikasi, ${n} perlu perhatian` : 'Notifikasi')
  })

  it('CR-212 R2: tiket_belum_dibaca tidak ikut angka lonceng & menu Notifikasi (tiket hanya di menu Halo)', async () => {
    get.mockReset().mockResolvedValue({ data: { ...RINGKASAN, tiket_belum_dibaca: 7 } } as never)
    const { wrapper } = await mountShell(Role.PEGAWAI)
    expect(wrapper.get('[data-testid="topbar-bell-badge"]').text()).toBe('1')
    expect(wrapper.get('[data-testid="nav-notifikasi-badge"]').text()).toBe('3')
  })

  it.each([Role.ADMIN_VIEW_ESELON1, Role.MENTERI, Role.PIMPINAN])('CR-356 (K-16): role %i tanpa halaman notifikasi → tanpa lonceng', async (role) => {
    const { wrapper } = await mountShell(role)
    expect(wrapper.find('[data-testid="app-topbar"]').exists()).toBe(true)
    expect(wrapper.find('[data-testid="topbar-bell"]').exists()).toBe(false)
  })
})
