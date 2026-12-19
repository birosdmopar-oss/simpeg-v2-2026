/**
 * CR-330 (N6) — Kelola Popup/Banner: thumbnail diunduh sekali per alamat selama halaman terbuka (ubah status / geser urutan
 * memuat ulang daftar tanpa mengunduh ulang gambar), dimuat malas saat mendekati area pandang, dan dibuang saat konten
 * disimpan (berkas bisa diganti sedangkan alamat per id tetap). Pratinjau memakai cache yang sama.
 */
import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import type { KontenGambarRow } from '../types'

const svc = vi.hoisted(() => ({ list: vi.fn(), setStatus: vi.fn(), geser: vi.fn(), remove: vi.fn(), opsiUnitSatker: vi.fn(), target: vi.fn() }))
vi.mock('../services/kelola.service', async (orig) => ({ ...(await orig<typeof import('../services/kelola.service')>()), kelolaService: () => svc }))
vi.mock('../services/konten.service', () => ({
  kontenService: { popupAktif: vi.fn(), bannerAktif: vi.fn(), beritaTerbaru: vi.fn(), gambarBlob: vi.fn(async () => new Blob(['x'])) },
}))

import GambarKonten from '../components/GambarKonten.vue'
import { kontenService } from '../services/konten.service'
import KontenGambarKelolaView from '../views/KontenGambarKelolaView.vue'

const gambarBlob = vi.mocked(kontenService.gambarBlob)
const path = (id: string) => `konten/banner/${id}/gambar`
const baris = (id: string, urutan: number): KontenGambarRow => ({
  id,
  keterangan: `Banner ${id}`,
  url: '',
  gambar_url: path(id),
  tgl_mulai: '2026-03-01',
  tgl_akhir: '2026-03-31',
  jam_mulai: '',
  jam_akhir: '',
  urutan,
  status: '1',
  jumlah_penerima: 10,
})
const unduhan = () => gambarBlob.mock.calls.map((c) => c[0]).sort()

/** IntersectionObserver tiruan: `terlihat(el)` memicu panggilan balik seolah elemen masuk area pandang. */
class PengamatTiruan {
  static semua: PengamatTiruan[] = []
  target: Element[] = []
  private readonly balik: IntersectionObserverCallback
  constructor(balik: IntersectionObserverCallback) {
    this.balik = balik
    PengamatTiruan.semua.push(this)
  }
  observe(el: Element): void {
    this.target.push(el)
  }
  disconnect(): void {
    this.target = []
  }
  unobserve(): void {}
  picu(el: Element): void {
    if (this.target.includes(el)) this.balik([{ isIntersecting: true, target: el } as IntersectionObserverEntry], this as unknown as IntersectionObserver)
  }
}
const terlihat = async (el: Element): Promise<void> => {
  for (const p of [...PengamatTiruan.semua]) p.picu(el)
  await flushPromises()
}

function pasang() {
  return mount(KontenGambarKelolaView, { props: { jenis: 'banner' }, global: { stubs: { KontenGambarFormDialog: true } }, attachTo: document.body })
}
const klikAksi = async (w: ReturnType<typeof pasang>, id: string, aksi: string): Promise<void> => {
  await w.get(`[data-testid="konten-banner-actions-${id}"]`).trigger('click')
  await flushPromises()
  ;(document.body.querySelector(`[data-action="${aksi}"]`) as HTMLElement).click()
  await flushPromises()
}

let n = 0
beforeEach(() => {
  vi.clearAllMocks()
  n = 0
  PengamatTiruan.semua = []
  document.body.innerHTML = ''
  URL.createObjectURL = vi.fn(() => `blob:kelola-${++n}`)
  URL.revokeObjectURL = vi.fn()
  svc.opsiUnitSatker.mockResolvedValue([])
  svc.geser.mockResolvedValue(undefined)
  svc.setStatus.mockResolvedValue(undefined)
  svc.list.mockResolvedValue({ items: [baris('1', 1), baris('2', 2), baris('3', 3)], total: 3 })
})
afterEach(() => vi.unstubAllGlobals())

describe('Kelola Banner — thumbnail tanpa IntersectionObserver (langsung dimuat)', () => {
  beforeEach(() => vi.stubGlobal('IntersectionObserver', undefined))

  it('geser urutan dan muat ulang daftar tidak mengunduh ulang thumbnail', async () => {
    const w = pasang()
    await flushPromises()
    expect(unduhan()).toEqual([path('1'), path('2'), path('3')])

    svc.list.mockResolvedValue({ items: [baris('2', 1), baris('1', 2), baris('3', 3)], total: 3 })
    await klikAksi(w, '1', 'down')
    expect(svc.geser).toHaveBeenCalledWith('1', 'turun')
    expect(svc.list).toHaveBeenCalledTimes(2)
    await klikAksi(w, '2', 'down')
    expect(svc.list).toHaveBeenCalledTimes(3)

    expect(gambarBlob).toHaveBeenCalledTimes(3)
    expect(URL.revokeObjectURL).not.toHaveBeenCalled()
    // Thumbnail tetap tampil dari object URL yang sama.
    expect(w.findAll('img[data-gambar]').map((i) => i.attributes('src')).every((s) => s?.startsWith('blob:kelola-'))).toBe(true)
    w.unmount()
  })

  it('pratinjau gambar besar memakai unduhan yang sama dengan thumbnail', async () => {
    const w = pasang()
    await flushPromises()
    await w.get('[data-testid="konten-banner-file-2"]').trigger('click')
    await flushPromises()
    expect(document.body.querySelector('[data-testid="konten-banner-pratinjau"] img')?.getAttribute('src')).toMatch(/^blob:kelola-/)
    expect(gambarBlob).toHaveBeenCalledTimes(3)
    w.unmount()
  })

  it('sesudah simpan (berkas bisa diganti) thumbnail dibuang dan dimuat ulang; halaman dilepas → semua object URL di-revoke', async () => {
    const w = pasang()
    await flushPromises()
    expect(gambarBlob).toHaveBeenCalledTimes(3)

    w.findComponent({ name: 'KontenGambarFormDialog' }).vm.$emit('saved')
    await flushPromises()
    expect(URL.revokeObjectURL).toHaveBeenCalledTimes(3)
    expect(gambarBlob).toHaveBeenCalledTimes(6)

    vi.mocked(URL.revokeObjectURL).mockClear()
    w.unmount()
    await flushPromises()
    expect(URL.revokeObjectURL).toHaveBeenCalledTimes(3)
  })
})

describe('Kelola Banner — thumbnail dimuat malas (IntersectionObserver)', () => {
  beforeEach(() => vi.stubGlobal('IntersectionObserver', PengamatTiruan))

  it('belum mengunduh sebelum terlihat; hanya baris yang masuk area pandang yang diunduh, sekali', async () => {
    const w = pasang()
    await flushPromises()
    expect(gambarBlob).not.toHaveBeenCalled()
    const gambar = w.findAll('img[data-gambar]')
    expect(gambar).toHaveLength(3)

    await terlihat(gambar[0]!.element)
    expect(unduhan()).toEqual([path('1')])
    expect(gambar[0]!.attributes('src')).toMatch(/^blob:kelola-/)
    expect(gambar[1]!.attributes('src')).toMatch(/^data:image\/gif/)

    await terlihat(gambar[0]!.element)
    await terlihat(gambar[2]!.element)
    expect(unduhan()).toEqual([path('1'), path('3')])
    w.unmount()
  })

  it('sesudah daftar dimuat ulang, baris yang sudah pernah terlihat tampil dari cache tanpa unduhan baru', async () => {
    const w = pasang()
    await flushPromises()
    for (const g of w.findAll('img[data-gambar]')) await terlihat(g.element)
    expect(gambarBlob).toHaveBeenCalledTimes(3)

    await klikAksi(w, '1', 'down')
    for (const g of w.findAll('img[data-gambar]')) await terlihat(g.element)
    expect(gambarBlob).toHaveBeenCalledTimes(3)
    w.unmount()
  })
})

describe('GambarKonten — prop malas', () => {
  it('tanpa `malas` tetap langsung memuat walau IntersectionObserver tersedia (carousel/dialog tidak berubah)', async () => {
    vi.stubGlobal('IntersectionObserver', PengamatTiruan)
    const w = mount(GambarKonten, { props: { path: '/konten/x/1/gambar', alt: 'A' } })
    await flushPromises()
    expect(gambarBlob).toHaveBeenCalledTimes(1)
    expect(PengamatTiruan.semua).toHaveLength(0)
    w.unmount()
  })

  it('`malas`: pengamat dilepas sesudah terlihat dan saat komponen dilepas', async () => {
    vi.stubGlobal('IntersectionObserver', PengamatTiruan)
    const w = mount(GambarKonten, { props: { path: '/konten/x/1/gambar', alt: 'A', malas: true }, attachTo: document.body })
    await flushPromises()
    expect(gambarBlob).not.toHaveBeenCalled()
    const pengamat = PengamatTiruan.semua[0]!
    expect(pengamat.target).toHaveLength(1)
    await terlihat(w.get('img').element)
    expect(gambarBlob).toHaveBeenCalledTimes(1)
    expect(pengamat.target).toHaveLength(0)
    w.unmount()
  })
})
