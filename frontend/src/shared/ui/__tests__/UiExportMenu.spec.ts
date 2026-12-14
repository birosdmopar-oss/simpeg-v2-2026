/**
 * CR-212 (permintaan Horii 02-12, usulan reviewer): label ekspor seragam.
 * - Satu pilihan → tombol langsung "Ekspor <Format>" + tooltip "<Format> (.<ekst>): <Isi>"; tanpa menu.
 * - Lebih dari satu → tombol "Ekspor" ber-chevron, menu `role="menu"`; item dua baris (CR-265): "<Format> (.<ekst>)" +
 *   keterangan kecil, tanpa "—"; keyboard
 *   (Enter/panah/Esc), item nonaktif tidak memancarkan `select`; varian berformat sama dibedakan `id`.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it } from 'vitest'

import { UiExportMenu } from '..'

afterEach(() => {
  document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)

const q = <E extends Element = HTMLElement>(sel: string) => document.body.querySelector<E>(sel)
const item = (sel: string) => q(`[data-testid="export-menu"] ${sel}`)
const teksItem = () => [...document.body.querySelectorAll('[data-testid="export-menu"] [role="menuitem"]')].map((n) => n.textContent?.trim())

describe('UiExportMenu — satu format (CR-212)', () => {
  it.each([
    ['xlsx', 'Ekspor Excel', 'Excel (.xlsx): Daftar tag'],
    ['pdf', 'Ekspor PDF', 'PDF (.pdf): Daftar tag'],
    ['csv', 'Ekspor CSV', 'CSV (.csv): Daftar tag'],
  ] as const)('%s → tombol "%s", tooltip "%s", klik langsung memancarkan select', async (key, teks, tooltip) => {
    const w = mount(UiExportMenu, { props: { formats: [{ key, isi: 'Daftar tag' }] }, attachTo: document.body })
    const tombol = w.get('[data-testid="export-trigger"]')
    expect(tombol.element.tagName).toBe('BUTTON')
    expect(tombol.text()).toBe(teks)
    expect(tombol.attributes('data-tooltip')).toBe(tooltip)
    expect(tombol.attributes('title')).toBeUndefined()
    expect(tombol.attributes('aria-haspopup')).toBeUndefined()
    await tombol.trigger('click')
    await flushPromises()
    expect(q('[data-testid="export-menu"]')).toBeNull()
    expect(w.emitted('select')).toEqual([[key, key]])
  })

  it('tanpa isi: tooltip hanya ekstensi; disabled/loading tidak memancarkan select', async () => {
    const w = mount(UiExportMenu, { props: { formats: [{ key: 'xlsx' }], disabled: true }, attachTo: document.body })
    // R1: saat nonaktif, pemicu tooltip = span pembungkus (tombol disabled tidak menerima hover).
    const bungkus = w.get('[data-ui="ekspor-nonaktif"]')
    expect(bungkus.attributes('data-tooltip')).toBe('Excel (.xlsx)')
    expect(bungkus.get('[data-testid="export-trigger"]').attributes('disabled')).toBeDefined()
    await w.get('[data-testid="export-trigger"]').trigger('click')
    await w.setProps({ disabled: false, loading: true })
    await w.get('[data-testid="export-trigger"]').trigger('click')
    expect(w.emitted('select')).toBeUndefined()
  })
})

describe('UiExportMenu — lebih dari satu (CR-212)', () => {
  const FORMATS = [
    { key: 'xlsx' as const, id: 'ringkas', isi: 'Ringkas, seluruh lingkup' },
    { key: 'xlsx' as const, id: 'harian', isi: 'Harian, seluruh lingkup' },
    { key: 'pdf' as const, isi: 'Daftar tampil', disabled: true },
  ]

  it('tombol "Ekspor" + chevron membuka menu; tiap item dua baris "<Format> (.<ekst>)" + keterangan kecil tanpa "—"; varian dipilih lewat id', async () => {
    const w = mount(UiExportMenu, { props: { formats: FORMATS }, attachTo: document.body })
    const tombol = w.get('[data-testid="export-trigger"]')
    expect(tombol.text()).toBe('Ekspor')
    expect(tombol.attributes('aria-haspopup')).toBe('menu')
    expect(tombol.findAll('svg')).toHaveLength(2) // ikon unduh + chevron
    ;(tombol.element as HTMLElement).click()
    await flushPromises()
    expect(q('[data-testid="export-menu"]')?.getAttribute('role')).toBe('menu')
    expect(teksItem()).toEqual(['Excel (.xlsx) Ringkas, seluruh lingkup', 'Excel (.xlsx) Harian, seluruh lingkup', 'PDF (.pdf) Daftar tampil'])
    const dua = item('[data-id="ringkas"]')!
    expect(dua.querySelector('[data-ui="ekspor-utama"]')?.textContent).toBe('Excel (.xlsx)')
    expect(dua.querySelector('[data-ui="ekspor-keterangan"]')?.textContent).toBe('Ringkas, seluruh lingkup')
    expect(dua.querySelector('[data-ui="ekspor-keterangan"]')?.className).toContain('text-slate-500')
    expect(teksItem().join('|')).not.toContain('—')
    item('[data-id="harian"]')?.click()
    await flushPromises()
    expect(w.emitted('select')).toEqual([['xlsx', 'harian']])
  })

  it('item nonaktif bertanda data-disabled dan tidak memancarkan select', async () => {
    const w = mount(UiExportMenu, { props: { formats: FORMATS }, attachTo: document.body })
    ;(w.get('[data-testid="export-trigger"]').element as HTMLElement).click()
    await flushPromises()
    const pdf = item('[data-format="pdf"]')
    expect(pdf?.hasAttribute('data-disabled')).toBe(true)
    expect(pdf?.getAttribute('aria-disabled')).toBe('true')
    pdf?.click()
    await flushPromises()
    expect(w.emitted('select')).toBeUndefined()
  })

  it('keyboard: Enter membuka menu, Esc menutup', async () => {
    mount(UiExportMenu, { props: { formats: FORMATS }, attachTo: document.body })
    const tombol = q<HTMLButtonElement>('[data-testid="export-trigger"]') as HTMLButtonElement
    tombol.focus()
    tombol.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true }))
    await flushPromises()
    expect(q('[data-testid="export-menu"]')).not.toBeNull()
    q('[data-testid="export-menu"]')?.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true, cancelable: true }))
    await flushPromises()
    expect(q('[data-testid="export-menu"]')).toBeNull()
  })

  it('label item khusus (`label`) tetap dihormati', async () => {
    mount(UiExportMenu, { props: { formats: [{ key: 'xlsx', label: 'Teks khusus' }, { key: 'csv' }] }, attachTo: document.body })
    q<HTMLElement>('[data-testid="export-trigger"]')?.click()
    await flushPromises()
    expect(teksItem()).toEqual(['Teks khusus', 'CSV (.csv)'])
  })
})
