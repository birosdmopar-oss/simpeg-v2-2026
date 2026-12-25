/** CR-388 (U-26): fokus yang dikembalikan program (sesudah klik/Enter/ketikan) tidak memunculkan tooltip; Tab tetap memunculkan. */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it } from 'vitest'

import UiTooltip from '../UiTooltip.vue'

enableAutoUnmount(afterEach)

const tooltip = () => document.body.querySelector('[data-testid="ui-tooltip"]')
const tekan = (key: string) => document.dispatchEvent(new KeyboardEvent('keydown', { key, bubbles: true }))

async function fokuskan() {
  const w = mount(UiTooltip, {
    props: { content: 'Aksi untuk Budi' },
    slots: { default: '<button type="button">⋮</button>' },
    attachTo: document.body,
  })
  w.get('button').element.focus()
  await w.get('button').trigger('focus')
  await flushPromises()
}

describe('UiTooltip — modalitas fokus (CR-388)', () => {
  it.each(['Enter', ' ', 'Escape', 'a'])('interaksi terakhir "%s": fokus program tidak memunculkan tooltip', async (key) => {
    tekan('Tab')
    tekan(key)
    await fokuskan()
    expect(tooltip()).toBeNull()
  })

  it('interaksi terakhir klik: fokus program tidak memunculkan tooltip', async () => {
    tekan('Tab')
    document.dispatchEvent(new Event('pointerdown', { bubbles: true }))
    await fokuskan()
    expect(tooltip()).toBeNull()
  })

  it.each(['Tab', 'ArrowDown', 'Home'])('navigasi keyboard "%s": tooltip tetap muncul (Shift tidak mengubah)', async (key) => {
    tekan('Enter')
    tekan(key)
    tekan('Shift')
    await fokuskan()
    expect(tooltip()).not.toBeNull()
  })
})
