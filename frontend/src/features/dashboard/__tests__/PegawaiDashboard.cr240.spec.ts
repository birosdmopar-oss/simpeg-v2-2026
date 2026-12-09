/**
 * Kartu Butuh Approval di beranda role 2 (CR-240 R1, K-5): hanya bila `ringkasan.akses_approval` — kartunya menaut ke
 * `/notifikasi/butuh-approval`, yang 403 untuk role 2 tanpa akses. Ringkasan belum termuat / gagal = kartu belum tampil.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@/lib/axios', () => ({
  api: { get: vi.fn(), post: vi.fn(), delete: vi.fn() },
  isApiError: (v: unknown) => typeof v === 'object' && v !== null && 'isNetworkError' in v && 'original' in v,
}))
vi.mock('@/features/konten', () => ({ BeritaTerbaruWidget: { render: () => null } }))
vi.mock('../components/UlangTahunCard.vue', () => ({ default: { render: () => null } }))
vi.mock('../components/PresensiSayaCard.vue', () => ({ default: { render: () => null } }))

import { Role, type RoleCode } from '@/features/auth/types'
import { resetRingkasanNotifikasi } from '@/features/notifikasi'
import { api } from '@/lib/axios'
import { createShellRouter, loginAs } from '@/shared/layouts/__tests__/shellTestUtils'

import PegawaiDashboard from '../components/PegawaiDashboard.vue'

const get = vi.mocked(api.get)
const RING = { notifikasi_belum_dibaca: 0, butuh_approval: 3, akses_approval: false, berita_belum_dibaca: null, tiket_belum_dibaca: null, diperbarui_at: 'x' }

async function pasang(role: RoleCode) {
  loginAs(role)
  const router = createShellRouter()
  router.addRoute({ path: '/notifikasi/butuh-approval', name: 'notifikasi-butuh-approval', component: { render: () => null } })
  await router.push('/')
  const wrapper = mount(PegawaiDashboard, { props: { ringkasan: null }, global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  return wrapper
}

beforeEach(() => resetRingkasanNotifikasi())
afterEach(() => {
  resetRingkasanNotifikasi()
  document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)

describe('PegawaiDashboard — kartu Butuh Approval role 2', () => {
  it('akses_approval true → kartu tampil dan menaut ke /notifikasi/butuh-approval', async () => {
    get.mockResolvedValue({ data: { ...RING, akses_approval: true } } as never)
    const w = await pasang(Role.PEGAWAI)
    expect(w.get('[data-testid="beranda-butuh-approval"] a').attributes('href')).toBe('/notifikasi/butuh-approval')
  })

  it('akses_approval false (mis. PyB cuti dengan angka > 0) → kartu tidak tampil', async () => {
    get.mockResolvedValue({ data: RING } as never)
    const w = await pasang(Role.PEGAWAI)
    expect(w.find('[data-testid="beranda-butuh-approval"]').exists()).toBe(false)
  })

  it('ringkasan gagal dimuat → kartu belum tampil', async () => {
    get.mockRejectedValue({ status: 500, message: 'x', errors: null, isNetworkError: false, original: new Error('x') })
    const w = await pasang(Role.PEGAWAI)
    expect(w.find('[data-testid="beranda-butuh-approval"]').exists()).toBe(false)
  })

  it.each([Role.PTT, Role.PPPK])('role %i tidak pernah memasang kartu', async (role) => {
    get.mockResolvedValue({ data: { ...RING, akses_approval: true } } as never)
    const w = await pasang(role)
    expect(w.find('[data-testid="beranda-butuh-approval"]').exists()).toBe(false)
  })
})
