/**
 * CR-257 — tooltip ⋮ tidak menghalangi ⋮ baris lain setelah fokus dikembalikan dari dialog. Tooltip ⋮ di samping kiri
 * (`data-side="left"`), pembungkus popper radix + konten `pointer-events: none` (tidak bisa di-hover). jsdom tidak
 * melakukan hit-test: yang diuji adalah gaya pembungkus/konten dan perilaku dismiss (pointerdown di luar layer menutup
 * tooltip, lalu menu baris lain terbuka); hit-test nyata dibuktikan di browser (`document.elementFromPoint`).
 * Tab keyboard dan hover tetap memunculkan tooltip; Esc menutup.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h, ref } from 'vue'

import ConfirmDialog from '../ConfirmDialog.vue'
import RowActionsMenu from '../RowActionsMenu.vue'
import type { RowAction } from '../rowActions'

import { openRowMenu, selectRowAction } from './rowActionsMenu.helpers'

const AKSI: RowAction[] = [
  { key: 'edit', label: 'Edit' },
  { key: 'delete', label: 'Hapus', danger: true },
]

const Harness = defineComponent({
  setup() {
    const terbuka = ref(false)
    return () =>
      h('div', [
        h(
          'table',
          h(
            'tbody',
            ['a', 'b'].map((id) =>
              h('tr', { key: id }, [
                h('td', [
                  h(RowActionsMenu, {
                    actions: AKSI,
                    label: `Aksi untuk baris ${id} dengan nama panjang sekali sampai dua baris`,
                    testid: `row-${id}`,
                    onSelect: () => (terbuka.value = true),
                  }),
                ]),
              ]),
            ),
          ),
        ),
        h(ConfirmDialog, { open: terbuka.value, title: 'Ubah?', 'onUpdate:open': (v: boolean) => (terbuka.value = v), onConfirm: () => (terbuka.value = false) }),
      ])
  },
})

const tunggu = async (): Promise<void> => {
  await new Promise((r) => setTimeout(r, 0))
  await flushPromises()
}
const tab = () => document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Tab', bubbles: true }))
const tooltip = () => document.body.querySelector<HTMLElement>('[data-testid="ui-tooltip"]')
const pemicu = (id: string) => document.body.querySelector<HTMLElement>(`[data-testid="row-${id}"]`)!

afterEach(() => {
  document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)

describe('RowActionsMenu — tooltip ⋮ (CR-257)', () => {
  it('fokus dikembalikan setelah dialog ditutup: tooltip di kiri, pembungkus + konten pointer-events none; menu baris atas bisa dibuka', async () => {
    const w = mount(Harness, { attachTo: document.body })
    await selectRowAction(w, 'row-b', 'edit')
    await tunggu()
    const batal = [...document.body.querySelectorAll<HTMLButtonElement>('button')].find((b) => b.textContent?.trim() === 'Batal')!
    batal.dispatchEvent(new Event('pointerdown', { bubbles: true }))
    batal.click()
    await tunggu()
    expect(document.activeElement).toBe(pemicu('b'))
    expect(tooltip()).toBeNull()

    // CR-388: fokus karena navigasi keyboard memunculkan tooltip, di samping dan tidak menangkap pointer
    tab()
    pemicu('b').dispatchEvent(new FocusEvent('focus'))
    await flushPromises()
    const tip = tooltip()
    expect(tip).not.toBeNull()
    expect(tip!.getAttribute('data-side')).toBe('left')
    expect(tip!.className).toContain('!pointer-events-none')
    expect(tip!.getAttribute('data-tembus')).toBe('true')
    // R1 F-1: pembungkus popper radix (position fixed, akar DismissableLayer) juga tidak menangkap pointer
    const pembungkus = tip!.closest<HTMLElement>('[data-radix-popper-content-wrapper]')
    expect(pembungkus).not.toBeNull()
    expect(pembungkus!.style.pointerEvents).toBe('none')
    expect(pembungkus!.getAttribute('data-tembus')).toBe('true')

    const menu = await openRowMenu(w, 'row-a')
    expect(menu).not.toBeNull()
    expect(pemicu('a').getAttribute('aria-expanded')).toBe('true')
  })

  it('Tab keyboard ke ⋮ memunculkan tooltip berisi label; aria-label tetap; Esc menutup', async () => {
    mount(Harness, { attachTo: document.body })
    const b = pemicu('a')
    expect(b.getAttribute('aria-label')).toBe('Aksi untuk baris a dengan nama panjang sekali sampai dua baris')
    b.focus()
    b.dispatchEvent(new FocusEvent('focus'))
    await flushPromises()
    expect(tooltip()?.textContent).toContain('Aksi untuk baris a')
    expect(b.getAttribute('aria-describedby')).toBe(document.body.querySelector('[role="tooltip"]')?.id)
    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }))
    await flushPromises()
    expect(tooltip()).toBeNull()
  })

  it('R1 F-3: pointerdown pada ⋮ baris lain menutup tooltip yang terbuka, lalu menu baris itu terbuka', async () => {
    const w = mount(Harness, { attachTo: document.body })
    tab()
    pemicu('b').focus()
    pemicu('b').dispatchEvent(new FocusEvent('focus'))
    await flushPromises()
    expect(tooltip()).not.toBeNull()

    pemicu('a').dispatchEvent(new PointerEvent('pointerdown', { bubbles: true, button: 0, pointerType: 'mouse' }))
    await flushPromises()
    expect(tooltip()).toBeNull()
    await openRowMenu(w, 'row-a')
    expect(pemicu('a').getAttribute('aria-expanded')).toBe('true')
  })

  it('hover (pointer mouse) memunculkan tooltip setelah jeda (timer palsu)', async () => {
    vi.useFakeTimers()
    try {
      mount(Harness, { attachTo: document.body })
      const b = pemicu('a')
      b.dispatchEvent(new PointerEvent('pointermove', { pointerType: 'mouse', bubbles: true }))
      await vi.advanceTimersByTimeAsync(299)
      expect(tooltip()).toBeNull()
      await vi.advanceTimersByTimeAsync(1)
      await flushPromises()
      expect(tooltip()?.getAttribute('data-side')).toBe('left')
    } finally {
      vi.useRealTimers()
    }
  })
})
