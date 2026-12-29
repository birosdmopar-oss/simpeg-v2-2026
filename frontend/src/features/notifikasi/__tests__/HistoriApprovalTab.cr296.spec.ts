/**
 * HistoriApprovalTab (CR-296, Catatan Evaluasi Horii 15-12): kategori horizontal "Semua · <jenis>" dengan jumlah per jenis,
 * panel saringan DRAF (Bulan/Status/Unit-Satker/rentang Tanggal) yang berlaku lewat "Terapkan", "Reset", chip, sinkron URL.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../services/notifikasi.service', () => ({ notifikasiService: { historiApproval: vi.fn() } }))

import { createShellRouter } from '@/shared/layouts/__tests__/shellTestUtils'

import HistoriApprovalTab from '../components/HistoriApprovalTab.vue'
import { notifikasiService } from '../services/notifikasi.service'
import type { HistoriApproval } from '../types'

const histori = vi.mocked(notifikasiService.historiApproval)
const respons = (): HistoriApproval => ({
  bulan: '2026-12',
  pilihan_bulan: ['2026-12', '2026-11'],
  items: [],
  total: 0,
  page: 1,
  per_page: 20,
  jumlah_per_jenis: { pendidikan: 2, biodata: 1 },
  opsi_jenis: [
    { kode: 'biodata', label: 'Pengajuan Perubahan Biodata' },
    { kode: 'pendidikan', label: 'Riwayat Pendidikan' },
  ],
  opsi_lingkup: [{ tipe: 'unit', id: 3, label: 'Unit Teknologi', satker: [{ id: 12, label: 'Pusdatin' }] }],
})
const terakhir = () => histori.mock.calls.at(-1)?.[0]

afterEach(() => {
  document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)
beforeEach(() => {
  histori.mockReset()
  histori.mockResolvedValue(respons())
})

async function pasang(path = '/notifikasi/histori-approval') {
  const router = createShellRouter()
  await router.push(path)
  await router.isReady()
  const wrapper = mount(HistoriApprovalTab, { global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  return { wrapper, router }
}

async function pilih(wrapper: Awaited<ReturnType<typeof pasang>>['wrapper'], testid: string, label: string): Promise<void> {
  await wrapper.get(`[data-testid="${testid}"] [role="combobox"]`).trigger('click')
  await flushPromises()
  ;[...document.body.querySelectorAll<HTMLElement>('[role="option"]')].find((o) => o.textContent?.trim().startsWith(label))?.click()
  await flushPromises()
}

describe('HistoriApprovalTab CR-296 — kategori', () => {
  it('kategori "Semua · <jenis>" dengan jumlah per jenis; memilih jenis → ?jenis= + API; Semua menghapus', async () => {
    const { wrapper, router } = await pasang('/notifikasi/histori-approval?page=2')
    const tab = () => wrapper.findAll('[data-testid="histori-kategori"] [role="tab"]')
    expect(tab().map((t) => t.text().replace(/\s+/g, ' '))).toEqual(['Semua 3', 'Pengajuan Perubahan Biodata 1', 'Riwayat Pendidikan 2'])
    await tab()[2]!.trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.query).toEqual({ jenis: 'pendidikan' })
    expect(terakhir()).toMatchObject({ jenis: 'pendidikan', page: 1 })
    await tab()[0]!.trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.query).toEqual({})
  })
})

describe('HistoriApprovalTab CR-296 — saringan draf', () => {
  it('CR-390 (U-47): saringan Status memuat Ditangguhkan', async () => {
    const { wrapper } = await pasang()
    await pilih(wrapper, 'histori-status', 'Ditangguhkan')
    await wrapper.get('[data-testid="histori-terapkan"]').trigger('click')
    await flushPromises()
    expect(histori.mock.lastCall?.[0]).toMatchObject({ status: 'Ditangguhkan' })
  })

  it('Status & Unit/Satker baru berlaku setelah Terapkan; chip tampil; × chip menghapus saringan', async () => {
    const { wrapper, router } = await pasang()
    await pilih(wrapper, 'histori-status', 'Ditolak')
    await pilih(wrapper, 'histori-lingkup', '— Pusdatin')
    expect(router.currentRoute.value.query).toEqual({}) // masih draf
    const panggilan = histori.mock.calls.length

    await wrapper.get('[data-testid="histori-terapkan"]').trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.query).toEqual({ status: 'Ditolak', satker: '12' })
    expect(histori.mock.calls.length).toBe(panggilan + 1)
    expect(terakhir()).toMatchObject({ status: 'Ditolak', satker: 12, unit: undefined, page: 1 })
    expect(wrapper.get('[data-testid="histori-chips"]').text()).toContain('Status: Ditolak')
    expect(wrapper.get('[data-testid="histori-chips"]').text()).toContain('Unit / Satker: Pusdatin')

    await wrapper.get('[data-testid="histori-chip-status"] button').trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.query).toEqual({ satker: '12' })
  })

  it('rentang tanggal dari URL diteruskan ke API (menggantikan bulan) dan tampil sebagai chip; Reset mengosongkan', async () => {
    const { wrapper, router } = await pasang('/notifikasi/histori-approval?tgl_mulai=2026-11-01&tgl_akhir=2026-11-30&jenis=biodata')
    expect(terakhir()).toMatchObject({ tgl_mulai: '2026-11-01', tgl_akhir: '2026-11-30', jenis: 'biodata' })
    expect(wrapper.get('[data-testid="histori-chip-tanggal"]').text()).toContain('1 November 2026 s.d. 30 November 2026')

    await wrapper.get('[data-testid="histori-reset"]').trigger('click')
    await flushPromises()
    // Reset mengosongkan saringan panel; kategori tetap.
    expect(router.currentRoute.value.query).toEqual({ jenis: 'biodata' })
  })

  it('rentang tanggal setengah (hanya mulai) → Terapkan nonaktif', async () => {
    const { wrapper } = await pasang('/notifikasi/histori-approval?tgl_mulai=2026-11-01')
    expect(wrapper.get('[data-testid="histori-terapkan"]').attributes('disabled')).toBeDefined()
  })

  it('opsi Unit/Satker kosong (role 2 / admin satker) → kontrol Unit/Satker tidak tampil', async () => {
    histori.mockResolvedValue({ ...respons(), opsi_lingkup: [] })
    const { wrapper } = await pasang()
    expect(wrapper.find('[data-testid="histori-lingkup"]').exists()).toBe(false)
  })
})
