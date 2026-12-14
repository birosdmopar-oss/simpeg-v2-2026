/**
 * Halaman kelola popup/banner: daftar, menu ⋮ (urutan item & disabled), konfirmasi hapus, pemetaan service.
 * Service di-mock; form dialog di-stub (diuji terpisah lewat validasi di bawah).
 */
import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'

import { useToast } from '@/shared/ui'

import type { KontenGambarRow } from '../types'

const svc = vi.hoisted(() => ({
  list: vi.fn(),
  setStatus: vi.fn(),
  geser: vi.fn(),
  remove: vi.fn(),
  opsiUnitSatker: vi.fn(),
  target: vi.fn(),
}))

vi.mock('../services/kelola.service', async (orig) => ({
  ...(await orig<typeof import('../services/kelola.service')>()),
  kelolaService: () => svc,
}))

import KontenGambarKelolaView from '../views/KontenGambarKelolaView.vue'

const baris = (o: Partial<KontenGambarRow>): KontenGambarRow => ({
  id: '1',
  keterangan: 'Libur Lebaran',
  url: '',
  gambar_url: null,
  tgl_mulai: '2026-03-01',
  tgl_akhir: '2026-03-31',
  jam_mulai: '',
  jam_akhir: '',
  urutan: 1,
  status: '1',
  jumlah_penerima: 10,
  ...o,
})

function pasang(jenis: 'popup' | 'banner' = 'popup') {
  return mount(KontenGambarKelolaView, {
    props: { jenis },
    global: { stubs: { KontenGambarFormDialog: true }, mocks: {} },
    attachTo: document.body,
  })
}

async function bukaMenu(w: ReturnType<typeof pasang>, jenis: string, id: string) {
  await w.get(`[data-testid="konten-${jenis}-actions-${id}"]`).trigger('click')
  await flushPromises()
}

describe('KontenGambarKelolaView', () => {
  beforeEach(() => {
    useToast().clear()
    document.body.innerHTML = ''
    vi.clearAllMocks()
    svc.opsiUnitSatker.mockResolvedValue([])
    svc.list.mockResolvedValue({ items: [baris({ id: '1' }), baris({ id: '2', status: '2', keterangan: 'Cuti' })], total: 2 })
  })

  it('memuat daftar dan menampilkan baris (tanpa aksi di luar menu ⋮)', async () => {
    const w = pasang()
    await flushPromises()
    expect(svc.list).toHaveBeenCalledWith({ page: 1, per_page: 20, status: undefined })
    expect(w.get('[data-testid="konten-popup-row-1"]').text()).toContain('Libur Lebaran')
    expect(w.get('[data-testid="konten-popup-row-1"]').findAll('button')).toHaveLength(1)
    w.unmount()
  })

  it('menu baris: Edit, urutan, Hapus (tanpa aksi status); baris pertama tidak bisa dinaikkan', async () => {
    const w = pasang()
    await flushPromises()
    await bukaMenu(w, 'popup', '1')
    const aksi = [...document.body.querySelectorAll('[data-action]')].map((e) => e.getAttribute('data-action'))
    expect(aksi).toEqual(['edit', 'up', 'down', 'delete'])
    expect((document.body.querySelector('[data-action="up"]') as HTMLElement).getAttribute('aria-disabled') ?? (document.body.querySelector('[data-action="up"]') as HTMLButtonElement).disabled).toBeTruthy()
    w.unmount()
  })

  it('Hapus meminta konfirmasi dulu', async () => {
    svc.remove.mockResolvedValue(undefined)
    const w = pasang()
    await flushPromises()
    await bukaMenu(w, 'popup', '1')
    ;(document.body.querySelector('[data-action="delete"]') as HTMLElement).click()
    await flushPromises()
    expect(svc.remove).not.toHaveBeenCalled()
    w.unmount()
  })

  it('urutan sukses → toast.success persis, tanpa notice lama', async () => {
    svc.geser.mockResolvedValue(undefined)
    const w = pasang()
    await flushPromises()
    await bukaMenu(w, 'popup', '1')
    ;(document.body.querySelector('[data-action="down"]') as HTMLElement).click()
    await flushPromises()
    expect(useToast().items.value.map((t) => ({ type: t.type, message: t.message }))).toEqual([{ type: 'success', message: 'Urutan diturunkan.' }])
    expect(document.body.querySelector('[role="status"]')).toBeNull()
    w.unmount()
  })

  it('urutan gagal → toast.error, tanpa galat-muat, daftar tetap tampil', async () => {
    svc.geser.mockRejectedValue(new Error('x'))
    const w = pasang()
    await flushPromises()
    await bukaMenu(w, 'popup', '1')
    ;(document.body.querySelector('[data-action="down"]') as HTMLElement).click()
    await flushPromises()
    expect(useToast().items.value.map((t) => ({ type: t.type, message: t.message }))).toEqual([{ type: 'error', message: 'Gagal mengubah urutan.' }])
    expect(document.body.querySelector('[role="alert"]')).toBeNull()
    expect(w.text()).toContain('Libur Lebaran')
    w.unmount()
  })

  it('galat muat tampil sebagai pesan', async () => {
    svc.list.mockRejectedValue(new Error('x'))
    const w = pasang()
    await flushPromises()
    expect(w.get('[role="alert"]').text()).toContain('Gagal memuat popup.')
    w.unmount()
  })
})

describe('mapRow (DBV-032 §3.1/3.3)', () => {
  it('popup DATETIME dipecah ke tanggal + jam; banner DATE tanpa jam', async () => {
    const { mapRow } = await import('../services/kelola.service')
    const popup = mapRow({ id: 1, tgl_mulai: '2026-03-01 08:30:00', tgl_akhir: '2026-03-31 17:00:00' })
    expect([popup.tgl_mulai, popup.jam_mulai, popup.tgl_akhir, popup.jam_akhir]).toEqual(['2026-03-01', '08:30', '2026-03-31', '17:00'])
    const banner = mapRow({ id: 2, tgl_mulai: '2026-03-01', tgl_akhir: '2026-03-31' })
    expect([banner.tgl_mulai, banner.jam_mulai]).toEqual(['2026-03-01', ''])
  })
})

describe('KontenGambarKelolaView — kosong tidak tampil sebelum data dimuat (CR-267)', () => {
  const TEKS = 'yang cocok.'
  beforeEach(() => {
    vi.clearAllMocks()
    svc.opsiUnitSatker.mockResolvedValue([])
  })

  it('selama daftar tertunda tidak ada teks kosong; sesudah respons kosong ada (CR-267)', async () => {
    let selesai!: (v: unknown) => void
    svc.list.mockReturnValue(new Promise((r) => (selesai = r)))
    const w = pasang()
    expect(w.text()).not.toContain(TEKS)
    await flushPromises()
    expect(w.text()).not.toContain(TEKS)
    selesai({ items: [], total: 0 })
    await flushPromises()
    expect(w.text()).toContain(TEKS)
    w.unmount()
  })

  it('galat muat tidak menampilkan teks kosong (CR-267)', async () => {
    svc.list.mockRejectedValue(new Error('x'))
    const w = pasang()
    await flushPromises()
    expect(w.text()).not.toContain(TEKS)
    w.unmount()
  })
})

describe('KontenGambarKelolaView — kolom File & periode (CR-264)', () => {
  const GambarStub = { props: ['path', 'alt'], template: '<img data-gambar :data-path="path" :alt="alt" />' }

  function pasangFile(jenis: 'popup' | 'banner') {
    return mount(KontenGambarKelolaView, {
      props: { jenis },
      global: { stubs: { KontenGambarFormDialog: true, GambarKonten: GambarStub } },
      attachTo: document.body,
    })
  }

  beforeEach(() => {
    vi.clearAllMocks()
    document.body.innerHTML = ''
    svc.opsiUnitSatker.mockResolvedValue([])
    svc.list.mockResolvedValue({
      items: [
        baris({ id: '1', gambar_url: 'konten/popup/1/gambar', tgl_mulai: '2026-11-10', tgl_akhir: '2026-12-11', jam_mulai: '08:00', jam_akhir: '17:00' }),
        baris({ id: '2', gambar_url: null, keterangan: 'Tanpa gambar', tgl_mulai: '2026-11-10', tgl_akhir: '2026-12-11' }),
      ],
      total: 2,
    })
  })

  it.each([
    ['popup', 'File Pop Up'],
    ['banner', 'File Banner'],
  ] as const)('%s: judul kolom "File"; thumbnail di tombol bertooltip & aria-label "%s"; tanpa gambar "—"', async (jenis, teks) => {
    const w = pasangFile(jenis)
    await flushPromises()
    const th = w.findAll('thead th').map((t) => t.text())
    expect(th[0]).toBe('File')
    expect(th).not.toContain('Gambar')
    const tombol = w.get(`[data-testid="konten-${jenis}-file-1"]`)
    expect(tombol.element.tagName).toBe('BUTTON')
    expect(tombol.attributes('aria-label')).toBe(teks)
    expect(tombol.attributes('data-tooltip')).toBe(teks)
    expect(tombol.attributes('title')).toBeUndefined()
    expect(tombol.find('img[data-gambar]').attributes('data-path')).toBe('konten/popup/1/gambar')
    // tooltip muncul saat fokus keyboard
    ;(tombol.element as HTMLElement).focus()
    tombol.element.dispatchEvent(new FocusEvent('focus'))
    await flushPromises()
    expect(document.body.querySelector('[data-testid="ui-tooltip"]')?.textContent).toContain(teks)
    // baris tanpa gambar: "—" tanpa tombol
    expect(w.find(`[data-testid="konten-${jenis}-file-2"]`).exists()).toBe(false)
    expect(w.get(`[data-testid="konten-${jenis}-file-kosong-2"]`).text()).toBe('—')
    w.unmount()
  })

  it('klik membuka pratinjau gambar besar di dialog berjudul teks legacy; Esc menutup dan fokus kembali ke tombol', async () => {
    const w = pasangFile('popup')
    await flushPromises()
    const tombol = w.get('[data-testid="konten-popup-file-1"]').element as HTMLButtonElement
    tombol.focus()
    tombol.click()
    await flushPromises()
    const dlg = document.body.querySelector<HTMLElement>('[data-testid="konten-popup-pratinjau"]')!
    expect(dlg.getAttribute('role')).toBe('dialog')
    expect(document.getElementById(dlg.getAttribute('aria-labelledby')!)?.textContent).toBe('File Pop Up')
    expect(dlg.querySelector('img[data-gambar]')?.getAttribute('data-path')).toBe('konten/popup/1/gambar')
    ;(document.activeElement ?? dlg).dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true, cancelable: true }))
    await flushPromises()
    await new Promise((r) => setTimeout(r, 0))
    expect(document.body.querySelector('[data-testid="konten-popup-pratinjau"]')).toBeNull()
    expect(document.activeElement).toBe(tombol)
    w.unmount()
  })

  it.each(['Enter', ' '])('tombol File native: %j (keydown → klik native) membuka pratinjau', async (key) => {
    const w = pasangFile('banner')
    await flushPromises()
    const tombol = w.get('[data-testid="konten-banner-file-1"]')
    expect(tombol.attributes('type')).toBe('button')
    await tombol.trigger('keydown', { key })
    // <button> native mengubah Enter/Spasi menjadi click di peramban; jsdom tidak, jadi klik disimulasikan.
    await tombol.trigger('click')
    await flushPromises()
    expect(document.body.querySelector('[data-testid="konten-banner-pratinjau"]')).not.toBeNull()
    w.unmount()
  })

  it('kolom Tautan: UiTooltip (data-tooltip = URL), tanpa atribut title bawaan browser', async () => {
    svc.list.mockResolvedValue({ items: [baris({ id: '1', url: 'https://contoh.go.id/pengumuman' })], total: 1 })
    const w = pasangFile('popup')
    await flushPromises()
    const tautan = w.get('[data-testid="konten-popup-tautan-1"] a')
    expect(tautan.attributes('data-tooltip')).toBe('https://contoh.go.id/pengumuman')
    expect(tautan.attributes('title')).toBeUndefined()
    expect(tautan.attributes('href')).toBe('https://contoh.go.id/pengumuman')
    w.unmount()
  })

  it('periode memakai "s.d.": popup dengan jam, banner tanpa jam', async () => {
    const p = pasangFile('popup')
    await flushPromises()
    expect(p.get('[data-testid="konten-popup-periode-1"]').text()).toBe('10 Nov 2026 08:00 s.d. 11 Des 2026 17:00')
    expect(p.get('[data-testid="konten-popup-periode-2"]').text()).toBe('10 Nov 2026 s.d. 11 Des 2026')
    p.unmount()
    const b = pasangFile('banner')
    await flushPromises()
    expect(b.get('[data-testid="konten-banner-periode-1"]').text()).toBe('10 Nov 2026 s.d. 11 Des 2026')
    expect(b.text()).not.toContain(' – ')
    b.unmount()
  })
})
