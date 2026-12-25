/**
 * CR-198 (V5, izin #26.5) — Master Data generik mengikuti pola halaman Akun CR-197: kartu kaca + CTA primary, menu kiri
 * per grup (K2), cari satu baris dengan filter (U6), kolom tetap main (K6, tanpa kode tambahan di bawah nama), state +
 * tombol (K8), toast (K4), Hapus = ConfirmDialog merah keep-open + fokus kembali, paginasi tetap saat muat ulang (U7).
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

vi.mock('../services/master.service', () => ({
  masterService: { meta: vi.fn(), list: vi.fn(), options: vi.fn(), remove: vi.fn(), reorder: vi.fn(), setStatus: vi.fn() },
}))

import { selectRowAction } from '@/shared/components/__tests__/rowActionsMenu.helpers'
import { UiPagination, UiSelect, useToast } from '@/shared/ui'

import MasterFormDialog from '../components/MasterFormDialog.vue'
import { masterService } from '../services/master.service'
import type { MasterListResponse, MasterMeta, MasterRow } from '../types'
import MasterDataView from '../views/MasterDataView.vue'

function metaOf(key: string, label: string, extra: Partial<MasterMeta> = {}): MasterMeta {
  return {
    key,
    label,
    primary_key: 'kode',
    id_max_length: 10,
    id_digits: null,
    auto_increment: false,
    name_field: 'nama',
    name_label: 'Nama',
    name_max_length: 100,
    has_order: false,
    has_status: true,
    parent: null,
    fields: [],
    ...extra,
  }
}

const metas: MasterMeta[] = [
  metaOf('agama', 'Agama', { has_order: true }),
  metaOf('provinsi', 'Provinsi'),
  metaOf('kabupaten-kota', 'Kabupaten/Kota', { parent: { field: 'id_provinsi', entity: 'provinsi' } }),
  metaOf('kelas-jabatan', 'Kelas Jabatan', { primary_key: 'kelas_jabatan', name_field: 'kelas_jabatan', name_label: 'Kelas Jabatan', code_as_name: true }),
  metaOf('faq-topic', 'Topik FAQ'),
  metaOf('jenis-libur', 'Jenis Libur'),
]

const baris = (kode: string, nama: string, status: MasterRow['status'] = '1', order?: number): MasterRow => ({ kode, nama, status, ...(order ? { order } : {}) })
const hasil = (items: MasterRow[], total = items.length): MasterListResponse => ({ items, total, page: 1, per_page: 20 })
function apiError(message: string, extra: Partial<{ status: number | null; isNetworkError: boolean }> = {}) {
  return { status: 500, message, errors: null, isNetworkError: false, original: {}, ...extra }
}

async function mountMaster(entity: string) {
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/master/:entity?', name: 'master-data', component: MasterDataView }] })
  await router.push(`/master/${entity}`)
  await router.isReady()
  const wrapper = mount(MasterDataView, { global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  return wrapper
}

const toasts = (): Array<[string, string]> => useToast().items.value.map((t) => [t.type, t.message])
const dialogText = (): string | null => {
  const d = document.body.querySelector('[role="alertdialog"]')
  return d ? (d.textContent ?? '').replace(/\s+/g, ' ').trim() : null
}

beforeEach(() => {
  vi.mocked(masterService.meta).mockResolvedValue(metas)
  vi.mocked(masterService.list).mockResolvedValue(hasil([baris('1', 'Satu', '1', 1), baris('2', 'Dua', '2', 2), baris('3', 'Tiga', '10', 3)]))
  vi.mocked(masterService.options).mockResolvedValue([])
})

afterEach(() => {
  document.body.innerHTML = ''
  useToast().clear()
})
// Hook after berjalan terbalik (stack): pembersihan body didaftarkan dulu agar jalan SETELAH auto-unmount.
enableAutoUnmount(afterEach)

describe('MasterDataView — master aktif di menu (CR-388 U-48)', () => {
  it('lebar jendela berubah: panel menu digulir lagi sampai master aktif terlihat; perubahan tinggi saja tidak', async () => {
    vi.mocked(masterService.meta).mockResolvedValue(metas)
    vi.mocked(masterService.list).mockResolvedValue(hasil([]))
    const lebar = window.innerWidth
    const kotak = (top: number, bottom: number) => ({ top, bottom, left: 0, right: 100, width: 100, height: bottom - top, x: 0, y: top, toJSON: () => ({}) }) as DOMRect
    const mata = vi.spyOn(HTMLElement.prototype, 'getBoundingClientRect').mockImplementation(function (this: HTMLElement) {
      return this.dataset.testid === 'master-nav-jenis-libur' ? kotak(900, 940) : kotak(0, 400)
    })
    try {
      const w = await mountMaster('jenis-libur')
      await flushPromises()
      const nav = w.get('[data-testid="master-nav-jenis-libur"]').element.closest('nav') as HTMLElement
      nav.scrollTop = 0
      window.dispatchEvent(new Event('resize'))
      await flushPromises()
      expect(nav.scrollTop).toBe(0)
      window.innerWidth = lebar - 300
      window.dispatchEvent(new Event('resize'))
      await flushPromises()
      expect(nav.scrollTop).toBe(860)
    } finally {
      window.innerWidth = lebar
      mata.mockRestore()
    }
  })

  it('tanpa master di alamat: yang terbuka adalah item pertama di menu, bukan yang pertama dari server', async () => {
    vi.mocked(masterService.meta).mockResolvedValue([...metas].reverse())
    vi.mocked(masterService.list).mockResolvedValue(hasil([]))
    const w = await mountMaster('')
    await flushPromises()
    const pertama = w.findAll('[data-testid^="master-nav-"]').find((b) => b.element.tagName === 'BUTTON')!
    expect(pertama.attributes('aria-current')).toBe('page')
  })
})

describe('MasterDataView V5 — tata letak', () => {
  it('kartu kaca: h1 "Master Data" + subjudul main + CTA primary "Tambah <label>"', async () => {
    const w = await mountMaster('agama')
    const kartu = w.get('[data-glass]')
    expect(kartu.get('h1').text()).toBe('Master Data')
    expect(kartu.text()).toContain('Referensi yang dipakai sebagai pilihan isian di seluruh modul. Hanya Super Admin.')
    const tambah = kartu.get('[data-testid="master-add"]')
    expect(tambah.text()).toContain('Tambah Agama')
    expect(tambah.classes()).toContain('bg-brand-primary')
  })

  it('K2: menu kiri dikelompokkan per grup (urutan peta) + "Lainnya"; aria-current di master aktif', async () => {
    const w = await mountMaster('provinsi')
    const grup = w.findAll('[data-testid="master-nav"] [role="group"]')
    expect(grup.map((g) => [g.get('p').text(), g.findAll('button').map((b) => b.attributes('data-testid'))])).toEqual([
      ['Jabatan, Unit & Satker', ['master-nav-kelas-jabatan']],
      ['Data Umum & Wilayah', ['master-nav-agama', 'master-nav-provinsi', 'master-nav-kabupaten-kota']],
      ['Kelola FAQ', ['master-nav-faq-topic']],
      ['Lainnya', ['master-nav-jenis-libur']],
    ])
    for (const g of grup) expect(g.attributes('aria-labelledby')).toBe(g.get('p').attributes('id'))
    expect(w.get('[data-testid="master-nav-provinsi"]').attributes('aria-current')).toBe('page')
  })

  it('U6: UiSearchInput satu baris dengan filter berlabel (testid tetap)', async () => {
    const w = await mountMaster('kabupaten-kota')
    const bar = w.get('[data-testid="master-filter-bar"]')
    expect(bar.find('input[data-testid="master-search"]').exists()).toBe(true)
    expect(bar.findAllComponents(UiSelect).map((s: { props: (k: string) => unknown }) => s.props('label'))).toEqual(['Provinsi', 'Status'])
    expect(bar.classes()).toEqual(expect.arrayContaining(['flex', 'flex-wrap', 'items-end']))
  })

  it('K6 (opsi a): kolom tetap main — Kode terpisah, tanpa kode redup tambahan di bawah nama; Aksi sticky', async () => {
    const w = await mountMaster('agama')
    expect(w.findAll('thead th').map((th) => th.text())).toEqual(['Urutan', 'Kode', 'Nama', 'Status', 'Aksi'])
    const sel = w.get('[data-testid="master-row-1"]').findAll('td')
    expect(sel.map((td) => td.text()).slice(0, 4)).toEqual(['1', '1', 'Satu', 'Aktif'])
    expect(sel[2]!.findAll('*')).toHaveLength(0)
    expect(w.get('[data-testid="master-col-actions"]').classes()).toEqual(expect.arrayContaining(['sticky', 'right-0']))
  })
})

describe('MasterDataView V5 — state (K8) dan paginasi (U7)', () => {
  it('memuat: skeleton menggantikan tabel; filter + cari tetap terlihat', async () => {
    vi.mocked(masterService.list).mockReturnValue(new Promise(() => {}))
    const w = await mountMaster('agama')
    expect(w.find('[data-testid="master-loading"] [aria-busy="true"]').exists()).toBe(true)
    expect(w.find('table').exists()).toBe(false)
    expect(w.find('input[data-testid="master-search"]').exists()).toBe(true)
  })

  it('belum ada data: no-data + "Tambah <label>" membuka form tambah', async () => {
    vi.mocked(masterService.list).mockResolvedValue(hasil([]))
    const w = await mountMaster('agama')
    expect(w.get('[data-testid="master-empty"] [data-ui="state-message"]').attributes('data-state')).toBe('no-data')
    await w.get('[data-testid="master-empty-add"]').trigger('click')
    expect(w.getComponent(MasterFormDialog).props()).toMatchObject({ open: true, row: null })
  })

  it('tidak ditemukan: no-result + "Reset Filter" memuat TEPAT sekali tanpa state no-data di antaranya', async () => {
    vi.useFakeTimers()
    try {
      const w = await mountMaster('agama')
      vi.mocked(masterService.list).mockResolvedValue(hasil([]))
      w.findAllComponents(UiSelect).find((s) => s.props('label') === 'Status')!.vm.$emit('update:modelValue', '2')
      await w.get('input[data-testid="master-search"]').setValue('zzz')
      await vi.advanceTimersByTimeAsync(300)
      await flushPromises()
      const pesan = w.get('[data-testid="master-empty"] [data-ui="state-message"]')
      expect(pesan.attributes('data-state')).toBe('no-result')
      expect(pesan.text()).toContain('Belum ada data yang cocok.')

      let selesai: (v: MasterListResponse) => void = () => {}
      vi.mocked(masterService.list).mockReturnValue(new Promise((r) => (selesai = r)))
      const sebelum = vi.mocked(masterService.list).mock.calls.length
      await w.get('[data-testid="master-reset-filter"]').trigger('click')
      expect(w.find('[data-state="no-data"]').exists()).toBe(false)
      expect(w.find('[data-testid="master-loading"]').exists()).toBe(true)
      await vi.advanceTimersByTimeAsync(400)
      await flushPromises()
      expect(w.find('[data-state="no-data"]').exists()).toBe(false)
      expect(masterService.list).toHaveBeenCalledTimes(sebelum + 1)
      expect(vi.mocked(masterService.list).mock.lastCall?.[1]).toMatchObject({ search: '', status: '', page: 1, filters: {} })
      selesai(hasil([baris('1', 'Satu')]))
      await flushPromises()
      await vi.advanceTimersByTimeAsync(400)
      expect(masterService.list).toHaveBeenCalledTimes(sebelum + 1)
      expect(w.findAll('tbody tr')).toHaveLength(1)
    } finally {
      vi.useRealTimers()
    }
  })

  it('R1 P2: Reset Filter tetap memuat daftar walau opsi filter induk gagal dimuat (tidak tertahan di skeleton)', async () => {
    vi.useFakeTimers()
    try {
      const w = await mountMaster('kabupaten-kota')
      vi.mocked(masterService.list).mockResolvedValue(hasil([]))
      await w.get('input[data-testid="master-search"]').setValue('zzz')
      await vi.advanceTimersByTimeAsync(300)
      await flushPromises()
      expect(w.find('[data-testid="master-reset-filter"]').exists()).toBe(true)

      vi.mocked(masterService.options).mockRejectedValue(new Error('opsi gagal'))
      vi.mocked(masterService.list).mockResolvedValue(hasil([baris('1', 'Satu')]))
      const sebelum = vi.mocked(masterService.list).mock.calls.length
      await w.get('[data-testid="master-reset-filter"]').trigger('click')
      await vi.advanceTimersByTimeAsync(400)
      await flushPromises()
      expect(masterService.list).toHaveBeenCalledTimes(sebelum + 1)
      expect(w.find('[data-testid="master-loading"]').exists()).toBe(false)
      expect(w.findAll('tbody tr')).toHaveLength(1)
    } finally {
      vi.useRealTimers()
    }
  })

  it('galat muat: error + "Coba lagi" memuat ulang; tanpa respons → offline', async () => {
    vi.mocked(masterService.list).mockRejectedValueOnce(apiError('Terjadi kesalahan server.'))
    const w = await mountMaster('agama')
    const pesan = w.get('[data-testid="master-error"] [data-ui="state-message"]')
    expect(pesan.attributes('data-state')).toBe('error')
    expect(pesan.text()).toContain('Terjadi kesalahan server.')
    await w.get('[data-testid="master-retry"]').trigger('click')
    await flushPromises()
    expect(w.findAll('tbody tr')).toHaveLength(3)

    vi.mocked(masterService.list).mockRejectedValueOnce(apiError('Network Error', { status: null, isNetworkError: true }))
    w.unmount()
    const w2 = await mountMaster('agama')
    expect(w2.get('[data-testid="master-error"] [data-ui="state-message"]').attributes('data-state')).toBe('offline')
  })

  it('U7: paginasi tetap tampil saat memuat ulang dengan tombol nonaktif', async () => {
    vi.mocked(masterService.list).mockResolvedValue(hasil([baris('1', 'Satu')], 45))
    const w = await mountMaster('agama')
    expect(w.getComponent(UiPagination).props()).toMatchObject({ total: 45, disabled: false })
    vi.mocked(masterService.list).mockReturnValue(new Promise(() => {}))
    w.findAllComponents(UiSelect).find((s) => s.props('label') === 'Status')!.vm.$emit('update:modelValue', '1')
    await flushPromises()
    expect(w.find('[data-testid="master-loading"]').exists()).toBe(true)
    const pag = w.getComponent(UiPagination)
    expect(pag.props('disabled')).toBe(true)
    // R1 P1: aria-disabled selama memuat (bukan disabled) supaya fokus tidak lepas ke body.
    expect(pag.findAll('nav button').every((b) => b.attributes('aria-disabled') === 'true')).toBe(true)
    // Klik tombol halaman selama memuat: diabaikan dan fokus tetap di tombol itu.
    const berikut = pag.get('button[aria-label="Halaman berikutnya"]')
    ;(berikut.element as HTMLButtonElement).focus()
    const sebelum = vi.mocked(masterService.list).mock.calls.length
    await berikut.trigger('click')
    await flushPromises()
    expect(masterService.list).toHaveBeenCalledTimes(sebelum)
    expect(document.activeElement).toBe(berikut.element)
  })
})

describe('MasterDataView V5 — toast (K4) dan Hapus keep-open', () => {
  it('Nonaktifkan / Aktifkan / Pulihkan → toast teks main; galat → toast error pesan backend', async () => {
    const w = await mountMaster('agama')
    vi.mocked(masterService.setStatus).mockResolvedValue(baris('1', 'Satu', '2'))
    await selectRowAction(w, 'master-actions-1', 'deactivate')
    await flushPromises()
    expect(toasts()).toEqual([['success', '"Satu" dinonaktifkan dan tidak lagi muncul di pilihan isian.']])
    expect(dialogText()).toBeNull()

    useToast().clear()
    vi.mocked(masterService.setStatus).mockResolvedValue(baris('2', 'Dua', '1'))
    await selectRowAction(w, 'master-actions-2', 'activate')
    await flushPromises()
    expect(toasts()).toEqual([['success', '"Dua" diaktifkan dan kembali muncul di pilihan isian.']])

    useToast().clear()
    vi.mocked(masterService.setStatus).mockResolvedValue(baris('3', 'Tiga', '1'))
    await selectRowAction(w, 'master-actions-3', 'restore')
    await flushPromises()
    expect(toasts()).toEqual([['success', '"Tiga" dipulihkan dan kembali aktif.']])

    useToast().clear()
    vi.mocked(masterService.setStatus).mockRejectedValueOnce(apiError('Agama masih dipakai data lain.', { status: 409 }))
    // Baris 2 sudah Aktif (langkah kedua), jadi galat diuji lewat Nonaktifkan.
    await selectRowAction(w, 'master-actions-2', 'deactivate')
    await flushPromises()
    expect(toasts()).toEqual([['error', 'Agama masih dipakai data lain.']])
    expect(w.find('[data-testid="master-error"]').exists()).toBe(false)
  })

  it('Naikkan urutan: tanpa toast sukses (main tidak punya teksnya); galat → toast error "Gagal mengubah urutan."', async () => {
    const w = await mountMaster('agama')
    vi.mocked(masterService.reorder).mockResolvedValue(baris('2', 'Dua'))
    await selectRowAction(w, 'master-actions-2', 'up')
    await flushPromises()
    expect(toasts()).toEqual([])
    vi.mocked(masterService.reorder).mockRejectedValueOnce(new Error('jaringan'))
    await selectRowAction(w, 'master-actions-2', 'up')
    await flushPromises()
    expect(toasts()).toEqual([['error', 'Gagal mengubah urutan.']])
  })

  it('Hapus: dialog merah tetap terbuka "Memproses..." (fokus di dalam dialog), lalu toast + fokus ke judul bila baris hilang', async () => {
    const w = await mountMaster('agama')
    let selesai: (v: unknown) => void = () => {}
    vi.mocked(masterService.remove).mockReturnValue(new Promise((r) => (selesai = r)) as never)
    await selectRowAction(w, 'master-actions-1', 'delete')
    expect(document.body.querySelector('[role="alertdialog"]')?.getAttribute('data-tone')).toBe('destructive')
    ;[...document.body.querySelectorAll<HTMLButtonElement>('[role="alertdialog"] button')].at(-1)!.click()
    await flushPromises()
    const tombol = [...document.body.querySelectorAll<HTMLButtonElement>('[role="alertdialog"] button')]
    expect(tombol.map((b) => b.textContent?.trim())).toEqual(['Batal', 'Memproses...'])
    expect(tombol[1]!.getAttribute('aria-disabled')).toBe('true')
    tombol[1]!.focus()
    expect(document.body.querySelector('[role="alertdialog"]')!.contains(document.activeElement)).toBe(true)

    vi.mocked(masterService.list).mockResolvedValue(hasil([baris('2', 'Dua', '2', 2)]))
    selesai({ deleted: true })
    await flushPromises()
    await new Promise((r) => setTimeout(r, 0))
    expect(dialogText()).toBeNull()
    expect(toasts()[0]).toEqual(['success', '"Satu" dihapus. Data yang sudah memakainya tetap utuh; bisa dipulihkan lewat filter status Dihapus.'])
    expect(document.activeElement).toBe(w.get('h1').element)
  })

  it('Hapus gagal → toast error pesan backend; fokus kembali ke ⋮ baris yang masih ada', async () => {
    const w = await mountMaster('agama')
    vi.mocked(masterService.remove).mockRejectedValueOnce(apiError('Agama masih dipakai pegawai.', { status: 409 }))
    await selectRowAction(w, 'master-actions-1', 'delete')
    ;[...document.body.querySelectorAll<HTMLButtonElement>('[role="alertdialog"] button')].at(-1)!.click()
    await flushPromises()
    await new Promise((r) => setTimeout(r, 0))
    expect(toasts()).toEqual([['error', 'Agama masih dipakai pegawai.']])
    expect(document.activeElement?.getAttribute('data-testid')).toBe('master-actions-1')
  })

  it('simpan dari dialog → toast teks main (tambah / ubah)', async () => {
    const w = await mountMaster('agama')
    await w.get('[data-testid="master-add"]').trigger('click')
    w.getComponent(MasterFormDialog).vm.$emit('saved', baris('9', 'Baru'))
    await flushPromises()
    expect(toasts()).toEqual([['success', 'Agama "Baru" ditambahkan.']])
  })
})

describe('MasterDataView V5 — U10 fokus sesudah tombol State Message (Horii 01-12)', () => {
  it('Reset Filter → fokus ke kotak cari', async () => {
    const w = await mountMaster('agama')
    vi.mocked(masterService.list).mockResolvedValue(hasil([]))
    w.findAllComponents(UiSelect).find((s) => s.props('label') === 'Status')!.vm.$emit('update:modelValue', '2')
    await flushPromises()
    vi.mocked(masterService.list).mockResolvedValue(hasil([baris('1', 'Satu')]))
    await w.get('[data-testid="master-reset-filter"]').trigger('click')
    await flushPromises()
    expect(document.activeElement).toBe(w.get('input[data-testid="master-search"]').element)
  })

  it('Coba lagi → fokus ke judul halaman (h1)', async () => {
    vi.mocked(masterService.list).mockRejectedValueOnce(apiError('Terjadi kesalahan server.'))
    const w = await mountMaster('agama')
    await w.get('[data-testid="master-retry"]').trigger('click')
    await flushPromises()
    expect(document.activeElement).toBe(w.get('h1').element)
  })

  it('Tambah dari state kosong → dialog form; saat dialog ditutup fokus kembali ke CTA kartu', async () => {
    vi.mocked(masterService.list).mockResolvedValue(hasil([]))
    const w = await mountMaster('agama')
    await w.get('[data-testid="master-empty-add"]').trigger('click')
    await flushPromises()
    expect(w.getComponent(MasterFormDialog).props('open')).toBe(true)
    w.getComponent(MasterFormDialog).vm.$emit('update:open', false)
    await flushPromises()
    await new Promise((r) => setTimeout(r, 0))
    expect(document.activeElement).toBe(w.get('[data-testid="master-add"]').element)
  })
})
