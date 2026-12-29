/**
 * Halaman Master Data — keterangan dialog hapus (DBV-002 U3, CR-003). Penyaringan rantai status untuk tampilan
 * pegawai hanya ada di FAQ, jadi kalimat "ikut tersembunyi" hanya untuk master FAQ yang punya turunan; master lain
 * berinduk (mis. wilayah) memakai kalimat netral, master tanpa turunan tanpa kalimat tambahan.
 * CR-015: semua aksi baris (edit, nonaktifkan/aktifkan, naik/turun urutan, pulihkan, hapus) lewat menu ⋮
 * (RowActionsMenu, testid `master-actions-<id>`); kolom Status hanya badge.
 */
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

vi.mock('../services/master.service', () => ({
  masterService: { meta: vi.fn(), list: vi.fn(), options: vi.fn(), remove: vi.fn(), reorder: vi.fn(), setStatus: vi.fn() },
}))

import { rowMenuActions, selectRowAction } from '@/shared/components/__tests__/rowActionsMenu.helpers'
import { useToast } from '@/shared/ui'

import { masterService } from '../services/master.service'
import type { MasterMeta, MasterRow } from '../types'
import MasterDataView from '../views/MasterDataView.vue'

function metaOf(key: string, label: string, parent: MasterMeta['parent'] = null): MasterMeta {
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
    parent,
    fields: [],
  }
}

const metas: MasterMeta[] = [
  metaOf('provinsi', 'Provinsi'),
  metaOf('kabupaten-kota', 'Kabupaten/Kota', { field: 'id_provinsi', entity: 'provinsi' }),
  metaOf('faq-topic', 'Topik FAQ'),
  metaOf('faq-sub-topic', 'Sub Topik FAQ', { field: 'id_faq_topic', entity: 'faq-topic' }),
  metaOf('faq-article', 'Artikel FAQ', { field: 'id_faq_sub_topic', entity: 'faq-sub-topic' }),
]

const BASE =
  'Data tidak dihapus permanen: statusnya menjadi Dihapus sehingga hilang dari daftar dan pilihan isian, sementara data pegawai/riwayat yang sudah memakainya tetap utuh. Bisa dipulihkan lewat filter status Dihapus.'

/** Mount halaman master `entity` (data dari mock masterService yang sedang aktif). */
async function mountMaster(entity: string) {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/master/:entity?', name: 'master-data', component: MasterDataView }],
  })
  await router.push(`/master/${entity}`)
  await router.isReady()
  const wrapper = mount(MasterDataView, { global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  return wrapper
}

/** Key aksi yang tampil di menu ⋮ baris `id` (menu dibuka lalu ditutup lagi). */
async function actionKeys(wrapper: VueWrapper, id: string): Promise<string[]> {
  return (await rowMenuActions(wrapper, `master-actions-${id}`)).map((a) => a.key)
}

/** Buka halaman master `entity`, pilih Hapus di menu ⋮ baris pertama, kembalikan isi keterangan dialog konfirmasi. */
async function deleteDescriptionFor(entity: string): Promise<string> {
  const wrapper = await mountMaster(entity)

  await selectRowAction(wrapper, 'master-actions-1', 'delete')
  const dialog = document.body.querySelector('[role="alertdialog"]')
  if (!dialog) throw new Error('dialog konfirmasi hapus tidak tampil')
  const text = (dialog.textContent ?? '').replace(/\s+/g, ' ')
  wrapper.unmount()
  return text
}

beforeEach(() => {
  vi.mocked(masterService.meta).mockResolvedValue(metas)
  vi.mocked(masterService.list).mockResolvedValue({
    items: [{ kode: '1', nama: 'Contoh', status: '1' }],
    total: 1,
    page: 1,
    per_page: 20,
  })
  vi.mocked(masterService.options).mockResolvedValue([])
})

afterEach(() => {
  document.body.innerHTML = ''
  useToast().clear()
})

/** CR-198 (K4): hasil aksi = toast (dulu <p role="status"> inline). */
const pesanToast = (): string[] => useToast().items.value.map((t) => t.message)

describe('MasterDataView — keterangan hapus', () => {
  it.each([
    ['faq-topic', 'Sub Topik FAQ'],
    ['faq-sub-topic', 'Artikel FAQ'],
  ])('master FAQ berturunan (%s) → turunan ikut tersembunyi dari halaman FAQ pegawai', async (entity, children) => {
    const text = await deleteDescriptionFor(entity)

    expect(text).toContain(BASE)
    expect(text).toContain(
      `Status ${children} di bawahnya tidak ikut diubah, tetapi ikut tersembunyi dari halaman FAQ pegawai sampai entri ini dipulihkan.`,
    )
  })

  it('master non-FAQ berturunan (wilayah) → kalimat netral, tanpa klaim tersembunyi di halaman pegawai', async () => {
    const text = await deleteDescriptionFor('provinsi')

    expect(text).toContain(`${BASE} Status data turunan tidak ikut diubah.`)
    expect(text).not.toContain('tersembunyi')
    expect(text).not.toContain('FAQ')
  })

  it.each(['faq-article', 'kabupaten-kota'])('master tanpa turunan (%s) → hanya keterangan dasar', async (entity) => {
    const text = await deleteDescriptionFor(entity)

    expect(text).toContain(BASE)
    expect(text).not.toContain('turunan')
    expect(text).not.toContain('di bawahnya')
  })
})

describe('MasterDataView — mode urutan, lingkup urutan, filter field, rantai status (CR-009)', () => {
  const base = { ...metaOf('x', 'X'), has_order: true }
  const levelMeta: MasterMeta = {
    ...base,
    key: 'uji-level',
    label: 'Level Uji',
    order_mode: 'manual',
    order_max: 127,
    filters: ['kategori'],
    fields: [{ name: 'kategori', label: 'Kategori', type: 'select', required: true, options: [{ value: '1', label: 'CPNS' }, { value: '2', label: 'PNS' }], hint: null }],
  }
  const diklatMeta: MasterMeta = {
    ...base,
    key: 'uji-diklat',
    label: 'Diklat Uji',
    order_mode: 'shift',
    order_scope: ['jenis'],
    filters: ['jenis', 'aktif_sertifikasi'],
    fields: [
      { name: 'jenis', label: 'Jenis Diklat', type: 'select', required: true, options: [{ value: '1', label: 'Struktural' }, { value: '2', label: 'Teknis' }], hint: null },
      { name: 'aktif_sertifikasi', label: 'Sertifikasi', type: 'boolean', required: false, options: null, hint: null },
    ],
  }
  const bidangMeta: MasterMeta = { ...base, key: 'uji-bidang', label: 'Bidang Uji' }
  const jurusanMeta: MasterMeta = { ...base, key: 'uji-jurusan', label: 'Jurusan Uji', parent: { field: 'id_bidang', entity: 'uji-bidang' }, status_chain: true }
  const peminatanMeta: MasterMeta = { ...base, key: 'uji-peminatan', label: 'Peminatan Uji', parent: { field: 'id_jurusan', entity: 'uji-jurusan' }, status_chain: true }
  // order_scope tanpa filter lingkup (backend menolak konfigurasi ini; FE tetap tidak boleh menampilkan panah).
  const diklatCampurMeta: MasterMeta = { ...diklatMeta, key: 'uji-diklat-campur', label: 'Diklat Campur', filters: [] }
  const kantorMeta: MasterMeta = {
    ...base,
    key: 'uji-kantor',
    label: 'Kantor Uji',
    filters: ['id_provinsi'],
    fields: [{ name: 'id_provinsi', label: 'Provinsi', type: 'ref', required: false, options: null, hint: null, entity: 'provinsi' }],
  }

  async function mountView(
    entity: string,
    items: MasterRow[] = [
      { kode: '1', nama: 'Pertama', order: 1, status: '1' },
      { kode: '2', nama: 'Kedua', order: 2, status: '1' },
    ],
  ) {
    vi.mocked(masterService.meta).mockResolvedValue([levelMeta, diklatMeta, bidangMeta, jurusanMeta, peminatanMeta, diklatCampurMeta, kantorMeta])
    vi.mocked(masterService.list).mockResolvedValue({ items, total: items.length, page: 1, per_page: 20 })
    return mountMaster(entity)
  }

  it('mode manual: menu ⋮ tanpa Naikkan/Turunkan urutan, keterangan menyuruh ubah lewat Edit', async () => {
    const wrapper = await mountView('uji-level')

    for (const id of ['1', '2']) {
      const keys = await actionKeys(wrapper, id)
      expect(keys).toContain('edit')
      expect(keys).not.toContain('up')
      expect(keys).not.toContain('down')
    }
    expect(wrapper.get('[data-testid="master-reorder-hint"]').text()).toBe(
      'Urutan Level Uji adalah nilai tetap (mis. level): ubah lewat Edit; entri lain tidak bergeser.',
    )
    wrapper.unmount()
  })

  it('order_scope: naik/turun di menu ⋮ hanya saat satu jenis dipilih dan filter lain kosong; filter terkirim ke daftar', async () => {
    const wrapper = await mountView('uji-diklat')

    expect(await actionKeys(wrapper, '1')).not.toContain('down')
    expect(await actionKeys(wrapper, '1')).not.toContain('up')
    expect(wrapper.get('[data-testid="master-reorder-hint"]').text()).toBe(
      'Pilih Jenis Diklat dan kosongkan filter Sertifikasi untuk mengubah urutan (urutan berlaku per Jenis Diklat).',
    )

    await wrapper.get('[data-testid="master-filter-jenis"] select').setValue('2')
    await flushPromises()
    expect(masterService.list).toHaveBeenLastCalledWith('uji-diklat', expect.objectContaining({ filters: { jenis: '2' }, page: 1 }))
    expect(wrapper.find('[data-testid="master-reorder-hint"]').exists()).toBe(false)

    // Baris pertama tidak bisa naik, baris terakhir tidak bisa turun (item tampil tetapi nonaktif).
    const first = await rowMenuActions(wrapper, 'master-actions-1')
    expect(first.filter((a) => a.key === 'up' || a.key === 'down')).toEqual([
      { key: 'up', label: 'Naikkan urutan', disabled: true, danger: false },
      { key: 'down', label: 'Turunkan urutan', disabled: false, danger: false },
    ])
    const last = await rowMenuActions(wrapper, 'master-actions-2')
    expect(last.filter((a) => a.key === 'up' || a.key === 'down').map((a) => [a.key, a.disabled])).toEqual([
      ['up', false],
      ['down', true],
    ])

    await selectRowAction(wrapper, 'master-actions-1', 'up')
    expect(masterService.reorder).not.toHaveBeenCalled()

    vi.mocked(masterService.reorder).mockResolvedValue({ kode: '1', order: 2 })
    await selectRowAction(wrapper, 'master-actions-1', 'down')
    expect(masterService.reorder).toHaveBeenCalledWith('uji-diklat', '1', 2)
    expect(masterService.reorder).toHaveBeenCalledTimes(1)

    // Filter di luar lingkup urutan membuat daftar tidak utuh → panah disembunyikan lagi.
    await wrapper.get('[data-testid="master-filter-aktif_sertifikasi"] select').setValue('1')
    await flushPromises()
    expect(masterService.list).toHaveBeenLastCalledWith('uji-diklat', expect.objectContaining({ filters: { jenis: '2', aktif_sertifikasi: '1' } }))
    expect(await actionKeys(wrapper, '1')).not.toContain('down')
    expect(await actionKeys(wrapper, '1')).not.toContain('up')
    expect(
      Array.from(wrapper.get<HTMLSelectElement>('[data-testid="master-filter-aktif_sertifikasi"] select').element.options).map((o) => o.textContent),
    ).toEqual(['Semua Sertifikasi', 'Ya', 'Tidak'])
    wrapper.unmount()
  })

  it('order_scope yang tidak ada di filter: daftar mencampur lingkup → panah tidak pernah tampil', async () => {
    // Daftar gabungan dua jenis: posisi baris (B1 = baris ke-3) ≠ posisi di jenisnya (1).
    const wrapper = await mountView('uji-diklat-campur', [
      { kode: '1', nama: 'A1', jenis: '1', order: 1, status: '1' },
      { kode: '2', nama: 'A2', jenis: '1', order: 2, status: '1' },
      { kode: '3', nama: 'B1', jenis: '2', order: 1, status: '1' },
    ])

    expect(wrapper.find('[data-testid="master-row-3"]').exists()).toBe(true)
    for (const id of ['1', '2', '3']) {
      const keys = await actionKeys(wrapper, id)
      expect(keys).toContain('edit')
      expect(keys).not.toContain('up')
      expect(keys).not.toContain('down')
    }
    expect(wrapper.get('[data-testid="master-reorder-hint"]').text()).toBe(
      'Urutan berlaku per Jenis Diklat dan daftar ini tidak bisa disaring per lingkup itu: ubah urutan lewat Edit.',
    )
    expect(masterService.reorder).not.toHaveBeenCalled()
    wrapper.unmount()
  })

  it('filter field ref: pilihan dimuat dari {entity}/options dan nilai terpilih terkirim ke daftar', async () => {
    vi.mocked(masterService.options).mockImplementation(async (entity) =>
      entity === 'provinsi'
        ? [
            { id: '31', nama: 'DKI Jakarta', parent: null },
            { id: '32', nama: 'Jawa Barat', parent: null },
          ]
        : [],
    )
    const wrapper = await mountView('uji-kantor')

    expect(masterService.options).toHaveBeenCalledWith('provinsi')
    const select = wrapper.get<HTMLSelectElement>('[data-testid="master-filter-id_provinsi"] select')
    expect(Array.from(select.element.options).map((o) => [o.value, o.textContent])).toEqual([
      ['', 'Semua Provinsi'],
      ['31', 'DKI Jakarta'],
      ['32', 'Jawa Barat'],
    ])

    await select.setValue('32')
    await flushPromises()
    expect(masterService.list).toHaveBeenLastCalledWith('uji-kantor', expect.objectContaining({ filters: { id_provinsi: '32' }, page: 1 }))
    wrapper.unmount()
  })

  it('hapus induk dari master ber-status_chain: turunan (semua level) disebut ikut tersembunyi dari pilihan isian', async () => {
    const wrapper = await mountView('uji-bidang')
    await selectRowAction(wrapper, 'master-actions-1', 'delete')
    const text = (document.body.querySelector('[role="alertdialog"]')?.textContent ?? '').replace(/\s+/g, ' ')

    expect(text).toContain(
      `${BASE} Status Jurusan Uji, Peminatan Uji di bawahnya tidak ikut diubah, tetapi ikut tersembunyi dari pilihan isian sampai entri ini dipulihkan.`,
    )
    expect(text).not.toContain('FAQ')
    wrapper.unmount()
  })
})

describe('MasterDataView — menu aksi baris ⋮ per status (CR-015)', () => {
  const rows: MasterRow[] = [
    { kode: '1', nama: 'Aktif', status: '1' },
    { kode: '2', nama: 'Nonaktif', status: '2' },
    { kode: '3', nama: 'Terhapus', status: '10' },
  ]

  /** Master Provinsi (tanpa urutan): tiap baris mewakili satu status legacy 1 / 2 / 10. */
  async function mountStatuses() {
    vi.mocked(masterService.list).mockResolvedValue({ items: rows.map((r) => ({ ...r })), total: rows.length, page: 1, per_page: 20 })
    return mountMaster('provinsi')
  }

  it('isi menu mengikuti status: Aktif → Nonaktifkan, Tidak Aktif → Aktifkan, Dihapus → Pulihkan tanpa Hapus', async () => {
    const wrapper = await mountStatuses()

    expect(await rowMenuActions(wrapper, 'master-actions-1')).toEqual([
      { key: 'edit', label: 'Edit', disabled: false, danger: false },
      { key: 'deactivate', label: 'Nonaktifkan', disabled: false, danger: false },
      { key: 'delete', label: 'Hapus', disabled: false, danger: true },
    ])
    expect(await actionKeys(wrapper, '2')).toEqual(['edit', 'activate', 'delete'])
    expect(await actionKeys(wrapper, '3')).toEqual(['edit', 'restore'])
    wrapper.unmount()
  })

  it('kolom Status hanya badge (tanpa switch); satu tombol ⋮ per baris dengan label nama baris', async () => {
    const wrapper = await mountStatuses()

    for (const [id, status] of [['1', '1'], ['2', '2'], ['3', '10']]) {
      const row = wrapper.get(`[data-testid="master-row-${id}"]`)
      expect(row.find('[role="switch"]').exists()).toBe(false)
      expect(row.get('[data-status]').attributes('data-status')).toBe(status)
      expect(row.findAll('button').map((b) => b.attributes('data-testid'))).toEqual([`master-actions-${id}`])
    }
    expect(wrapper.get('[data-testid="master-actions-3"]').attributes('aria-label')).toBe('Aksi untuk Terhapus')
    wrapper.unmount()
  })

  it('Nonaktifkan / Aktifkan lewat menu memanggil setStatus dan memperbarui badge serta isi menu', async () => {
    const wrapper = await mountStatuses()
    vi.mocked(masterService.setStatus).mockResolvedValueOnce({ kode: '1', status: '2' }).mockResolvedValueOnce({ kode: '2', status: '1' })

    await selectRowAction(wrapper, 'master-actions-1', 'deactivate')
    expect(masterService.setStatus).toHaveBeenLastCalledWith('provinsi', '1', '2')
    expect(wrapper.get('[data-testid="master-row-1"] [data-status]').attributes('data-status')).toBe('2')
    expect(pesanToast()).toEqual(['"Aktif" dinonaktifkan dan tidak lagi muncul di pilihan isian.'])
    expect(await actionKeys(wrapper, '1')).toEqual(['edit', 'activate', 'delete'])

    await selectRowAction(wrapper, 'master-actions-2', 'activate')
    expect(masterService.setStatus).toHaveBeenLastCalledWith('provinsi', '2', '1')
    expect(wrapper.get('[data-testid="master-row-2"] [data-status]').attributes('data-status')).toBe('1')
    expect(masterService.setStatus).toHaveBeenCalledTimes(2)
    wrapper.unmount()
  })

  it('Pulihkan (hanya baris Dihapus) mengembalikan status Aktif lalu memuat ulang daftar', async () => {
    const wrapper = await mountStatuses()
    vi.mocked(masterService.setStatus).mockResolvedValue({ kode: '3', status: '1' })
    const loadsBefore = vi.mocked(masterService.list).mock.calls.length

    await selectRowAction(wrapper, 'master-actions-3', 'restore')

    expect(masterService.setStatus).toHaveBeenCalledWith('provinsi', '3', '1')
    expect(masterService.list).toHaveBeenCalledTimes(loadsBefore + 1)
    expect(pesanToast()).toEqual(['"Terhapus" dipulihkan dan kembali aktif.'])
    wrapper.unmount()
  })

  it('selama perubahan status berjalan, aksi status/pulihkan di semua baris nonaktif (cegah klik ganda)', async () => {
    const wrapper = await mountStatuses()
    let finish: (row: MasterRow) => void = () => {}
    vi.mocked(masterService.setStatus).mockReturnValueOnce(new Promise<MasterRow>((resolve) => (finish = resolve)))

    await selectRowAction(wrapper, 'master-actions-1', 'deactivate')
    const disabledOf = async (id: string) => Object.fromEntries((await rowMenuActions(wrapper, `master-actions-${id}`)).map((a) => [a.key, a.disabled]))
    expect(await disabledOf('2')).toEqual({ edit: false, activate: true, delete: false })
    expect(await disabledOf('3')).toEqual({ edit: false, restore: true })

    finish({ kode: '1', status: '2' })
    await flushPromises()
    expect(await disabledOf('2')).toEqual({ edit: false, activate: false, delete: false })
    wrapper.unmount()
  })
})

describe('MasterDataView — tata letak sempit & label daftar master (CR-038)', () => {
  /** Ukuran area gulir tabel (jsdom tidak menghitung tata letak). */
  function setScrollSize(el: HTMLElement, size: { scrollWidth: number; clientWidth: number; scrollLeft: number }): void {
    Object.defineProperty(el, 'scrollWidth', { configurable: true, value: size.scrollWidth })
    Object.defineProperty(el, 'clientWidth', { configurable: true, value: size.clientWidth })
    Object.defineProperty(el, 'scrollLeft', { configurable: true, writable: true, value: size.scrollLeft })
  }

  it('F-UI-2: header & sel Aksi menempel di kanan (sticky) berlatar sama dengan baris; header utuh "Aksi"', async () => {
    const wrapper = await mountMaster('kabupaten-kota')

    const header = wrapper.get('[data-testid="master-col-actions"]')
    expect(header.text()).toBe('Aksi')
    expect(header.classes()).toEqual(expect.arrayContaining(['sticky', 'right-0', 'bg-slate-50', 'whitespace-nowrap']))
    // INFO-6 (CR-040): selektor prefiks tombol baris tidak boleh mengenai header kolom.
    for (const el of wrapper.findAll('[data-testid^="master-actions-"]')) {
      expect(el.element.tagName).not.toBe('TH')
    }

    const cell = wrapper.get('[data-testid="master-actions-1"]').element.closest('td') as HTMLElement
    expect([...cell.classList]).toEqual(expect.arrayContaining(['sticky', 'right-0', 'bg-white', 'group-hover:bg-slate-50']))
    expect(cell.closest('tr')?.classList.contains('group')).toBe(true)
    wrapper.unmount()
  })

  it('F-UI-2: bayangan pemisah hanya selama masih ada kolom tergulir di bawah kolom Aksi', async () => {
    const wrapper = await mountMaster('kabupaten-kota')
    const scroller = wrapper.get('[data-testid="master-table-scroll"]')
    const header = () => wrapper.get('[data-testid="master-col-actions"]')
    const cell = () => wrapper.get('[data-testid="master-actions-1"]').element.closest('td') as HTMLElement
    expect(header().classes()).not.toContain('shadow-sticky-end')

    // Layar sempit: tabel 700px di area 390px, belum digeser → ada isi di bawah kolom Aksi.
    setScrollSize(scroller.element as HTMLElement, { scrollWidth: 700, clientWidth: 390, scrollLeft: 0 })
    await scroller.trigger('scroll')
    expect(header().classes()).toContain('shadow-sticky-end')
    expect(cell().classList.contains('shadow-sticky-end')).toBe(true)

    // Digeser sampai ujung kanan → tidak ada yang tertutup lagi.
    setScrollSize(scroller.element as HTMLElement, { scrollWidth: 700, clientWidth: 390, scrollLeft: 310 })
    await scroller.trigger('scroll')
    expect(header().classes()).not.toContain('shadow-sticky-end')

    // Layar lebar setelah resize jendela: tabel muat → tanpa bayangan.
    setScrollSize(scroller.element as HTMLElement, { scrollWidth: 900, clientWidth: 600, scrollLeft: 0 })
    window.dispatchEvent(new Event('resize'))
    await flushPromises()
    expect(header().classes()).toContain('shadow-sticky-end')
    setScrollSize(scroller.element as HTMLElement, { scrollWidth: 900, clientWidth: 900, scrollLeft: 0 })
    window.dispatchEvent(new Event('resize'))
    await flushPromises()
    expect(header().classes()).not.toContain('shadow-sticky-end')
    wrapper.unmount()
  })

  it('F-UI-1: label master panjang boleh turun baris di kolom kiri layar lebar (tidak dipotong)', async () => {
    vi.mocked(masterService.meta).mockResolvedValue([...metas, metaOf('kursem-instansi', 'Instansi Penyelenggara Kursus/Seminar')])
    const wrapper = await mountMaster('provinsi')

    const item = wrapper.get('[data-testid="master-nav-kursem-instansi"]')
    expect(item.text()).toBe('Instansi Penyelenggara Kursus/Seminar')
    expect(item.classes()).toEqual(expect.arrayContaining(['lg:whitespace-normal', 'lg:break-words']))
    expect(item.classes()).not.toContain('truncate')
    wrapper.unmount()
  })
})

describe('MasterDataView — panel gulir mandiri (CR-060)', () => {
  it('menu kiri dan area data masing-masing panel gulir sendiri yang menempel di bawah navbar', async () => {
    const wrapper = await mountMaster('kabupaten-kota')

    const nav = wrapper.get('[data-testid="master-nav"]')
    const data = wrapper.get('[data-testid="master-data-pane"]')
    expect(nav.classes()).toContain('pane-fill')
    // CR-198: kolom data di dalam grid kartu kaca (baris grid minmax(0,1fr)) — flex kolom yang boleh menyusut.
    expect(data.classes()).toEqual(expect.arrayContaining(['flex', 'flex-col', 'min-h-0']))
    // Dua panel terpisah: menu bukan di dalam area data, sehingga menggulir salah satunya tidak menggulir yang lain.
    expect(data.find('[data-testid="master-nav"]').exists()).toBe(false)
    expect(nav.find('[data-testid="master-data-pane"]').exists()).toBe(false)
    // Tombol menu tetap ada dengan testid lama.
    expect(nav.find('[data-testid="master-nav-kabupaten-kota"]').exists()).toBe(true)
    wrapper.unmount()
  })
})

describe('MasterDataView — baris filter sejajar (CR-060 regresi tata letak)', () => {
  it('filter UiSelect selebar w-52 dari sm (sejajar di samping pencarian, U6); penuh hanya di layar sempit', async () => {
    const wrapper = await mountMaster('kabupaten-kota')
    const status = wrapper.get('[data-testid="master-filter-status"]')

    expect(status.classes()).toEqual(expect.arrayContaining(['sm:w-52', 'w-full']))
    for (const filter of wrapper.findAll('[data-testid^="master-filter-level-"], [data-testid="master-filter-status"]')) {
      expect(filter.classes(), filter.attributes('data-testid')).toContain('sm:w-52')
    }
    // Kotak cari tetap fleksibel di baris yang sama (wadah UiSearchInput membawa kelas flex-1).
    expect(wrapper.get('input[data-testid="master-search"]').element.closest('.flex-1')).not.toBeNull()
    wrapper.unmount()
  })
})

describe('MasterDataView — bagian atas tetap, hanya isi tabel menggulir (CR-060)', () => {
  it('halaman setinggi sisa viewport tanpa gulir window; judul/aksi/filter/paginasi di luar area gulir tabel', async () => {
    const wrapper = await mountMaster('kabupaten-kota')
    const page = wrapper.get('[data-testid="master-page"]')
    const scroller = wrapper.get('[data-testid="master-table-scroll"]')

    // Halaman mengisi sisa viewport (lg) dan tidak menggulir sendiri.
    expect(page.classes()).toEqual(expect.arrayContaining(['page-fill', 'flex', 'flex-col']))
    // Hanya kartu tabel yang menggulir (table-fill), dan tabel ada DI DALAM kontainer gulir itu.
    expect(scroller.classes()).toEqual(expect.arrayContaining(['table-fill', 'overflow-x-auto']))
    expect(scroller.find('table').exists()).toBe(true)

    // Judul + tombol aksi, filter, dan paginasi BUKAN anak kontainer gulir dan tidak ikut menyusut/menggulir (shrink-0).
    const judul = wrapper.get('h1')
    const tambah = wrapper.get('[data-testid="master-add"]')
    const filter = wrapper.get('[data-testid="master-filter-bar"]')
    const paginasi = wrapper.get('[data-testid="master-pagination"]')
    for (const el of [judul, tambah, filter, paginasi]) {
      expect(scroller.element.contains(el.element), el.html().slice(0, 40)).toBe(false)
    }
    expect(filter.classes()).toContain('shrink-0')
    expect(paginasi.classes()).toContain('shrink-0')
    // CR-198: judul + CTA di header kartu kaca (di luar area gulir).
    expect(judul.element.closest('header')).not.toBeNull()
    wrapper.unmount()
  })

  it('header tabel sticky di atas area gulir (setiap th), sel Aksi sticky kanan+atas dengan z lebih tinggi; bayangan tetap ada', async () => {
    const wrapper = await mountMaster('kabupaten-kota')
    const ths = wrapper.findAll('[data-testid="master-thead"] th')

    expect(ths.length).toBeGreaterThanOrEqual(4)
    for (const th of ths) {
      expect(th.classes(), th.text()).toEqual(expect.arrayContaining(['sticky', 'top-0', 'bg-slate-50']))
    }
    const aksi = wrapper.get('[data-testid="master-col-actions"]')
    expect(aksi.classes()).toEqual(expect.arrayContaining(['sticky', 'top-0', 'right-0', 'z-30']))
    const biasa = ths.filter((th) => th.element !== aksi.element)
    for (const th of biasa) expect(th.classes(), th.text()).toContain('z-20')

    // Bayangan pemisah kolom Aksi (CR-053) tetap bekerja pada kontainer gulir yang sama.
    const scroller = wrapper.get('[data-testid="master-table-scroll"]')
    Object.defineProperty(scroller.element, 'scrollWidth', { configurable: true, value: 900 })
    Object.defineProperty(scroller.element, 'clientWidth', { configurable: true, value: 400 })
    Object.defineProperty(scroller.element, 'scrollLeft', { configurable: true, writable: true, value: 0 })
    await scroller.trigger('scroll')
    expect(aksi.classes()).toContain('shadow-sticky-end')
    wrapper.unmount()
  })
})

describe('MasterDataView — tinggi filter = tinggi kotak pencarian (CR-063)', () => {
  it('CR-198: dropdown filter V5 setinggi kotak cari UiSearchInput (h-[2.375rem], radius V5), bukan h-11', async () => {
    const wrapper = await mountMaster('kabupaten-kota')
    const cari = wrapper.get('input[data-testid="master-search"]').classes()
    const bersama = ['h-[2.375rem]', 'rounded-v5-md', 'border']
    expect(cari).toEqual(expect.arrayContaining(bersama))

    const filters = wrapper.findAll('[data-testid="master-filter-bar"] [role="combobox"]')
    expect(filters.length).toBeGreaterThanOrEqual(2)
    for (const trigger of filters) {
      expect(trigger.classes(), trigger.attributes('aria-label')).toEqual(expect.arrayContaining(bersama))
      expect(trigger.classes(), trigger.attributes('aria-label')).not.toContain('h-11')
    }
    wrapper.unmount()
  })
})

