/**
 * UiRadioGroup — radio asli sebagai pembawa nilai (navigasi panah bawaan browser), legend, dan varian pil bersegmen
 * (CR-215). Diuji: role/label, satu `name` per grup, pilihan lewat perubahan radio, keadaan nonaktif dan galat.
 */
import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import UiRadioGroup from '../UiRadioGroup.vue'

const OPSI = [
  { value: 'AND', label: 'DAN' },
  { value: 'OR', label: 'ATAU' },
]

describe('UiRadioGroup', () => {
  it('bawaan: fieldset + legend terlihat, radio asli satu nama, memancarkan nilai saat dipilih', async () => {
    const w = mount(UiRadioGroup, { props: { modelValue: 'AND', options: OPSI, label: 'Penghubung' } })
    expect(w.element.tagName).toBe('FIELDSET')
    expect(w.get('legend').text()).toBe('Penghubung')
    expect(w.get('legend').classes()).not.toContain('sr-only')
    const radio = w.findAll('input[type="radio"]')
    expect(radio).toHaveLength(2)
    expect(new Set(radio.map((r) => r.attributes('name'))).size).toBe(1)
    expect((radio[0].element as HTMLInputElement).checked).toBe(true)
    await radio[1].setValue(true)
    expect(w.emitted('update:modelValue')?.[0]).toEqual(['OR'])
    expect(w.find('[data-ui="radio-pill"]').exists()).toBe(false)
  })

  it('pil: radio asli tetap bisa difokus (tidak display:none), pil terpilih navy, cincin fokus ada', async () => {
    const w = mount(UiRadioGroup, { props: { modelValue: 'AND', options: OPSI, label: 'Penghubung', appearance: 'pill', labelHidden: true } })
    expect(w.get('legend').classes()).toContain('sr-only')
    expect(w.get('legend').text()).toBe('Penghubung')
    const pil = w.get('[data-ui="radio-pill"]')
    const radio = pil.findAll('input[type="radio"]')
    expect(radio).toHaveLength(2)
    for (const r of radio) {
      expect(r.classes()).toContain('opacity-0')
      expect(r.classes()).not.toContain('hidden')
      expect(r.attributes('tabindex')).toBeUndefined()
    }
    const teks = pil.findAll('label > span')
    expect(teks[0].classes()).toContain('bg-brand-primary')
    expect(teks[1].classes()).not.toContain('bg-brand-primary')
    expect(teks[0].classes()).toContain('peer-focus-visible:ring-2')
    await radio[1].setValue(true)
    expect(w.emitted('update:modelValue')?.[0]).toEqual(['OR'])
    await w.setProps({ modelValue: 'OR' })
    expect(pil.findAll('label > span')[1].classes()).toContain('bg-brand-primary')
  })

  it('pil: nonaktif tidak bisa dipilih; galat menampilkan teks bantu yang dirujuk aria-describedby', () => {
    const w = mount(UiRadioGroup, {
      props: { modelValue: 'AND', options: OPSI, label: 'Penghubung', appearance: 'pill', disabled: true, state: 'error', helpText: 'Penghubung tidak sah.' },
    })
    for (const r of w.findAll('input[type="radio"]')) expect(r.attributes('disabled')).toBeDefined()
    const bantu = w.get('p')
    expect(bantu.text()).toBe('Penghubung tidak sah.')
    expect(w.attributes('aria-describedby')).toBe(bantu.attributes('id'))
    expect(w.get('[data-ui="radio-pill"]').classes()).toContain('border-danger')
  })
})
