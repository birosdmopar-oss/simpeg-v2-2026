/**
 * CR-265 (A): /notifikasi bisa digulir. `page-fill` di pembungkus (bukan di UiCard, yang `overflow-hidden`-nya mengalahkan
 * gulir cadangan `.page-fill`), akar `DaftarNotifikasiTab` = `flex min-h-0 flex-1 flex-col`, wadah tabel `table-fill`.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@/lib/axios', () => ({
  api: { get: vi.fn(), post: vi.fn(), delete: vi.fn() },
  isApiError: (v: unknown) => typeof v === 'object' && v !== null && 'isNetworkError' in v && 'original' in v,
}))
vi.mock('@/features/auth/services/auth.service', () => ({
  authService: { me: vi.fn(), login: vi.fn(), logout: vi.fn().mockResolvedValue(undefined), changePassword: vi.fn() },
}))

import { Role } from '@/features/auth/types'
import { api } from '@/lib/axios'
import { createShellRouter, loginAs } from '@/shared/layouts/__tests__/shellTestUtils'

import { resetRingkasanNotifikasi } from '../composables/useRingkasanNotifikasi'
import NotifikasiPage from '../views/NotifikasiPage.vue'

const get = vi.mocked(api.get)
const RING = { notifikasi_belum_dibaca: 1, butuh_approval: 0, akses_approval: false, berita_belum_dibaca: null, tiket_belum_dibaca: null, diperbarui_at: 'x' }
const item = (i: number) => ({ id: `lkh:${i}`, sumber: 'lkh', judul: `N${i}`, keterangan: 'k', status_label: null, reason_note: null, url_fe: '/', dibaca: false, waktu: '2026-12-08T03:00:00Z', dapat_dihapus: false })

beforeEach(() => {
  resetRingkasanNotifikasi()
  get.mockReset().mockImplementation(async (path: string) => {
    if (path === '/notifikasi/ringkasan') return { data: RING } as never
    if (path === '/notifikasi') return { data: { items: Array.from({ length: 25 }, (_, i) => item(i + 1)), total: 25, belum_dibaca: 25, page: 1, per_page: 30 } } as never
    return { data: {} } as never
  })
})
afterEach(() => {
  resetRingkasanNotifikasi()
  document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)

describe('/notifikasi — area gulir mandiri (CR-265)', () => {
  it('page-fill di pembungkus kartu; kartu tidak lagi page-fill; tabel di wadah table-fill; akar tab flex-1', async () => {
    loginAs(Role.PEGAWAI)
    const router = createShellRouter()
    await router.push('/notifikasi')
    const wrapper = mount(NotifikasiPage, { global: { plugins: [router] }, attachTo: document.body })
    await flushPromises()

    const kartu = wrapper.get('[data-testid="notifikasi-page"]')
    expect(kartu.classes()).not.toContain('page-fill')
    expect(kartu.element.parentElement?.classList.contains('page-fill')).toBe(true)
    expect(kartu.element.parentElement?.classList.contains('flex-col')).toBe(true)

    const akar = wrapper.get('[data-testid="notifikasi-daftar"]')
    expect(akar.classes()).toEqual(expect.arrayContaining(['flex', 'min-h-0', 'flex-1', 'flex-col']))
    const wadah = wrapper.get('.table-fill')
    expect(wadah.classes()).toContain('overflow-x-auto')
    expect(wadah.find('[data-testid="notifikasi-table"]').exists()).toBe(true)
    expect(wadah.findAll('[data-testid^="notifikasi-row-"]')).toHaveLength(25)
    // Paginasi/filter di luar wadah gulir: judul kolom (thead) ikut gulir mandiri → sticky oleh CSS table-fill.
    expect(wadah.find('thead').exists()).toBe(true)
  })
})
