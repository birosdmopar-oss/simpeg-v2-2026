/**
 * CR-267 — daftar tiket Halo (DaftarTiket, PanelPerluTindak): status store `'awal'` (belum pernah dimuat) dan `'memuat'`
 * tidak menampilkan teks kosong; teks kosong hanya sesudah respons berhasil, bukan sesudah galat.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

const svc = vi.hoisted(() => ({ list: vi.fn(), opsi: vi.fn() }))
vi.mock('../services/tiket.service', async (asli) => ({
  ...(await asli<typeof import('../services/tiket.service')>()),
  tiketHaloService: { list: svc.list },
}))
vi.mock('../services/master.service', async (asli) => ({
  ...(await asli<typeof import('../services/master.service')>()),
  kategoriHaloService: { opsi: svc.opsi },
}))

import DaftarTiket from '../components/DaftarTiket.vue'
import PanelPerluTindak from '../components/PanelPerluTindak.vue'
import { buatDaftarTiket, daftarPerluTindak } from '../stores/tiket'

const kosong = () => ({ items: [], total: 0, page: 1, per_page: 20 })
const router = () => createRouter({ history: createMemoryHistory(), routes: [{ path: '/', component: { render: () => null } }] })
const ada = (id: string) => document.body.querySelector(`[data-testid="${id}"]`) !== null

enableAutoUnmount(afterEach)
beforeEach(() => {
  document.body.innerHTML = ''
  setActivePinia(createPinia())
  svc.list.mockReset()
  svc.opsi.mockReset().mockResolvedValue([])
  daftarPerluTindak.reset()
})

describe('DaftarTiket — kosong tidak tampil sebelum data dimuat (CR-267)', () => {
  const pasang = () => {
    const daftar = buatDaftarTiket('saya', { page: 1, per_page: 20, baca: 'semua' })
    return mount(DaftarTiket, { props: { daftar }, global: { plugins: [router()] }, attachTo: document.body })
  }

  it("status 'awal' dan selama daftar tertunda: tanpa teks kosong; sesudah respons kosong: teks kosong tampil", async () => {
    let selesai!: (v: unknown) => void
    svc.list.mockReturnValue(new Promise((r) => (selesai = r)))
    pasang()
    expect(ada('halo-daftar-kosong')).toBe(false)
    await flushPromises()
    expect(svc.list).toHaveBeenCalled()
    expect(ada('halo-daftar-kosong')).toBe(false)

    selesai(kosong())
    await flushPromises()
    expect(ada('halo-daftar-kosong')).toBe(true)
  })

  it('galat muat: tanpa teks kosong', async () => {
    svc.list.mockRejectedValue(new Error('x'))
    pasang()
    await flushPromises()
    expect(ada('halo-daftar-galat')).toBe(true)
    expect(ada('halo-daftar-kosong')).toBe(false)
  })
})

describe('PanelPerluTindak — kosong tidak tampil sebelum data dimuat (CR-267)', () => {
  const pasang = () => mount(PanelPerluTindak, { global: { plugins: [router()] }, attachTo: document.body })

  it("status 'awal' dan selama daftar tertunda: tanpa teks kosong; sesudah respons kosong: teks kosong tampil", async () => {
    let selesai!: (v: unknown) => void
    svc.list.mockReturnValue(new Promise((r) => (selesai = r)))
    expect(daftarPerluTindak.state.statusDaftar).toBe('awal')
    pasang()
    expect(ada('halo-perlu-tindak-kosong')).toBe(false)
    await flushPromises()
    expect(ada('halo-perlu-tindak-kosong')).toBe(false)

    selesai(kosong())
    await flushPromises()
    expect(ada('halo-perlu-tindak-kosong')).toBe(true)
  })

  it('galat muat: tanpa teks kosong', async () => {
    svc.list.mockRejectedValue(new Error('x'))
    pasang()
    await flushPromises()
    expect(ada('halo-perlu-tindak-kosong')).toBe(false)
  })
})
