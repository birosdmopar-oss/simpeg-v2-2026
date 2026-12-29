/**
 * HistoriApprovalTab (CR-241, P-6): kolom Approver dan Alasan; satu ikon per baris — "Lihat detail" bila server mengirim
 * `url_detail_fe`, selain itu "Buka" (halaman sumber); tautan tak aman tidak dinavigasi.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../services/notifikasi.service', () => ({ notifikasiService: { historiApproval: vi.fn() } }))

import { createShellRouter } from '@/shared/layouts/__tests__/shellTestUtils'

import HistoriApprovalTab from '../components/HistoriApprovalTab.vue'
import { notifikasiService } from '../services/notifikasi.service'
import type { ItemApproval } from '../types'

const histori = vi.mocked(notifikasiService.historiApproval)
const item = (o: Partial<ItemApproval>): ItemApproval => ({
  id: 'pendidikan:5', sumber: 'pendidikan', judul: 'Riwayat Pendidikan', keterangan: '', status_label: 'Ditolak', nip: '198001012005011001', nama: 'Budi',
  url_fe: '/pegawai/198001012005011001?tab=pendidikan', waktu: '2026-11-02T09:00:00Z', jenis: 'pendidikan', id_baris: 5, approver: { nama: 'Dra. Admin' },
  reason_note: 'Ijazah buram', url_detail_fe: '/notifikasi/histori-approval/pendidikan/5', ...o,
})
const dasar = { bulan: '2026-11', pilihan_bulan: ['2026-11'], page: 1, per_page: 20, jumlah_per_jenis: {}, opsi_jenis: [], opsi_lingkup: [] }

enableAutoUnmount(afterEach)
beforeEach(() => histori.mockReset())

async function pasang(items: ItemApproval[]) {
  histori.mockResolvedValue({ ...dasar, items, total: items.length })
  const router = createShellRouter()
  await router.push('/')
  const wrapper = mount(HistoriApprovalTab, { global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  return { wrapper, router }
}

describe('HistoriApprovalTab CR-241', () => {
  it('kolom Approver dan Alasan menampilkan data server; kosong → "—"', async () => {
    const { wrapper } = await pasang([item({}), item({ id: 'alamat:6', sumber: 'alamat', approver: null, reason_note: null, url_detail_fe: null })])
    expect(wrapper.get('[data-testid="histori-approver-pendidikan-5"]').text()).toBe('Dra. Admin')
    expect(wrapper.get('[data-testid="histori-alasan-pendidikan-5"]').text()).toBe('Ijazah buram')
    expect(wrapper.get('[data-testid="histori-approver-alamat-6"]').text()).toBe('—')
    expect(wrapper.get('[data-testid="histori-alasan-alamat-6"]').text()).toBe('—')
  })

  it('url_detail_fe ada → satu ikon "Lihat detail" menuju Detail History; tanpa ikon "Buka"', async () => {
    const { wrapper, router } = await pasang([item({})])
    const tombol = wrapper.get('[data-testid="histori-detail-pendidikan-5"]')
    expect(tombol.attributes('aria-label')).toBe('Lihat detail Riwayat Pendidikan Budi')
    expect(wrapper.find('[data-testid="histori-buka-pendidikan-5"]').exists()).toBe(false)
    await tombol.trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.fullPath).toBe('/notifikasi/histori-approval/pendidikan/5')
  })

  it('tanpa url_detail_fe → satu ikon "Buka" ke halaman sumber', async () => {
    const { wrapper, router } = await pasang([item({ url_detail_fe: null })])
    expect(wrapper.find('[data-testid="histori-detail-pendidikan-5"]').exists()).toBe(false)
    await wrapper.get('[data-testid="histori-buka-pendidikan-5"]').trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.fullPath).toBe('/pegawai/198001012005011001?tab=pendidikan')
  })

  it('url_detail_fe tak aman (URL absolut) diabaikan → jatuh ke "Buka"', async () => {
    const { wrapper } = await pasang([item({ url_detail_fe: 'https://jahat.example/x' })])
    expect(wrapper.find('[data-testid="histori-detail-pendidikan-5"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="histori-buka-pendidikan-5"]').exists()).toBe(true)
  })
})

describe('HistoriApprovalTab — kosong tidak tampil sebelum data dimuat (CR-267)', () => {
  async function mountTanpaTunggu() {
    const router = createShellRouter()
    await router.push('/')
    return mount(HistoriApprovalTab, { global: { plugins: [router] }, attachTo: document.body })
  }

  it('daftar tertunda: bukan teks kosong; sesudah respons kosong: teks kosong tampil', async () => {
    let selesai!: (v: Awaited<ReturnType<typeof histori>>) => void
    histori.mockReturnValue(new Promise((r) => (selesai = r)))
    const w = await mountTanpaTunggu()
    expect(w.find('[data-testid="histori-empty"]').exists()).toBe(false)
    await flushPromises()
    expect(w.find('[data-testid="histori-empty"]').exists()).toBe(false)

    selesai({ ...dasar, items: [], total: 0 })
    await flushPromises()
    expect(w.find('[data-testid="histori-empty"]').exists()).toBe(true)
  })

  it('galat muat: hanya galat, tanpa teks kosong', async () => {
    histori.mockResolvedValue({ ...dasar, items: [], total: 0 }).mockRejectedValueOnce({ status: 500, message: 'Server sibuk.', errors: null, isNetworkError: false, original: new Error('Server sibuk.') })
    const w = await mountTanpaTunggu()
    await flushPromises()
    expect(w.find('[data-testid="histori-galat"]').exists()).toBe(true)
    expect(w.find('[data-testid="histori-empty"]').exists()).toBe(false)
  })
})
