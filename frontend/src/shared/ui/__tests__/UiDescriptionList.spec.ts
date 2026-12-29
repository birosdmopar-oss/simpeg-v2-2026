/**
 * UiDescriptionList (CR-241): semantik dl/dt/dd, nilai kosong "—", slot nilai khusus, baris selebar penuh, kolom `md`.
 * Komponen non-interaktif: tanpa uji keyboard.
 */
import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import UiDescriptionList from '../UiDescriptionList.vue'

const items = [
  { key: 'a', label: 'Pengaju', value: 'Budi' },
  { key: 'b', label: 'Approver', value: null },
  { key: 'c', label: 'Catatan', value: '', penuh: true },
  { key: 'd', label: 'Status', value: 'x' },
]

describe('UiDescriptionList', () => {
  it('merender dl dengan dt/dd berurutan; kosong → "—"', () => {
    const w = mount(UiDescriptionList, { props: { items, testid: 'dl' } })
    expect(w.element.tagName).toBe('DL')
    expect(w.findAll('dt').map((e) => e.text())).toEqual(['Pengaju', 'Approver', 'Catatan', 'Status'])
    expect(w.findAll('dd').map((e) => e.text())).toEqual(['Budi', '—', '—', 'x'])
    expect(w.get('[data-testid="dl-a"] dd').text()).toBe('Budi')
  })

  it('satu kolom di layar kecil, dua kolom mulai md; baris penuh membentang dua kolom', () => {
    const w = mount(UiDescriptionList, { props: { items } })
    expect(w.classes()).toContain('md:grid-cols-2')
    expect(w.get('[data-testid="ui-description-list-c"]').classes()).toContain('md:col-span-2')
    expect(w.get('[data-testid="ui-description-list-a"]').classes()).not.toContain('md:col-span-2')
  })

  it('slot nilai-<key> menggantikan teks', () => {
    const w = mount(UiDescriptionList, { props: { items }, slots: { 'nilai-d': '<b data-testid="khusus">Lencana</b>' } })
    expect(w.get('[data-testid="khusus"]').text()).toBe('Lencana')
    expect(w.get('[data-testid="ui-description-list-d"] dd').text()).toBe('Lencana')
  })
})
