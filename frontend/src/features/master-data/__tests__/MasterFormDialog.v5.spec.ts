/**
 * CR-198 (V5) — MasterFormDialog memakai pola UiFormDialog inline (pola Akun CR-197): 640 px, field `layout="inline"`,
 * judul "Tambah/Ubah <label>" (K7), tombol Simpan di footer lewat atribut `form`, dropdown berjenjang dengan placeholder
 * main (K13), Jurusan 7 checkbox jenjang, Lokasi Presensi lat/long/radius (tanpa peta).
 */
import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../services/master.service', () => ({
  masterService: { options: vi.fn(), create: vi.fn(), update: vi.fn(), get: vi.fn() },
}))

import FormField from '@/shared/components/FormField.vue'

import MasterFormDialog from '../components/MasterFormDialog.vue'
import { masterService } from '../services/master.service'
import type { MasterRow } from '../types'

import { META_V5, metaV5 } from './fixtures/metaV5'

function pasang(key: string, row: MasterRow | null = null) {
  return mount(MasterFormDialog, { props: { open: true, meta: metaV5(key), allMeta: META_V5, row }, attachTo: document.body })
}

beforeEach(() => {
  vi.mocked(masterService.options).mockResolvedValue([{ id: '1', nama: 'Contoh Group 1', parent: null }])
})

afterEach(() => {
  document.body.innerHTML = ''
})

describe('MasterFormDialog V5', () => {
  it('kerangka UiFormDialog 640, judul "Tambah Jabatan", Simpan di footer mengirim form lewat atribut form', async () => {
    const w = pasang('jabatan')
    await flushPromises()
    const dialog = document.body.querySelector<HTMLElement>('[data-ui="form-dialog"]')!
    expect(dialog.className).toContain('max-w-[40rem]')
    expect(dialog.querySelector('h2')?.textContent).toBe('Tambah Jabatan')
    const form = document.body.querySelector<HTMLFormElement>('form[data-testid="master-form"]')!
    const simpan = document.body.querySelector<HTMLButtonElement>('[data-testid="master-form-submit"]')!
    expect(simpan.textContent?.trim()).toBe('Simpan')
    expect(form.contains(simpan)).toBe(false)
    expect(simpan.getAttribute('form')).toBe(form.id)
    expect(form.classList).not.toContain('md:grid-cols-2')
    expect(w.findAllComponents(FormField).every((f) => f.props('layout') === 'inline')).toBe(true)
  })

  it('K7: edit → judul "Ubah <label>"', async () => {
    pasang('lokasi-presensi', { id_lokasi_presensi: 3, nama_lokasi: 'Kantor Contoh', latitude: -6.2, longitude: 106.8, radius: 100, status: '1' })
    await flushPromises()
    expect(document.body.querySelector('[data-ui="form-dialog"] h2')?.textContent).toBe('Ubah Lokasi Presensi')
  })

  it('K13: dropdown berjenjang (Sub Group bergantung Group) memakai placeholder main dan nonaktif sampai induk dipilih', async () => {
    const w = pasang('jabatan')
    await flushPromises()
    const sub = w.findAllComponents(FormField).find((f) => f.props('name') === 'id_sub_group_jabatan')!
    expect(sub.props('placeholder')).toBe('Pilih Group Jabatan dulu')
    expect(sub.props('disabled')).toBe(true)
    expect(sub.props('required')).toBe(true)
    const satker = w.findAllComponents(FormField).find((f) => f.props('name') === 'id_satker')!
    expect(satker.props('required')).toBe(false)
  })

  it('Jurusan: tetap 7 checkbox jenjang (UiCheckbox), inline', async () => {
    const w = pasang('jurusan-pendidikan')
    await flushPromises()
    const kotak = w.findAllComponents(FormField).filter((f) => f.props('type') === 'checkbox')
    expect(kotak.map((f) => f.props('label'))).toEqual(['D.I', 'D.II', 'D.III', 'D.IV', 'S.1', 'S.2', 'S.3'])
    expect(document.body.querySelectorAll('form[data-testid="master-form"] [role="checkbox"], form[data-testid="master-form"] input[type="checkbox"]').length).toBeGreaterThanOrEqual(7)
  })

  it('Lokasi Presensi (K10): Latitude / Longitude / Radius tanpa peta, bintang hanya field wajib backend', async () => {
    const w = pasang('lokasi-presensi')
    await flushPromises()
    const field = w.findAllComponents(FormField).map((f) => [f.props('label'), f.props('required')])
    expect(field).toEqual([
      ['Nama Lokasi', true],
      ['Latitude', true],
      ['Longitude', true],
      ['Radius (meter)', true],
    ])
    expect(document.body.querySelector('[data-ui="form-dialog"] iframe, [data-ui="form-dialog"] [data-peta]')).toBeNull()
  })
})

describe('MasterFormDialog — CR-396 (U-25)', () => {
  it('banner penolakan server hilang setelah isian yang ditolak diubah', async () => {
    const pesan = 'Nama sudah dipakai.'
    vi.mocked(masterService.update).mockRejectedValue({ status: 422, message: pesan, errors: { nama_lokasi: [pesan] }, isNetworkError: false, original: new Error('x') })
    const w = pasang('lokasi-presensi', { id_lokasi_presensi: 3, nama_lokasi: 'Kantor Contoh', latitude: -6.2, longitude: 106.8, radius: 100, status: '1' })
    await flushPromises()
    document.body.querySelector('form[data-testid="master-form"]')!.dispatchEvent(new Event('submit'))
    await flushPromises()
    await vi.waitFor(() => expect(document.body.textContent!.split(pesan)).toHaveLength(3))
    w.findAllComponents(FormField).find((f) => f.props('name') === 'radius')!.vm.$emit('update:modelValue', '120')
    await flushPromises()
    expect(document.body.textContent).toContain(pesan)
    w.findAllComponents(FormField).find((f) => f.props('name') === 'nama_lokasi')!.vm.$emit('update:modelValue', 'Kantor Baru')
    await flushPromises()
    expect(document.body.textContent).not.toContain(pesan)
  })
})
