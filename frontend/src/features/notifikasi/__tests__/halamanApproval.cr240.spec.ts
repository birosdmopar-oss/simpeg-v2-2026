/**
 * Halaman Butuh Approval dan Histori Approval (CR-240): kartu grup non-antrean, tabel hanya role 1/3, role 2 hanya kartu,
 * `url_fe` kartu, dan Histori Approval pindah ke halaman sendiri (isi tidak berubah).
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

import { Role, type RoleCode } from '@/features/auth/types'
import { api } from '@/lib/axios'
import { createShellRouter, loginAs } from '@/shared/layouts/__tests__/shellTestUtils'

import { resetRingkasanNotifikasi } from '../composables/useRingkasanNotifikasi'
import ButuhApprovalPage from '../views/ButuhApprovalPage.vue'
import HistoriApprovalPage from '../views/HistoriApprovalPage.vue'

const get = vi.mocked(api.get)
const stub = { render: () => h('div') }
const RING = { notifikasi_belum_dibaca: 0, butuh_approval: 5, akses_approval: true, berita_belum_dibaca: null, tiket_belum_dibaca: null, diperbarui_at: 'x' }

const GRUP_ADMIN = [
  { kode: 'antrean', label: 'Butuh Approval', jumlah: 3, url_fe: '/notifikasi/butuh-approval' },
  { kode: 'konket', label: 'Konfirmasi Ketidakhadiran', jumlah: 2, url_fe: '/konket' },
]
const GRUP_PETUGAS = [
  { kode: 'lkh', label: 'Verifikasi LKH', jumlah: 4, url_fe: '/lkh/verifikasi' },
  { kode: 'cuti', label: 'Cuti', jumlah: 1, url_fe: '/layanan/cuti' },
]

let grup: unknown[] = []
function jawab(path: string): unknown {
  if (path === '/notifikasi/ringkasan') return RING
  if (path === '/notifikasi/butuh-approval') return { total: 5, grup, riwayat: null }
  if (path === '/notifikasi/butuh-approval/antrean') {
    return { items: [], total: 0, page: 1, per_page: 20, jumlah_per_jenis: {}, opsi_jenis: [], opsi_lingkup: [] }
  }
  if (path === '/notifikasi/histori-approval') return { bulan: '2026-11', pilihan_bulan: ['2026-11'], items: [], total: 0, page: 1, per_page: 20 }
  return {}
}

beforeEach(() => {
  resetRingkasanNotifikasi()
  get.mockReset().mockImplementation(async (path: string) => ({ data: jawab(path) }) as never)
})
afterEach(() => {
  resetRingkasanNotifikasi()
  document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)

async function pasang(komponen: typeof ButuhApprovalPage | typeof HistoriApprovalPage, role: RoleCode, path: string) {
  loginAs(role)
  const router = createShellRouter()
  router.addRoute({ path: '/konket', component: stub })
  await router.push(path)
  const wrapper = mount(komponen, { global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  return { wrapper, router }
}

describe('ButuhApprovalPage', () => {
  it('role 1: kartu grup non-antrean (tanpa kartu "antrean") + tabel terpadu', async () => {
    grup = GRUP_ADMIN
    const { wrapper } = await pasang(ButuhApprovalPage, Role.SUPER_ADMIN, '/notifikasi/butuh-approval')
    expect(wrapper.find('[data-testid="butuh-approval-grup-antrean"]').exists()).toBe(false)
    const konket = wrapper.get('[data-testid="butuh-approval-grup-konket"]')
    expect(konket.text()).toContain('Konfirmasi Ketidakhadiran')
    expect(konket.text()).toContain('2')
    expect(konket.attributes('href')).toBe('/konket')
    expect(wrapper.find('[data-testid="antrean-approval"]').exists()).toBe(true)
    expect(get).toHaveBeenCalledWith('/notifikasi/butuh-approval/antrean', expect.anything())
    // CR-265: page-fill di pembungkus (bukan di UiCard: overflow-hidden kartu mengalahkan gulir cadangan).
    expect(wrapper.get('[data-testid="butuh-approval-page"]').element.closest('.page-fill')).not.toBeNull()
    expect(wrapper.get('[data-testid="butuh-approval-page"]').classes()).not.toContain('page-fill')
  })

  it('CR-240 R1: muat pertama = satu panggilan butuh-approval walau ringkasan baru termuat; angka ringkasan berubah → muat ulang', async () => {
    grup = GRUP_ADMIN
    await pasang(ButuhApprovalPage, Role.SUPER_ADMIN, '/notifikasi/butuh-approval')
    const kartu = () => get.mock.calls.filter(([p]) => p === '/notifikasi/butuh-approval').length
    expect(kartu()).toBe(1)

    // Ringkasan berikutnya (polling / setelah Proses) dengan angka berbeda → kartu dimuat ulang sekali.
    get.mockImplementation(async (path: string) => ({ data: path === '/notifikasi/ringkasan' ? { ...RING, butuh_approval: 4 } : jawab(path) }) as never)
    const { muatUlang } = (await import('../composables/useRingkasanNotifikasi')).useRingkasanNotifikasi()
    await muatUlang()
    await flushPromises()
    expect(kartu()).toBe(2)
  })

  it('role 3: tabel terpadu juga tampil', async () => {
    grup = GRUP_ADMIN
    const { wrapper } = await pasang(ButuhApprovalPage, Role.ADMIN_SATKER, '/notifikasi/butuh-approval')
    expect(wrapper.find('[data-testid="antrean-approval"]').exists()).toBe(true)
  })

  it('role 2 (petugas): hanya kartu grup, tanpa tabel dan tanpa panggilan antrean', async () => {
    grup = GRUP_PETUGAS
    const { wrapper } = await pasang(ButuhApprovalPage, Role.PEGAWAI, '/notifikasi/butuh-approval')
    expect(wrapper.findAll('[data-testid^="butuh-approval-grup-"]').map((a) => a.attributes('data-testid'))).toEqual(['butuh-approval-grup-lkh', 'butuh-approval-grup-cuti'])
    expect(wrapper.find('[data-testid="antrean-approval"]').exists()).toBe(false)
    expect(get).not.toHaveBeenCalledWith('/notifikasi/butuh-approval/antrean', expect.anything())
    expect(wrapper.get('[data-testid="butuh-approval-page"]').classes()).not.toContain('page-fill')
  })

  it('role 2 tanpa grup → teks kosong main', async () => {
    grup = []
    const { wrapper } = await pasang(ButuhApprovalPage, Role.PEGAWAI, '/notifikasi/butuh-approval')
    expect(wrapper.get('[data-testid="butuh-approval-empty"]').text()).toBe('Tidak ada data yang menunggu persetujuan Anda.')
  })
})

describe('HistoriApprovalPage', () => {
  it('isi Histori Approval pindah ke halaman sendiri (kartu page-fill, tabel V5)', async () => {
    const { wrapper } = await pasang(HistoriApprovalPage, Role.SUPER_ADMIN, '/notifikasi/histori-approval')
    expect(wrapper.get('[data-testid="histori-approval-page"]').element.closest('.page-fill')).not.toBeNull()
    expect(wrapper.get('[data-testid="histori-approval-page"]').classes()).not.toContain('page-fill')
    expect(wrapper.find('[data-testid="notifikasi-histori"]').exists()).toBe(true)
    expect(get).toHaveBeenCalledWith('/notifikasi/histori-approval', expect.anything())
  })
})
