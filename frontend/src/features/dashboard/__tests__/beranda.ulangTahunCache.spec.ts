/**
 * CR-313 — cache tingkat modul daftar & foto ulang tahun di berandaService: kunjungan ulang Beranda tidak mengulang request,
 * janji gagal tidak disimpan, entri kedaluwarsa (TTL) dan pergantian tanggal memuat ulang.
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

const api = vi.hoisted(() => ({ get: vi.fn() }))
vi.mock('@/lib/axios', () => ({ api }))

import { berandaService, kosongkanCacheUlangTahun, TTL_ULANG_TAHUN_MS } from '../services/beranda.service'

beforeEach(() => {
  vi.useFakeTimers()
  vi.setSystemTime(new Date(2026, 10, 10, 9, 0, 0))
  kosongkanCacheUlangTahun()
  api.get.mockReset()
})
afterEach(() => vi.useRealTimers())

describe('berandaService — cache ulang tahun (CR-313)', () => {
  it('daftar per hari di-cache: panggilan kedua tanpa request; ini dan besok terpisah', async () => {
    api.get.mockImplementation(async (_u: string, cfg: { params: { hari: string } }) => ({ data: { items: [{ foto_kunci: cfg.params.hari }] } }))

    const a = await berandaService.ulangTahun('ini')
    const b = await berandaService.ulangTahun('ini')
    const c = await berandaService.ulangTahun('besok')

    expect(b).toBe(a)
    expect(c).toEqual([{ foto_kunci: 'besok' }])
    expect(api.get).toHaveBeenCalledTimes(2)
  })

  it('foto di-cache per kunci; kunci lain tetap diminta', async () => {
    api.get.mockImplementation(async (u: string) => ({ data: new Blob([u]) }))

    await berandaService.fotoUlangTahun('111')
    await berandaService.fotoUlangTahun('111')
    await berandaService.fotoUlangTahun('222')

    expect(api.get).toHaveBeenCalledTimes(2)
  })

  it('permintaan gagal tidak disimpan: percobaan berikutnya meminta lagi', async () => {
    api.get.mockRejectedValueOnce(new Error('x')).mockResolvedValueOnce({ data: { items: [] } })

    await expect(berandaService.ulangTahun('ini')).rejects.toThrow('x')
    await expect(berandaService.ulangTahun('ini')).resolves.toEqual([])
    expect(api.get).toHaveBeenCalledTimes(2)
  })

  it('kedaluwarsa setelah TTL dan saat tanggal berganti', async () => {
    api.get.mockResolvedValue({ data: { items: [] } })

    await berandaService.ulangTahun('ini')
    vi.advanceTimersByTime(TTL_ULANG_TAHUN_MS - 1000)
    await berandaService.ulangTahun('ini')
    expect(api.get).toHaveBeenCalledTimes(1)

    vi.advanceTimersByTime(2000)
    await berandaService.ulangTahun('ini')
    expect(api.get).toHaveBeenCalledTimes(2)

    vi.setSystemTime(new Date(2026, 10, 11, 0, 1, 0))
    await berandaService.ulangTahun('ini')
    expect(api.get).toHaveBeenCalledTimes(3)
  })
})
