/** CR-389 (U-25): galat "di luar rentang" dinilai ulang saat batasnya berubah, bukan menempel sampai tanggal diketik lagi. */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it } from 'vitest'

import UiDatePicker from '../UiDatePicker.vue'

enableAutoUnmount(afterEach)

async function pasangDiLuarRentang() {
  const w = mount(UiDatePicker, { props: { modelValue: '', min: '2026-12-20' }, attachTo: document.body })
  await w.get('input').setValue('10/12/2026')
  await flushPromises()
  expect(w.emitted('invalid')!.at(-1)).toEqual(['Tanggal di luar rentang yang diizinkan.'])
  return w
}

describe('UiDatePicker: batas berubah (CR-389)', () => {
  it('batas awal dimundurkan → galat hilang dan tanggal dipakai', async () => {
    const w = await pasangDiLuarRentang()
    await w.setProps({ min: '2026-12-01' })
    expect(w.emitted('invalid')!.at(-1)).toEqual([''])
    expect(w.emitted('update:modelValue')!.at(-1)).toEqual(['2026-12-10'])
  })

  it('batas berubah tetapi tanggal masih di luar rentang → galat tetap', async () => {
    const w = await pasangDiLuarRentang()
    await w.setProps({ min: '2026-12-15' })
    expect(w.emitted('invalid')!.at(-1)).toEqual(['Tanggal di luar rentang yang diizinkan.'])
    expect(w.emitted('update:modelValue')).toBeUndefined()
  })
})
