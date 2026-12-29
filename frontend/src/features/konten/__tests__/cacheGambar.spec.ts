/**
 * CR-117 lanjutan (T-08): endpoint gambar `no-store`, jadi carousel banner dan dialog popup tidak boleh mengunduh ulang gambar
 * yang sama saat slide bolak-balik. Gambar per path diunduh SEKALI selama komponen penyedia hidup; unmount → semua object URL
 * di-revoke (tanpa kebocoran). Di luar penyedia (kolom tabel kelola) GambarKonten tetap memuat sendiri.
 */
import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@/lib/axios', async (asli) => {
  const a = await asli<typeof import('@/lib/axios')>()
  const kosong = vi.fn(async () => ({ data: {} }))
  return { ...a, api: { get: kosong, post: kosong, patch: kosong, delete: kosong, put: kosong } }
})
vi.mock('../services/konten.service', () => ({
  kontenService: { popupAktif: vi.fn(), bannerAktif: vi.fn(), beritaTerbaru: vi.fn(), gambarBlob: vi.fn(async () => new Blob(['x'])) },
}))

import { createPinia, setActivePinia } from 'pinia'

import { useAuthStore } from '@/features/auth/stores/auth.store'
import { resetAntreanDialog } from '@/shared/composables/antreanDialog'
import { lupakanSemuaSimpanan, lupakanSimpanan } from '@/shared/services/masterOptionsCache'

import { buatCacheGambar, kosongkanCacheGambarSesi } from '../cacheGambar'
import BannerCarousel from '../components/BannerCarousel.vue'
import GambarKonten from '../components/GambarKonten.vue'
import PopupAktifDialog from '../components/PopupAktifDialog.vue'
import { kelolaService } from '../services/kelola.service'
import { kontenService } from '../services/konten.service'
import { resetSesiKonten } from '../sesi'

const gambarBlob = vi.mocked(kontenService.gambarBlob)
const item = (id: string) => ({ id, gambar_url: `/konten/x/${id}/gambar`, url: null, keterangan: `Ket ${id}` })
const q = (id: string) => document.body.querySelector<HTMLElement>(`[data-testid="${id}"]`)
const panggilPerPath = () => gambarBlob.mock.calls.map((c) => c[0]).sort()

let n = 0

beforeEach(() => {
  vi.clearAllMocks()
  n = 0
  resetSesiKonten()
  vi.stubGlobal('matchMedia', vi.fn().mockReturnValue({ matches: true })) // tanpa autoplay: navigasi hanya lewat klik
  URL.createObjectURL = vi.fn(() => `blob:uji-${++n}`)
  URL.revokeObjectURL = vi.fn()
})
afterEach(() => {
  resetAntreanDialog()
  vi.unstubAllGlobals()
  document.body.innerHTML = ''
})

describe('BannerCarousel — cache gambar per path', () => {
  it('bolak-balik slide mengunduh tiap gambar sekali; unmount me-revoke semua object URL', async () => {
    vi.mocked(kontenService.bannerAktif).mockResolvedValue([item('1'), item('2'), item('3')])
    const w = mount(BannerCarousel, { attachTo: document.body })
    await flushPromises()

    const maju = () => w.get('[data-testid="konten-banner-berikutnya"]').trigger('click')
    const mundur = () => w.get('[data-testid="konten-banner-sebelumnya"]').trigger('click')
    for (const aksi of [maju, maju, maju, mundur, mundur, maju, maju, maju, mundur]) {
      await aksi()
      await flushPromises()
    }

    expect(panggilPerPath()).toEqual(['/konten/x/1/gambar', '/konten/x/2/gambar', '/konten/x/3/gambar'])
    expect(URL.createObjectURL).toHaveBeenCalledTimes(3)
    expect(URL.revokeObjectURL).not.toHaveBeenCalled() // selama sesi, URL tidak dilepas (slide kembali memakainya)

    // CR-330: cache banner milik SESI — carousel dilepas (pindah halaman) tidak me-revoke; pembersihan sesi yang me-revoke.
    w.unmount()
    await flushPromises()
    expect(URL.revokeObjectURL).not.toHaveBeenCalled()
    lupakanSemuaSimpanan()
    await flushPromises()
    expect(URL.revokeObjectURL).toHaveBeenCalledTimes(3)
    for (const u of ['blob:uji-1', 'blob:uji-2', 'blob:uji-3']) expect(URL.revokeObjectURL).toHaveBeenCalledWith(u)
  })
})

describe('CR-403 — batas jumlah gambar', () => {
  it('melewati batas: yang paling lama tidak dipakai di-revoke dan diunduh lagi bila diminta', async () => {
    const muat = vi.fn(async () => new Blob(['x']))
    const c = buatCacheGambar(muat, 2)
    const a = await c.ambil('a')
    const b = await c.ambil('b')
    expect(await c.ambil('a')).toBe(a) // a baru dipakai, jadi b yang tersingkir
    await c.ambil('c')
    await flushPromises()
    expect(vi.mocked(URL.revokeObjectURL).mock.calls).toEqual([[b]])
    expect(await c.ambil('a')).toBe(a)
    expect(muat).toHaveBeenCalledTimes(3)
    expect(await c.ambil('b')).not.toBe(b)
    expect(muat).toHaveBeenCalledTimes(4)

    c.lepasSemua()
    await flushPromises()
    expect(URL.revokeObjectURL).toHaveBeenCalledTimes(4) // semua object URL yang dibuat dilepas tepat sekali
    expect(new Set(vi.mocked(URL.revokeObjectURL).mock.calls.map((x) => x[0])).size).toBe(4)
  })

  it('tersingkir saat masih mengunduh: object URL tetap di-revoke', async () => {
    let selesai!: (b: Blob) => void
    const c = buatCacheGambar((p) => (p === 'lambat' ? new Promise((r) => (selesai = r)) : Promise.resolve(new Blob(['x']))), 1)
    const p = c.ambil('lambat')
    await c.ambil('b')
    selesai(new Blob(['y']))
    const url = await p
    await flushPromises()
    expect(URL.revokeObjectURL).toHaveBeenCalledWith(url)
  })
})

describe('CR-330 — cache gambar banner tingkat sesi', () => {
  const BANNER = [item('1'), item('2')]
  async function bukaBeranda() {
    vi.mocked(kontenService.bannerAktif).mockResolvedValue(BANNER)
    const w = mount(BannerCarousel, { attachTo: document.body })
    await flushPromises()
    await w.get('[data-testid="konten-banner-berikutnya"]').trigger('click')
    await flushPromises()
    return w
  }

  it('membuka Beranda 2× dalam satu sesi → tiap gambar banner diunduh sekali', async () => {
    const pertama = await bukaBeranda()
    expect(panggilPerPath()).toEqual(['/konten/x/1/gambar', '/konten/x/2/gambar'])
    const srcPertama = pertama.get('img').attributes('src')
    pertama.unmount()

    const kedua = await bukaBeranda()
    expect(gambarBlob).toHaveBeenCalledTimes(2)
    expect(URL.createObjectURL).toHaveBeenCalledTimes(2)
    expect(URL.revokeObjectURL).not.toHaveBeenCalled()
    // Object URL yang sama dipakai lagi (gambar langsung tampil tanpa unduhan).
    expect(kedua.get('img').attributes('src')).toBe(srcPertama)
    kedua.unmount()
  })

  it('sesi berakhir (clearSession) → cache kosong, semua object URL di-revoke; sesi berikutnya mengunduh lagi', async () => {
    setActivePinia(createPinia())
    const auth = useAuthStore()
    ;(await bukaBeranda()).unmount()
    expect(URL.revokeObjectURL).not.toHaveBeenCalled()

    auth.clearSession()
    await flushPromises()
    expect(URL.revokeObjectURL).toHaveBeenCalledTimes(2)
    for (const u of ['blob:uji-1', 'blob:uji-2']) expect(URL.revokeObjectURL).toHaveBeenCalledWith(u)

    ;(await bukaBeranda()).unmount()
    expect(gambarBlob).toHaveBeenCalledTimes(4)
  })

  it('konten banner diubah di halaman kelola → gambar lama dibuang (revoke) dan Beranda memuat gambar baru', async () => {
    ;(await bukaBeranda()).unmount()
    expect(gambarBlob).toHaveBeenCalledTimes(2)

    for (const [nama, aksi] of [
      ['setStatus', () => kelolaService('banner').setStatus('1', '2')],
      ['geser', () => kelolaService('banner').geser('1', 'naik')],
      ['remove', () => kelolaService('banner').remove('1')],
    ] as const) {
      vi.mocked(URL.revokeObjectURL).mockClear()
      gambarBlob.mockClear()
      ;(await bukaBeranda()).unmount() // isi cache
      const sebelum = gambarBlob.mock.calls.length
      await aksi()
      await flushPromises()
      expect(vi.mocked(URL.revokeObjectURL).mock.calls.length, nama).toBeGreaterThanOrEqual(2)
      ;(await bukaBeranda()).unmount()
      expect(gambarBlob.mock.calls.length - sebelum, nama).toBe(2)
    }
  })

  it('unduhan yang masih berjalan saat sesi dikosongkan tidak meninggalkan object URL hidup', async () => {
    let selesai: (b: Blob) => void = () => undefined
    gambarBlob.mockImplementationOnce(() => new Promise<Blob>((r) => (selesai = r)))
    vi.mocked(kontenService.bannerAktif).mockResolvedValue([item('9')])
    const w = mount(BannerCarousel, { attachTo: document.body })
    await flushPromises()
    kosongkanCacheGambarSesi()
    selesai(new Blob(['x']))
    await flushPromises()
    expect(URL.createObjectURL).toHaveBeenCalledTimes(1)
    expect(URL.revokeObjectURL).toHaveBeenCalledWith('blob:uji-1')
    w.unmount()
  })

  it('CR-330 R1: penanda versi (?v) bagian dari kunci cache — v sama tidak mengunduh ulang, v berubah mengunduh gambar baru', async () => {
    const versi = (v: string) => [{ id: '1', gambar_url: `/konten/banner/1/gambar?v=${v}`, url: null, keterangan: 'Banner 1' }]
    const buka = async (v: string) => {
      vi.mocked(kontenService.bannerAktif).mockResolvedValue(versi(v))
      lupakanSimpanan('beranda:konten:') // daftar banner segar lagi (CR-323), gambar sesi TIDAK dikosongkan
      const w = mount(BannerCarousel, { attachTo: document.body })
      await flushPromises()
      return w
    }

    const a = await buka('aaaaaaaaaaaa')
    const srcA = a.get('img').attributes('src')
    a.unmount()
    ;(await buka('aaaaaaaaaaaa')).unmount()
    expect(gambarBlob.mock.calls.map((c) => c[0])).toEqual(['/konten/banner/1/gambar?v=aaaaaaaaaaaa'])

    // Admin mengganti berkas: daftar banner segar membawa v baru → unduhan baru untuk alamat ber-v baru.
    const b = await buka('bbbbbbbbbbbb')
    expect(gambarBlob.mock.calls.map((c) => c[0])).toEqual(['/konten/banner/1/gambar?v=aaaaaaaaaaaa', '/konten/banner/1/gambar?v=bbbbbbbbbbbb'])
    expect(b.get('img').attributes('src')).not.toBe(srcA)
    b.unmount()

    // Object URL versi lama dilepas saat cache sesi dikosongkan (bersama yang baru).
    expect(URL.revokeObjectURL).not.toHaveBeenCalled()
    kosongkanCacheGambarSesi()
    await flushPromises()
    expect(URL.revokeObjectURL).toHaveBeenCalledWith(srcA)
    expect(URL.revokeObjectURL).toHaveBeenCalledTimes(2)
  })

  it('popup tetap memakai cache milik komponen (di-revoke saat dialog dilepas), bukan cache sesi', async () => {
    vi.mocked(kontenService.popupAktif).mockResolvedValue([item('1')])
    const w = mount(PopupAktifDialog, { attachTo: document.body })
    await flushPromises()
    w.unmount()
    await flushPromises()
    expect(URL.revokeObjectURL).toHaveBeenCalledTimes(1)
  })
})

describe('PopupAktifDialog — cache gambar per path', () => {
  it('Sebelumnya/Berikutnya bolak-balik tanpa unduh ulang; tutup/unmount me-revoke semua', async () => {
    vi.mocked(kontenService.popupAktif).mockResolvedValue([item('1'), item('2')])
    const w = mount(PopupAktifDialog, { attachTo: document.body })
    await flushPromises()
    expect(q('konten-popup-aktif')).not.toBeNull()

    for (const id of ['konten-popup-berikutnya', 'konten-popup-sebelumnya', 'konten-popup-berikutnya', 'konten-popup-sebelumnya']) {
      q(id)?.click()
      await flushPromises()
    }

    expect(panggilPerPath()).toEqual(['/konten/x/1/gambar', '/konten/x/2/gambar'])
    expect(URL.createObjectURL).toHaveBeenCalledTimes(2)

    w.unmount()
    await flushPromises()
    expect(URL.revokeObjectURL).toHaveBeenCalledTimes(2)
  })
})

describe('buatCacheGambar', () => {
  it('permintaan bersamaan untuk path yang sama memakai satu unduhan', async () => {
    const muat = vi.fn(async () => new Blob(['x']))
    const c = buatCacheGambar(muat)
    const [a, b] = await Promise.all([c.ambil('/p'), c.ambil('/p')])
    expect(a).toBe(b)
    expect(muat).toHaveBeenCalledTimes(1)
    c.lepasSemua()
  })

  it('unduhan gagal tidak di-cache (percobaan berikutnya mengunduh lagi)', async () => {
    const muat = vi.fn().mockRejectedValueOnce(new Error('x')).mockResolvedValue(new Blob(['x']))
    const c = buatCacheGambar(muat)
    await expect(c.ambil('/p')).rejects.toThrow()
    await expect(c.ambil('/p')).resolves.toMatch(/^blob:/)
    expect(muat).toHaveBeenCalledTimes(2)
    c.lepasSemua()
  })

  it('CR-330 kosongkan(): revoke semua, lalu cache bisa dipakai lagi dengan unduhan baru', async () => {
    const muat = vi.fn(async () => new Blob(['x']))
    const c = buatCacheGambar(muat)
    const lama = await c.ambil('/p')
    c.kosongkan()
    await flushPromises()
    expect(URL.revokeObjectURL).toHaveBeenCalledWith(lama)
    const baru = await c.ambil('/p')
    expect(baru).not.toBe(lama)
    expect(muat).toHaveBeenCalledTimes(2)
    c.lepasSemua()
  })

  it('unduhan yang selesai SETELAH lepasSemua langsung di-revoke (tanpa kebocoran)', async () => {
    let selesai: (b: Blob) => void = () => undefined
    const c = buatCacheGambar(() => new Promise<Blob>((r) => (selesai = r)))
    const p = c.ambil('/p')
    p.catch(() => undefined)
    c.lepasSemua()
    selesai(new Blob(['x']))
    await expect(p).rejects.toThrow()
    expect(URL.revokeObjectURL).toHaveBeenCalledTimes(1)
  })
})

describe('GambarKonten tanpa penyedia cache', () => {
  it('tetap memuat sendiri dan me-revoke saat dilepas (kolom tabel kelola)', async () => {
    const w = mount(GambarKonten, { props: { path: '/konten/x/9/gambar', alt: 'A' } })
    await flushPromises()
    expect(gambarBlob).toHaveBeenCalledTimes(1)
    w.unmount()
    expect(URL.revokeObjectURL).toHaveBeenCalledTimes(1)
  })
})
