/**
 * UsulanKonketPage (B-13, MAKE-013): mode pegawai (Ajukan, daftar sendiri) dan admin (filter rentang, antrean),
 * menu ⋮ dari `aksi` server (Edit → Setujui/Tolak → Unduh bukti → Hapus), form multipart + 422 per kolom, proses.
 */
import { barisMenurutKolom, siapkanLayarSempit } from '@/test/layarSempit'
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../services/konket.service', () => ({
  konketService: { list: vi.fn(), opsi: vi.fn(), detail: vi.fn(), create: vi.fn(), update: vi.fn(), remove: vi.fn(), process: vi.fn(), berkas: vi.fn() },
}))

import { Role } from '@/features/auth/types'
import { rowMenuActions, selectRowAction } from '@/shared/components/__tests__/rowActionsMenu.helpers'
import { createShellRouter, loginAs } from '@/shared/layouts/__tests__/shellTestUtils'

import { konketService } from '../services/konket.service'
import type { KonketItem, KonketOpsi } from '../types'
import PencarianPegawai from '@/features/konten/components/PencarianPegawai.vue'
import PegawaiPicker from '@/features/layanan/components/PegawaiPicker.vue'
import UsulanKonketPage from '../views/UsulanKonketPage.vue'

import { apiError } from './fixtures'
import { useToast } from '@/shared/ui'

const svc = vi.mocked(konketService)
const q = <T extends Element = HTMLElement>(sel: string) => document.body.querySelector<T>(sel)

const OPSI = (mode: 'pegawai' | 'admin'): KonketOpsi => ({
  mode,
  tanggal_minimal: '2026-10-01',
  hari_ini: '2026-10-13',
  kategori_dinas: 8,
  kategori_sakit: 10,
  jenis: [
    { kategori: 1, jenis_konket: 'Izin' },
    { kategori: 8, jenis_konket: 'Dinas Luar' },
  ],
})

const baris = (id: number, extra: Partial<KonketItem> = {}): KonketItem => ({
  id,
  nip: '198001012005011001',
  nama_lengkap: 'Budi',
  date_start: '2026-10-05',
  date_end: '2026-10-05',
  kategori: 1,
  jenis_konket: 'Izin',
  jenis_dinas: null,
  affect_tukin: 1,
  id_parent: null,
  alasan: 'Keperluan keluarga',
  status: 'W',
  reason_note: null,
  unit: null,
  satker: null,
  ada_berkas: true,
  aksi: { ubah: true, hapus: true, proses: false },
  ...extra,
})

async function mountPage(role: number) {
  loginAs(role as never)
  const router = createShellRouter()
  router.addRoute({ path: '/konket', name: 'konket-usulan', component: UsulanKonketPage })
  await router.push('/konket')
  await router.isReady()
  const wrapper = mount(UsulanKonketPage, { global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  return wrapper
}

function isi(sel: string, nilai: string): void {
  const el = q<HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement>(sel)
  if (!el) throw new Error(`isian ${sel} tidak ada`)
  el.value = nilai
  el.dispatchEvent(new Event(el.tagName === 'SELECT' ? 'change' : 'input'))
}

afterEach(() => {
  document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)

beforeEach(() => {
  useToast().clear()
  for (const fn of Object.values(svc)) fn.mockReset()
})

describe('UsulanKonketPage', () => {
  it('pegawai: daftar sendiri, Ajukan → form multipart; 422 tampil per kolom', async () => {
    svc.opsi.mockResolvedValue(OPSI('pegawai'))
    svc.list.mockResolvedValue({ mode: 'pegawai', items: [baris(1)], meta: { page: 1, per_page: 20, total: 1 }, can_create: true, rentang: null })
    svc.create.mockRejectedValueOnce(apiError(422, { date_start: ['Tanggal minimal konfirmasi ketidakhadiran adalah 1 Oktober 2026.'] }))
    svc.create.mockResolvedValueOnce(baris(2))
    const w = await mountPage(Role.PEGAWAI)

    expect(w.find('[data-testid="konket-filter"]').exists()).toBe(false)
    expect(w.get('[data-testid="konket-row-1"]').text()).toContain('Izin')
    expect(w.get('[data-testid="konket-row-1"]').text()).toContain('5 Oktober 2026')

    await w.get('[data-testid="konket-tambah"]').trigger('click')
    await flushPromises()
    isi('[data-testid="konket-date-start"] input', '2026-09-30')
    isi('[data-testid="konket-date-end"] input', '2026-09-30')
    isi('[data-testid="konket-kategori"] select', '1')
    isi('[data-testid="konket-alasan"]', 'Keperluan keluarga')
    await flushPromises()
    q('[data-testid="konket-form"]')?.dispatchEvent(new Event('submit'))
    await flushPromises()

    expect(svc.create).toHaveBeenCalledWith({ date_start: '2026-09-30', date_end: '2026-09-30', kategori: '1', alasan: 'Keperluan keluarga' }, null)
    expect(q('[data-testid="konket-dialog"]')?.textContent).toContain('Tanggal minimal konfirmasi')

    isi('[data-testid="konket-date-start"] input', '2026-10-05')
    q('[data-testid="konket-form"]')?.dispatchEvent(new Event('submit'))
    await flushPromises()
    expect(svc.create).toHaveBeenCalledTimes(2)
    expect(useToast().items.value.map((t) => t.message).join(' | ')).toContain('disimpan')
    expect(w.find('[data-testid="konket-notice"]').exists()).toBe(false)
  })

  it('admin: filter rentang, kolom pegawai & tukin; ⋮ Edit → Setujui/Tolak → Unduh bukti → Hapus; proses tolak', async () => {
    svc.opsi.mockResolvedValue(OPSI('admin'))
    svc.list.mockResolvedValue({
      mode: 'admin',
      items: [baris(1, { aksi: { ubah: true, hapus: true, proses: true } }), baris(2, { status: 'V', ada_berkas: false, aksi: { ubah: true, hapus: true, proses: false } })],
      meta: { page: 1, per_page: 20, total: 2 },
      can_create: true,
      rentang: { ds: '2026-10-01', de: '2026-10-31' },
    })
    svc.process.mockResolvedValue(baris(1, { status: 'X' }))
    const w = await mountPage(Role.SUPER_ADMIN)

    // Rentang bawaan dari respons pertama tidak memicu muat kedua (review FE-3 MAKE-013).
    expect(svc.list).toHaveBeenCalledTimes(1)
    expect(w.find('[data-testid="konket-filter"]').exists()).toBe(true)
    // CR-271: baris filter rata bawah sehingga kotak cari (label sr-only) sejajar kotak isian berlabel; urutan isian tetap.
    const filter = w.get('[data-testid="konket-filter"]')
    expect(filter.classes()).toEqual(expect.arrayContaining(['grid', 'items-end', 'md:grid-cols-4']))
    expect(filter.find('input[type="search"], [role="searchbox"], input[placeholder="Cari nama atau NIP"]').exists()).toBe(true)
    expect(filter.find('label.sr-only').text()).toBe('Cari pegawai')
    expect(w.get('[data-testid="konket-row-1"]').text()).toContain('198001012005011001')
    expect((await rowMenuActions(w, 'konket-actions-1')).map((a) => a.key)).toEqual(['edit', 'setujui', 'tolak', 'berkas', 'hapus'])
    expect((await rowMenuActions(w, 'konket-actions-2')).map((a) => a.key)).toEqual(['edit', 'hapus'])

    await selectRowAction(w, 'konket-actions-1', 'tolak')
    await flushPromises()
    const alasan = q<HTMLTextAreaElement>('[data-testid="approval-reason"]') ?? q<HTMLTextAreaElement>('textarea')
    if (alasan) {
      alasan.value = 'Bukti tidak sesuai'
      alasan.dispatchEvent(new Event('input'))
    }
    await flushPromises()
    q<HTMLButtonElement>('[data-testid="approval-confirm"]')?.click()
    await flushPromises()

    expect(svc.process).toHaveBeenCalledWith(1, { aksi: 'tolak', reason_note: 'Bukti tidak sesuai' })
    expect(svc.list).toHaveBeenCalledTimes(2)
  })

  it('admin: Tambah dinas gabungan tanpa pilihan Pengaruh Tukin (CR-406); pegawai dan peserta dipilih lewat pencarian (CR-389)', async () => {
    svc.opsi.mockResolvedValue(OPSI('admin'))
    svc.list.mockResolvedValue({ mode: 'admin', items: [], meta: { page: 1, per_page: 20, total: 0 }, can_create: true, rentang: { ds: '2026-10-01', de: '2026-10-31' } })
    svc.create.mockResolvedValue(baris(3))
    const w = await mountPage(Role.SUPER_ADMIN)

    await w.get('[data-testid="konket-tambah"]').trigger('click')
    await flushPromises()
    w.findComponent(PegawaiPicker).vm.$emit('pilih', '198001012005011001')
    expect(document.body.textContent).not.toContain('Pengaruh ke Tukin')
    isi('[data-testid="konket-date-start"] input', '2026-10-06')
    isi('[data-testid="konket-date-end"] input', '2026-10-07')
    isi('[data-testid="konket-kategori"] select', '8')
    await flushPromises()
    const gabungan = [...document.body.querySelectorAll<HTMLLabelElement>('[data-testid="konket-dialog"] label')].find((l) => l.textContent?.trim() === 'Gabungan')
    gabungan?.querySelector<HTMLInputElement>('input')?.click()
    await flushPromises()
    expect(q('[data-testid="konket-peserta"] textarea')).toBeNull()
    for (const [nip, nama] of [['199001012015011001', 'Ani'], ['199101012015011002', 'Bima'], ['199201012015011003', 'Cici']]) {
      w.findComponent(PencarianPegawai).vm.$emit('pilih', nip!, `${nip} — ${nama}`)
      await flushPromises()
    }
    expect(q('[data-testid="konket-peserta-daftar"]')?.textContent).toContain('Bima')
    isi('[data-testid="konket-alasan"]', 'Rapat koordinasi')
    await flushPromises()
    q('[data-testid="konket-form"]')?.dispatchEvent(new Event('submit'))
    await flushPromises()

    expect(svc.create).toHaveBeenCalledWith({
      nip: '198001012005011001',
      date_start: '2026-10-06',
      date_end: '2026-10-07',
      kategori: '8',
      alasan: 'Rapat koordinasi',
      jenis_dinas: '1',
      peserta: ['199001012015011001', '199101012015011002', '199201012015011003'],
    }, null)
  })

  it('Edit dinas gabungan memuat detail (peserta tanpa pemohon)', async () => {
    svc.opsi.mockResolvedValue(OPSI('pegawai'))
    const dinas = baris(5, { kategori: 8, jenis_konket: 'Dinas Luar', jenis_dinas: 1 })
    svc.list.mockResolvedValue({ mode: 'pegawai', items: [dinas], meta: { page: 1, per_page: 20, total: 1 }, can_create: true, rentang: null })
    svc.detail.mockResolvedValue({ ...dinas, peserta: [{ nip: dinas.nip, nama: 'Budi', pemohon: true }, { nip: '199001012015011001', nama: 'Ani', pemohon: false }] } as never)
    const w = await mountPage(Role.PEGAWAI)

    await selectRowAction(w, 'konket-actions-5', 'edit')
    await flushPromises()

    expect(svc.detail).toHaveBeenCalledWith(5)
    expect(q<HTMLTextAreaElement>('[data-testid="konket-peserta"] textarea')?.value).toBe('199001012015011001')
  })

  it('Unduh bukti → nama berkas dari server (Content-Disposition)', async () => {
    svc.opsi.mockResolvedValue(OPSI('pegawai'))
    svc.list.mockResolvedValue({ mode: 'pegawai', items: [baris(1)], meta: { page: 1, per_page: 20, total: 1 }, can_create: true, rentang: null })
    svc.berkas.mockResolvedValue({ blob: new Blob(['x'], { type: 'image/png' }), nama: 'bukti_konket_1.png' })
    Object.assign(URL, { createObjectURL: vi.fn(() => 'blob:kk'), revokeObjectURL: vi.fn() })
    const nama: string[] = []
    const klik = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(function (this: HTMLAnchorElement) {
      nama.push(this.download)
    })
    const w = await mountPage(Role.PEGAWAI)

    await selectRowAction(w, 'konket-actions-1', 'berkas')
    await flushPromises()

    expect(svc.berkas).toHaveBeenCalledWith(1)
    expect(nama).toEqual(['bukti_konket_1.png'])
    klik.mockRestore()
  })

  it('Hapus → konfirmasi → DELETE', async () => {
    svc.opsi.mockResolvedValue(OPSI('pegawai'))
    svc.list.mockResolvedValue({ mode: 'pegawai', items: [baris(1)], meta: { page: 1, per_page: 20, total: 1 }, can_create: true, rentang: null })
    svc.remove.mockResolvedValue()
    const w = await mountPage(Role.PEGAWAI)

    await selectRowAction(w, 'konket-actions-1', 'hapus')
    await flushPromises()
    ;[...document.body.querySelectorAll<HTMLButtonElement>('button')].find((b) => b.textContent?.trim() === 'Ya, hapus')?.click()
    await flushPromises()

    expect(svc.remove).toHaveBeenCalledWith(1)
  })
})

describe('UsulanKonketPage — kosong tidak tampil sebelum data dimuat (CR-267)', () => {
  type ListRes = Awaited<ReturnType<typeof konketService.list>>
  const kosong = (): ListRes => ({ mode: 'pegawai', items: [], meta: { page: 1, per_page: 20, total: 0 }, can_create: true, rentang: null }) as ListRes

  async function mountTanpaTunggu() {
    loginAs(Role.PEGAWAI)
    const router = createShellRouter()
    router.addRoute({ path: '/konket', name: 'konket-usulan', component: UsulanKonketPage })
    await router.push('/konket')
    await router.isReady()
    return mount(UsulanKonketPage, { global: { plugins: [router] }, attachTo: document.body })
  }

  it('render pertama dan selama opsi/daftar tertunda: skeleton, bukan teks kosong; daftar tidak menunggu opsi', async () => {
    let selesai!: (v: ListRes) => void
    svc.opsi.mockReturnValue(new Promise(() => {}))
    svc.list.mockReturnValue(new Promise((r) => (selesai = r)))
    const w = await mountTanpaTunggu()

    expect(w.find('[data-testid="konket-empty"]').exists()).toBe(false)
    await flushPromises()
    expect(svc.list).toHaveBeenCalled()
    expect(w.find('[data-testid="konket-empty"]').exists()).toBe(false)
    expect(w.find('[data-testid="konket-loading"]').exists()).toBe(true)

    selesai(kosong())
    await flushPromises()
    expect(w.find('[data-testid="konket-empty"]').exists()).toBe(true)
  })

  it('galat muat: hanya pesan galat, tanpa teks kosong', async () => {
    svc.opsi.mockResolvedValue(OPSI('pegawai'))
    svc.list.mockRejectedValue(apiError(500))
    const w = await mountTanpaTunggu()
    await flushPromises()
    expect(w.find('[data-testid="konket-empty"]').exists()).toBe(false)

    // CR-378 (O-70): daftar berhasil dimuat lewat filter (bukan "Coba lagi") → pesan galat hilang.
    svc.list.mockResolvedValueOnce(kosong())
    w.getComponent({ name: 'UiSelect' }).vm.$emit('update:modelValue', 'W')
    await flushPromises()
    expect(w.find('[data-testid="konket-notice"]').exists()).toBe(false)
    svc.list.mockRejectedValue(apiError(500))
    w.getComponent({ name: 'UiSelect' }).vm.$emit('update:modelValue', 'V')
    await flushPromises()
    expect(w.find('[data-testid="konket-notice"]').exists()).toBe(true)

    // CR-355 (T-19)
    svc.list.mockResolvedValue(kosong())
    await w.get('[data-testid="konket-coba-lagi"]').trigger('click')
    await flushPromises()
    expect(w.find('[data-testid="konket-notice"]').exists()).toBe(false)
    expect(w.find('[data-testid="konket-empty"]').exists()).toBe(true)
  })
})

it('CR-378: daftar berhasil dimuat tidak menghapus galat pilihan form; "Coba Lagi" tetap ada sampai pilihan termuat', async () => {
  const kosong = () => ({ mode: 'pegawai', items: [], meta: { page: 1, per_page: 20, total: 0 }, can_create: true, rentang: null }) as Awaited<ReturnType<typeof konketService.list>>
  svc.list.mockRejectedValueOnce(apiError(500)).mockResolvedValue(kosong())
  svc.opsi.mockRejectedValueOnce(apiError(500))
  const w = await mountPage(2)
  w.getComponent({ name: 'UiSelect' }).vm.$emit('update:modelValue', 'W')
  await flushPromises()
  expect(w.find('[data-testid="konket-notice"]').exists()).toBe(true)
  await w.get('[data-testid="konket-notice"] button').trigger('click')
  await flushPromises()
  expect(w.find('[data-testid="konket-notice"]').exists()).toBe(false)
})

it('CR-396 (U-60): peserta kosong → kotak pencarian peserta ikut merah', async () => {
  svc.opsi.mockResolvedValue(OPSI('admin'))
  svc.list.mockResolvedValue({ mode: 'admin', items: [], meta: { page: 1, per_page: 20, total: 0 }, can_create: true, rentang: null })
  svc.create.mockRejectedValueOnce(apiError(422, { peserta: ['Peserta wajib diisi.'] }))
  const w = await mountPage(Role.SUPER_ADMIN)
  await w.get('[data-testid="konket-tambah"]').trigger('click')
  await flushPromises()
  isi('[data-testid="konket-kategori"] select', '8')
  await flushPromises()
  const gabungan = [...document.body.querySelectorAll<HTMLLabelElement>('[data-testid="konket-dialog"] label')].find((l) => l.textContent?.trim() === 'Gabungan')
  gabungan?.querySelector<HTMLInputElement>('input')?.click()
  await flushPromises()
  const input = () => q<HTMLInputElement>('[data-testid="konket-peserta"] input')!
  expect(input().getAttribute('aria-invalid')).not.toBe('true')
  q('[data-testid="konket-form"]')?.dispatchEvent(new Event('submit'))
  await flushPromises()
  expect(q('[data-testid="konket-peserta"]')?.textContent).toContain('Peserta wajib diisi.')
  expect(input().getAttribute('aria-invalid')).toBe('true')
})

describe('UsulanKonketPage — HP (CR-395, K-31)', () => {
  const sempit = siapkanLayarSempit()
  const tabel = (w: Awaited<ReturnType<typeof mountPage>>) => barisMenurutKolom(w.element, w.get('[data-testid="konket-row-1"]').element)
  const muat = (mode: 'admin' | 'pegawai') => {
    svc.opsi.mockResolvedValue(OPSI(mode))
    svc.list.mockResolvedValue({ mode, items: [baris(1, { status: 'X' })], meta: { page: 1, per_page: 20, total: 1 }, can_create: true, rentang: null })
  }

  it('di bawah 1024 px Status tepat sesudah Pegawai (admin) atau Tanggal (pegawai), sel cocok dengan judul', async () => {
    sempit()
    muat('admin')
    const a = tabel(await mountPage(Role.SUPER_ADMIN))
    expect(a.judul).toEqual(['Pegawai', 'Status', 'Tanggal', 'Jenis', 'Alasan', 'Pengaruh Tukin', 'Aksi'])
    expect(a.isi.Status).toBe('Ditolak')
    expect(a.isi.Tanggal).toContain('5 Oktober 2026')

    muat('pegawai')
    const b = tabel(await mountPage(Role.PEGAWAI))
    expect(b.judul).toEqual(['Tanggal', 'Status', 'Jenis', 'Alasan', 'Aksi'])
    expect(b.isi.Status).toBe('Ditolak')
  })

  it('desktop: urutan kolom tidak berubah', async () => {
    muat('admin')
    const a = tabel(await mountPage(Role.SUPER_ADMIN))
    expect(a.judul).toEqual(['Pegawai', 'Tanggal', 'Jenis', 'Alasan', 'Pengaruh Tukin', 'Status', 'Aksi'])
    expect(a.isi.Status).toBe('Ditolak')
  })
})
