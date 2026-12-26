/** CR-392 (K-24): gambar berita diambil lewat klien API (berkas privat), dan bisa diunggah serta diganti di form Berita. */
import { enableAutoUnmount, flushPromises, mount, RouterLinkStub } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

const h = vi.hoisted(() => ({ beritaTerbaru: vi.fn(), gambarBlob: vi.fn(), detail: vi.fn(), update: vi.fn() }))
vi.mock('../services/konten.service', () => ({ kontenService: { beritaTerbaru: h.beritaTerbaru, gambarBlob: h.gambarBlob } }))
vi.mock('../services/kelolaTeks.service', () => ({ beritaKelolaService: { detail: h.detail, update: h.update, create: vi.fn() } }))

import { lupakanSemuaSimpanan } from '@/shared/services/masterOptionsCache'
import { UiFileField } from '@/shared/ui'

import BeritaFormDialog from '../components/BeritaFormDialog.vue'
import BeritaTerbaruWidget from '../components/BeritaTerbaruWidget.vue'

const URL_GAMBAR = '/konten/berita/7/gambar?v=abc'

beforeEach(() => {
  lupakanSemuaSimpanan()
  h.gambarBlob.mockReset().mockResolvedValue(new Blob(['x']))
  h.update.mockReset().mockResolvedValue({ id: '7' })
  URL.createObjectURL = vi.fn(() => 'blob:uji')
  URL.revokeObjectURL = vi.fn()
})
afterEach(() => {
  document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)

describe('gambar berita (CR-392)', () => {
  it('Beranda memuat gambar lewat klien API; tanpa gambar tetap ikon bawaan', async () => {
    h.beritaTerbaru.mockResolvedValue([
      { id: '7', judul: 'Bergambar', ringkasan: '', kategori: '', tanggal: null, foto_url: URL_GAMBAR },
      { id: '8', judul: 'Tanpa', ringkasan: '', kategori: '', tanggal: null, foto_url: null },
    ])
    const w = mount(BeritaTerbaruWidget, { global: { stubs: { RouterLink: RouterLinkStub } } })
    await flushPromises()

    expect(h.gambarBlob).toHaveBeenCalledTimes(1)
    expect(h.gambarBlob).toHaveBeenCalledWith(URL_GAMBAR)
    const kartu = w.findAll('[data-testid="konten-berita-item"]')
    expect(kartu[0]!.get('img').attributes('src')).toBe('blob:uji')
    expect(kartu[1]!.find('img').exists()).toBe(false)
  })

  it('form Ubah menampilkan gambar sekarang dan mengirim gambar pengganti', async () => {
    h.detail.mockResolvedValue({
      form: { judul: 'J', id_kategori: '1', isi: '<p>x</p>', publish_at: '2026-11-01', publish_jam: '08:30', target: '0' },
      lampiran: null,
      gambarUrl: URL_GAMBAR,
    })
    const w = mount(BeritaFormDialog, {
      props: { open: true, row: { id: '7', status: '1' } as never, opsiKategori: [{ value: '1', label: 'Umum' }], opsiUnitSatker: [{ value: '0', label: 'Semua' }] },
      attachTo: document.body,
    })
    await flushPromises()
    expect(document.body.querySelector(`img[data-gambar="${URL_GAMBAR}"]`)).not.toBeNull()

    const g = new File(['x'], 'g.png', { type: 'image/png' })
    w.findAllComponents(UiFileField).find((f) => f.props('label') === 'Gambar (opsional)')!.vm.$emit('change', g)
    await flushPromises()
    expect(document.body.querySelector(`img[data-gambar="${URL_GAMBAR}"]`)).toBeNull()

    document.body.querySelector('[data-testid="berita-form"]')!.dispatchEvent(new Event('submit', { cancelable: true }))
    await flushPromises()
    expect(h.update).toHaveBeenCalledWith('7', expect.objectContaining({ judul: 'J' }), null, g)
  })

  it('Keterangan Gambar (CR-399) hanya muncul bila ada gambar, terisi nilai sekarang, dan dibatasi 255 karakter', async () => {
    const isian = { judul: 'J', id_kategori: '1', isi: '<p>x</p>', publish_at: '2026-11-01', publish_jam: '08:30', target: '0' }
    const props = { open: true, opsiKategori: [{ value: '1', label: 'Umum' }], opsiUnitSatker: [{ value: '0', label: 'Semua' }] }
    const kotak = () => document.body.querySelector<HTMLInputElement>('input[name="keterangan_gambar"]')
    const kirim = async () => {
      document.body.querySelector('[data-testid="berita-form"]')!.dispatchEvent(new Event('submit', { cancelable: true }))
      await flushPromises()
    }

    h.detail.mockResolvedValue({ form: { ...isian, keterangan_gambar: '' }, lampiran: null, gambarUrl: null })
    const w = mount(BeritaFormDialog, { props: { ...props, row: { id: '7', status: '1' } as never }, attachTo: document.body })
    await flushPromises()
    expect(kotak()).toBeNull()
    w.findAllComponents(UiFileField).find((f) => f.props('label') === 'Gambar (opsional)')!.vm.$emit('change', new File(['x'], 'g.png', { type: 'image/png' }))
    await flushPromises()
    expect(kotak()).not.toBeNull()
    w.unmount()

    h.detail.mockResolvedValue({ form: { ...isian, keterangan_gambar: 'Lama' }, lampiran: null, gambarUrl: URL_GAMBAR })
    mount(BeritaFormDialog, { props: { ...props, row: { id: '7', status: '1' } as never }, attachTo: document.body })
    await flushPromises()
    expect(kotak()!.value).toBe('Lama')

    const isi = async (v: string) => {
      kotak()!.value = v
      kotak()!.dispatchEvent(new Event('input'))
      await kirim()
    }
    await isi('a'.repeat(256))
    expect(h.update).not.toHaveBeenCalled()
    expect(document.body.textContent).toContain('Keterangan gambar maksimal 255 karakter.')
    await isi('Baru')
    expect(h.update).toHaveBeenCalledWith('7', expect.objectContaining({ keterangan_gambar: 'Baru' }), null, null)
  })
})
