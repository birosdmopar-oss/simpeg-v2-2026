/**
 * HistoriApprovalTab V5 (CR-232, Figma Flow 14): isi (badge ber-titik, header sticky di area `table-fill`), kosong =
 * `UiStateMessage no-data`, galat = `error` + "Muat Ulang", jaringan terputus = `offline` + "Coba Lagi" (memuat ulang).
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../services/notifikasi.service', () => ({ notifikasiService: { historiApproval: vi.fn() } }))

import { createShellRouter } from '@/shared/layouts/__tests__/shellTestUtils'

import HistoriApprovalTab from '../components/HistoriApprovalTab.vue'
import { notifikasiService } from '../services/notifikasi.service'

const histori = vi.mocked(notifikasiService.historiApproval)

const ITEM = { id: 'alamat:5', sumber: 'alamat', judul: 'Riwayat Alamat', nama: 'Budi', nip: '198001012005011001', status_label: 'Disetujui', url_fe: '/pegawai/1', waktu: '2026-11-02T09:00:00Z' }
const dasar = { bulan: '2026-11', pilihan_bulan: ['2026-11'], total: 1, page: 1, per_page: 20, jumlah_per_jenis: {}, opsi_jenis: [], opsi_lingkup: [] }

enableAutoUnmount(afterEach)
beforeEach(() => histori.mockReset())

async function pasang() {
  const router = createShellRouter()
  await router.push('/')
  const wrapper = mount(HistoriApprovalTab, { global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  return wrapper
}

const galatApi = (message: string, status: number | null) => ({ status, message, errors: null, isNetworkError: status === null, original: new Error(message) })

describe('HistoriApprovalTab V5', () => {
  it('isi: tabel di area table-fill, header abu, badge status ber-titik, label tetap main', async () => {
    histori.mockResolvedValue({ ...dasar, items: [ITEM as never] })
    const wrapper = await pasang()

    expect(wrapper.find('.table-fill [data-testid="histori-table"]').exists()).toBe(true)
    expect(wrapper.findAll('thead th')[0].classes()).toContain('bg-slate-50')
    expect(wrapper.findAll('thead th').map((th) => th.text())).toEqual(['Waktu', 'Jenis', 'Pegawai', 'Status', 'Approver', 'Alasan', 'Aksi'])
    const badge = wrapper.get('[data-testid="histori-row-alamat:5"] td:nth-child(4) span')
    expect(badge.text()).toBe('Disetujui')
    expect(badge.find('span.rounded-full[aria-hidden="true"]').exists()).toBe(true)
    expect(wrapper.find('[data-state="no-data"]').exists()).toBe(false)
  })

  it('kosong → UiStateMessage no-data dengan teks main', async () => {
    histori.mockResolvedValue({ ...dasar, items: [], total: 0 })
    const wrapper = await pasang()

    const kosong = wrapper.get('[data-testid="histori-empty"] [data-ui="state-message"]')
    expect(kosong.attributes('data-state')).toBe('no-data')
    expect(kosong.text()).toContain('Belum ada data yang Anda proses pada bulan ini.')
  })

  it('galat server → state error + "Muat Ulang" memuat ulang', async () => {
    histori.mockRejectedValueOnce(galatApi('Server sibuk.', 500)).mockResolvedValueOnce({ ...dasar, items: [ITEM as never] })
    const wrapper = await pasang()

    const galat = wrapper.get('[data-testid="histori-galat"]')
    expect(galat.attributes('data-state')).toBe('error')
    expect(galat.get('[role="alert"]').text()).toContain('Server sibuk.')
    expect(wrapper.find('[data-testid="histori-table"]').exists()).toBe(false)
    const tombol = wrapper.get('[data-testid="histori-muat-ulang"]')
    expect(tombol.text()).toBe('Muat Ulang')

    await tombol.trigger('click')
    await flushPromises()
    expect(histori).toHaveBeenCalledTimes(2)
    expect(wrapper.find('[data-testid="histori-galat"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="histori-row-alamat:5"]').exists()).toBe(true)
  })

  it('jaringan terputus (status null) → state offline + "Coba Lagi" memuat ulang', async () => {
    histori.mockRejectedValueOnce(galatApi('Network Error', null)).mockResolvedValueOnce({ ...dasar, items: [ITEM as never] })
    const wrapper = await pasang()

    expect(wrapper.get('[data-testid="histori-galat"]').attributes('data-state')).toBe('offline')
    const tombol = wrapper.get('[data-testid="histori-muat-ulang"]')
    expect(tombol.text()).toBe('Coba Lagi')

    await tombol.trigger('click')
    await flushPromises()
    expect(histori).toHaveBeenCalledTimes(2)
    expect(wrapper.find('[data-testid="histori-galat"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="histori-row-alamat:5"]').exists()).toBe(true)
  })
})
