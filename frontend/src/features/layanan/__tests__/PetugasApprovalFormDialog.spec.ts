/**
 * CR-249 R1 F-6 — PetugasApprovalFormDialog V5: kerangka `UiFormDialog`, subjudul grup "Pemohon"/"Petugas", tombol Simpan di
 * footer yang terhubung ke form, simpan memanggil service dengan isian baris, galat 422 per kolom tampil, Esc menutup.
 * Service dan opsi master di-mock.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../services/cutiPetugasApproval.service', () => ({
  cutiPetugasApprovalService: { list: vi.fn(), opsi: vi.fn(), tambah: vi.fn(), ubah: vi.fn(), hapus: vi.fn() },
}))
vi.mock('@/features/master-data/services/master.service', () => ({ masterService: { options: vi.fn() } }))

import { UiSelect } from '@/shared/ui'
import { masterService } from '@/features/master-data/services/master.service'

import PetugasApprovalFormDialog from '../components/PetugasApprovalFormDialog.vue'
import { cutiPetugasApprovalService, type PetugasApprovalCuti } from '../services/cutiPetugasApproval.service'

const svc = vi.mocked(cutiPetugasApprovalService)
const q = <T extends Element = HTMLElement>(sel: string) => document.body.querySelector<T>(sel)

const BARIS: PetugasApprovalCuti = {
  id: 7,
  id_jenis_pa: 1,
  id_jenis_pegawai: 1,
  jenis_pegawai: 'PNS',
  id_unit_pemohon: 10,
  unit_pemohon: 'Biro Uji',
  id_group_jabatan_pemohon: 2,
  group_jabatan_pemohon: 'Pelaksana',
  id_sub_group_jabatan_pemohon: 5,
  sub_group_jabatan_pemohon: 'Staf',
  gol_ruang_pemohon: null,
  id_unit_petugas: 11,
  unit_petugas: 'Bagian Uji',
  id_satker_petugas: 4,
  satker_petugas: 'Satker Uji',
  id_group_jabatan_petugas: 3,
  group_jabatan_petugas: 'Struktural',
  id_sub_group_jabatan_petugas: 6,
  sub_group_jabatan_petugas: 'Kepala',
  jabatan_struktural: 'Kepala Bagian',
  jabatan_koordinasi: null,
  id_jabatan: 21,
  id_jabatan_koord: null,
  petugas: { nip: null, nama: null, jabatan: 'Kepala Bagian' },
  status: 1,
}

async function mountDialog(row: PetugasApprovalCuti | null = BARIS) {
  const wrapper = mount(PetugasApprovalFormDialog, { props: { open: true, row }, attachTo: document.body })
  await flushPromises()
  await flushPromises()
  return wrapper
}

afterEach(() => {
  document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)

beforeEach(() => {
  for (const fn of Object.values(svc)) fn.mockReset()
  svc.opsi.mockResolvedValue({ id_jenis_pa: 1, jenis_pegawai: [{ id_jenis_pegawai: 1, jenis_pegawai: 'PNS' }], group_jabatan_pakai_gol: [], gol_ruang_pemohon: [], jabatan_koordinasi: [], unit_terkunci: null })
  vi.mocked(masterService.options).mockReset()
  vi.mocked(masterService.options).mockResolvedValue([] as never)
})

describe('PetugasApprovalFormDialog — V5 (CR-249)', () => {
  it('kerangka UiFormDialog: judul, subjudul grup Pemohon/Petugas, footer Batal + Simpan terhubung ke form', async () => {
    await mountDialog(null)
    const dialog = q('[data-testid="pa-form-dialog"]')!
    expect(dialog.getAttribute('data-ui')).toBe('form-dialog')
    expect(dialog.getAttribute('role')).toBe('dialog')
    expect(dialog.querySelector('h2')?.textContent?.trim()).toBe('Tambah Petugas Approval Cuti')
    expect([...dialog.querySelectorAll('[data-testid="pa-form"] h3')].map((h) => h.textContent?.trim())).toEqual(['Pemohon', 'Petugas'])
    const footer = dialog.querySelector('[data-ui="form-dialog-footer"]')!
    expect([...footer.querySelectorAll('button')].map((b) => b.textContent?.trim())).toEqual(['Batal', 'Simpan'])
    expect(footer.querySelector('[data-testid="pa-simpan"]')?.getAttribute('form')).toBe('pa-form')
    // Group jabatan belum dipilih / tidak memakai golongan → Sub Group yang tampil, bukan Gol/Ruang.
    expect(dialog.querySelector('[data-testid="pa-sub-pemohon"]')).not.toBeNull()
    expect(dialog.querySelector('[data-testid="pa-gol-pemohon"]')).toBeNull()
  })

  it('ubah: judul "Ubah …", submit memanggil ubah dengan isian baris, lalu emit saved dan menutup', async () => {
    svc.ubah.mockResolvedValue(undefined as never)
    const wrapper = await mountDialog()
    expect(q('[data-testid="pa-form-dialog"] h2')?.textContent?.trim()).toBe('Ubah Petugas Approval Cuti')

    q('[data-testid="pa-form"]')?.dispatchEvent(new Event('submit'))
    await flushPromises()

    expect(svc.ubah).toHaveBeenCalledWith(7, {
      id_jenis_pa: 1,
      id_jenis_pegawai: 1,
      id_unit_pemohon: 10,
      id_group_jabatan_pemohon: 2,
      id_sub_group_jabatan_pemohon: 5,
      id_unit_petugas: 11,
      id_satker_petugas: 4,
      id_group_jabatan_petugas: 3,
      id_sub_group_jabatan_petugas: 6,
      petugas: 'struk_21',
    })
    expect(svc.tambah).not.toHaveBeenCalled()
    expect(wrapper.emitted('saved')).toHaveLength(1)
    expect(wrapper.emitted('update:open')?.at(-1)).toEqual([false])
  })

  it.each([
    ['struktural', { id_jabatan: 21, id_jabatan_koord: null }, 'struk_21'],
    ['koordinasi', { id_jabatan: null, id_jabatan_koord: 9 }, 'koord_9'],
    ['perorangan', { id_jabatan: null, id_jabatan_koord: null }, 'other_198001012005011001'],
  ])('CR-374: aturan %s tetap jenis yang sama saat disimpan ulang walau NIP pemegangnya terisi', async (_nama, jabatan, harapan) => {
    svc.ubah.mockResolvedValue(undefined as never)
    await mountDialog({ ...BARIS, ...jabatan, petugas: { nip: '198001012005011001', nama: 'Pemegang Uji', jabatan: null } })
    q('[data-testid="pa-form"]')?.dispatchEvent(new Event('submit'))
    await flushPromises()
    expect(svc.ubah).toHaveBeenCalledWith(7, expect.objectContaining({ petugas: harapan }))
  })

  it('golongan: pilihan ikut jenis pemohon dan terkirim sebagai teks, bukan ID pangkat (CR-352)', async () => {
    svc.opsi.mockResolvedValue({
      id_jenis_pa: 1,
      jenis_pegawai: [{ id_jenis_pegawai: 1, jenis_pegawai: 'PNS' }, { id_jenis_pegawai: 6, jenis_pegawai: 'PPPK' }],
      group_jabatan_pakai_gol: [2],
      gol_ruang_pemohon: [{ id_jenis_pegawai: 1, pilihan: ['II', 'III/d'] }, { id_jenis_pegawai: 6, pilihan: ['IX'] }],
      jabatan_koordinasi: [],
      unit_terkunci: null,
    })
    svc.ubah.mockResolvedValue(undefined as never)
    const wrapper = await mountDialog({ ...BARIS, gol_ruang_pemohon: 'III/d' })
    const pilih = (id: string) => wrapper.findAllComponents(UiSelect).find((s) => s.attributes('data-testid') === id || s.props('label') === id)!
    const gol = () => pilih('Golongan/Ruang Pemohon')
    expect(gol().props('modelValue')).toBe('III/d')
    expect(gol().props('options')).toEqual([{ value: 'II', label: 'II' }, { value: 'III/d', label: 'III/d' }])

    gol().vm.$emit('update:modelValue', 'II')
    await flushPromises()
    q('[data-testid="pa-form"]')?.dispatchEvent(new Event('submit'))
    await flushPromises()
    expect(svc.ubah).toHaveBeenCalledWith(7, expect.objectContaining({ gol_ruang_pemohon: 'II' }))

    // Ganti jenis pemohon: pilihan berganti dan nilai lama dikosongkan.
    wrapper.findAllComponents(UiSelect).find((s) => (s.props('options') as { label: string }[]).some((o) => o.label === 'PPPK'))!.vm.$emit('update:modelValue', '6')
    await flushPromises()
    expect(gol().props('modelValue')).toBe('')
    expect(gol().props('options')).toEqual([{ value: 'IX', label: 'IX' }])
  })

  it('422 per kolom tampil di isiannya; galat umum tampil sebagai notice; dialog tetap terbuka', async () => {
    svc.ubah.mockRejectedValueOnce({ status: 422, message: 'Validasi gagal.', errors: { id_unit_pemohon: ['Unit pemohon tidak valid.'], lain: ['Aturan sudah ada.'] }, isNetworkError: false, original: new Error('x') })
    const wrapper = await mountDialog()
    q('[data-testid="pa-form"]')?.dispatchEvent(new Event('submit'))
    await flushPromises()

    expect(q('[data-testid="pa-unit-pemohon"]')?.textContent).toContain('Unit pemohon tidak valid.')
    expect(q('[data-testid="pa-form-error"]')?.textContent).toContain('Aturan sudah ada.')
    expect(wrapper.emitted('saved')).toBeUndefined()
    expect(wrapper.emitted('update:open')).toBeUndefined()
  })

  it('CR-362: pengisian baris gagal → mengganti Unit Petugas tetap memuat Satker', async () => {
    vi.mocked(masterService.options).mockImplementation(async (slug) => {
      if (slug === 'satker') throw { status: 500, message: 'Galat', isNetworkError: false, original: new Error('x') }
      return [] as never
    })
    const wrapper = await mountDialog()
    expect(q('[data-testid="pa-form-error"]')).not.toBeNull()
    vi.mocked(masterService.options).mockReset()
    vi.mocked(masterService.options).mockResolvedValue([] as never)
    wrapper.findAllComponents(UiSelect).find((s) => s.attributes('data-testid') === 'pa-unit-petugas')!.vm.$emit('update:modelValue', '12')
    await flushPromises()
    expect(vi.mocked(masterService.options).mock.calls.some(([slug]) => slug === 'satker')).toBe(true)
  })

  it('Esc menutup dialog (emit update:open false)', async () => {
    const wrapper = await mountDialog()
    q('[data-testid="pa-form-dialog"]')?.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }))
    await flushPromises()
    expect(wrapper.emitted('update:open')?.at(-1)).toEqual([false])
  })
})
