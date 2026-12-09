/**
 * RiwayatFieldForm — prop aditif `appearance` (CR-230, P1-a Kelola Data V5). Tanpa prop: tampilan lama (select tetap
 * select walau `kontrol: 'radio'`, berkas kolom input, daftar galat polos). `v5`: radio, dropzone, banner berjudul.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

vi.mock('@/features/master-data/services/master.service', () => ({ masterService: { options: vi.fn().mockResolvedValue([]) } }))

import RiwayatFieldForm from '../riwayat/RiwayatFieldForm.vue'
import type { FieldDef, LampiranDef } from '../riwayat/riwayat.config'

const FIELDS: FieldDef[] = [
  { name: 'jenis_kelamin', label: 'Jenis Kelamin', type: 'select', required: true, kontrol: 'radio', options: [{ value: '1', label: 'Laki-laki' }, { value: '2', label: 'Perempuan' }] },
  { name: 'npwp', label: 'NPWP', type: 'text' },
]
const LAMPIRAN: LampiranDef[] = [{ id_riwayat: 0, label: 'Foto', ekstensi: ['jpg'], batas_mb: 1, wajib: false } as LampiranDef]

afterEach(() => {
  document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)

const pasang = (props: Record<string, unknown>) =>
  mount(RiwayatFieldForm, { props: { fields: FIELDS, lampiran: LAMPIRAN, testid: 'uji', ...props }, attachTo: document.body })

describe('RiwayatFieldForm appearance (CR-230)', () => {
  it('bawaan: kontrol radio diabaikan (UiSelect), berkas gaya lama, galat umum daftar polos tanpa judul', async () => {
    const w = pasang({ serverErrors: { fields: { npwp: 'Salah.' }, berkas: {}, general: ['Gagal umum.'] } })
    await flushPromises()
    expect(w.find('[data-field="jenis_kelamin"] input[type="radio"]').exists()).toBe(false)
    expect(w.get('[data-testid="file-dropzone"]').attributes('data-appearance')).toBe('default')
    const galat = w.get('[data-testid="uji-general-error"]')
    expect(galat.element.tagName).toBe('UL')
    expect(galat.text()).not.toContain('Periksa kembali isian Anda')
  })

  it('v5: radio berlabel (fieldset/legend) dengan nilai tetap, keyboard memilih; dropzone; banner galat berjudul + jumlah', async () => {
    const w = pasang({ appearance: 'v5', serverErrors: { fields: { npwp: 'Salah.' }, berkas: {}, general: [] } })
    await flushPromises()
    const radios = w.findAll('[data-field="jenis_kelamin"] input[type="radio"]')
    expect(radios.map((r) => r.attributes('value'))).toEqual(['1', '2'])
    expect(w.get('[data-field="jenis_kelamin"] legend').text()).toContain('Jenis Kelamin')
    await radios[1]!.setValue(true)
    expect((radios[1]!.element as HTMLInputElement).checked).toBe(true)
    expect(w.get('[data-testid="file-dropzone"]').attributes('data-appearance')).toBe('dropzone')
    const banner = w.get('[data-testid="uji-general-error"]')
    expect(banner.attributes('role')).toBe('alert')
    expect(banner.text()).toContain('Periksa kembali isian Anda')
    expect(banner.text()).toContain('Ada 1 isian yang belum valid.')
  })

  it('v5: galat lain (bukan validasi/jaringan) → banner tanpa judul baku, pesan main tetap tampil', async () => {
    const w = pasang({ appearance: 'v5', serverErrors: { fields: {}, berkas: {}, general: ['Terjadi kesalahan. Coba lagi.'], kind: 'other' } })
    await flushPromises()
    const banner = w.get('[data-testid="uji-general-error"]')
    expect(banner.text()).toContain('Terjadi kesalahan. Coba lagi.')
    expect(banner.text()).not.toContain('Periksa kembali isian Anda')
    expect(banner.text()).not.toContain('Tidak dapat terhubung ke server')
  })
})

describe('RiwayatFieldForm — penanda isian terkunci (CR-239)', () => {
  it('UiFieldMarker hanya di isian terkunci, berisi keterangan kunci; isian lain tanpa penanda; teks bantu tidak lagi memuat keterangan', async () => {
    const w = pasang({ appearance: 'v5', terkunci: { npwp: 'Sedang ditinjau admin' } })
    await flushPromises()
    expect(w.get('[data-testid="uji-penanda-npwp"]').text()).toBe('Sedang ditinjau admin')
    expect(w.get('[data-testid="uji-penanda-npwp"]').attributes('role')).toBe('note')
    expect(w.find('[data-testid="uji-penanda-jenis_kelamin"]').exists()).toBe(false)
    expect(w.get('[data-field="npwp"]').text()).not.toContain('Sedang ditinjau admin')
    expect(w.get('[data-field="npwp"] input').attributes('disabled')).toBeDefined()
  })

  it('tanpa isian terkunci: tidak ada penanda sama sekali', async () => {
    const w = pasang({ appearance: 'v5' })
    await flushPromises()
    expect(w.findAll('[data-ui="field-marker"]')).toHaveLength(0)
  })
})

describe('RiwayatFieldForm — penanda dirujuk aria-describedby (CR-239 R1)', () => {
  it('isian terkunci (teks, radio) merujuk id penanda di aria-describedby; isian lain tidak', async () => {
    const w = pasang({ appearance: 'v5', terkunci: { npwp: 'Sedang ditinjau admin', jenis_kelamin: 'Sedang ditinjau admin' } })
    await flushPromises()
    const idNpwp = w.get('[data-testid="uji-penanda-npwp"]').attributes('id')!
    expect(idNpwp).toBeTruthy()
    expect(w.get('[data-field="npwp"] input').attributes('aria-describedby')?.split(' ')).toContain(idNpwp)
    const idJk = w.get('[data-testid="uji-penanda-jenis_kelamin"]').attributes('id')!
    expect(w.get('fieldset[role="radiogroup"]').attributes('aria-describedby')?.split(' ')).toContain(idJk)
  })

  it('isian tidak terkunci: aria-describedby tanpa id penanda', async () => {
    const w = pasang({ appearance: 'v5' })
    await flushPromises()
    expect(w.get('[data-field="npwp"] input').attributes('aria-describedby') ?? '').not.toContain('penanda')
  })
})
