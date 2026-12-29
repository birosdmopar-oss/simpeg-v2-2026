/**
 * Pembantu test (CR-330): menunggu komponen yang dimuat malas (`defineAsyncComponent`: panel lonceng, widget Vanya, dialog
 * pengingat cuti, dialog form digital/survei) sampai chunk-nya selesai diimpor dan komponennya terpasang.
 */
import { flushPromises } from '@vue/test-utils'
import { vi } from 'vitest'

export async function tungguKomponenMalas(): Promise<void> {
  await flushPromises()
  await vi.dynamicImportSettled()
  await flushPromises()
}
