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

  describe('memuat detail (CR-401)', () => {
    const isian = (judul: string) => ({
      form: { judul, id_kategori: '1', isi: '<p>x</p>', publish_at: '2026-11-01', publish_jam: '08:30', target: '0', keterangan_gambar: '' },
      lampiran: null,
      gambarUrl: null,
    })
    const props = { open: true, opsiKategori: [{ value: '1', label: 'Umum' }], opsiUnitSatker: [{ value: '0', label: 'Semua' }] }
    const baris = (id: string) => ({ id, status: '1' }) as never
    const judul = () => document.body.querySelector<HTMLInputElement>('input[name="judul"]')
    const simpan = () => document.body.querySelector<HTMLButtonElement>('[data-testid="berita-form-simpan"]')!

    it('jawaban berita yang sudah ditutup diabaikan; form terkunci sampai datanya sendiri selesai', async () => {
      const selesai: Record<string, (v: unknown) => void> = {}
      h.detail.mockImplementation((id: string) => new Promise((r) => (selesai[id] = r)))
      const w = mount(BeritaFormDialog, { props: { ...props, row: baris('A') }, attachTo: document.body })
      await flushPromises()
      expect(judul()).toBeNull()
      expect(simpan().disabled).toBe(true)

      await w.setProps({ open: false })
      await w.setProps({ open: true, row: baris('B') })
      selesai.A!(isian('Berita A'))
      await flushPromises()
      expect(judul()).toBeNull()
      expect(simpan().disabled).toBe(true)

      selesai.B!(isian('Berita B'))
      await flushPromises()
      expect(judul()!.value).toBe('Berita B')
      expect(simpan().disabled).toBe(false)
    })

    it('jawaban lama yang datang belakangan tidak menimpa, juga saat pindah ke Tambah', async () => {
      const selesai: Record<string, (v: unknown) => void> = {}
      h.detail.mockImplementation((id: string) => new Promise((r) => (selesai[id] = r)))
      const w = mount(BeritaFormDialog, { props: { ...props, row: baris('A') }, attachTo: document.body })
      await w.setProps({ row: baris('B') })
      selesai.B!(isian('Berita B'))
      await flushPromises()
      selesai.A!(isian('Berita A'))
      await flushPromises()
      expect(judul()!.value).toBe('Berita B')

      await w.setProps({ row: baris('C') })
      await w.setProps({ row: null })
      selesai.C!(isian('Berita C'))
      await flushPromises()
      expect(judul()!.value).toBe('')
      expect(simpan().disabled).toBe(false)
    })

    it('gagal memuat menahan Simpan', async () => {
      h.detail.mockRejectedValue(new Error('x'))
      mount(BeritaFormDialog, { props: { ...props, row: baris('A') }, attachTo: document.body })
      await flushPromises()
      expect(document.body.querySelector('[role="alert"]')?.textContent).toContain('Gagal memuat berita. Simpan ditahan.')
      expect(simpan().disabled).toBe(true)
      document.body.querySelector('[data-testid="berita-form"]')!.dispatchEvent(new Event('submit', { cancelable: true }))
      await flushPromises()
      expect(h.update).not.toHaveBeenCalled()
    })
  })

  it('gambar ditolak server: kotak Gambar ditandai merah seperti Lampiran (CR-401)', async () => {
    h.detail.mockResolvedValue({
      form: { judul: 'J', id_kategori: '1', isi: '<p>x</p>', publish_at: '2026-11-01', publish_jam: '08:30', target: '0', keterangan_gambar: '' },
      lampiran: null,
      gambarUrl: null,
    })
    h.update.mockRejectedValue({ status: 422, message: 'Data tidak valid.', errors: { gambar: ['Gambar terlalu kecil.'] }, isNetworkError: false, original: {} })
    const w = mount(BeritaFormDialog, {
      props: { open: true, row: { id: '7', status: '1' } as never, opsiKategori: [{ value: '1', label: 'Umum' }], opsiUnitSatker: [{ value: '0', label: 'Semua' }] },
      attachTo: document.body,
    })
    await flushPromises()
    document.body.querySelector('[data-testid="berita-form"]')!.dispatchEvent(new Event('submit', { cancelable: true }))
    await flushPromises()
    const kotak = w.findAllComponents(UiFileField).find((f) => f.props('label') === 'Gambar (opsional)')!
    expect(kotak.get('input').attributes('aria-invalid')).toBe('true')
    expect(kotak.get('[role="alert"]').text()).toBe('Gambar terlalu kecil.')
  })
})
