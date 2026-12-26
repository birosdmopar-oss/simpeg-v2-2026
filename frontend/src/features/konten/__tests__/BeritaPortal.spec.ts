/**
 * Portal berita: daftar kartu + tautan ke route detail, kosong/galat, mereset penanda saat dibuka; detail membersihkan
 * HTML (script/atribut/tautan berbahaya) dan menampilkan pesan untuk 403/404.
 */
import { flushPromises, mount } from '@vue/test-utils'
import { AxiosError } from 'axios'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

const svc = vi.hoisted(() => ({ list: vi.fn(), detail: vi.fn(), kategori: vi.fn(), dibuka: vi.fn() }))
vi.mock('../services/konten.service', async (orig) => ({
  ...(await orig<typeof import('../services/konten.service')>()),
  beritaPortalService: svc,
}))

import { ROUTE_DETAIL_BERITA, ROUTE_PORTAL_BERITA } from '../routes'
import { kontenService } from '../services/konten.service'
import BeritaDetailView from '../views/BeritaDetailView.vue'
import BeritaPortalView from '../views/BeritaPortalView.vue'

const stub = { template: '<div />' }
const buatRouter = () =>
  createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/berita', name: ROUTE_PORTAL_BERITA, component: stub },
      { path: '/berita/:id', name: ROUTE_DETAIL_BERITA, component: stub },
    ],
  })

beforeEach(() => {
  vi.clearAllMocks()
  svc.kategori.mockResolvedValue([{ id: '1', nama: 'Umum' }])
  svc.dibuka.mockResolvedValue(undefined)
})

describe('BeritaPortalView', () => {
  it('menampilkan kartu berita bertautan ke detail dan mereset penanda', async () => {
    svc.list.mockResolvedValue({
      items: [{ id: '7', judul: 'Judul A', ringkasan: 'Ringkas', kategori: 'Umum', tanggal: '2026-11-01T03:00:00Z', foto_url: null }],
      total: 1,
    })
    const router = buatRouter()
    await router.push('/berita')
    const w = mount(BeritaPortalView, { global: { plugins: [router] } })
    await flushPromises()
    expect(svc.list).toHaveBeenCalledWith({ page: 1, per_page: 9, q: undefined, kategori: undefined })
    expect(svc.dibuka).toHaveBeenCalledTimes(1)
    // CR-398: berita terbaru di halaman pertama tampil sebagai sorotan, bukan baris daftar.
    const tautan = w.get('[data-testid="berita-sorotan"]')
    expect(w.find('[data-testid="berita-daftar"]').exists()).toBe(false)
    expect(tautan.attributes('href')).toBe('/berita/7')
    expect(tautan.text()).toContain('Judul A')
    w.unmount()
  })

  it('gambar yang sudah diunduh dipakai lagi saat ganti kategori; dilepas saat portal ditutup (CR-401)', async () => {
    let n = 0
    URL.createObjectURL = vi.fn(() => `blob:uji-${++n}`)
    URL.revokeObjectURL = vi.fn()
    const unduh = vi.spyOn(kontenService, 'gambarBlob').mockResolvedValue(new Blob(['x']))
    const berita = (id: string) => ({ id, judul: `Judul ${id}`, ringkasan: '', kategori: 'Umum', tanggal: null, foto_url: `/konten/berita/${id}/gambar?v=a` })
    svc.list.mockResolvedValueOnce({ items: [berita('1'), berita('2')], total: 2 }).mockResolvedValueOnce({ items: [berita('1'), berita('2'), berita('3')], total: 3 })
    const router = buatRouter()
    await router.push('/berita')
    const w = mount(BeritaPortalView, { global: { plugins: [router] } })
    await flushPromises()
    await w.findAll('[data-testid="berita-pil-kategori"] button')[1]!.trigger('click')
    await flushPromises()
    expect(w.findAll('[data-testid="berita-daftar"] img')).toHaveLength(3)
    expect(unduh.mock.calls.map((c) => c[0]).sort()).toEqual(['1', '2', '3'].map((id) => `/konten/berita/${id}/gambar?v=a`))
    expect(URL.revokeObjectURL).not.toHaveBeenCalled()
    w.unmount()
    await flushPromises()
    expect(URL.revokeObjectURL).toHaveBeenCalledTimes(3)
    unduh.mockRestore()
  })

  it('kosong → pesan; galat → alert', async () => {
    svc.list.mockResolvedValueOnce({ items: [], total: 0 })
    const router = buatRouter()
    await router.push('/berita')
    const w = mount(BeritaPortalView, { global: { plugins: [router] } })
    await flushPromises()
    expect(w.find('[data-testid="berita-kosong"]').exists()).toBe(true)
    w.unmount()

    svc.list.mockRejectedValueOnce(new Error('x'))
    const w2 = mount(BeritaPortalView, { global: { plugins: [router] } })
    await flushPromises()
    expect(w2.get('[role="alert"]').text()).toContain('Gagal memuat berita.')
    w2.unmount()
  })
})

describe('BeritaDetailView', () => {
  it('membersihkan isi HTML sebelum ditampilkan', async () => {
    svc.detail.mockResolvedValue({
      id: '7',
      judul: 'Judul A',
      kategori: 'Umum',
      penulis: 'Budi',
      tanggal: '2026-11-01T03:00:00Z',
      foto_url: null,
      isi: '<p onclick="x()">Halo <strong>dunia</strong><script>alert(1)</script> <a href="javascript:alert(1)">jahat</a></p>',
    })
    const router = buatRouter()
    await router.push('/berita/7')
    const w = mount(BeritaDetailView, { global: { plugins: [router] } })
    await flushPromises()
    expect(svc.detail).toHaveBeenCalledWith('7')
    const isi = w.get('[data-testid="berita-isi"]').html()
    expect(isi).toContain('<strong>dunia</strong>')
    expect(isi).not.toMatch(/script|onclick|javascript:/i)
    expect(w.get('h1').text()).toBe('Judul A')
    w.unmount()
  })

  it.each([403, 404])('%i → pesan tidak tersedia, bukan pesan server', async (status) => {
    svc.detail.mockRejectedValue({ status, message: 'pesan server', errors: null, isNetworkError: false, original: new AxiosError('x') })
    const router = buatRouter()
    await router.push('/berita/9')
    const w = mount(BeritaDetailView, { global: { plugins: [router] } })
    await flushPromises()
    // CR-344: galat = UiStateMessage (role alert) berjudul pesan yang sama + tombol kembali.
    expect(w.get('[role="alert"] p').text()).toBe('Berita tidak ditemukan atau tidak tersedia untuk Anda.')
    w.unmount()
  })

  it('500 → pesan server', async () => {
    svc.detail.mockRejectedValue({ status: 500, message: 'pesan server', errors: null, isNetworkError: false, original: new AxiosError('x') })
    const router = buatRouter()
    await router.push('/berita/9')
    const w = mount(BeritaDetailView, { global: { plugins: [router] } })
    await flushPromises()
    expect(w.get('[role="alert"] p').text()).toBe('pesan server')
    w.unmount()
  })
})

describe('BeritaPortalView — kosong tidak tampil sebelum data dimuat (CR-267)', () => {
  it('selama daftar tertunda tidak ada teks kosong; sesudah respons kosong ada (CR-267)', async () => {
    let selesai!: (v: unknown) => void
    svc.list.mockReturnValue(new Promise((r) => (selesai = r)))
    const router = buatRouter()
    await router.push('/berita')
    const w = mount(BeritaPortalView, { global: { plugins: [router] } })
    expect(w.find('[data-testid="berita-kosong"]').exists()).toBe(false)
    await flushPromises()
    expect(w.find('[data-testid="berita-kosong"]').exists()).toBe(false)
    selesai({ items: [], total: 0 })
    await flushPromises()
    expect(w.find('[data-testid="berita-kosong"]').exists()).toBe(true)
    w.unmount()
  })

  it('galat muat tidak menampilkan teks kosong (CR-267)', async () => {
    svc.list.mockRejectedValue(new Error('x'))
    const router = buatRouter()
    await router.push('/berita')
    const w = mount(BeritaPortalView, { global: { plugins: [router] } })
    await flushPromises()
    expect(w.find('[data-testid="berita-kosong"]').exists()).toBe(false)
    w.unmount()
  })
})

describe('CR-398 — Portal dan Detail Berita sesuai Figma Flow 49', () => {
  const berita = (id: string, judul: string) => ({ id, judul, ringkasan: 'Ringkas', kategori: 'Umum', penulis: 'Budi', tanggal: '2026-11-01T03:00:00Z', foto_url: null })
  const pasang = async (view: typeof BeritaPortalView | typeof BeritaDetailView, path: string) => {
    const router = buatRouter()
    await router.push(path)
    const w = mount(view, { global: { plugins: [router] } })
    await flushPromises()
    return { w, router }
  }
  const rincian = (id: string) => ({ ...berita(id, `Berita ${id}`), asal: 'Biro SDM', isi: `<h2>Sub</h2><blockquote>Kutip</blockquote><p>${'kata '.repeat(398)}</p>`, lampiran: null })

  it('portal: sorotan + baris; pil kategori menyaring, menyetel aria-pressed, dan meniadakan sorotan', async () => {
    svc.list.mockResolvedValue({ items: [berita('1', 'Satu'), berita('2', 'Dua')], total: 2 })
    const { w } = await pasang(BeritaPortalView, '/berita')
    expect(w.get('[data-testid="berita-sorotan"]').text()).toContain('1 November 2026  ·  Budi')
    expect(w.findAll('[data-testid="berita-daftar"] a').map((a) => a.attributes('href'))).toEqual(['/berita/2'])

    const pil = w.findAll('[data-testid="berita-pil-kategori"] button')
    expect(pil.map((p) => [p.text(), p.attributes('aria-pressed')])).toEqual([['Semua', 'true'], ['Umum', 'false']])
    await pil[1].trigger('click')
    await flushPromises()
    expect(svc.list).toHaveBeenLastCalledWith({ page: 1, per_page: 9, q: undefined, kategori: '1' })
    expect(w.findAll('[data-testid="berita-pil-kategori"] button')[1].attributes('aria-pressed')).toBe('true')
    expect(w.find('[data-testid="berita-sorotan"]').exists()).toBe(false)
    expect(w.findAll('[data-testid="berita-daftar"] a')).toHaveLength(2)
    w.unmount()
  })

  it('detail: info penulis, asal, tanggal, lama baca; subjudul dan kutipan tampil; berita lainnya tanpa berita ini', async () => {
    svc.detail.mockResolvedValue(rincian('2'))
    svc.list.mockResolvedValue({ items: ['1', '2', '3', '4'].map((i) => berita(i, `Berita ${i}`)), total: 4 })
    const { w } = await pasang(BeritaDetailView, '/berita/2')
    expect(w.get('[data-testid="berita-hero-info"]').text()).toBe('Budi, Biro SDM  ·  1 November 2026  ·  2\u00a0menit\u00a0baca')
    expect(w.get('[data-testid="berita-isi"]').html()).toMatch(/<h2>Sub<\/h2>[\s\S]*<blockquote>Kutip<\/blockquote>/)
    expect(svc.list).toHaveBeenCalledWith({ page: 1, per_page: 4 })
    expect(w.findAll('[data-testid="berita-lainnya"] a').map((a) => a.attributes('href'))).toEqual(['/berita/1', '/berita/3', '/berita/4'])
    w.unmount()
  })

  it('detail: "Berita lainnya" gagal dimuat → isi tetap tampil tanpa kotaknya', async () => {
    svc.detail.mockResolvedValue(rincian('2'))
    svc.list.mockRejectedValue(new Error('x'))
    const { w } = await pasang(BeritaDetailView, '/berita/2')
    expect(w.get('h1').text()).toBe('Berita 2')
    expect(w.find('[data-testid="berita-lainnya"]').exists()).toBe(false)
    expect(w.find('[role="alert"]').exists()).toBe(false)
    w.unmount()
  })

  it('detail: pindah berita saat yang lama masih dimuat → hasil lama diabaikan', async () => {
    let lama!: (v: unknown) => void
    svc.list.mockResolvedValue({ items: [], total: 0 })
    svc.detail.mockImplementation((id: string) => (id === '1' ? new Promise((r) => (lama = r)) : Promise.resolve(rincian(id))))
    const { w, router } = await pasang(BeritaDetailView, '/berita/1')
    await router.push('/berita/2')
    await flushPromises()
    lama(rincian('1'))
    await flushPromises()
    expect(w.get('h1').text()).toBe('Berita 2')
    w.unmount()
  })

  it('detail: keterangan gambar tampil di bawah gambar, dan tidak tampil bila beritanya tanpa gambar (CR-399)', async () => {
    svc.list.mockResolvedValue({ items: [], total: 0 })
    for (const [foto_url, ada] of [['/konten/berita/2/gambar?v=a', true], [null, false]] as const) {
      svc.detail.mockResolvedValue({ ...rincian('2'), foto_url, keterangan_gambar: 'Suasana rapat <b>koordinasi</b>' })
      const { w } = await pasang(BeritaDetailView, '/berita/2')
      const k = w.find('[data-testid="berita-keterangan-gambar"]')
      expect(k.exists()).toBe(ada)
      if (ada) expect(k.text()).toBe('Suasana rapat <b>koordinasi</b>')
      w.unmount()
    }
  })
})
