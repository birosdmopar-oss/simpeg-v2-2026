/**
 * CR-317: cache opsi master per sesi — dua pemakaian = satu request, gagal tidak disimpan, invalidasi saat entitas diubah,
 * kedaluwarsa ±10 menit, dan kosong saat keluar.
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

const get = vi.fn()
const post = vi.fn()
vi.mock('@/lib/axios', () => ({ api: { get: (...a: unknown[]) => get(...a), post: (...a: unknown[]) => post(...a) } }))

import { masterService } from '@/features/master-data/services/master.service'

import { masterOptionsTersimpan } from '../masterOptions'
import { lupakanSemuaSimpanan, simpanSementara } from '../masterOptionsCache'

beforeEach(() => {
  get.mockReset()
  get.mockImplementation(async (url: string, cfg?: { params?: Record<string, string> }) => ({ data: [{ id: '1', nama: `${url}?${JSON.stringify(cfg?.params ?? {})}` }] }))
  post.mockReset()
  post.mockResolvedValue({ data: { id: '2' } })
})
afterEach(() => vi.useRealTimers())

describe('masterOptionsTersimpan (CR-317)', () => {
  it('dua pemanggilan bersamaan & berurutan → satu GET; induk/filter berbeda = kunci berbeda', async () => {
    const [a, b] = await Promise.all([masterOptionsTersimpan('unit'), masterOptionsTersimpan('unit')])
    await masterOptionsTersimpan('unit')
    expect(a).toBe(b)
    expect(get).toHaveBeenCalledTimes(1)

    await masterOptionsTersimpan('satker', '5')
    await masterOptionsTersimpan('satker', '6')
    await masterOptionsTersimpan('satker', '5')
    await masterOptionsTersimpan('kota', null, { b: '2', a: '1' })
    await masterOptionsTersimpan('kota', null, { a: '1', b: '2' })
    expect(get).toHaveBeenCalledTimes(4)
  })

  it('gagal tidak disimpan: pemanggilan berikutnya mencoba lagi', async () => {
    get.mockRejectedValueOnce(new Error('jaringan'))
    await expect(masterOptionsTersimpan('unit')).rejects.toThrow('jaringan')
    await expect(masterOptionsTersimpan('unit')).resolves.toHaveLength(1)
    expect(get).toHaveBeenCalledTimes(2)
  })

  it('create pada entitas → opsi entitas itu dimuat ulang; entitas lain tetap dari cache', async () => {
    await masterOptionsTersimpan('unit')
    await masterOptionsTersimpan('satker', '5')
    await masterService.create('unit', { nama: 'Unit Baru' })
    await masterOptionsTersimpan('unit')
    await masterOptionsTersimpan('satker', '5')
    expect(get.mock.calls.map((c) => c[0])).toEqual(['/master/unit/options', '/master/satker/options', '/master/unit/options'])
  })

  it('kedaluwarsa sesudah 10 menit; lupakanSemuaSimpanan (keluar) mengosongkan cache', async () => {
    vi.useFakeTimers()
    await masterOptionsTersimpan('unit')
    vi.advanceTimersByTime(9 * 60 * 1000)
    await masterOptionsTersimpan('unit')
    expect(get).toHaveBeenCalledTimes(1)
    vi.advanceTimersByTime(2 * 60 * 1000)
    await masterOptionsTersimpan('unit')
    expect(get).toHaveBeenCalledTimes(2)
    lupakanSemuaSimpanan()
    await masterOptionsTersimpan('unit')
    expect(get).toHaveBeenCalledTimes(3)
  })

  it('simpanSementara dipakai untuk data non-master (periode SKP)', async () => {
    const ambil = vi.fn().mockResolvedValue([{ id: '2026', label: '2026' }])
    await simpanSementara('pegawai:periode-skp', ambil)
    await simpanSementara('pegawai:periode-skp', ambil)
    expect(ambil).toHaveBeenCalledTimes(1)
  })
})
