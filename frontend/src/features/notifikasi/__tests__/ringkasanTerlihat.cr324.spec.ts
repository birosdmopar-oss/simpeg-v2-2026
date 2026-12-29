/**
 * CR-324 (N5): lonceng — tab kembali terlihat hanya memuat bila muat terakhir lebih dari 60 detik lalu; interval 180 dtk
 * tidak berubah.
 */
import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'

const ringkasan = vi.fn()
vi.mock('../services/notifikasi.service', () => ({ notifikasiService: { ringkasan: () => ringkasan() } }))

import { INTERVAL_POLLING_MS, resetRingkasanNotifikasi, useRingkasanNotifikasi } from '../composables/useRingkasanNotifikasi'

const terlihatSebagai = (v: DocumentVisibilityState) => vi.spyOn(document, 'visibilityState', 'get').mockReturnValue(v)
const ubahTerlihat = () => document.dispatchEvent(new Event('visibilitychange'))

function pasang() {
  return mount(
    defineComponent({
      setup() {
        const { total } = useRingkasanNotifikasi()
        return () => h('span', String(total.value))
      },
    }),
  )
}

beforeEach(() => {
  vi.useFakeTimers()
  resetRingkasanNotifikasi()
  ringkasan.mockReset().mockResolvedValue({ notifikasi_belum_dibaca: 1, butuh_approval: 0, berita_belum_dibaca: 0 })
})
afterEach(() => {
  vi.restoreAllMocks()
  vi.useRealTimers()
  resetRingkasanNotifikasi()
})

describe('useRingkasanNotifikasi (CR-324)', () => {
  it('kembali terlihat < 60 detik → tanpa request; > 60 detik → satu request', async () => {
    const w = pasang()
    await flushPromises()
    expect(ringkasan).toHaveBeenCalledTimes(1)

    terlihatSebagai('hidden')
    ubahTerlihat()
    await vi.advanceTimersByTimeAsync(45_000)
    terlihatSebagai('visible')
    ubahTerlihat()
    await flushPromises()
    expect(ringkasan).toHaveBeenCalledTimes(1)

    terlihatSebagai('hidden')
    ubahTerlihat()
    await vi.advanceTimersByTimeAsync(16_000)
    terlihatSebagai('visible')
    ubahTerlihat()
    await flushPromises()
    expect(ringkasan).toHaveBeenCalledTimes(2)
    w.unmount()
  })

  it('interval polling tetap 180 detik selama tab terlihat', async () => {
    const w = pasang()
    await flushPromises()
    await vi.advanceTimersByTimeAsync(INTERVAL_POLLING_MS - 1)
    expect(ringkasan).toHaveBeenCalledTimes(1)
    await vi.advanceTimersByTimeAsync(1)
    expect(ringkasan).toHaveBeenCalledTimes(2)
    expect(INTERVAL_POLLING_MS).toBe(180_000)
    w.unmount()
  })
})
