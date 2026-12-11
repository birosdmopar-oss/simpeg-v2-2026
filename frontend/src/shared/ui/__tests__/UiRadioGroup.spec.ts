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

  it.each(['radio', 'pill'] as const)('%s: radio asli bisa menerima fokus keyboard (masuk urutan Tab, tidak disembunyikan dari fokus)', (appearance) => {
    // Perpindahan pilihan dengan tombol panah adalah perilaku bawaan browser untuk radio se-`name`; jsdom tidak
    // menjalankannya, jadi yang diuji di sini prasyaratnya: radio asli ada di DOM, se-nama, dan bisa difokus.
    const w = mount(UiRadioGroup, { props: { modelValue: 'AND', options: OPSI, label: 'Penghubung', appearance }, attachTo: document.body })
    const radio = w.findAll('input[type="radio"]')
    const kedua = radio[1].element as HTMLInputElement
    kedua.focus()
    expect(document.activeElement).toBe(kedua)
    for (const r of radio) {
      expect(r.attributes('tabindex')).toBeUndefined()
      expect(r.attributes('aria-hidden')).toBeUndefined()
      expect(r.classes()).not.toContain('sr-only')
    }
    w.unmount()
  })

  it('pil: opsi terpilih yang dinonaktifkan per-opsi tampil redup seperti grup nonaktif', () => {
    const w = mount(UiRadioGroup, {
      props: { modelValue: 'AND', options: [{ value: 'AND', label: 'DAN', disabled: true }, OPSI[1]], label: 'Penghubung', appearance: 'pill' },
    })
    const teks = w.findAll('[data-ui="radio-pill"] label > span')
    expect(teks[0].classes()).toContain('bg-brand-primary/40')
    expect(teks[0].classes()).not.toContain('bg-brand-primary')
    expect(w.findAll('input[type="radio"]')[0].attributes('disabled')).toBeDefined()
    expect(w.findAll('input[type="radio"]')[1].attributes('disabled')).toBeUndefined()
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

describe('UiRadioGroup — ARIA wajib & galat (CR-231)', () => {
  it('fieldset role radiogroup; required → aria-required, galat → aria-invalid; tanpa atribut required asli', () => {
    const w = mount(UiRadioGroup, { props: { modelValue: '', options: OPSI, label: 'Penghubung', required: true, state: 'error', helpText: 'Wajib dipilih.' } })
    expect(w.attributes('role')).toBe('radiogroup')
    expect(w.attributes('aria-required')).toBe('true')
    expect(w.attributes('aria-invalid')).toBe('true')
    expect(w.attributes('aria-describedby')).toBeTruthy()
    const idLegend = w.attributes('aria-labelledby')
    expect(idLegend).toBeTruthy()
    expect(w.get('legend').attributes('id')).toBe(idLegend)
    expect(w.get('legend').text()).toContain('Penghubung')
    expect(w.findAll('input[required]')).toHaveLength(0)
  })

  it('bawaan: tanpa aria-required / aria-invalid', () => {
    const w = mount(UiRadioGroup, { props: { modelValue: 'AND', options: OPSI, label: 'Penghubung' } })
    expect(w.attributes('aria-required')).toBeUndefined()
    expect(w.attributes('aria-invalid')).toBeUndefined()
  })
})

describe('UiRadioGroup — alasan opsi nonaktif (MAKE-505)', () => {
  const JALUR = [
    { value: 'disiplin', label: 'Disiplin ASN' },
    { value: 'kode_etik', label: 'Kode Etik', disabled: true, disabledReason: 'Menunggu arahan pimpinan' },
  ]

  it('radio nonaktif merujuk alasan lewat aria-describedby (sr-only); ikon info bisa difokus keyboard dengan tooltip', async () => {
    const w = mount(UiRadioGroup, { props: { modelValue: 'disiplin', options: JALUR, label: 'Jalur' }, attachTo: document.body })
    const [aktif, nonaktif] = w.findAll('input[type="radio"]')
    expect(nonaktif.attributes('disabled')).toBeDefined()
    const idAlasan = nonaktif.attributes('aria-describedby')
    expect(idAlasan).toBeTruthy()
    expect(w.get(`[id="${idAlasan}"]`).text()).toBe('Menunggu arahan pimpinan')
    expect(w.get(`[id="${idAlasan}"]`).classes()).toContain('sr-only')
    expect(aktif.attributes('aria-describedby')).toBeUndefined()

    const ikon = w.get('[data-ui="radio-alasan"]')
    expect(ikon.attributes('tabindex')).toBe('0')
    expect(ikon.attributes('aria-label')).toBe('Menunggu arahan pimpinan')
    expect(ikon.attributes('data-tooltip')).toBe('Menunggu arahan pimpinan')
    ;(ikon.element as HTMLElement).focus()
    expect(document.activeElement).toBe(ikon.element)
    w.unmount()
  })

  it('tanpa disabledReason tidak ada ikon alasan', () => {
    const w = mount(UiRadioGroup, { props: { modelValue: 'AND', options: [{ value: 'AND', label: 'DAN', disabled: true }], label: 'X' } })
    expect(w.find('[data-ui="radio-alasan"]').exists()).toBe(false)
    expect(w.get('input').attributes('aria-describedby')).toBeUndefined()
  })
})
