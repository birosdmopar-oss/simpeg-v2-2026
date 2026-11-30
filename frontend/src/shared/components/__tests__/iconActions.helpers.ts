/**
 * Helper test aksi baris tombol ikon (MAKE-099, AGENTS.md §1): baca tombol `UiIconButton` di dalam satu baris
 * (atau wadah) dan klik satu tombol lewat `testid` `<fitur>-<aksi>-<id>`.
 */
import type { DOMWrapper, VueWrapper } from '@vue/test-utils'
import { flushPromises } from '@vue/test-utils'

export interface IconAction {
  testid: string
  label: string
  danger: boolean
  disabled: boolean
}

type Wadah = VueWrapper | DOMWrapper<Element>

/** Daftar tombol ikon (urut DOM) di dalam elemen ber-`data-testid` `rowTestid`. */
export function iconActions(root: Wadah, rowTestid: string): IconAction[] {
  return root
    .get(`[data-testid="${rowTestid}"]`)
    .findAll('[data-ui="icon-button"]')
    .map((b) => ({
      testid: b.attributes('data-testid') ?? '',
      label: b.attributes('aria-label') ?? '',
      danger: b.attributes('data-tone') === 'danger',
      disabled: b.attributes('aria-disabled') === 'true',
    }))
}

/** Klik tombol ikon lewat testid lalu tunggu janji tertunda. */
export async function clickIconAction(root: Wadah, testid: string): Promise<void> {
  await root.get(`[data-testid="${testid}"]`).trigger('click')
  await flushPromises()
}
