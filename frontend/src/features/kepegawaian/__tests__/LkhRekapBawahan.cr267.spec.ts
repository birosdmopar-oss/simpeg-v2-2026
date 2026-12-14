/**
 * CR-267: Rekap LKH bawahan — teks kosong hanya tampil sesudah respons berhasil (bukan sebelum muat, bukan sesudah galat).
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../services/lkh.service', () => ({
  lkhService: { rekap: vi.fn(), rekapBawahan: vi.fn() },
}))

import LkhRekapBawahan from '../components/LkhRekapBawahan.vue'
import { lkhService } from '../services/lkh.service'

import { apiError } from './fixtures'

const svc = vi.mocked(lkhService)
type RekapRes = Awaited<ReturnType<typeof lkhService.rekap>>

afterEach(() => {
  document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)

beforeEach(() => {
  svc.rekap.mockReset()
})

describe('LkhRekapBawahan — kosong tidak tampil sebelum data dimuat (CR-267)', () => {
  it('render pertama dan selama rekap tertunda: bukan teks kosong; sesudah respons kosong: teks kosong', async () => {
    let selesai!: (v: RekapRes) => void
    svc.rekap.mockReturnValue(new Promise((r) => (selesai = r)))
    const w = mount(LkhRekapBawahan, { attachTo: document.body })

    expect(w.find('[data-testid="lkh-rekap-empty"]').exists()).toBe(false)
    await flushPromises()
    expect(w.find('[data-testid="lkh-rekap-empty"]').exists()).toBe(false)

    selesai({ bulan: '2026-10', ds: '2026-10-01', de: '2026-10-31', items: [] })
    await flushPromises()
    expect(w.find('[data-testid="lkh-rekap-empty"]').exists()).toBe(true)
  })

  it('galat muat: hanya pesan galat, tanpa teks kosong', async () => {
    svc.rekap.mockRejectedValue(apiError(500))
    const w = mount(LkhRekapBawahan, { attachTo: document.body })
    await flushPromises()
    expect(w.find('[data-testid="lkh-rekap-error"]').exists()).toBe(true)
    expect(w.find('[data-testid="lkh-rekap-empty"]').exists()).toBe(false)
  })
})
