/**
 * CR-212: badge angka hitung — 0/kosong tidak dirender, > 99 → "99+", aria-hidden (jumlah dibacakan pemakai lewat
 * aria-label), mode overlay menempel di ikon dengan cincin putih, warna danger putih (kontras ≥ 4,5:1).
 */
import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import { UiCountBadge } from '..'

describe('UiCountBadge (CR-212)', () => {
  it.each([
    [1, '1'],
    [99, '99'],
    [100, '99+'],
    [12.7, '12'],
  ])('count %s → "%s"', (count, teks) => {
    const w = mount(UiCountBadge, { props: { count, testid: 'b' } })
    expect(w.get('[data-testid="b"]').text()).toBe(teks)
  })

  it.each([0, -3, null, undefined, Number.NaN, 0.4])('count %s → tidak dirender', (count) => {
    const w = mount(UiCountBadge, { props: { count } })
    expect(w.find('[data-ui="count-badge"]').exists()).toBe(false)
  })

  it('max bisa diatur', () => {
    const w = mount(UiCountBadge, { props: { count: 10, max: 9 } })
    expect(w.text()).toBe('9+')
  })

  it('a11y & bentuk: aria-hidden, pil merah teks putih; overlay = absolute + cincin putih', async () => {
    const w = mount(UiCountBadge, { props: { count: 3 } })
    const el = w.get('[data-ui="count-badge"]')
    expect(el.attributes('aria-hidden')).toBe('true')
    expect(el.classes()).toEqual(expect.arrayContaining(['rounded-full', 'bg-danger', 'text-white']))
    expect(el.classes()).not.toContain('absolute')
    await w.setProps({ overlay: true })
    expect(w.get('[data-ui="count-badge"]').classes()).toEqual(expect.arrayContaining(['absolute', 'ring-2', 'ring-white', 'pointer-events-none']))
  })
})
