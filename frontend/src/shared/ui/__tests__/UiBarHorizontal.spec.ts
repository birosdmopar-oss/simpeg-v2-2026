/**
 * UiBarHorizontal — daftar batang horizontal satu seri (MAKE-511 dashboard Disiplin, AC-D10.3/AC-D10.7): semantik dl/dt/dd,
 * nilai tampil = teks yang sama dengan yang dibaca pembaca layar (mis. "<5"), batang aria-hidden, label panjang lewat tooltip
 * pada pemicu yang bisa difokus keyboard dengan aria-label teks lengkap, tanpa atribut title.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it } from 'vitest'

import UiBarHorizontal from '../UiBarHorizontal.vue'

afterEach(() => {
  document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)

const items = [
  { key: 'a', label: 'Registrasi', value: 4, teks: '<5' },
  { key: 'b', label: 'Menjadi perantara untuk…', value: 8, keterangan: 'Menjadi perantara untuk memperoleh keuntungan dengan kewenangan orang lain' },
  { key: 'c', label: 'Nol', value: 0 },
]

function pasang(props: Record<string, unknown> = {}) {
  return mount(UiBarHorizontal, { props: { items, caption: 'Kasus per tahap', testid: 'bar', ...props }, attachTo: document.body })
}

describe('UiBarHorizontal', () => {
  it('memakai dl/dt/dd dengan nama aksesibel; nilai teks tampil apa adanya dan batang disembunyikan dari pembaca layar', () => {
    const w = pasang()
    const dl = w.get('dl')
    expect(dl.attributes('aria-label')).toBe('Kasus per tahap')
    expect(w.findAll('dt')).toHaveLength(3)
    expect(w.get('[data-testid="bar-a"] dd').text()).toBe('<5')
    expect(w.get('[data-testid="bar-c"] dd').text()).toBe('0')
    for (const bar of w.findAll('dd > span[aria-hidden="true"]')) expect(bar.exists()).toBe(true)
  })

  it('panjang batang proporsional terhadap nilai terbesar (atau max), dibatasi 0–100%', () => {
    const w = pasang()
    const lebar = (k: string) => (w.get(`[data-testid="bar-${k}"] [data-bar]`).element as HTMLElement).style.width
    expect(lebar('b')).toBe('100%')
    expect(lebar('a')).toBe('50%')
    expect(lebar('c')).toBe('0%')
    const w2 = pasang({ max: 16 })
    expect((w2.get('[data-testid="bar-b"] [data-bar]').element as HTMLElement).style.width).toBe('50%')
  })

  it('label panjang: pemicu tombol bisa difokus Tab, aria-label = teks lengkap, tooltip muncul saat fokus; tanpa title', async () => {
    const w = pasang()
    const pemicu = w.get('[data-testid="bar-b"] dt button')
    expect(pemicu.attributes('aria-label')).toBe(items[1]!.keterangan)
    expect(pemicu.attributes('type')).toBe('button')
    expect(w.html()).not.toContain('title=')
    ;(pemicu.element as HTMLElement).focus()
    expect(document.activeElement).toBe(pemicu.element)
    await pemicu.trigger('focus')
    await flushPromises()
    const tip = document.body.querySelector('[role="tooltip"]')
    expect(tip?.textContent).toContain('Menjadi perantara untuk memperoleh keuntungan')
    // Label pendek tanpa keterangan bukan elemen fokus.
    expect(w.get('[data-testid="bar-a"] dt').find('button').exists()).toBe(false)
  })
})
