/**
 * UiCheckbox (CR-288): `labelSrOnly` aditif — label hanya untuk pembaca layar.
 */
import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import { UiCheckbox } from '..'

describe('UiCheckbox — labelSrOnly (CR-288)', () => {
  it('label tetap ada untuk pembaca layar (sr-only) dan terhubung ke input; bawaan tetap terlihat', () => {
    const w = mount(UiCheckbox, { props: { label: 'Pilih semua', labelSrOnly: true } })
    expect(w.get('span.sr-only').text()).toBe('Pilih semua')
    expect(w.get('label').text()).toContain('Pilih semua')
    expect(mount(UiCheckbox, { props: { label: 'Terlihat' } }).find('span.sr-only').exists()).toBe(false)
  })

  it('nama aksesibel: <label for> terhubung ke <input> sehingga input bernama "Pilih semua" walau label tak terlihat', () => {
    const w = mount(UiCheckbox, { props: { label: 'Pilih semua', labelSrOnly: true }, attachTo: document.body })
    const input = w.get('input').element as HTMLInputElement
    const label = w.get('label').element as HTMLLabelElement
    expect(label.htmlFor).toBe(input.id)
    expect(input.labels?.[0]?.textContent?.trim()).toBe('Pilih semua')
    w.unmount()
  })
})
