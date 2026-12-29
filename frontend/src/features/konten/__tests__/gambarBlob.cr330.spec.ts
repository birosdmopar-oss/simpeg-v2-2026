/**
 * CR-330 R1 — `gambar_url` kini `/konten/{jenis}/{id}/gambar?v=<penanda>`: klien meneruskannya apa adanya (query utuh, tanpa
 * `?` ganda dan tanpa parameter tambahan) sebagai blob.
 */
import { describe, expect, it, vi } from 'vitest'

const get = vi.hoisted(() => vi.fn(async () => ({ data: new Blob(['x']) })))
vi.mock('@/lib/axios', async (asli) => ({ ...(await asli<typeof import('@/lib/axios')>()), api: { get } }))

import { kontenService } from '../services/konten.service'

describe('kontenService.gambarBlob', () => {
  it.each(['/konten/banner/7/gambar?v=0123456789ab', '/konten/popup/3/gambar'])('meneruskan %s apa adanya', async (path) => {
    get.mockClear()
    const blob = await kontenService.gambarBlob(path)
    expect(blob).toBeInstanceOf(Blob)
    expect(get).toHaveBeenCalledTimes(1)
    expect(get).toHaveBeenCalledWith(path, { responseType: 'blob' })
    const [url, opsi] = get.mock.calls[0] as unknown as [string, Record<string, unknown>]
    expect(url.split('?').length).toBeLessThanOrEqual(2)
    expect(opsi).not.toHaveProperty('params')
  })
})
