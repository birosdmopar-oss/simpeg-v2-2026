/**
 * CR-341 — Konten Admin V5 (Flow 37 B-01/B-02/B-03/B-08, Flow 38 B-07/B-08): kartu kaca dengan judul + tombol Tambah
 * berikon di kepala kartu, keadaan memuat (skeleton) / kosong (`UiStateMessage` + Tambah) / galat (`UiStateMessage` +
 * Coba lagi), galat pilihan target sebagai pemberitahuan terpisah (daftar tetap tampil), paginasi "n data · halaman" +
 * Sebelumnya/Berikutnya, dialog Tambah/Ubah/Tolak memakai `UiFormDialog` (footer Batal + Simpan/Tolak).
 */
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'

import { useAuthStore } from '@/features/auth/stores/auth.store'
import type { User } from '@/features/auth/types'
import { useToast } from '@/shared/ui'

const s = vi.hoisted(() => ({
  gambar: { list: vi.fn(), setStatus: vi.fn(), geser: vi.fn(), remove: vi.fn(), opsiUnitSatker: vi.fn(), target: vi.fn() },
  berita: { list: vi.fn(), proses: vi.fn(), remove: vi.fn() },
  dibo: { list: vi.fn(), setStatus: vi.fn(), remove: vi.fn() },
  master: { list: vi.fn(), setStatus: vi.fn(), geser: vi.fn(), remove: vi.fn(), simpan: vi.fn() },
}))

vi.mock('../services/kelola.service', async (asli) => ({
  ...(await asli<typeof import('../services/kelola.service')>()),
  kelolaService: () => s.gambar,
}))
vi.mock('../services/kelolaTeks.service', () => ({
  beritaKelolaService: s.berita,
  diboKelolaService: s.dibo,
  masterKontenService: () => s.master,
}))

import BeritaKelolaView from '../views/BeritaKelolaView.vue'
import DiboKelolaView from '../views/DiboKelolaView.vue'
import KontenGambarKelolaView from '../views/KontenGambarKelolaView.vue'
import MasterKontenView from '../views/MasterKontenView.vue'

const STUBS = { KontenGambarFormDialog: true, BeritaFormDialog: true, DiboFormDialog: true }
const q = <T extends Element = HTMLElement>(sel: string) => document.body.querySelector<T>(sel)
const tid = (t: string) => q(`[data-testid="${t}"]`)

async function pasang(komponen: object, props: Record<string, unknown> = {}, role = 1) {
  setActivePinia(createPinia())
  useAuthStore().user = { username: 'uji', user_level: role } as User
  const w = mount(komponen, { props, global: { stubs: STUBS }, attachTo: document.body })
  await flushPromises()
  return w
}

const gambar = (id: string) => ({
  id,
  keterangan: `Pengumuman ${id}`,
  url: '',
  gambar_url: null,
  tgl_mulai: '2026-12-01',
  tgl_akhir: '2026-12-31',
  jam_mulai: '',
  jam_akhir: '',
  urutan: Number(id),
  status: '1',
  jumlah_penerima: 10,
})

beforeEach(() => {
  useToast().clear()
  document.body.innerHTML = ''
  vi.clearAllMocks()
  s.gambar.opsiUnitSatker.mockResolvedValue([])
  s.gambar.list.mockResolvedValue({ items: [gambar('1')], total: 1 })
  s.berita.list.mockResolvedValue({ items: [], total: 0 })
  s.dibo.list.mockResolvedValue({ items: [], total: 0 })
  s.master.list.mockResolvedValue([])
})

describe('Kelola Popup/Banner (B-01/B-02)', () => {
  it('kartu kaca: judul h1 + tombol Tambah berikon di kepala kartu; selama memuat skeleton, bukan teks kosong', async () => {
    let selesai: (v: unknown) => void = () => undefined
    s.gambar.list.mockReturnValue(new Promise((r) => (selesai = r)))
    setActivePinia(createPinia())
    const w = mount(KontenGambarKelolaView, { props: { jenis: 'popup' }, global: { stubs: STUBS }, attachTo: document.body })
    await flushPromises()
    expect(w.find('[data-glass]').exists()).toBe(true)
    expect(w.get('h1').text()).toBe('Popup')
    const tambah = w.get('[data-testid="konten-popup-add"]')
    expect(tambah.text()).toContain('Tambah Popup')
    expect(tambah.find('svg').exists()).toBe(true)
    expect(tid('konten-popup-loading')).not.toBeNull()
    expect(tid('konten-popup-empty')).toBeNull()
    selesai({ items: [gambar('1')], total: 1 })
    await flushPromises()
    expect(tid('konten-popup-loading')).toBeNull()
    expect(tid('konten-popup-row-1')).not.toBeNull()
    w.unmount()
  })

  it('kosong → UiStateMessage dengan teks main + Tambah yang membuka form', async () => {
    s.gambar.list.mockResolvedValue({ items: [], total: 0 })
    const w = await pasang(KontenGambarKelolaView, { jenis: 'banner' })
    const kosong = tid('konten-banner-empty')!
    expect(kosong.querySelector('[data-ui="state-message"]')?.getAttribute('data-state')).toBe('no-data')
    expect(kosong.textContent).toContain('Belum ada banner yang cocok.')
    expect(tid('konten-banner-pagination')).toBeNull()
    await w.get('[data-testid="konten-banner-empty-add"]').trigger('click')
    expect(w.findComponent({ name: 'KontenGambarFormDialog' }).props('open')).toBe(true)
    w.unmount()
  })

  it('galat daftar → State Message galat (role alert) + Coba lagi memuat ulang', async () => {
    s.gambar.list.mockRejectedValueOnce(new Error('x'))
    const w = await pasang(KontenGambarKelolaView, { jenis: 'popup' })
    const galat = tid('konten-popup-error')!
    expect(galat.querySelector('[role="alert"]')?.textContent).toContain('Gagal memuat popup.')
    await w.get('[data-testid="konten-popup-retry"]').trigger('click')
    await flushPromises()
    expect(s.gambar.list).toHaveBeenCalledTimes(2)
    expect(tid('konten-popup-error')).toBeNull()
    expect(tid('konten-popup-row-1')).not.toBeNull()
    w.unmount()
  })

  it('galat pilihan target → pemberitahuan terpisah, daftar tetap tampil', async () => {
    s.gambar.opsiUnitSatker.mockRejectedValue(new Error('x'))
    const w = await pasang(KontenGambarKelolaView, { jenis: 'popup' })
    expect(tid('konten-popup-galat-opsi')?.textContent).toContain('Gagal memuat pilihan target.')
    expect(tid('konten-popup-row-1')).not.toBeNull()
    expect(tid('konten-popup-error')).toBeNull()
    w.unmount()
  })

  it('paginasi seperti frame: "n data · halaman x dari y", Sebelumnya nonaktif di halaman 1, Berikutnya memuat halaman 2', async () => {
    s.gambar.list.mockResolvedValue({ items: [gambar('1')], total: 45 })
    const w = await pasang(KontenGambarKelolaView, { jenis: 'popup' })
    const pag = w.get('[data-testid="konten-popup-pagination"]')
    expect(pag.text()).toContain('45 data · halaman 1 dari 3')
    const [sebelum, berikut] = pag.findAll('button')
    expect(sebelum.attributes('disabled')).toBeDefined()
    await berikut.trigger('click')
    await flushPromises()
    expect(s.gambar.list).toHaveBeenLastCalledWith(expect.objectContaining({ page: 2 }))
    expect(w.get('[data-testid="konten-popup-pagination"]').text()).toContain('halaman 2 dari 3')
    w.unmount()
  })
})

describe('Kelola Berita (B-03)', () => {
  it('kosong tanpa filter → no-data + Tambah dengan teks main', async () => {
    const w = await pasang(BeritaKelolaView)
    expect(tid('konten-berita-empty')?.querySelector('[data-state]')?.getAttribute('data-state')).toBe('no-data')
    expect(tid('konten-berita-empty-add')).not.toBeNull()
    expect(tid('konten-berita-empty')?.textContent).toContain('Belum ada berita yang cocok.')
    w.unmount()
  })

  it('Tolak memakai UiFormDialog; tombol Tolak di footer mengirim alasan', async () => {
    s.berita.list.mockResolvedValue({
      items: [{ id: '5', judul: 'Berita A', kategori: 'Umum', id_kategori: '1', penulis: 'Budi', publish_at: '2026-11-30T17:00:00Z', status: '0' }],
      total: 1,
    })
    s.berita.proses.mockResolvedValue(undefined)
    const w = await pasang(BeritaKelolaView)
    await w.get('[data-testid="konten-berita-actions-5"]').trigger('click')
    await flushPromises()
    ;(q('[data-action="reject"]') as HTMLElement).click()
    await flushPromises()
    await new Promise((r) => setTimeout(r, 0))
    const dialog = tid('berita-tolak-dialog')!
    expect(dialog.getAttribute('data-ui')).toBe('form-dialog')
    const area = q<HTMLTextAreaElement>('#berita-alasan')!
    area.value = 'Kurang lengkap'
    area.dispatchEvent(new Event('input'))
    q<HTMLButtonElement>('[data-testid="berita-tolak-kirim"]')!.click()
    await flushPromises()
    expect(s.berita.proses).toHaveBeenCalledWith('5', 'tolak', 'Kurang lengkap')
    w.unmount()
  })
})

describe('Kelola Kamus Kepegawaian (B-07)', () => {
  it('kolom Aksi menempel di kanan; wadah tabel tanpa padding (CR-402)', async () => {
    s.dibo.list.mockResolvedValueOnce({ items: [{ id: '3', nomor: '1', tahun: '2026', tentang: 'T', jenis: 'J', berkas: [], status: '1' }], total: 1 })
    const w = await pasang(DiboKelolaView)
    expect(w.findAll('th').at(-1)!.classes()).toEqual(expect.arrayContaining(['sticky', 'right-0']))
    expect(w.get('[data-testid="konten-dibo-row-3"]').findAll('td').at(-1)!.classes()).toEqual(expect.arrayContaining(['sticky', 'right-0']))
    expect(w.get('[data-testid="konten-dibo-table-scroll"]').classes()).not.toContain('px-5')
    w.unmount()
  })

  it('galat → State Message galat + Coba lagi; kosong → no-data + Tambah', async () => {
    s.dibo.list.mockRejectedValueOnce(new Error('x'))
    const w = await pasang(DiboKelolaView)
    expect(tid('konten-dibo-error')?.textContent).toContain('Gagal memuat kamus kepegawaian.')
    await w.get('[data-testid="konten-dibo-retry"]').trigger('click')
    await flushPromises()
    expect(tid('konten-dibo-empty')?.textContent).toContain('Belum ada kamus kepegawaian yang cocok.')
    expect(tid('konten-dibo-empty-add')).not.toBeNull()
    w.unmount()
  })
})

describe('Kategori Berita / Jenis Kamus (B-08)', () => {
  it('kolom Aksi menempel di kanan seperti tabel lain (CR-401)', async () => {
    s.master.list.mockResolvedValueOnce([{ id: '1', nama: 'Umum', urutan: 1, status: '1', allow_ap: false }])
    const w = await pasang(MasterKontenView, { jenis: 'berita-kategori' })
    expect(w.findAll('th').at(-1)!.classes()).toEqual(expect.arrayContaining(['sticky', 'right-0']))
    expect(w.get('[data-testid="konten-berita-kategori-row-1"]').findAll('td').at(-1)!.classes()).toEqual(expect.arrayContaining(['sticky', 'right-0']))
    w.unmount()
  })

  it('kosong → Tambah membuka UiFormDialog; Simpan di footer menyimpan', async () => {
    s.master.simpan.mockResolvedValue(undefined)
    const w = await pasang(MasterKontenView, { jenis: 'berita-kategori' })
    expect(w.get('h1').text()).toBe('Kategori Berita')
    expect(tid('konten-berita-kategori-empty')?.textContent).toContain('Belum ada data.')
    await w.get('[data-testid="konten-berita-kategori-empty-add"]').trigger('click')
    await flushPromises()
    expect(tid('konten-berita-kategori-form-dialog')?.getAttribute('data-ui')).toBe('form-dialog')
    const nama = q<HTMLInputElement>('[data-testid="konten-berita-kategori-form"] input[name="nama"]')!
    nama.value = 'Kegiatan'
    nama.dispatchEvent(new Event('input'))
    q<HTMLButtonElement>('[data-testid="konten-berita-kategori-form-simpan"]')!.click()
    await flushPromises()
    expect(s.master.simpan).toHaveBeenCalledWith(null, 'Kegiatan', false)
    w.unmount()
  })
})
