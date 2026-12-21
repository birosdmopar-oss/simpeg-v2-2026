/**
 * CR-350 — Kelola Data V2 lanjutan (Figma `2897:181201`):
 * - popover "Cari riwayat…" (`2908:181335`): daftar jenis tersaring, lencana "Bisa tambah" (can_create), panah + Enter
 *   memilih, pilihan tersimpan di ?tab;
 * - kepala panel bersubjudul "Dipilih: <jenis>" bila ada pilihan;
 * - ⋮ "Lihat detail" (Q-350-1, frame `2996:173598`): dialog baca-saja isian tampil + chip lampiran → dialog Lampiran;
 * - QA Cetak (`3222:16122/16575`): tombol Cetak nonaktif selama cetak diproses; gagal → toast berjudul "Gagal mencetak …".
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../services/pegawai.service', () => ({
  pegawaiService: { detail: vi.fn(), list: vi.fn(), updateBiodata: vi.fn(), koreksiNip: vi.fn(), foto: vi.fn(), pengajuan: vi.fn(), prosesPengajuan: vi.fn(), hapus: vi.fn(), fotoPengajuan: vi.fn(), drh: vi.fn(), dataUmum: vi.fn() },
}))
vi.mock('@/features/master-data/services/master.service', () => ({ masterService: { options: vi.fn().mockResolvedValue([]) } }))
vi.mock('../services/lampiran.service', () => ({ lampiranService: { list: vi.fn().mockResolvedValue([]), upload: vi.fn(), download: vi.fn(), remove: vi.fn() } }))
vi.mock('../services/lkh.service', () => ({
  lkhService: { list: vi.fn().mockResolvedValue({ items: [], meta: { page: 1, per_page: 20, total: 0 } }), opsi: vi.fn().mockResolvedValue(null), pdf: vi.fn(), remove: vi.fn() },
}))
vi.mock('../riwayat/riwayat.service', async (importOriginal) => {
  const actual = await importOriginal<typeof import('../riwayat/riwayat.service')>()
  return { ...actual, riwayatService: { list: vi.fn().mockResolvedValue([]), create: vi.fn(), update: vi.fn(), remove: vi.fn(), process: vi.fn() } }
})

import { Role } from '@/features/auth/types'
import { createShellRouter, loginAs } from '@/shared/layouts/__tests__/shellTestUtils'

import { useToast } from '@/shared/ui'

import { riwayatService } from '../riwayat/riwayat.service'
import { pegawaiService } from '../services/pegawai.service'
import DetailPegawaiPage from '../views/DetailPegawaiPage.vue'

import { descriptor, NIP, pegawaiDetail } from './fixtures'

const detail = vi.mocked(pegawaiService.detail)

const TABS = [
  descriptor('pendidikan', 'Riwayat Pendidikan'),
  descriptor('jabatan', 'Riwayat Jabatan'),
  descriptor('alamat', 'Data Alamat'),
  descriptor('keluarga', 'Riwayat Keluarga', { can_create: false }),
]

async function pasang(path = `/pegawai/${NIP}`) {
  loginAs(Role.SUPER_ADMIN)
  const router = createShellRouter()
  await router.push(path)
  await router.isReady()
  const wrapper = mount(DetailPegawaiPage, { global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  return { wrapper, router }
}


afterEach(() => {
  document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)

beforeEach(() => {
  detail.mockReset()
  detail.mockResolvedValue(pegawaiDetail(TABS))
})

describe('CR-350 — popover Cari riwayat', () => {
  it('menyaring jenis, lencana "Bisa tambah" hanya untuk can_create, panah + Enter memilih dan menyimpan ?tab', async () => {
    const { wrapper, router } = await pasang()
    await wrapper.get('[data-testid="riwayat-cari-buka"]').trigger('click')
    await flushPromises()
    const pop = () => document.body.querySelector<HTMLElement>('[data-testid="riwayat-cari-popover"]')!
    const opsi = () => [...pop().querySelectorAll<HTMLElement>('[role="option"]')]
    expect(opsi().map((o) => o.dataset.opsi)).toEqual(['pendidikan', 'jabatan', 'alamat', 'keluarga'])
    expect(opsi().map((o) => !!o.querySelector('[data-testid="riwayat-bisa-tambah"]'))).toEqual([true, true, true, false])

    const input = pop().querySelector<HTMLInputElement>('[data-testid="riwayat-cari-input"]')!
    input.value = 'riwayat'
    input.dispatchEvent(new Event('input'))
    await flushPromises()
    expect(opsi().map((o) => o.dataset.opsi)).toEqual(['pendidikan', 'jabatan', 'keluarga'])
    expect(input.getAttribute('aria-activedescendant')).toBe('riwayat-opsi-pendidikan')

    pop().dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowDown', bubbles: true }))
    await flushPromises()
    expect(input.getAttribute('aria-activedescendant')).toBe('riwayat-opsi-jabatan')
    pop().dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }))
    await flushPromises()
    expect(router.currentRoute.value.query.tab).toBe('jabatan')
    expect(document.body.querySelector('[data-testid="riwayat-cari-popover"]')).toBeNull()
    expect(wrapper.get('[data-testid="riwayat-panel-jumlah"]').text()).toBe('Dipilih: Riwayat Jabatan')
    expect(wrapper.find('[data-testid="riwayat-terpilih"] [data-testid="riwayat-section-jabatan"]').exists()).toBe(true)
  })

  it('kata cari tanpa hasil → "Menu tidak ditemukan."', async () => {
    const { wrapper } = await pasang()
    await wrapper.get('[data-testid="riwayat-cari-buka"]').trigger('click')
    await flushPromises()
    const input = document.body.querySelector<HTMLInputElement>('[data-testid="riwayat-cari-input"]')!
    input.value = 'zzz'
    input.dispatchEvent(new Event('input'))
    await flushPromises()
    expect(document.body.querySelector('[data-testid="riwayat-cari-popover"]')?.textContent).toContain('Menu tidak ditemukan.')
  })
})

describe('CR-350 — QA Cetak', () => {
  it('selama cetak diproses tombol Cetak nonaktif; gagal → toast berjudul "Gagal mencetak DRH" dengan pesan main', async () => {
    useToast().clear()
    let gagal: (e: unknown) => void = () => undefined
    vi.mocked(pegawaiService.drh).mockReturnValue(new Promise((_, rej) => (gagal = rej)))
    const { wrapper } = await pasang()
    await wrapper.get('[data-testid="btn-cetak"]').trigger('click')
    await flushPromises()
    document.body.querySelector<HTMLElement>('[data-action="cetak-drh"]')?.click()
    await flushPromises()
    expect(wrapper.get('[data-testid="btn-cetak"]').attributes('disabled')).toBeDefined()
    gagal(new Error('x'))
    await flushPromises()
    expect(wrapper.get('[data-testid="btn-cetak"]').attributes('disabled')).toBeUndefined()
    const t = useToast().items.value.at(-1)!
    expect(t.type).toBe('error')
    expect(t.title).toBe('Gagal mencetak DRH')
    expect(t.message).toContain('Gagal mencetak DRH:')
  })
})

describe('CR-350 — Lihat detail riwayat', () => {
  it('⋮ "Lihat detail" sesudah Edit → dialog baca-saja (isian tampil, rujukan pakai nama baris, tanggal terformat); chip lampiran membuka dialog Lampiran', async () => {
    vi.mocked(riwayatService.list).mockImplementation((_nip, jenis) =>
      Promise.resolve(
        jenis === 'pendidikan'
          ? [{
              id_riwayat_pendidikan: 7, id_jenjang_pendidikan: '6', jenjang_pendidikan: 'S1', id_bidang_pendidikan: '5', bidang_pendidikan: 'Teknik',
              id_jurusan_pendidikan: '9', jurusan_pendidikan: 'Ilmu Komputer', institusi_pendidikan: 'Universitas Contoh', no_ijazah: 'IJZ-1',
              tgl_lulus: '2012-08-15', ipk: '3.52', keterangan: null, status: 1,
            }]
          : [],
      ) as never,
    )
    const { wrapper } = await pasang(`/pegawai/${NIP}?tab=pendidikan`)
    await wrapper.get('[data-testid="riwayat-terpilih"] [data-testid="riwayat-actions-7"]').trigger('click')
    await flushPromises()
    const aksi = [...document.body.querySelectorAll<HTMLElement>('[data-action]')].map((e) => e.dataset.action)
    expect(aksi.indexOf('detail')).toBe(aksi.indexOf('edit') + 1)
    document.body.querySelector<HTMLElement>('[data-action="detail"]')!.click()
    await flushPromises()

    const dialog = document.body.querySelector<HTMLElement>('[data-testid="riwayat-detail-pendidikan"]')!
    expect(dialog.textContent).toContain('Detail Riwayat Pendidikan')
    const isian = Object.fromEntries(
      [...dialog.querySelectorAll<HTMLElement>('[data-isian]')].map((e) => [e.dataset.isian, e.querySelector('dd')?.textContent?.trim()]),
    )
    expect(isian.id_jenjang_pendidikan).toBe('S1')
    expect(isian.id_jurusan_pendidikan).toBe('Ilmu Komputer')
    expect(isian.tgl_lulus).toBe('15 Agustus 2012')
    expect(isian.keterangan).toBe('—')
    expect('nem' in isian).toBe(false)
    expect(dialog.querySelector('input, textarea, select')).toBeNull()

    const chip = [...dialog.querySelectorAll<HTMLElement>('[data-lampiran]')]
    expect(chip.map((c) => c.textContent?.trim())).toEqual(['Ijazah', 'SK Pencantuman Gelar', 'Transkrip Nilai'])
    chip[0].click()
    await flushPromises()
    expect(document.body.querySelector('[data-testid="riwayat-detail-pendidikan"]')).toBeNull()
    expect(document.body.querySelector('[data-testid="riwayat-lampiran-dialog"]')).not.toBeNull()
  })
})
