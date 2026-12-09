/**
 * Sambungan shell → submenu Notifikasi (CR-240 R1): `ringkasan.akses_approval` menyaring submenu Butuh/Histori Approval
 * untuk role 2 (K-5), role 1/3 selalu tampil, badge submenu = `butuh_approval`, badge induk = total lonceng.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

const ring = vi.hoisted(() => ({ nilai: {} as Record<string, unknown> }))

vi.mock('@/lib/axios', async (asli) => {
  const a = await asli<typeof import('@/lib/axios')>()
  const { adapterPenolakShell } = await import('./shellJaringan')
  const adapter = (config: import('axios').InternalAxiosRequestConfig) =>
    config.url === '/notifikasi/ringkasan'
      ? Promise.resolve({ status: 200, statusText: 'OK', headers: {}, config, data: { status: 'success', data: ring.nilai } })
      : adapterPenolakShell(config)
  return { ...a, api: a.createApiClient({ adapter }) }
})
vi.mock('@/features/auth/services/auth.service', () => ({
  authService: { me: vi.fn(), login: vi.fn(), logout: vi.fn().mockResolvedValue(undefined), changePassword: vi.fn() },
}))

import { Role, type RoleCode } from '@/features/auth/types'

import RedesignShell from '../RedesignShell.vue'

import { STUB_HOST_SHELL } from './shellJaringan'
import { resetShellGlobal } from './shellReset'
import { createShellRouter, loginAs } from './shellTestUtils'

const RING = { notifikasi_belum_dibaca: 2, butuh_approval: 5, akses_approval: true, berita_belum_dibaca: 1, tiket_belum_dibaca: 0, diperbarui_at: 'x' }

async function pasang(role: RoleCode, ringkasan: Record<string, unknown> | null) {
  ring.nilai = ringkasan ?? {}
  loginAs(role)
  const router = createShellRouter()
  await router.push('/')
  await router.isReady()
  const wrapper = mount(RedesignShell, { slots: { default: '<p />' }, global: { plugins: [router], stubs: STUB_HOST_SHELL }, attachTo: document.body })
  await vi.waitFor(() => expect(wrapper.find('[data-testid="nav-notifikasi"]').exists()).toBe(true))
  await flushPromises()
  const induk = wrapper.get('[data-testid="nav-notifikasi"]')
  if (induk.attributes('aria-expanded') !== 'true') await induk.trigger('click')
  await flushPromises()
  return wrapper
}
const anak = (w: Awaited<ReturnType<typeof pasang>>) =>
  w.findAll('[data-testid^="nav-notifikasi-"]').map((e) => e.attributes('data-testid')).filter((t) => !t?.endsWith('-badge'))

beforeEach(() => resetShellGlobal())
afterEach(() => {
  resetShellGlobal()
  document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)

describe('RedesignShell — submenu Notifikasi per akses_approval', () => {
  it('role 2 dengan akses_approval: Butuh + Histori + Notifikasi; badge submenu = butuh_approval, induk = total', async () => {
    const w = await pasang(Role.PEGAWAI, RING)
    expect(anak(w)).toEqual(['nav-notifikasi-butuh-approval', 'nav-notifikasi-histori-approval', 'nav-notifikasi-daftar'])
    expect(w.get('[data-testid="nav-notifikasi-butuh-approval-badge"]').text()).toBe('5')
    expect(w.get('[data-testid="nav-notifikasi-badge"]').text()).toBe('8')
    expect(w.get('[data-testid="nav-notifikasi-butuh-approval"]').attributes('aria-label')).toBe('Butuh Approval, 5 perlu perhatian')
  })

  it('role 2 tanpa akses_approval: hanya Notifikasi, tanpa badge Butuh Approval', async () => {
    const w = await pasang(Role.PEGAWAI, { ...RING, akses_approval: false })
    expect(anak(w)).toEqual(['nav-notifikasi-daftar'])
    expect(w.find('[data-testid="nav-notifikasi-butuh-approval-badge"]').exists()).toBe(false)
  })

  it('role 2 sebelum ringkasan termuat (kosong) → fail-closed: hanya Notifikasi', async () => {
    const w = await pasang(Role.PEGAWAI, null)
    expect(anak(w)).toEqual(['nav-notifikasi-daftar'])
  })

  it.each([Role.SUPER_ADMIN, Role.ADMIN_SATKER])('role %i: submenu approval tampil walau akses_approval false (BE: role 1/3 selalu true)', async (role) => {
    const w = await pasang(role, { ...RING, akses_approval: false })
    expect(anak(w)).toContain('nav-notifikasi-butuh-approval')
    expect(anak(w)).toContain('nav-notifikasi-histori-approval')
  })

  it.each([Role.PTT, Role.PPPK])('role %i: hanya Notifikasi walau akses_approval true', async (role) => {
    const w = await pasang(role, RING)
    expect(anak(w)).toEqual(['nav-notifikasi-daftar'])
  })
})
