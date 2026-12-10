/**
 * CR-257 — tooltip ⋮ tidak menghalangi ⋮ baris lain setelah fokus dikembalikan dari dialog. Tooltip ⋮ di samping kiri
 * (`data-side="left"`), konten tembus klik (`pointer-events-none`, tidak bisa di-hover). Tab keyboard dan hover tetap
 * memunculkan tooltip; Esc menutup.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it } from 'vitest'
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
const tooltip = () => document.body.querySelector<HTMLElement>('[data-testid="ui-tooltip"]')
const pemicu = (id: string) => document.body.querySelector<HTMLElement>(`[data-testid="row-${id}"]`)!

afterEach(() => {
  document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)

describe('RowActionsMenu — tooltip ⋮ (CR-257)', () => {
  it('fokus dikembalikan setelah dialog ditutup: tooltip di kiri, tembus klik; klik ⋮ baris di atasnya langsung membuka menunya', async () => {
    const w = mount(Harness, { attachTo: document.body })
    await selectRowAction(w, 'row-b', 'edit')
    await tunggu()
    const batal = [...document.body.querySelectorAll<HTMLButtonElement>('button')].find((b) => b.textContent?.trim() === 'Batal')!
    batal.click()
    await tunggu()
    expect(document.activeElement).toBe(pemicu('b'))

    // tooltip boleh muncul karena fokus, tetapi di samping dan tidak menangkap pointer
    pemicu('b').dispatchEvent(new FocusEvent('focus'))
    await flushPromises()
    const tip = tooltip()
    expect(tip).not.toBeNull()
    expect(tip!.getAttribute('data-side')).toBe('left')
    expect(tip!.className).toContain('pointer-events-none')
    expect(tip!.getAttribute('data-tembus')).toBe('true')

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

  it('hover (pointer mouse) memunculkan tooltip setelah jeda', async () => {
    mount(Harness, { attachTo: document.body })
    const b = pemicu('a')
    b.dispatchEvent(new PointerEvent('pointermove', { pointerType: 'mouse', bubbles: true }))
    await new Promise((r) => setTimeout(r, 350))
    await flushPromises()
    expect(tooltip()?.getAttribute('data-side')).toBe('left')
  })
})

describe('UiTooltip tembus (CR-257) — bawaan tidak berubah', () => {
  it('tanpa `tembus`: konten tanpa pointer-events-none, sisi bawaan atas', async () => {
    const UiTooltip = (await import('@/shared/ui/UiTooltip.vue')).default
    const w = mount(UiTooltip, { props: { content: 'Isi' }, slots: { default: '<button type="button" data-testid="p">x</button>' }, attachTo: document.body })
    const b = w.get('[data-testid="p"]').element as HTMLElement
    b.focus()
    b.dispatchEvent(new FocusEvent('focus'))
    await flushPromises()
    expect(tooltip()!.className).not.toContain('pointer-events-none')
    expect(tooltip()!.getAttribute('data-side')).toBe('top')
    expect(tooltip()!.hasAttribute('data-tembus')).toBe(false)
  })
})
