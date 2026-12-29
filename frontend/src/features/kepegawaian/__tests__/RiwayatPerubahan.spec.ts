/**
 * CR-243 — tab "Riwayat Perubahan" di Detail Pegawai (tampil hanya dari penanda server `aksi.lihat_riwayat_perubahan`),
 * isi umpan (Waktu · Perubahan · Oleh, Figma B15-4), keadaan kosong/galat, paginasi, dan `?edit=data-umum` (K-3).
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../services/pegawai.service', () => ({
  pegawaiService: { detail: vi.fn(), riwayatPerubahan: vi.fn(), list: vi.fn(), updateBiodata: vi.fn(), koreksiNip: vi.fn(), foto: vi.fn(), pengajuan: vi.fn(), prosesPengajuan: vi.fn(), hapus: vi.fn(), fotoPengajuan: vi.fn(), drh: vi.fn() },
}))
vi.mock('@/features/master-data/services/master.service', () => ({ masterService: { options: vi.fn().mockResolvedValue([]) } }))

import { Role } from '@/features/auth/types'
import { createShellRouter, loginAs } from '@/shared/layouts/__tests__/shellTestUtils'

import RiwayatPerubahanTab from '../components/RiwayatPerubahanTab.vue'
import { pegawaiService } from '../services/pegawai.service'
import type { RiwayatPerubahanItem, RiwayatPerubahanResponse } from '../types'
import DetailPegawaiPage from '../views/DetailPegawaiPage.vue'

import { apiError, NIP, pegawaiDetail } from './fixtures'

const detail = vi.mocked(pegawaiService.detail)
const riwayat = vi.mocked(pegawaiService.riwayatPerubahan)

const AKSI = { ubah_biodata: true, ubah_langsung: true, koreksi_nip: true, proses_biodata: false }

const entri = (id: number, extra: Partial<RiwayatPerubahanItem> = {}): RiwayatPerubahanItem => ({
  id,
  waktu: '2026-11-30 04:02:00',
  sumber: 'langsung',
  id_pengajuan: null,
  pelaku: { nama: 'Admin Contoh', peran: 'Super Admin' },
  perubahan: [{ kolom: 'agama', label: 'Agama', lama: 'Contoh A', baru: 'Contoh B', disamarkan: false }],
  ...extra,
})

const respons = (items: RiwayatPerubahanItem[], total = items.length, page = 1): RiwayatPerubahanResponse => ({ items, total, page, per_page: 20, terpotong: false })

async function mountDetail(path: string) {
  loginAs(Role.SUPER_ADMIN)
  const router = createShellRouter()
  await router.push(path)
  await router.isReady()
  const wrapper = mount(DetailPegawaiPage, { global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  return { wrapper, router }
}

const menuTab = () => [...document.body.querySelectorAll<HTMLElement>('[role="tab"], [role="option"]')].map((e) => e.textContent?.trim())

afterEach(() => {
  document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)

beforeEach(() => {
  detail.mockReset()
  riwayat.mockReset()
  riwayat.mockResolvedValue(respons([]))
})

describe('Detail Pegawai — tab Riwayat Perubahan (CR-243)', () => {
  it('tab tampil hanya bila server mengirim aksi.lihat_riwayat_perubahan', async () => {
    detail.mockResolvedValue(pegawaiDetail([], {}, { aksi: { ...AKSI, lihat_riwayat_perubahan: false } }))
    const pertama = await mountDetail(`/pegawai/${NIP}`)
    expect(menuTab()).not.toContain('Riwayat Perubahan')
    pertama.wrapper.unmount()

    detail.mockResolvedValue(pegawaiDetail([], {}, { aksi: { ...AKSI, lihat_riwayat_perubahan: true } }))
    const { wrapper } = await mountDetail(`/pegawai/${NIP}?tab=riwayat-perubahan`)
    expect(menuTab()).toContain('Riwayat Perubahan')
    expect(wrapper.find('[data-testid="riwayat-perubahan"]').exists()).toBe(true)
    expect(riwayat).toHaveBeenCalledWith(NIP, 1, 20)
  })

  it('?tab=riwayat-perubahan tanpa penanda server kembali ke Data Umum dan tidak memanggil endpoint', async () => {
    detail.mockResolvedValue(pegawaiDetail([], {}, { aksi: AKSI }))
    const { wrapper } = await mountDetail(`/pegawai/${NIP}?tab=riwayat-perubahan`)
    expect(wrapper.find('[data-testid="riwayat-perubahan"]').exists()).toBe(false)
    expect(riwayat).not.toHaveBeenCalled()
  })
})

describe('Detail Pegawai — ?edit=data-umum (CR-243 K-3)', () => {
  it('membuka form Data Umum bila aksi.ubah_biodata, lalu membuang query edit', async () => {
    detail.mockResolvedValue(pegawaiDetail([], {}, { aksi: AKSI }))
    const { wrapper, router } = await mountDetail(`/pegawai/${NIP}?edit=data-umum`)
    expect(wrapper.find('[data-testid="data-umum-form"]').exists()).toBe(true)
    await vi.waitFor(() => expect(router.currentRoute.value.query.edit).toBeUndefined())
  })

  it('diabaikan bila aksi.ubah_biodata false; query tetap dibuang', async () => {
    detail.mockResolvedValue(pegawaiDetail([], {}, { aksi: { ...AKSI, ubah_biodata: false } }))
    const { wrapper, router } = await mountDetail(`/pegawai/${NIP}?edit=data-umum`)
    expect(wrapper.find('[data-testid="data-umum-form"]').exists()).toBe(false)
    await vi.waitFor(() => expect(router.currentRoute.value.query.edit).toBeUndefined())
  })

  it('nilai edit lain tidak membuka form', async () => {
    detail.mockResolvedValue(pegawaiDetail([], {}, { aksi: AKSI }))
    const { wrapper, router } = await mountDetail(`/pegawai/${NIP}?edit=1`)
    expect(wrapper.find('[data-testid="data-umum-form"]').exists()).toBe(false)
    await vi.waitFor(() => expect(router.currentRoute.value.query.edit).toBeUndefined())
  })
})

describe('RiwayatPerubahanTab', () => {
  const mountTab = async () => {
    const wrapper = mount(RiwayatPerubahanTab, { props: { nip: NIP }, attachTo: document.body })
    await flushPromises()
    return wrapper
  }

  it('Waktu · Perubahan · Oleh: chip langsung, via pengajuan #id, hanya tanda, NIP dikoreksi, Sistem', async () => {
    riwayat.mockResolvedValue(
      respons([
        entri(5),
        entri(4, {
          sumber: 'approval',
          id_pengajuan: 356,
          pelaku: { nama: 'Admin Satker Contoh', peran: 'Admin Satker' },
          perubahan: [
            { kolom: 'nik', label: 'NIK', lama: null, baru: null, disamarkan: true },
            { kolom: 'no_hp', label: 'No. HP', lama: '0812****00', baru: '0813****11', disamarkan: true },
            { kolom: 'glr_akhir', label: 'Gelar Belakang', lama: null, baru: 'S.Kom.', disamarkan: false },
          ],
        }),
        entri(3, { sumber: 'koreksi_nip', perubahan: [{ kolom: 'nip', label: 'NIP', lama: null, baru: null, disamarkan: true }] }),
        entri(2, { sumber: 'lain', pelaku: { nama: 'Sistem', peran: null } }),
      ]),
    )
    const w = await mountTab()

    expect(w.findAll('th').map((t) => t.text())).toEqual(['Waktu', 'Perubahan', 'Oleh'])
    const baris = (id: number) => w.get(`[data-testid="riwayat-perubahan-${id}"]`)

    expect(baris(5).text()).toContain('Agama: Contoh A → Contoh B')
    expect(baris(5).get('[data-kolom="oleh"]').text()).toBe('Diubah langsung oleh Super Admin')
    // CR-395 (K-31): label tidak melewati tepi kartu di HP.
    expect(baris(5).get('[data-kolom="oleh"]').classes()).toContain('max-sm:flex')

    expect(baris(4).findAll('li').map((l) => l.text())).toEqual(['NIK diubah', 'No. HP: 0812****00 → 0813****11', 'Gelar Belakang: — → S.Kom.'])
    // Putusan Horii R1: kolom Oleh = peran saja (nama pelaku tidak tampil).
    expect(baris(4).get('[data-kolom="oleh"]').text()).toBe('Admin Satker · via pengajuan #356')
    expect(w.text()).not.toContain('Admin Satker Contoh')
    expect(w.text()).not.toContain('Admin Contoh')
    expect(baris(3).get('[data-kolom="oleh"]').text()).toBe('Super Admin')

    expect(baris(3).get('li').text()).toBe('NIP dikoreksi')
    expect(baris(2).get('[data-kolom="oleh"]').text()).toBe('Sistem')
    // Stempel UTC tampil dalam format tanggal lokal, bukan teks mentah.
    expect(baris(5).text()).not.toContain('2026-11-30 04:02:00')
  })

  it('kosong → "Belum ada riwayat perubahan." (K-11)', async () => {
    const w = await mountTab()
    expect(w.get('[data-testid="riwayat-perubahan-kosong"]').text()).toContain('Belum ada riwayat perubahan.')
  })

  it('galat → pesan + Muat Ulang memanggil ulang', async () => {
    riwayat.mockRejectedValueOnce(apiError(500))
    const w = await mountTab()
    expect(w.get('[data-testid="riwayat-perubahan-galat"]').text()).toContain('Muat Ulang')
    expect(w.find('[data-testid="riwayat-perubahan-table"]').exists()).toBe(false)
    riwayat.mockResolvedValueOnce(respons([entri(1)]))
    await w.get('[data-testid="riwayat-perubahan-muat-ulang"]').trigger('click')
    await flushPromises()
    expect(riwayat).toHaveBeenCalledTimes(2)
    expect(w.find('[data-testid="riwayat-perubahan-1"]').exists()).toBe(true)
  })

  it('paginasi hanya bila total > 20; pindah halaman memanggil page 2', async () => {
    riwayat.mockResolvedValue(respons([entri(1)], 25))
    const w = await mountTab()
    const ke2 = w.findAll('button').find((b) => b.text() === '2')
    expect(ke2).toBeDefined()
    await ke2!.trigger('click')
    await flushPromises()
    expect(riwayat).toHaveBeenLastCalledWith(NIP, 2, 20)
  })
})
