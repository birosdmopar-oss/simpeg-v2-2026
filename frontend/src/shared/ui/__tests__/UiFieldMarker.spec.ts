/**
 * UiFieldMarker (CR-239, P1-b; Figma 2435:26069): pil peringatan bertitik + keterangan opsional; teks hanya dari prop;
 * bukan elemen interaktif (tidak masuk urutan Tab); role="note" bernama teks penanda; id untuk aria-describedby.
 */
import { enableAutoUnmount, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it } from 'vitest'
import { h } from 'vue'

import UiFieldMarker from '../UiFieldMarker.vue'

afterEach(() => {
  document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)

describe('UiFieldMarker', () => {
  it('pil bernada peringatan dengan titik; teks dari prop; tanpa teks bawaan', () => {
    const w = mount(UiFieldMarker, { props: { teks: 'Sedang ditinjau admin' } })
    expect(w.text()).toBe('Sedang ditinjau admin')
    expect(w.html()).toMatch(/rounded-full/)
    expect(w.find('[aria-hidden="true"]').exists()).toBe(true) // titik dekoratif
    expect(w.attributes('data-ui')).toBe('field-marker')
  })

  it('ARIA: role note bernama teks (+ keterangan); id diteruskan untuk aria-describedby', () => {
    const w = mount(UiFieldMarker, { props: { teks: 'Sedang diajukan pegawai', keterangan: 'Diajukan 1 Des', id: 'npwp-penanda' } })
    expect(w.attributes('role')).toBe('note')
    expect(w.attributes('aria-label')).toBe('Sedang diajukan pegawai. Diajukan 1 Des')
    expect(w.attributes('id')).toBe('npwp-penanda')
    expect(w.text()).toContain('Diajukan 1 Des')
  })

  it('keyboard: tidak ada elemen yang bisa difokus — Tab melompati penanda ke isian berikutnya', async () => {
    const Uji = { render: () => h('div', [h('input', { id: 'a' }), h(UiFieldMarker, { teks: 'Sedang ditinjau admin' }), h('input', { id: 'b' })]) }
    const w = mount(Uji, { attachTo: document.body })
    const marker = w.get('[data-ui="field-marker"]')
    expect(marker.attributes('tabindex')).toBeUndefined()
    expect(marker.element.querySelectorAll('a, button, input, select, textarea, [tabindex]')).toHaveLength(0)
    const fokusable = [...(w.element as HTMLElement).querySelectorAll<HTMLElement>('a, button, input, select, textarea, [tabindex]:not([tabindex="-1"])')].map((e) => e.id)
    expect(fokusable).toEqual(['a', 'b'])
  })

  it('testid dapat diatur pemanggil', () => {
    const w = mount(UiFieldMarker, { props: { teks: 'X', testid: 'uji-penanda' } })
    expect(w.attributes('data-testid')).toBe('uji-penanda')
  })
})

describe('prop describedby (CR-239 R1) di isian', () => {
  it('UiTextField, UiSelect, UiRadioGroup menggabungkan describedby dengan teks bantu', async () => {
    const { UiRadioGroup, UiSelect, UiTextField } = await import('@/shared/ui')
    const tf = mount(UiTextField, { props: { label: 'A', modelValue: '', helpText: 'bantu', describedby: 'penanda-a' } })
    expect(tf.get('input').attributes('aria-describedby')?.split(' ')).toEqual(expect.arrayContaining(['penanda-a']))
    expect(tf.get('input').attributes('aria-describedby')?.split(' ')).toHaveLength(2)
    const tf2 = mount(UiTextField, { props: { label: 'A', modelValue: '', describedby: 'penanda-a' } })
    expect(tf2.get('input').attributes('aria-describedby')).toBe('penanda-a')
    const sel = mount(UiSelect, { props: { label: 'B', modelValue: '', options: [{ value: '1', label: 'Satu' }], describedby: 'penanda-b' } })
    expect(sel.get('[role="combobox"]').attributes('aria-describedby')).toBe('penanda-b')
    const rg = mount(UiRadioGroup, { props: { label: 'C', modelValue: '', options: [{ value: '1', label: 'Satu' }], describedby: 'penanda-c' } })
    expect(rg.get('fieldset').attributes('aria-describedby')).toBe('penanda-c')
    const tanpa = mount(UiTextField, { props: { label: 'A', modelValue: '' } })
    expect(tanpa.get('input').attributes('aria-describedby')).toBeUndefined()
  })
})
