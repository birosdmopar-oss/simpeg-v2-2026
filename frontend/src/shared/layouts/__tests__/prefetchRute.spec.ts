/**
 * CR-206: prefetch chunk rute — hanya pemuat lazy yang dipanggil (sekali per rute), komponen biasa tidak, gagal
 * diabaikan diam-diam (boleh dicoba lagi), idle hanya untuk daftar yang diberikan, mode hemat data mematikan idle.
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { JEDA_PREFETCH_IDLE, prefetchRute, prefetchSaatIdle, resetPrefetchRute } from '../prefetchRute'

const stub = { render: () => null }

function siapkan() {
  const a = vi.fn(() => Promise.resolve({ default: stub }))
  const b = vi.fn(() => Promise.resolve({ default: stub }))
  const rusak = vi.fn(() => Promise.reject(new Error('offline')))
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', component: stub },
      { path: '/a', name: 'a', component: a },
      { path: '/b', component: b },
      { path: '/rusak', component: rusak },
    ],
  })
  return { router, a, b, rusak }
}

beforeEach(() => {
  resetPrefetchRute()
  vi.useFakeTimers()
})
afterEach(() => {
  vi.useRealTimers()
  Reflect.deleteProperty(navigator, 'connection')
})

describe('prefetchRute (CR-206)', () => {
  it('memanggil pemuat lazy sekali per rute (nama atau path); komponen biasa tidak dipanggil; tujuan tak dikenal aman', () => {
    const { router, a } = siapkan()
    prefetchRute(router, { name: 'a' })
    prefetchRute(router, '/a')
    expect(a).toHaveBeenCalledTimes(1)
    expect(() => prefetchRute(router, '/')).not.toThrow()
    expect(() => prefetchRute(router, { name: 'tidak-ada' })).not.toThrow()
  })

  it('gagal diabaikan diam-diam dan boleh dicoba lagi', async () => {
    const { router, rusak } = siapkan()
    void prefetchRute(router, '/rusak')
    await vi.runAllTimersAsync()
    void prefetchRute(router, '/rusak')
    expect(rusak).toHaveBeenCalledTimes(2)
  })

  it('idle: mulai sesudah jeda, hanya tujuan yang diberikan, berurutan (berikutnya sesudah unduhan sebelumnya selesai); pembatal menghentikan sisa', async () => {
    let lepasA!: () => void
    const { router, b, rusak } = siapkan()
    const a = vi.fn(() => new Promise<{ default: typeof stub }>((r) => (lepasA = () => r({ default: stub }))))
    router.addRoute({ path: '/a2', component: a })
    const batal = prefetchSaatIdle(router, ['/a2', '/b'])
    await vi.advanceTimersByTimeAsync(JEDA_PREFETCH_IDLE)
    expect(a).not.toHaveBeenCalled()
    await vi.advanceTimersByTimeAsync(1500)
    expect(a).toHaveBeenCalledTimes(1)
    // '/a2' belum selesai diunduh → '/b' belum diminta walau idle berulang.
    await vi.advanceTimersByTimeAsync(10_000)
    expect(b).not.toHaveBeenCalled()
    lepasA()
    await vi.advanceTimersByTimeAsync(1500)
    expect(b).toHaveBeenCalledTimes(1)
    expect(rusak).not.toHaveBeenCalled()

    const c = vi.fn(() => Promise.resolve({ default: stub }))
    router.addRoute({ path: '/c', component: c })
    const batal2 = prefetchSaatIdle(router, ['/c'])
    batal2()
    await vi.advanceTimersByTimeAsync(20_000)
    expect(c).not.toHaveBeenCalled()
    batal()
  })

  it('navigator.connection.saveData → prefetch idle mati', async () => {
    Object.defineProperty(navigator, 'connection', { value: { saveData: true }, configurable: true })
    const { router, a } = siapkan()
    prefetchSaatIdle(router, ['/a'])
    await vi.advanceTimersByTimeAsync(10_000)
    expect(a).not.toHaveBeenCalled()
  })
})
