/**
 * CR-389: gaji pokok bertitik ribuan (U-28); form riwayat menggulir/fokus ke isian galat pertama setelah ditolak server
 * (U-24) dan galat server hilang begitu isiannya diubah (U-25).
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it } from 'vitest'

import RiwayatFieldForm from '../riwayat/RiwayatFieldForm.vue'
import { formatRibuan, T } from '../riwayat/riwayat.config'
import kgb from '../riwayat/jenis/kgb'

enableAutoUnmount(afterEach)
afterEach(() => {
  document.body.innerHTML = ''
})

describe('Gaji pokok bertitik ribuan (U-28)', () => {
  it('formatRibuan: angka diberi titik; kosong/bukan angka apa adanya', () => {
    expect(['2700000', '3779500', '900', '', '—'].map(formatRibuan)).toEqual(['2.700.000', '3.779.500', '900', '', '—'])
  })

  it('KGB: kolom tabel dan isian detail Gaji Pokok ditandai ribuan', () => {
    expect(kgb.columns.find((c) => c.key === 'gaji_pokok')?.format).toBe('ribuan')
    expect(kgb.fields.find((f) => f.name === 'gaji_pokok')?.ribuan).toBe(true)
  })
})

describe('Galat server di form riwayat (U-24, U-25)', () => {
  it('fokus ke isian galat pertama; mengubah isian menghapus galatnya saja', async () => {
    const w = mount(RiwayatFieldForm, {
      props: { fields: [T('a', 'Kolom A'), T('b', 'Kolom B'), T('c', 'Kolom C')], mode: 'create', testid: 'uji', initial: { a: 'x', b: 'y', c: 'z' } },
      attachTo: document.body,
    })
    await flushPromises()
    await w.setProps({ serverErrors: { general: [], fields: { c: 'C ditolak server.', b: 'B ditolak server.' }, berkas: {} } })
    await flushPromises()
    await new Promise((r) => setTimeout(r, 20))

    const b = w.get<HTMLInputElement>('[data-field="b"] input, input[data-field="b"]')
    expect(document.activeElement).toBe(b.element)
    expect(w.text()).toContain('B ditolak server.')

    await b.setValue('diperbaiki')
    await flushPromises()
    expect(w.text()).not.toContain('B ditolak server.')
    expect(w.text()).toContain('C ditolak server.')
  })
})
