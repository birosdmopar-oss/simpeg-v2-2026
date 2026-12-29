/**
 * VerifikasiLkhPage (B-12b, MAKE-013): tab LKH Saya (Tambah dengan baris kegiatan, ⋮ Edit → Unduh PDF → Hapus) dan
 * Verifikasi Bawahan (antrean atasan, ⋮ Verifikasi → proses revisi wajib catatan).
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../services/lkh.service', () => ({
  lkhService: { list: vi.fn(), verifikasi: vi.fn(), opsi: vi.fn(), detail: vi.fn(), create: vi.fn(), update: vi.fn(), remove: vi.fn(), process: vi.fn(), pdf: vi.fn(), rekap: vi.fn(), rekapBawahan: vi.fn() },
}))

import { rowMenuActions, selectRowAction } from '@/shared/components/__tests__/rowActionsMenu.helpers'
import { clickIconAction } from '@/shared/components/__tests__/iconActions.helpers'
import { Role } from '@/features/auth/types'
import { createShellRouter, loginAs } from '@/shared/layouts/__tests__/shellTestUtils'

import { lkhService } from '../services/lkh.service'
import type { LkhItem } from '../types'
import VerifikasiLkhPage from '../views/VerifikasiLkhPage.vue'
import { UiPagination, UiSelect, useToast } from '@/shared/ui'

const svc = vi.mocked(lkhService)
const q = <T extends Element = HTMLElement>(sel: string) => document.body.querySelector<T>(sel)

const baris = (id: number, extra: Partial<LkhItem> = {}): LkhItem => ({
  id,
  nip: '198001012005011001',
  nama: 'Budi',
  unit: 'Unit',
  satker: 'Satker',
  tgl_laporan: '2026-10-12',
  nip_atasan: '197001012000011001',
  nama_atasan: 'Atasan',
  status: 0,
  catatan: null,
  jumlah: 2,
  aksi: { ubah: true, hapus: true, proses: false },
  ...extra,
})

async function mountPage(query = '', role: number = Role.PTT) {
  loginAs(role as never)
  const router = createShellRouter()
  router.addRoute({ path: '/lkh/verifikasi', name: 'lkh-verifikasi', component: VerifikasiLkhPage })
  await router.push(`/lkh/verifikasi${query}`)
  await router.isReady()
  const wrapper = mount(VerifikasiLkhPage, { global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  return wrapper
}

function isi(el: Element | null, nilai: string): void {
  if (!el) throw new Error('isian tidak ada')
  ;(el as HTMLInputElement).value = nilai
  el.dispatchEvent(new Event('input'))
}

afterEach(() => {
  document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)

beforeEach(() => {
  useToast().clear()
  for (const fn of Object.values(svc)) fn.mockReset()
  svc.opsi.mockResolvedValue({ nip: '198001012005011001', tanggal_minimal: '2026-10-08', tanggal_maksimal: '2026-10-13', atasan: { nip: '1970', nama: 'Atasan' }, punya_jabatan: true })
  svc.list.mockResolvedValue({ items: [baris(1), baris(2, { status: 1, aksi: { ubah: false, hapus: false, proses: false } })], meta: { page: 1, per_page: 20, total: 2 } })
  svc.verifikasi.mockResolvedValue({ items: [baris(5, { aksi: { ubah: false, hapus: false, proses: true } })], meta: { page: 1, per_page: 20, total: 1 } })
})

describe('VerifikasiLkhPage', () => {
  it('LKH Saya: ⋮ sesuai aksi server; Tambah mengirim tanggal + baris kegiatan', async () => {
    svc.create.mockResolvedValue(baris(3))
    const w = await mountPage()

    expect((await rowMenuActions(w, 'lkh-actions-1')).map((a) => a.key)).toEqual(['edit', 'hapus'])
    expect((await rowMenuActions(w, 'lkh-actions-2')).map((a) => a.key)).toEqual(['pdf'])

    await w.get('[data-testid="lkh-tambah"]').trigger('click')
    await flushPromises()
    const b = q('[data-testid="lkh-baris-0"]')
    isi(b?.querySelector('[data-field="kegiatan"] textarea') ?? null, 'Menyusun laporan')
    isi(b?.querySelector('[data-field="output"] textarea') ?? null, 'Draf')
    isi(b?.querySelector('[data-field="jumlah_diselesaikan"] input') ?? null, '1')
    isi(b?.querySelector('[data-field="jam_mulai"] input') ?? null, '08:00')
    isi(b?.querySelector('[data-field="jam_selesai"] input') ?? null, '09:00')
    q('[data-testid="lkh-form"]')?.dispatchEvent(new Event('submit'))
    await flushPromises()

    expect(svc.create).toHaveBeenCalledWith({
      tgl_laporan: '2026-10-13',
      nip: '198001012005011001',
      kegiatan: [{ kegiatan: 'Menyusun laporan', output: 'Draf', jumlah_diselesaikan: '1', jam_mulai: '08:00', jam_selesai: '09:00' }],
    })
    expect(useToast().items.value.map((t) => t.message).join(' | ')).toContain('disimpan')
    expect(w.find('[data-testid="lkh-notice"]').exists()).toBe(false)
    expect(q('[data-testid="lkh-nip-atasan"]')).toBeNull()
  })

  it('Super Admin: NIP atasan opsional ikut dikirim; Edit memuat detail kegiatan', async () => {
    svc.create.mockResolvedValue(baris(3))
    svc.update.mockResolvedValue(baris(1))
    svc.detail.mockResolvedValue({ ...baris(1), kegiatan: [{ kegiatan: 'Rapat', output: 'Notula', jumlah_diselesaikan: '1', jam_mulai: '08:00', jam_selesai: '09:00' }] } as never)
    const w = await mountPage('', Role.SUPER_ADMIN)

    await selectRowAction(w, 'lkh-actions-1', 'edit')
    await flushPromises()
    expect(svc.detail).toHaveBeenCalledWith(1)
    expect(q<HTMLTextAreaElement>('[data-testid="lkh-baris-0"] [data-field="kegiatan"] textarea')?.value).toBe('Rapat')
    isi(q('[data-testid="lkh-nip-atasan"] input'), '197501012000011001')
    q('[data-testid="lkh-form"]')?.dispatchEvent(new Event('submit'))
    await flushPromises()

    expect(svc.update).toHaveBeenCalledWith(1, {
      tgl_laporan: '2026-10-12',
      kegiatan: [{ kegiatan: 'Rapat', output: 'Notula', jumlah_diselesaikan: '1', jam_mulai: '08:00', jam_selesai: '09:00' }],
      nip_atasan: '197501012000011001',
    })
  })

  it('Unduh PDF (hanya Disetujui) → nama berkas dari server', async () => {
    svc.pdf.mockResolvedValue({ blob: new Blob(['%PDF'], { type: 'application/pdf' }), nama: 'lkh_198001012005011001_20261012.pdf' })
    Object.assign(URL, { createObjectURL: vi.fn(() => 'blob:lkh'), revokeObjectURL: vi.fn() })
    const nama: string[] = []
    const klik = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(function (this: HTMLAnchorElement) {
      nama.push(this.download)
    })
    const w = await mountPage()

    await selectRowAction(w, 'lkh-actions-2', 'pdf')
    await flushPromises()

    expect(svc.pdf).toHaveBeenCalledWith(2)
    expect(nama).toEqual(['lkh_198001012005011001_20261012.pdf'])
    klik.mockRestore()
  })

  it('Verifikasi Bawahan: antrean atasan; revisi tanpa catatan ditolak di form, lalu terkirim', async () => {
    svc.process.mockResolvedValue(baris(5, { status: 3 }))
    const w = await mountPage('?tab=verifikasi')

    expect(svc.verifikasi).toHaveBeenCalledWith({ page: 1, per_page: 20, status: '0' })
    expect((await rowMenuActions(w, 'lkh-actions-5')).map((a) => a.key)).toEqual(['verifikasi'])

    await selectRowAction(w, 'lkh-actions-5', 'verifikasi')
    await flushPromises()
    const revisi = [...document.body.querySelectorAll<HTMLInputElement>('input[type="radio"]')].find((r) => r.value === 'revisi')
    revisi?.click()
    revisi?.dispatchEvent(new Event('change'))
    await flushPromises()
    q<HTMLButtonElement>('[data-testid="lkh-proses-kirim"]')?.click()
    await flushPromises()
    expect(q('[data-testid="lkh-proses-error"]')?.textContent).toContain('Catatan wajib')
    // CR-049 D-F11: galat di bawah textarea, bukan banner; textarea aria-invalid + aria-describedby.
    expect(q('[data-testid="lkh-catatan"]')?.getAttribute('aria-invalid')).toBe('true')
    expect(q('[data-testid="lkh-proses-error"]')?.getAttribute('role')).toBe('alert')
    expect(q('[data-testid="lkh-catatan"]')?.getAttribute('aria-describedby')).toBe('lkh-catatan-galat')
    expect(q('[data-testid="lkh-proses-galat-umum"]')).toBeNull()
    expect(svc.process).not.toHaveBeenCalled()

    isi(q('[data-testid="lkh-catatan"]'), 'Rinci output')
    q<HTMLButtonElement>('[data-testid="lkh-proses-kirim"]')?.click()
    await flushPromises()
    expect(svc.process).toHaveBeenCalledWith(5, 'revisi', 'Rinci output')
  })

  it('Rekap Bawahan (MAKE-014): bulan bawaan dari server, jumlah per status, ⋮ Lihat LKH → daftar bawahan', async () => {
    svc.rekap.mockResolvedValue({
      bulan: '2026-10', ds: '2026-10-01', de: '2026-10-13',
      items: [{ nip: '199001012015011001', nama: 'Ani', jabatan: 'Analis', satker: 'Satker', menunggu: 1, disetujui: 2, ditolak: 0, revisi: 1, total: 4 }],
    })
    svc.rekapBawahan.mockResolvedValue({ bulan: '2026-10', pegawai: { nip: '199001012015011001', nama: 'Ani', jabatan: 'Analis', satker: 'Satker' }, items: [baris(9, { status: 1 })] })
    const w = await mountPage('?tab=rekap')

    expect(svc.rekap).toHaveBeenCalledTimes(1)
    expect(svc.list).not.toHaveBeenCalled()
    expect(w.get('[data-testid="lkh-rekap-row-199001012015011001"]').text()).toContain('Ani')
    expect(q<HTMLInputElement>('[data-testid="lkh-rekap-bulan"] input')?.value).toBe('10/2026')

    expect(w.get('[data-testid="lkh-rekap-lihat-199001012015011001"]').attributes('aria-label')).toBe('Lihat LKH Ani')
    await clickIconAction(w, 'lkh-rekap-lihat-199001012015011001')
    await flushPromises()
    expect(svc.rekapBawahan).toHaveBeenCalledWith('199001012015011001', '2026-10')
    expect(w.get('[data-testid="lkh-rekap-detail"]').text()).toContain('Disetujui')

    await w.get('[data-testid="lkh-rekap-bulan"] input').setValue('2026-09')
    await flushPromises()
    expect(svc.rekap).toHaveBeenLastCalledWith('2026-09')
  })
})

describe('VerifikasiLkhPage — galat muat (CR-267 4D)', () => {
  it('galat muat: hanya pesan galat, tanpa teks kosong', async () => {
    svc.opsi.mockResolvedValue(null as never)
    svc.list.mockRejectedValue(new Error('x'))
    svc.verifikasi.mockRejectedValue(new Error('x'))
    const wrapper = await mountPage()
    expect(wrapper.find('[data-testid="lkh-notice"]').exists()).toBe(true)
    expect(wrapper.find('[data-testid="lkh-empty"]').exists()).toBe(false)
  })
})

describe('VerifikasiLkhPage — CR-324 (N4)', () => {
  it('ganti tab dari halaman 2 → satu request halaman 1 (dulu dua)', async () => {
    svc.opsi.mockResolvedValue(null as never)
    svc.list.mockResolvedValue({ items: [baris(1)], meta: { total: 60, page: 1, per_page: 20 } } as never)
    svc.verifikasi.mockResolvedValue({ items: [baris(2)], meta: { total: 60, page: 1, per_page: 20 } } as never)
    const wrapper = await mountPage('?tab=verifikasi', Role.SUPER_ADMIN)
    wrapper.findComponent(UiPagination).vm.$emit('update:page', 2)
    await flushPromises()
    expect(svc.verifikasi).toHaveBeenLastCalledWith(expect.objectContaining({ page: 2 }))

    svc.list.mockClear()
    svc.verifikasi.mockClear()
    await wrapper.vm.$router.replace({ query: { tab: 'saya' } })
    await flushPromises()
    expect(svc.verifikasi).not.toHaveBeenCalled()
    expect(svc.list.mock.calls).toEqual([[expect.objectContaining({ page: 1 })]])
  })
})

describe('VerifikasiLkhPage — CR-363', () => {
  const respons = (items: LkhItem[], total: number) => ({ items, meta: { page: 1, per_page: 20, total } })

  it('ganti Status dari halaman 2 → satu request halaman 1', async () => {
    svc.verifikasi.mockResolvedValue(respons([baris(2)], 60))
    const w = await mountPage('?tab=verifikasi')
    w.findComponent(UiPagination).vm.$emit('update:page', 2)
    await flushPromises()
    svc.verifikasi.mockClear()
    w.findComponent(UiSelect).vm.$emit('update:modelValue', '1')
    await flushPromises()
    expect(svc.verifikasi.mock.calls).toEqual([[expect.objectContaining({ page: 1 })]])
  })

  it('halaman terakhir habis setelah diproses → mundur ke halaman yang masih berisi', async () => {
    svc.verifikasi.mockImplementation((async (p: { page: number }) => respons(p.page === 2 ? [] : [baris(1)], p.page === 2 ? 20 : 21)) as never)
    const w = await mountPage('?tab=verifikasi')
    w.findComponent(UiPagination).vm.$emit('update:page', 2)
    await flushPromises()
    expect(svc.verifikasi.mock.calls.map(([p]) => (p as { page: number }).page)).toEqual([1, 2, 1])
    expect(q('[data-testid="lkh-row-1"]')).not.toBeNull()
  })

  it('pesan galat hilang setelah muat berhasil', async () => {
    svc.verifikasi.mockRejectedValueOnce({ status: 500, message: 'x', errors: null, isNetworkError: false })
    const w = await mountPage('?tab=verifikasi')
    expect(q('[data-testid="lkh-notice"]')).not.toBeNull()
    w.findComponent(UiSelect).vm.$emit('update:modelValue', '1')
    await flushPromises()
    expect(q('[data-testid="lkh-notice"]')).toBeNull()
  })
})

describe('VerifikasiLkhPage — CR-396 (U-54)', () => {
  it('akun tanpa data pegawai: dijelaskan belum terhubung, bukan "Periksa kembali isian"', async () => {
    svc.list.mockRejectedValue({ status: 422, message: 'Periksa kembali isian yang ditandai.', errors: { nip: ['Silakan pilih pegawai.'] }, isNetworkError: false, original: new Error('x') })
    const w = await mountPage('', Role.SUPER_ADMIN)
    expect(w.text()).toContain('belum terhubung ke data pegawai')
    expect(w.text()).not.toContain('Periksa kembali isian')
  })
})
