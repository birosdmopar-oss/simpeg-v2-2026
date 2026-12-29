/** CR-388 (U-26): fokus yang dikembalikan program (sesudah klik/Enter/ketikan) tidak memunculkan tooltip; Tab tetap memunculkan. */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import UiTooltip from '../UiTooltip.vue'

enableAutoUnmount(afterEach)

const tooltip = () => document.body.querySelector('[data-testid="ui-tooltip"]')
const tekan = (key: string) => document.dispatchEvent(new KeyboardEvent('keydown', { key, bubbles: true }))

async function fokuskan(ulang = true) {
  const w = mount(UiTooltip, {
    props: { content: 'Aksi untuk Budi' },
    slots: { default: '<button type="button">⋮</button>' },
    attachTo: document.body,
  })
  w.get('button').element.focus()
  if (ulang) await w.get('button').trigger('focus')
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

  it('fokus pada milidetik yang sama dengan pemasangan pemicu tetap memunculkan tooltip', async () => {
    const jam = vi.spyOn(Date, 'now').mockReturnValue(1_800_000_000_000)
    try {
      tekan('Tab')
      // Tanpa trigger() test-utils: ia menggeser waktu event 1 ms sehingga kasus ini tidak pernah terjadi.
      await fokuskan(false)
      expect(tooltip()).not.toBeNull()
    } finally {
      jam.mockRestore()
    }
  })
})
