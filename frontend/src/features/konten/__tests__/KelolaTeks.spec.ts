/**
 * Kelola berita (persetujuan hanya role 1), DIBO (aksi status), dan master sederhana (urutan). Service di-mock;
 * dialog form di-stub. Aksi dibaca dari menu ⋮ yang dibuka.
 */
import { barisMenurutKolom, siapkanLayarSempit } from '@/test/layarSempit'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'

import { useAuthStore } from '@/features/auth/stores/auth.store'
import type { User } from '@/features/auth/types'
import { useToast } from '@/shared/ui'

const s = vi.hoisted(() => ({
  berita: { list: vi.fn(), proses: vi.fn(), remove: vi.fn() },
  dibo: { list: vi.fn(), setStatus: vi.fn(), remove: vi.fn() },
  master: { list: vi.fn(), setStatus: vi.fn(), geser: vi.fn(), remove: vi.fn(), simpan: vi.fn() },
  popup: { opsiUnitSatker: vi.fn() },
}))

vi.mock('../services/kelolaTeks.service', () => ({
  beritaKelolaService: s.berita,
  diboKelolaService: s.dibo,
  masterKontenService: () => s.master,
}))
vi.mock('../services/kelola.service', () => ({ kelolaService: () => s.popup }))

import BeritaKelolaView from '../views/BeritaKelolaView.vue'
import DiboKelolaView from '../views/DiboKelolaView.vue'
import MasterKontenView from '../views/MasterKontenView.vue'

async function pasang(komponen: object, role: number, props: Record<string, unknown> = {}) {
  setActivePinia(createPinia())
  useAuthStore().user = { username: 'uji', user_level: role } as User
  const w = mount(komponen, {
    props,
    global: { stubs: { BeritaFormDialog: true, DiboFormDialog: true } },
    attachTo: document.body,
  })
  await flushPromises()
  return w
}

async function aksi(w: { get: (q: string) => { trigger: (e: string) => Promise<unknown> } }, testid: string): Promise<string[]> {
  await w.get(`[data-testid="${testid}"]`).trigger('click')
  await flushPromises()
  return [...document.body.querySelectorAll('[data-action]')].map((e) => e.getAttribute('data-action') ?? '')
}

/** CR-391 (P-L): Setujui berita meminta konfirmasi; tidak ada yang terkirim sebelum dikonfirmasi. */
async function yakin(): Promise<void> {
  await flushPromises()
  await new Promise((r) => setTimeout(r, 0))
  const dialog = document.body.querySelector('[role="alertdialog"]')
  expect(dialog?.textContent).toContain('Setujui berita ini?')
  expect(dialog?.textContent).toContain('Berita A')
  expect(s.berita.proses).not.toHaveBeenCalled()
  ;[...dialog!.querySelectorAll('button')].find((b) => b.textContent?.trim() === 'Setujui')!.click()
  await flushPromises()
}

/** Toast global (CR-266): bukan lagi notice/`<p role=status>` yang menempel di halaman. */
const toasts = () => useToast().items.value.map((t) => ({ type: t.type, message: t.message }))
const tanpaNoticeLama = () => expect(document.body.querySelector('[role="status"]')).toBeNull()
const tanpaGalatMuat = () => expect(document.body.querySelector('p.text-red-700[role="alert"]')).toBeNull()

beforeEach(() => {
  useToast().clear()
  document.body.innerHTML = ''
  vi.clearAllMocks()
  s.popup.opsiUnitSatker.mockResolvedValue([])
  s.master.list.mockResolvedValue([
    { id: '1', nama: 'Umum', urutan: 1, status: '1' },
    { id: '2', nama: 'Cuti', urutan: 2, status: '2' },
  ])
})

describe('BeritaKelolaView', () => {
  const baris = { id: '5', judul: 'Berita A', kategori: 'Umum', id_kategori: '1', penulis: 'Budi', publish_at: '2026-11-01', status: '0' }

  beforeEach(() => s.berita.list.mockResolvedValue({ items: [baris], total: 1 }))

  it('CR-390 (U-56): alasan penolakan tampil di daftar', async () => {
    s.berita.list.mockResolvedValue({ items: [{ ...baris, status: '2', alasan: 'Judul kurang jelas' }], total: 1 })
    const w = await pasang(BeritaKelolaView, 3)
    expect(w.get('[data-testid="konten-berita-alasan-5"]').text()).toBe('Alasan: Judul kurang jelas')
  })

  it('role 1 melihat Setujui/Tolak pada berita menunggu, lalu memanggil proses', async () => {
    s.berita.proses.mockResolvedValue(undefined)
    const w = await pasang(BeritaKelolaView, 1)
    expect(await aksi(w, 'konten-berita-actions-5')).toEqual(['edit', 'approve', 'reject', 'delete'])
    ;(document.body.querySelector('[data-action="approve"]') as HTMLElement).click()
    await yakin()
    expect(s.berita.proses).toHaveBeenCalledWith('5', 'setuju')
    w.unmount()
  })

  it('setujui sukses → toast.success persis, tanpa notice lama', async () => {
    s.berita.proses.mockResolvedValue(undefined)
    const w = await pasang(BeritaKelolaView, 1)
    await aksi(w, 'konten-berita-actions-5')
    ;(document.body.querySelector('[data-action="approve"]') as HTMLElement).click()
    await yakin()
    expect(toasts()).toEqual([{ type: 'success', message: 'Berita disetujui.' }])
    tanpaNoticeLama()
    w.unmount()
  })

  it('setujui gagal → toast.error, tanpa galat-muat, daftar tetap tampil', async () => {
    s.berita.proses.mockRejectedValue(new Error('x'))
    const w = await pasang(BeritaKelolaView, 1)
    await aksi(w, 'konten-berita-actions-5')
    ;(document.body.querySelector('[data-action="approve"]') as HTMLElement).click()
    await yakin()
    expect(toasts()).toEqual([{ type: 'error', message: 'Gagal menyetujui.' }])
    tanpaGalatMuat()
    expect(w.text()).toContain('Berita A')
    w.unmount()
  })

  it('Tolak meminta alasan lalu mengirimnya ke service', async () => {
    s.berita.proses.mockResolvedValue(undefined)
    const w = await pasang(BeritaKelolaView, 1)
    await aksi(w, 'konten-berita-actions-5')
    ;(document.body.querySelector('[data-action="reject"]') as HTMLElement).click()
    await flushPromises()
    await flushPromises()
    await new Promise((r) => setTimeout(r, 0))

    const form = document.body.querySelector('[data-testid="berita-tolak-form"]') as HTMLFormElement
    form.dispatchEvent(new Event('submit', { cancelable: true }))
    await flushPromises()
    expect(s.berita.proses).not.toHaveBeenCalled()
    expect(document.body.querySelector('#berita-alasan-galat')?.textContent).toContain('wajib')

    const area = document.body.querySelector('#berita-alasan') as HTMLTextAreaElement
    area.value = 'Kurang lengkap'
    area.dispatchEvent(new Event('input'))
    form.dispatchEvent(new Event('submit', { cancelable: true }))
    await flushPromises()
    expect(s.berita.proses).toHaveBeenCalledWith('5', 'tolak', 'Kurang lengkap')
    w.unmount()
  })

  it('role 3 tidak melihat persetujuan', async () => {
    const w = await pasang(BeritaKelolaView, 3)
    expect(await aksi(w, 'konten-berita-actions-5')).toEqual(['edit', 'delete'])
    expect(w.text()).toContain('menunggu persetujuan admin')
    w.unmount()
  })

  it('Hapus meminta konfirmasi dulu', async () => {
    const w = await pasang(BeritaKelolaView, 1)
    await aksi(w, 'konten-berita-actions-5')
    ;(document.body.querySelector('[data-action="delete"]') as HTMLElement).click()
    await flushPromises()
    expect(s.berita.remove).not.toHaveBeenCalled()
    w.unmount()
  })
})

describe('DiboKelolaView', () => {
  it('menu aktif: Edit, Nonaktifkan, Hapus; Nonaktifkan memanggil service', async () => {
    s.dibo.list.mockResolvedValue({ items: [{ id: '3', nomor: 'PER-1', tahun: '2026', tentang: 'Dok', jenis: 'Umum', id_jenis: '1', keterangan: '', berkas: [1], status: '1' }], total: 1 })
    s.dibo.setStatus.mockResolvedValue(undefined)
    const w = await pasang(DiboKelolaView, 1)
    expect(await aksi(w, 'konten-dibo-actions-3')).toEqual(['edit', 'deactivate', 'delete'])
    ;(document.body.querySelector('[data-action="deactivate"]') as HTMLElement).click()
    await flushPromises()
    expect(s.dibo.setStatus).toHaveBeenCalledWith('3', '2')
    w.unmount()
  })

  const barisDibo = { id: '3', nomor: 'PER-1', tahun: '2026', tentang: 'Dok', jenis: 'Umum', id_jenis: '1', keterangan: '', berkas: [1], status: '1' }

  it('Nonaktifkan sukses → toast.success persis, tanpa notice lama', async () => {
    s.dibo.list.mockResolvedValue({ items: [barisDibo], total: 1 })
    s.dibo.setStatus.mockResolvedValue(undefined)
    const w = await pasang(DiboKelolaView, 1)
    await aksi(w, 'konten-dibo-actions-3')
    ;(document.body.querySelector('[data-action="deactivate"]') as HTMLElement).click()
    await flushPromises()
    expect(toasts()).toEqual([{ type: 'success', message: 'Kamus kepegawaian dinonaktifkan.' }])
    tanpaNoticeLama()
    w.unmount()
  })

  it('Nonaktifkan gagal → toast.error, tanpa galat-muat, daftar tetap tampil', async () => {
    s.dibo.list.mockResolvedValue({ items: [barisDibo], total: 1 })
    s.dibo.setStatus.mockRejectedValue(new Error('x'))
    const w = await pasang(DiboKelolaView, 1)
    await aksi(w, 'konten-dibo-actions-3')
    ;(document.body.querySelector('[data-action="deactivate"]') as HTMLElement).click()
    await flushPromises()
    expect(toasts()).toEqual([{ type: 'error', message: 'Gagal mengubah status.' }])
    tanpaGalatMuat()
    expect(w.text()).toContain('PER-1')
    w.unmount()
  })

  it('baris dihapus hanya punya Pulihkan', async () => {
    s.dibo.list.mockResolvedValue({ items: [{ id: '4', nomor: 'PER-0', tahun: '2020', tentang: 'Lama', jenis: '', id_jenis: '', keterangan: '', berkas: [], status: '10' }], total: 1 })
    const w = await pasang(DiboKelolaView, 1)
    expect(await aksi(w, 'konten-dibo-actions-4')).toEqual(['restore'])
    w.unmount()
  })
})

describe('MasterKontenView', () => {
  it('baris pertama tidak bisa dinaikkan; urutan memanggil geser', async () => {
    s.master.geser.mockResolvedValue(undefined)
    const w = await pasang(MasterKontenView, 1, { jenis: 'dibo-jenis' })
    expect(await aksi(w, 'konten-dibo-jenis-actions-1')).toEqual(['edit', 'deactivate', 'up', 'down', 'delete'])
    const naik = document.body.querySelector('[data-action="up"]') as HTMLElement
    expect(naik.getAttribute('aria-disabled') === 'true' || (naik as HTMLButtonElement).disabled || naik.hasAttribute('data-disabled')).toBe(true)
    ;(document.body.querySelector('[data-action="down"]') as HTMLElement).click()
    await flushPromises()
    expect(s.master.geser).toHaveBeenCalledWith('1', 'turun')
    w.unmount()
  })

  it('urutan sukses → toast.success persis, tanpa notice lama', async () => {
    s.master.geser.mockResolvedValue(undefined)
    const w = await pasang(MasterKontenView, 1, { jenis: 'dibo-jenis' })
    await aksi(w, 'konten-dibo-jenis-actions-1')
    ;(document.body.querySelector('[data-action="down"]') as HTMLElement).click()
    await flushPromises()
    expect(toasts()).toEqual([{ type: 'success', message: 'Urutan diturunkan.' }])
    tanpaNoticeLama()
    w.unmount()
  })

  it('urutan gagal → toast.error, tanpa galat-muat, daftar tetap tampil', async () => {
    s.master.geser.mockRejectedValue(new Error('x'))
    const w = await pasang(MasterKontenView, 1, { jenis: 'dibo-jenis' })
    await aksi(w, 'konten-dibo-jenis-actions-1')
    ;(document.body.querySelector('[data-action="down"]') as HTMLElement).click()
    await flushPromises()
    expect(toasts()).toEqual([{ type: 'error', message: 'Gagal mengubah urutan.' }])
    tanpaGalatMuat()
    expect(w.text()).toContain('Umum')
    w.unmount()
  })

  it('judul mengikuti jenis', async () => {
    const w = await pasang(MasterKontenView, 1, { jenis: 'berita-kategori' })
    expect(w.get('h1').text()).toBe('Kategori Berita')
    w.unmount()
  })
})

describe('Kelola teks — kosong tidak tampil sebelum data dimuat (CR-267)', () => {
  const kasus = [
    { nama: 'BeritaKelolaView', komponen: BeritaKelolaView, props: {}, list: () => s.berita.list, kosong: { items: [], total: 0 }, teks: 'Belum ada berita yang cocok.' },
    { nama: 'DiboKelolaView', komponen: DiboKelolaView, props: {}, list: () => s.dibo.list, kosong: { items: [], total: 0 }, teks: 'Belum ada kamus kepegawaian yang cocok.' },
    { nama: 'MasterKontenView', komponen: MasterKontenView, props: { jenis: 'dibo-jenis' }, list: () => s.master.list, kosong: [], teks: 'Belum ada data.' },
  ]

  function pasangTanpaTunggu(komponen: object, props: Record<string, unknown>) {
    setActivePinia(createPinia())
    useAuthStore().user = { username: 'uji', user_level: 1 } as User
    return mount(komponen, { props, global: { stubs: { BeritaFormDialog: true, DiboFormDialog: true } }, attachTo: document.body })
  }

  for (const k of kasus) {
    it(`${k.nama}: selama daftar tertunda tidak ada teks kosong; sesudah respons kosong ada (CR-267)`, async () => {
      let selesai!: (v: unknown) => void
      k.list().mockReturnValue(new Promise((r) => (selesai = r)))
      const w = pasangTanpaTunggu(k.komponen, k.props)
      expect(w.text()).not.toContain(k.teks)
      await flushPromises()
      expect(w.text()).not.toContain(k.teks)
      selesai(k.kosong)
      await flushPromises()
      expect(w.text()).toContain(k.teks)
      w.unmount()
    })

    it(`${k.nama}: galat muat tidak menampilkan teks kosong (CR-267)`, async () => {
      k.list().mockRejectedValue(new Error('x'))
      const w = pasangTanpaTunggu(k.komponen, k.props)
      await flushPromises()
      expect(w.text()).not.toContain(k.teks)
      w.unmount()
    })
  }
})

describe('BeritaKelolaView — HP (CR-395, K-31)', () => {
  const sempit = siapkanLayarSempit()
  const ditolak = { id: '5', judul: 'Berita A', kategori: 'Umum', id_kategori: '1', penulis: 'Budi', publish_at: '2026-11-01', status: '2', alasan: 'Judul kurang jelas' }

  it('Status beserta alasan tepat sesudah Judul di bawah 1024 px dan Aksi menempel di kanan; urutan desktop tetap', async () => {
    s.berita.list.mockResolvedValue({ items: [ditolak], total: 1 })
    sempit()
    const hp = await pasang(BeritaKelolaView, 1)
    const baris = hp.get('[data-testid="konten-berita-row-5"]')
    const a = barisMenurutKolom(hp.element, baris.element)
    expect(a.judul).toEqual(['Judul', 'Status', 'Kategori', 'Penulis', 'Terbit', 'Aksi'])
    expect(a.isi.Status).toContain('Alasan: Judul kurang jelas')
    expect(a.isi.Kategori).toBe('Umum')
    expect(hp.findAll('thead th').at(-1)!.classes()).toEqual(expect.arrayContaining(['sticky', 'right-0']))
    expect(baris.findAll('td').at(-1)!.classes()).toEqual(expect.arrayContaining(['sticky', 'right-0']))
    // Wadah gulir tanpa padding: isi tabel tidak boleh terlihat di kanan kolom Aksi (CR-388).
    expect(hp.get('[data-testid="konten-berita-table-scroll"]').classes().some((c) => c.startsWith('px-'))).toBe(false)
    hp.unmount()

    vi.unstubAllGlobals()
    const lap = await pasang(BeritaKelolaView, 1)
    const b = barisMenurutKolom(lap.element, lap.get('[data-testid="konten-berita-row-5"]').element)
    expect(b.judul).toEqual(['Judul', 'Kategori', 'Penulis', 'Terbit', 'Status', 'Aksi'])
    expect(b.isi.Status).toContain('Alasan: Judul kurang jelas')
    lap.unmount()
  })
})
