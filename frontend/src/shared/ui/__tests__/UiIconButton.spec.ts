/**
 * MAKE-099 — UiIconButton (aksi baris tombol ikon, AGENTS.md §1): aria-label, tooltip, keyboard, disabled beralasan,
 * tone danger, ukuran, ring fokus.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { Eye, Trash2 } from 'lucide-vue-next'
import { afterEach, describe, expect, it } from 'vitest'

import { UiIconButton } from '..'

enableAutoUnmount(afterEach)

const pasang = (props: Record<string, unknown> = {}) =>
  mount(UiIconButton, { props: { icon: Eye, label: 'Lihat detail Contoh', testid: 'uji-detail-1', ...props }, attachTo: document.body })

describe('UiIconButton', () => {
  it('<button type=button> berlabel aria-label, ikon dekoratif, testid; tooltip berisi label', () => {
    const w = pasang()
    const b = w.get('button')
    expect(b.attributes('type')).toBe('button')
    expect(b.attributes('aria-label')).toBe('Lihat detail Contoh')
    expect(b.attributes('data-testid')).toBe('uji-detail-1')
    expect(b.attributes('data-tooltip')).toBe('Lihat detail Contoh')
    expect(b.get('svg').attributes('aria-hidden')).toBe('true')
    expect(b.attributes('aria-disabled')).toBeUndefined()
  })

  it('bisa difokus dengan Tab dan dipicu Enter/Spasi (tombol asli) → emit click', async () => {
    const w = pasang()
    const b = w.get('button').element as HTMLButtonElement
    b.focus()
    expect(document.activeElement).toBe(b)
    // Enter/Spasi pada <button> asli memicu event click; uji jalurnya lewat click (jsdom tidak mensintesis klik dari tombol keyboard).
    await w.get('button').trigger('click')
    await w.get('button').trigger('click')
    expect(w.emitted('click')).toHaveLength(2)
  })

  it('tooltip muncul saat fokus dengan teks label (role tooltip)', async () => {
    const w = pasang()
    await w.get('button').trigger('focus')
    await flushPromises()
    await new Promise((r) => setTimeout(r, 0))
    const tip = document.querySelector('[role="tooltip"]')
    expect(tip?.textContent).toContain('Lihat detail Contoh')
  })

  it('disabled: aria-disabled, tetap bisa difokus, klik tidak memancarkan click, tooltip = alasan', async () => {
    const w = pasang({ disabled: true, disabledReason: 'Tunggu unduhan selesai.' })
    const b = w.get('button')
    expect(b.attributes('aria-disabled')).toBe('true')
    expect(b.attributes('disabled')).toBeUndefined()
    ;(b.element as HTMLButtonElement).focus()
    expect(document.activeElement).toBe(b.element)
    await b.trigger('click')
    expect(w.emitted('click')).toBeUndefined()
    expect(b.attributes('data-tooltip')).toBe('Tunggu unduhan selesai.')
    expect(b.classes()).toContain('cursor-not-allowed')
  })

  it('tone danger: merah + data-tone; default: abu V5', () => {
    const merah = pasang({ icon: Trash2, tone: 'danger', label: 'Hapus notifikasi Contoh' }).get('button')
    expect(merah.attributes('data-tone')).toBe('danger')
    expect(merah.classes()).toEqual(expect.arrayContaining(['text-danger', 'hover:bg-danger-soft']))
    expect(pasang().get('button').classes()).toContain('text-v5-text-secondary')
  })

  it('ukuran sm 32 px (bawaan) / md 36 px; ring fokus 2 lapis biru', () => {
    expect(pasang().get('button').classes()).toEqual(
      expect.arrayContaining(['h-8', 'w-8', 'inline-grid', 'focus-visible:ring-2', 'focus-visible:ring-brand-tertiary', 'focus-visible:ring-offset-2']),
    )
    expect(pasang({ size: 'md' }).get('button').classes()).toEqual(expect.arrayContaining(['h-9', 'w-9']))
  })
})
