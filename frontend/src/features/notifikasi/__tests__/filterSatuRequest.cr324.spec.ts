/**
 * CR-324 (N4): satu request per perubahan filter di Daftar Notifikasi, Verifikasi LKH, dan Dokumen (dulu reset halaman
 * memicu `watch(page)` sehingga dimuat dua kali atau lebih).
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

const daftar = vi.fn()
vi.mock('../services/notifikasi.service', () => ({
  notifikasiService: { daftar: (...a: unknown[]) => daftar(...a), ringkasan: vi.fn().mockResolvedValue(null) },
}))

import { UiPagination, UiSelect } from '@/shared/ui'

import DaftarNotifikasiTab from '../components/DaftarNotifikasiTab.vue'
import { resetRingkasanNotifikasi } from '../composables/useRingkasanNotifikasi'

enableAutoUnmount(afterEach)

beforeEach(() => {
  setActivePinia(createPinia())
  resetRingkasanNotifikasi()
  daftar.mockReset().mockResolvedValue({ items: [], total: 60, page: 1, per_page: 20, belum_dibaca: 0 })
})
afterEach(() => resetRingkasanNotifikasi())

describe('DaftarNotifikasiTab (CR-324)', () => {
  it('ganti "Tampilkan" di halaman 2 → satu request halaman 1 (dulu dua)', async () => {
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/', component: { render: () => null } }] })
    const w = mount(DaftarNotifikasiTab, { props: { bolehHapus: false }, global: { plugins: [router] }, attachTo: document.body })
    await flushPromises()
    expect(daftar).toHaveBeenCalledTimes(1)

    w.findComponent(UiPagination).vm.$emit('update:page', 2)
    await flushPromises()
    expect(daftar).toHaveBeenCalledTimes(2)

    daftar.mockClear()
    w.findComponent(UiSelect).vm.$emit('update:modelValue', 'belum')
    await flushPromises()
    expect(daftar.mock.calls.map((c) => c[0])).toEqual([expect.objectContaining({ status: 'belum', page: 1 })])
  })
})
