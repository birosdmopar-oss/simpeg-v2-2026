/**
 * DaftarPegawaiPage (B-20) — data dari GET pegawai (page/per_page/search), kolom = kolom DDL `pegawai`, keadaan
 * galat 404/501 tanpa data contoh, popup "Filter Kolom", aksi baris ⋮ per role (AGENTS.md §1), tombol role 1.
 * Debounce 250 ms ditunggu dengan timer sungguhan.
 */
import { DOMWrapper, enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../services/pegawai.service', () => ({
  pegawaiService: { list: vi.fn(), detail: vi.fn(), hapus: vi.fn(), tambah: vi.fn(), ekspor: vi.fn(), eksporPencarian: vi.fn(), pencarian: vi.fn(), katalogPencarian: vi.fn(), periodeSkp: vi.fn().mockResolvedValue([{ id: 'p-2026-11', label: 'November 2026' }, { id: 'p-2026-tw4', label: 'Triwulan IV 2026' }]) },
}))
vi.mock('@/features/master-data/services/master.service', () => ({ masterService: { options: vi.fn().mockResolvedValue([]) } }))

import { Role, type RoleCode } from '@/features/auth/types'
import { rowMenuActions, selectRowAction } from '@/shared/components/__tests__/rowActionsMenu.helpers'
import { useToast } from '@/shared/ui'
import { createShellRouter, loginAs } from '@/shared/layouts/__tests__/shellTestUtils'

import { masterService } from '@/features/master-data/services/master.service'

import { pegawaiService } from '../services/pegawai.service'
import DaftarPegawaiPage from '../views/DaftarPegawaiPage.vue'

import { apiError, listItem } from './fixtures'

const list = vi.mocked(pegawaiService.list)
const hapus = vi.mocked(pegawaiService.hapus)
const ITEMS = Array.from({ length: 10 }, (_, i) => listItem(i + 1))

const wait = (ms: number) => new Promise((resolve) => setTimeout(resolve, ms))
async function settle(): Promise<void> {
  await wait(300)
  await flushPromises()
}

async function mountList(role: RoleCode = Role.SUPER_ADMIN) {
  loginAs(role)
  const router = createShellRouter()
  await router.push('/pegawai')
  await router.isReady()
  const wrapper = mount(DaftarPegawaiPage, { global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  return { wrapper, router }
}

const rows = (w: ReturnType<typeof mount>) => w.findAll('[data-testid^="pegawai-row-"]')
/** Panel samping (UiDrawer) di-portal ke body: isinya dicari dari document.body. */
const badan = () => new DOMWrapper(document.body)
const panel = () => badan().find('[data-testid="filter-panel"]')
async function bukaFilter(w: ReturnType<typeof mount>, tab?: 'lanjutan'): Promise<void> {
  await w.get('[data-testid="filter-trigger"]').trigger('click')
  await flushPromises()
  if (tab) {
    await panel().findAll('[role="tab"]')[1].trigger('click')
    await flushPromises()
  }
}
async function klikPanel(testid: string): Promise<void> {
  await panel().get(`[data-testid="${testid}"]`).trigger('click')
  await flushPromises()
}
const headers = (w: ReturnType<typeof mount>) => w.findAll('thead tr:first-child th').map((th) => th.text())

afterEach(() => {
  document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)

beforeEach(() => {
  window.localStorage.clear() // CR-356: pilihan Filter Kolom diingat per akun
  useToast().clear()
  list.mockReset()
  list.mockResolvedValue({ items: ITEMS, total: 57, page: 1, per_page: 10 })
})

const KATALOG = {
  jenis: [
    { key: 'umum', label: 'Umum', jenis_data: ['rwy' as const], atribut: [{ field: 'nama', label: 'Nama Pegawai', pilihan: null, hanya_rwy: false }, { field: 'jenis_kelamin', label: 'Jenis Kelamin', pilihan: [{ id: '1', nama: 'Laki-laki' }, { id: '2', nama: 'Perempuan' }], hanya_rwy: false }] },
    { key: 'jabatan', label: 'Jabatan', jenis_data: ['last' as const, 'rwy' as const], atribut: [{ field: 'jabatan', label: 'Jabatan', pilihan: null, hanya_rwy: false }] },
  ],
  operator: ['=', '!=', 'LIKE', 'IN'],
}

async function pilihFormat(format: 'xlsx' | 'csv'): Promise<void> {
  ;(document.body.querySelector('[data-testid="export-trigger"]') as HTMLElement).click()
  await flushPromises()
  ;(document.body.querySelector(`[data-testid="export-menu"] [data-format="${format}"]`) as HTMLElement).click()
  await flushPromises()
}

describe('DaftarPegawaiPage — ekspor & pencarian lanjutan (MAKE-014)', () => {
  beforeEach(() => {
    Object.assign(URL, { createObjectURL: vi.fn(() => 'blob:x'), revokeObjectURL: vi.fn() })
    vi.mocked(pegawaiService.katalogPencarian).mockResolvedValue(KATALOG)
    vi.mocked(pegawaiService.pencarian).mockResolvedValue({ items: ITEMS.slice(0, 2), total: 2, page: 1, per_page: 10 })
  })

  it('Ekspor Excel/CSV memakai filter aktif dan kolom tampil; nama berkas dari server', async () => {
    const klik = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => undefined)
    vi.mocked(pegawaiService.ekspor).mockResolvedValue({ blob: new Blob(['x']), nama: 'daftar_pegawai_1.xlsx' })
    await mountList()

    await pilihFormat('xlsx')
    expect(pegawaiService.ekspor).toHaveBeenCalledWith('xlsx', ['jabatan', 'satker', 'gol_ruang', 'jenis_pegawai'], {
      search: undefined, status: '1', id_unit: '', id_satker: '', id_group_jabatan: '', id_sub_group_jabatan: '', id_jenis_pegawai: '', periode_skp: '', sort: 'nama', order: 'asc',
    })
    await pilihFormat('csv')
    expect(vi.mocked(pegawaiService.ekspor).mock.lastCall?.[0]).toBe('csv')
    expect(klik).toHaveBeenCalledTimes(2)
    klik.mockRestore()
  })

  it('Pencarian Lanjutan (role 1): tab di panel samping → POST pegawai/pencarian; chip ringkasan; export memakai kriteria; × kembali ke daftar', async () => {
    const klik = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => undefined)
    vi.mocked(pegawaiService.eksporPencarian).mockResolvedValue({ blob: new Blob(['x']), nama: 'pencarian.csv' })
    const { wrapper } = await mountList()
    await bukaFilter(wrapper, 'lanjutan')

    const baris0 = () => panel().get('[data-testid="pencarian-baris-0"]')
    await baris0().get('[data-field="jenis_rwy"] select').setValue('umum')
    await baris0().get('[data-field="atribut"] select').setValue('nama')
    await baris0().get('[data-field="operator"] select').setValue('LIKE')
    await baris0().get('[data-field="nilai"] input').setValue('budi')
    await klikPanel('pencarian-tambah')
    const baris1 = panel().get('[data-testid="pencarian-baris-1"]')
    // CR-215: penghubung = pil radio DAN/ATAU di antara kartu (dulu dropdown); nilai yang dikirim tetap AND/OR.
    await baris1.get('[data-field="hubung"] input[value="OR"]').setValue(true)
    await baris1.get('[data-field="jenis_rwy"] select').setValue('jabatan')
    expect(baris1.findAll('[data-field="jenis_data"] option').map((o) => o.text())).toContain('Data Terakhir')
    await baris1.get('[data-field="atribut"] select').setValue('jabatan')
    await baris1.get('[data-field="nilai"] input').setValue('Analis')
    // Tombol "Cari" di kaki panel mengirim form lewat atribut `form`.
    const form = panel().get('[data-testid="pencarian-lanjutan"]')
    expect(panel().get('[data-testid="pencarian-cari"]').attributes('form')).toBe(form.attributes('id'))
    expect(panel().get('[data-testid="pencarian-cari"]').attributes('type')).toBe('submit')
    await form.trigger('submit')
    await flushPromises()

    const kriteria = [
      { jenis_rwy: 'umum', jenis_data: 'rwy', atribut: 'nama', operator: 'LIKE', nilai: 'budi', hubung: 'AND' },
      { jenis_rwy: 'jabatan', jenis_data: 'last', atribut: 'jabatan', operator: '=', nilai: 'Analis', hubung: 'OR' },
    ]
    expect(pegawaiService.pencarian).toHaveBeenCalledWith(kriteria, { page: 1, per_page: 10, sort: 'nama', order: 'asc' })
    // Berhasil: panel tertutup, satu chip ringkasan + "Ubah", chip filter cepat hilang, angka Filter = jumlah kriteria.
    expect(panel().exists()).toBe(false)
    expect(wrapper.get('[data-testid="chip-lanjutan"]').text()).toBe('Pencarian lanjutan · 2 kriteria')
    expect(wrapper.find('[data-testid="chip-status"]').exists()).toBe(false)
    expect(wrapper.get('[data-testid="filter-jumlah"]').text()).toBe('2')
    expect(wrapper.get('[data-testid="filter-trigger"]').attributes('aria-label')).toBe('Filter, 2 aktif')
    expect(rows(wrapper)).toHaveLength(2)
    // H8: kotak cari nonaktif dengan keterangan yang dirujuk aria-describedby.
    const cari = wrapper.get('[data-testid="pegawai-toolbar"] input[type="search"]')
    expect(cari.attributes('disabled')).toBeDefined()
    expect(cari.classes()).toEqual(expect.arrayContaining(['disabled:bg-slate-100', 'disabled:cursor-not-allowed']))
    expect(wrapper.get(`[id="${cari.attributes('aria-describedby')}"]`).text()).toBe('Tidak dipakai saat pencarian lanjutan aktif.')

    await pilihFormat('csv')
    expect(pegawaiService.eksporPencarian).toHaveBeenCalledWith('csv', ['jabatan', 'satker', 'gol_ruang', 'jenis_pegawai'], kriteria, { sort: 'nama', order: 'asc' })

    // "Ubah" membuka panel di tab Pencarian Lanjutan dengan kriteria terakhir.
    await wrapper.get('[data-testid="chip-lanjutan-ubah"]').trigger('click')
    await flushPromises()
    expect(panel().findAll('[role="tab"]')[1].attributes('aria-selected')).toBe('true')
    expect(panel().findAll('[data-testid^="pencarian-baris-"]')).toHaveLength(2)
    expect((baris0().get('[data-field="nilai"] input').element as HTMLInputElement).value).toBe('budi')
    expect((panel().get('[data-testid="pencarian-baris-1"] [data-field="hubung"] input[value="OR"]').element as HTMLInputElement).checked).toBe(true)

    // Atribut berpilihan → pilihan tetap; 422 server tampil di kartu, panel tetap terbuka, kriteria lama tetap berlaku.
    await baris0().get('[data-field="operator"] select').setValue('=')
    await baris0().get('[data-field="atribut"] select').setValue('jenis_kelamin')
    expect(baris0().findAll('[data-field="nilai"] option').map((o) => o.text())).toEqual(['Pilih', 'Laki-laki', 'Perempuan'])
    vi.mocked(pegawaiService.pencarian).mockRejectedValueOnce(apiError(422, { 'kriteria.0.nilai': ['Nilai wajib diisi (maksimal 255 karakter).'] }))
    await panel().get('[data-testid="pencarian-lanjutan"]').trigger('submit')
    await flushPromises()
    expect(panel().exists()).toBe(true)
    expect(baris0().text()).toContain('Nilai wajib diisi')
    expect(vi.mocked(pegawaiService.pencarian).mock.lastCall?.[0]).toEqual(kriteria)
    expect(wrapper.get('[data-testid="chip-lanjutan"]').text()).toBe('Pencarian lanjutan · 2 kriteria')
    expect(rows(wrapper)).toHaveLength(2)

    // Batas 10 kriteria di UI (sesuai server) + teks bantu.
    for (let i = 0; i < 8; i++) await klikPanel('pencarian-tambah')
    expect(panel().findAll('[data-testid^="pencarian-baris-"]')).toHaveLength(10)
    expect(panel().get('[data-testid="pencarian-tambah"]').attributes('disabled')).toBeDefined()
    expect(panel().get('[data-testid="pencarian-maks"]').text()).toBe('Maksimal 10 kriteria.')

    // "Reset" di kaki panel mengosongkan kriteria menjadi satu kartu (belum mengubah yang berlaku).
    await klikPanel('pencarian-reset')
    expect(panel().findAll('[data-testid^="pencarian-baris-"]')).toHaveLength(1)
    expect(wrapper.find('[data-testid="chip-lanjutan"]').exists()).toBe(true)

    // Panel ditutup; × pada chip → kembali ke daftar dengan filter bawaan (Status: Aktif).
    await panel().get('[aria-label="Tutup"]').trigger('click')
    await flushPromises()
    list.mockClear()
    await wrapper.get('[data-testid="chip-lanjutan"] button').trigger('click')
    await flushPromises()
    expect(wrapper.find('[data-testid="chip-lanjutan"]').exists()).toBe(false)
    expect(wrapper.get('[data-testid="chip-status"]').text()).toBe('Status: Aktif')
    expect(wrapper.get('[data-testid="pegawai-toolbar"] input[type="search"]').attributes('disabled')).toBeUndefined()
    expect(list).toHaveBeenCalledTimes(1)
    expect(list).toHaveBeenLastCalledWith({ page: 1, per_page: 10, search: undefined, status: '1', id_unit: '', id_satker: '', id_group_jabatan: '', id_sub_group_jabatan: '', id_jenis_pegawai: '', periode_skp: '', sort: 'nama', order: 'asc' })
    klik.mockRestore()
  })

  it.each([Role.PIMPINAN])('role %i: tanpa tombol Filter (jadi tanpa Pencarian Lanjutan), Export tetap ada', async (role) => {
    const { wrapper } = await mountList(role)
    expect(wrapper.find('[data-testid="filter-trigger"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="export-trigger"]').exists()).toBe(true)
  })
})

describe('DaftarPegawaiPage — data', () => {
  it('GET pegawai halaman 1 / 10 baris; header kolom bawaan + Aksi paling kanan', async () => {
    const { wrapper } = await mountList()
    expect(list).toHaveBeenCalledWith({ page: 1, per_page: 10, search: undefined, status: '1', id_unit: '', id_satker: '', id_group_jabatan: '', id_sub_group_jabatan: '', id_jenis_pegawai: '', periode_skp: '', sort: 'nama', order: 'asc' })
    expect(rows(wrapper)).toHaveLength(10)
    expect(headers(wrapper)).toEqual(['Nama/NIP', 'Jabatan', 'Satuan Kerja', 'KP (Gol)', 'Jenis Pegawai', 'Aksi'])
  })

  it('CR-049 D-F8 / CR-051: badge jenis pegawai dari id_jenis_pegawai (nama master panjang; 1 biru, 6 tosca, 2 kuning, lain netral)', async () => {
    list.mockResolvedValue({
      items: [{ ...listItem(1), id_jenis_pegawai: '1' as never, jenis_pegawai: 'Pegawai Negeri Sipil' },
        { ...listItem(2), id_jenis_pegawai: 6, jenis_pegawai: 'Pegawai Pemerintah dengan Perjanjian Kerja' },
        { ...listItem(3), id_jenis_pegawai: 2, jenis_pegawai: 'Pegawai Tidak Tetap' },
        { ...listItem(4), id_jenis_pegawai: 3, jenis_pegawai: 'Lainnya' }],
      total: 4,
      page: 1,
      per_page: 10,
    })
    const { wrapper } = await mountList()
    const kelas = wrapper.findAll('[data-testid="badge-jenis-pegawai"]').map((b) => b.classes().join(' '))
    expect(kelas[0]).toContain('text-brand-tertiary')
    expect(kelas[1]).toContain('bg-info-soft')
    expect(kelas[2]).toContain('bg-v5-warning-subtle') // CR-194: badge secondary = nada warning V5 (dulu bg-brand-secondary/20)
    expect(kelas[3]).toContain('bg-v5-disabled') // CR-195: badge netral abu V5 (dulu bg-slate-100)
    // CR-054 (QA R2-I1): nama panjang tidak terbungkus; teks penuh di title.
    expect(kelas[1]).toContain('whitespace-nowrap')
    expect(wrapper.findAll('[data-testid="badge-jenis-pegawai"]')[1].attributes('data-tooltip')).toBe('Pegawai Pemerintah dengan Perjanjian Kerja')
  })

  it('nama lengkap (glr_akhir) menaut ke halaman detail', async () => {
    const { wrapper } = await mountList()
    const second = ITEMS[1]
    const link = wrapper.get(`[data-testid="pegawai-row-${second.nip}"] a`)
    expect(link.text()).toBe('Pegawai 2, S.Kom.')
    expect(link.attributes('href')).toBe(`/pegawai/${second.nip}`)
  })

  it('pencarian & jumlah baris dikirim ke server dan kembali ke halaman 1', async () => {
    const { wrapper } = await mountList()
    await wrapper.get('input[type="search"]').setValue('budi')
    await settle()
    expect(list).toHaveBeenLastCalledWith({ page: 1, per_page: 10, search: 'budi', status: '1', id_unit: '', id_satker: '', id_group_jabatan: '', id_sub_group_jabatan: '', id_jenis_pegawai: '', periode_skp: '', sort: 'nama', order: 'asc' })
  })

  it('Filter Cepat (MAKE-014, CR-217): draf di panel samping baru dikirim setelah Terapkan; unit → satker bertingkat; chip + angka; halaman kembali 1', async () => {
    const options = vi.mocked(masterService.options)
    options.mockImplementation(async (entity: string, parent?: string | null) => {
      if (entity === 'unit') return [{ id: '5', nama: 'Unit A', parent: null }]
      // CR-298: satker dimuat sekali tanpa induk (semua satker + unit induknya), disaring per unit di panel.
      if (entity === 'satker') return parent ? [] : [{ id: '50', nama: 'Satker A1', parent: '5' }]
      if (entity === 'group-jabatan' || entity === 'sub-group-jabatan') return []
      return [{ id: '1', nama: 'PNS', parent: null }]
    })
    const { wrapper } = await mountList()
    const pilih = async (testid: string, nilai: string) => {
      await panel().get(`[data-testid="${testid}"] select`).setValue(nilai)
      await flushPromises()
    }
    // Bawaan: satu chip "Status: Aktif", angka 1, tanpa tautan Reset; panel belum ada di DOM.
    expect(wrapper.findAll('[data-testid="filter-chips"] [data-ui="chip"]').map((c) => c.text())).toEqual(['Status: Aktif'])
    expect(wrapper.get('[data-testid="filter-jumlah"]').text()).toBe('1')
    expect(wrapper.find('[data-testid="filter-reset"]').exists()).toBe(false)
    expect(panel().exists()).toBe(false)
    expect(wrapper.find('[data-testid="pegawai-filter"]').exists()).toBe(false)

    await bukaFilter(wrapper)
    expect(panel().attributes('role')).toBe('dialog')
    expect(panel().findAll('[role="tab"]').map((t) => t.text())).toEqual(['Filter Cepat', 'Pencarian Lanjutan'])
    // H3: Status tetap punya "Semua".
    expect(panel().findAll('[data-testid="pegawai-filter-status"] input[type="radio"]').map((r) => r.attributes('value'))).toEqual(['1', '2', ''])
    // CR-298: Satuan Kerja aktif walau Unit Kerja belum dipilih ("Semua unit").
    expect(panel().get('[data-testid="pegawai-filter-satker"] select').attributes('disabled')).toBeUndefined()

    list.mockClear()
    await panel().get('[data-testid="pegawai-filter-status"] input[value="2"]').setValue(true)
    await pilih('pegawai-filter-unit', '5')
    expect(options).toHaveBeenCalledWith('satker', undefined)
    expect(options).not.toHaveBeenCalledWith('satker', '5')
    await pilih('pegawai-filter-satker', '50')
    await pilih('pegawai-filter-jenis', '1')
    // CR-218 (H4): Urutkan/Arah tidak lagi ada di panel (urut lewat judul kolom).
    expect(panel().find('[data-testid="pegawai-filter-sort"]').exists()).toBe(false)
    expect(panel().find('[data-testid="pegawai-filter-order"]').exists()).toBe(false)
    await settle()
    // Draf belum berlaku: tidak ada permintaan baru dan chip belum berubah.
    expect(list).not.toHaveBeenCalled()
    expect(wrapper.findAll('[data-testid="filter-chips"] [data-ui="chip"]').map((c) => c.text())).toEqual(['Status: Aktif'])

    await klikPanel('filter-terapkan')
    expect(panel().exists()).toBe(false)
    expect(list).toHaveBeenCalledTimes(1)
    expect(list).toHaveBeenLastCalledWith({ page: 1, per_page: 10, search: undefined, status: '2', id_unit: '5', id_satker: '50', id_group_jabatan: '', id_sub_group_jabatan: '', id_jenis_pegawai: '1', periode_skp: '', sort: 'nama', order: 'asc' })
    expect(wrapper.findAll('[data-testid="filter-chips"] [data-ui="chip"]').map((c) => c.text())).toEqual([
      'Status: Tidak Aktif', 'Unit Kerja: Unit A', 'Satuan Kerja: Satker A1', 'Jenis Pegawai: PNS',
    ])
    expect(wrapper.get('[data-testid="filter-jumlah"]').text()).toBe('4')
    expect(wrapper.get('[data-testid="chip-id_unit"] button').attributes('aria-label')).toBe('Hapus filter Unit Kerja: Unit A')

    // × pada chip Unit Kerja ikut melepas Satuan Kerja; langsung berlaku.
    await wrapper.get('[data-testid="chip-id_unit"] button').trigger('click')
    await flushPromises()
    expect(list.mock.lastCall?.[0]).toMatchObject({ status: '2', id_unit: '', id_satker: '', id_jenis_pegawai: '1' })
    expect(wrapper.findAll('[data-testid="filter-chips"] [data-ui="chip"]').map((c) => c.text())).toEqual(['Status: Tidak Aktif', 'Jenis Pegawai: PNS'])

    // × pada chip Status = "Semua" (tanpa status); tautan Reset mengembalikan ke Status: Aktif (urutan dipertahankan).
    await wrapper.get('[data-testid="chip-status"] button').trigger('click')
    await flushPromises()
    expect(list.mock.lastCall?.[0]).toMatchObject({ status: '', id_jenis_pegawai: '1' })
    // Urutan yang dipilih lewat judul kolom dipertahankan oleh Reset.
    await wrapper.get('[data-testid="urut-gol_ruang"]').trigger('click')
    await wrapper.get('[data-testid="urut-gol_ruang"]').trigger('click')
    await flushPromises()
    await wrapper.get('[data-testid="filter-reset"]').trigger('click')
    await flushPromises()
    expect(list).toHaveBeenLastCalledWith({ page: 1, per_page: 10, search: undefined, status: '1', id_unit: '', id_satker: '', id_group_jabatan: '', id_sub_group_jabatan: '', id_jenis_pegawai: '', periode_skp: '', sort: 'gol_ruang', order: 'desc' })
    expect(wrapper.findAll('[data-testid="filter-chips"] [data-ui="chip"]').map((c) => c.text())).toEqual(['Status: Aktif'])
    expect(wrapper.find('[data-testid="filter-reset"]').exists()).toBe(false)
    options.mockReset()
    options.mockResolvedValue([])
  })

  it('CR-217: panel ditutup tanpa Terapkan → draf dibuang; ekspor dan daftar tetap memakai filter yang berlaku; Reset di panel hanya mengubah draf', async () => {
    const klik = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => undefined)
    Object.assign(URL, { createObjectURL: vi.fn(() => 'blob:x'), revokeObjectURL: vi.fn() })
    vi.mocked(pegawaiService.ekspor).mockResolvedValue({ blob: new Blob(['x']), nama: 'daftar.xlsx' })
    const { wrapper } = await mountList()
    await bukaFilter(wrapper)
    list.mockClear()
    await panel().get('[data-testid="pegawai-filter-status"] input[value="2"]').setValue(true)
    await panel().get('[aria-label="Tutup"]').trigger('click')
    await flushPromises()
    await settle()
    expect(list).not.toHaveBeenCalled()
    expect(wrapper.get('[data-testid="chip-status"]').text()).toBe('Status: Aktif')
    await pilihFormat('xlsx')
    expect(vi.mocked(pegawaiService.ekspor).mock.lastCall?.[2]).toMatchObject({ status: '1' })

    // Dibuka lagi: draf disalin ulang dari filter berlaku (Aktif), bukan sisa draf tadi.
    await bukaFilter(wrapper)
    expect((panel().get('[data-testid="pegawai-filter-status"] input[value="1"]').element as HTMLInputElement).checked).toBe(true)
    await panel().get('[data-testid="pegawai-filter-status"] input[value=""]').setValue(true)
    await klikPanel('filter-reset-draf')
    expect((panel().get('[data-testid="pegawai-filter-status"] input[value="1"]').element as HTMLInputElement).checked).toBe(true)
    expect(panel().exists()).toBe(true)
    expect(list).not.toHaveBeenCalled()
    klik.mockRestore()
  })

  it('CR-217: menerapkan Filter Cepat saat pencarian lanjutan aktif melepas pencarian lanjutan', async () => {
    vi.mocked(pegawaiService.katalogPencarian).mockResolvedValue(KATALOG)
    vi.mocked(pegawaiService.pencarian).mockResolvedValue({ items: ITEMS.slice(0, 2), total: 2, page: 1, per_page: 10 })
    const { wrapper } = await mountList()
    await bukaFilter(wrapper, 'lanjutan')
    await panel().get('[data-testid="pencarian-baris-0"] [data-field="jenis_rwy"] select').setValue('umum')
    await panel().get('[data-testid="pencarian-baris-0"] [data-field="atribut"] select').setValue('nama')
    await panel().get('[data-testid="pencarian-baris-0"] [data-field="nilai"] input').setValue('budi')
    await panel().get('[data-testid="pencarian-lanjutan"]').trigger('submit')
    await flushPromises()
    expect(wrapper.find('[data-testid="chip-lanjutan"]').exists()).toBe(true)

    // Tombol Filter saat pencarian lanjutan aktif membuka tab Pencarian Lanjutan; pindah ke Filter Cepat lalu Terapkan.
    await wrapper.get('[data-testid="filter-trigger"]').trigger('click')
    await flushPromises()
    expect(panel().findAll('[role="tab"]')[1].attributes('aria-selected')).toBe('true')
    await panel().findAll('[role="tab"]')[0].trigger('click')
    await flushPromises()
    list.mockClear()
    await klikPanel('filter-terapkan')
    expect(wrapper.find('[data-testid="chip-lanjutan"]').exists()).toBe(false)
    expect(wrapper.get('[data-testid="chip-status"]').text()).toBe('Status: Aktif')
    expect(list).toHaveBeenCalledTimes(1)
  })

  it('CR-217 (N2 + C1): sesudah chip dihapus fokus pindah ke × chip pada posisi yang sama — tidak jatuh ke body; "Status: Semua" tampil sebagai chip', async () => {
    const options = vi.mocked(masterService.options)
    options.mockImplementation(async (entity: string) => (entity === 'jenis-pegawai' ? [{ id: '1', nama: 'PNS', parent: null }] : []))
    const { wrapper } = await mountList()
    await bukaFilter(wrapper)
    await panel().get('[data-testid="pegawai-filter-jenis"] select').setValue('1')
    await klikPanel('filter-terapkan')
    const hapus = (kunci: string) => wrapper.get(`[data-testid="chip-${kunci}"] button`).element as HTMLButtonElement
    const teksChip = () => wrapper.findAll('[data-testid="filter-chips"] [data-ui="chip"]').map((c) => c.text())
    expect(teksChip()).toEqual(['Status: Aktif', 'Jenis Pegawai: PNS'])
    expect(wrapper.get('[data-testid="filter-jumlah"]').text()).toBe('2')

    // Hapus chip terakhir (Jenis Pegawai) lewat tombol berfokus → fokus ke × chip terakhir yang tersisa (Status).
    hapus('id_jenis_pegawai').focus()
    ;(document.activeElement as HTMLButtonElement).click()
    await flushPromises()
    expect(teksChip()).toEqual(['Status: Aktif'])
    expect(document.activeElement).toBe(hapus('status'))

    // C1: × pada "Status: Aktif" → status Semua tampil sebagai chip "Status: Semua" (ikut dihitung), Reset muncul,
    // dan fokus tetap di × chip Status (bukan body).
    list.mockClear()
    ;(document.activeElement as HTMLButtonElement).click()
    await flushPromises()
    expect(list.mock.lastCall?.[0]).toMatchObject({ status: '' })
    expect(teksChip()).toEqual(['Status: Semua'])
    expect(wrapper.get('[data-testid="filter-jumlah"]').text()).toBe('1')
    expect(wrapper.get('[data-testid="filter-trigger"]').attributes('aria-label')).toBe('Filter, 1 aktif')
    expect(wrapper.find('[data-testid="filter-reset"]').exists()).toBe(true)
    expect(document.activeElement).toBe(hapus('status'))
    expect(document.activeElement?.getAttribute('aria-label')).toBe('Hapus filter Status: Semua')

    // C1: × pada "Status: Semua" → kembali ke bawaan (Aktif); Reset hilang; fokus tetap di × chip Status.
    ;(document.activeElement as HTMLButtonElement).click()
    await flushPromises()
    expect(list.mock.lastCall?.[0]).toMatchObject({ status: '1' })
    expect(teksChip()).toEqual(['Status: Aktif'])
    expect(wrapper.find('[data-testid="filter-reset"]').exists()).toBe(false)
    expect(document.activeElement).toBe(hapus('status'))
    expect(document.activeElement).not.toBe(document.body)

    // "Status: Tidak Aktif" × → Semua; tautan Reset → Aktif, fokus ke × chip Status.
    await bukaFilter(wrapper)
    await panel().get('[data-testid="pegawai-filter-status"] input[value="2"]').setValue(true)
    await klikPanel('filter-terapkan')
    expect(teksChip()).toEqual(['Status: Tidak Aktif'])
    await wrapper.get('[data-testid="chip-status"] button').trigger('click')
    await flushPromises()
    expect(teksChip()).toEqual(['Status: Semua'])
    ;(wrapper.get('[data-testid="filter-reset"]').element as HTMLButtonElement).focus()
    ;(document.activeElement as HTMLButtonElement).click()
    await flushPromises()
    expect(teksChip()).toEqual(['Status: Aktif'])
    expect(document.activeElement).toBe(hapus('status'))
    options.mockReset()
    options.mockResolvedValue([])
  })

  it('CR-217 R1: Status "Semua" dari panel → chip "Status: Semua"; kaki tabel satu baris di ≥ lg; "+ Data Pegawai" di toolbar mulai xl', async () => {
    const { wrapper } = await mountList()
    await bukaFilter(wrapper)
    await panel().get('[data-testid="pegawai-filter-status"] input[value=""]').setValue(true)
    await klikPanel('filter-terapkan')
    expect(wrapper.get('[data-testid="chip-status"]').text()).toBe('Status: Semua')
    expect(list.mock.lastCall?.[0]).toMatchObject({ status: '' })

    // Kaki: kolom di bawah lg, baris di ≥ lg; label terlihat di < lg dan ≥ xl, tetapi nama aksesibel select selalu ada.
    expect(wrapper.get('[data-testid="pegawai-kaki"]').classes()).toEqual(expect.arrayContaining(['flex-col', 'lg:flex-row', 'lg:items-center']))
    expect(wrapper.get('[data-testid="label-per-halaman"]').classes()).toEqual(expect.arrayContaining(['lg:hidden', 'xl:inline']))
    expect(wrapper.get('[data-testid="pegawai-per-halaman"] select').attributes('aria-label')).toBe('Baris per halaman')

    // Tombol tambah: kepala kartu di bawah xl, toolbar mulai xl; keduanya membuka dialog yang sama; hanya role 1.
    expect(wrapper.get('[data-testid="add-pegawai"]').classes()).toContain('xl:hidden')
    const diToolbar = wrapper.get('[data-testid="pegawai-toolbar"] [data-testid="add-pegawai-toolbar"]')
    expect(diToolbar.classes()).toEqual(expect.arrayContaining(['hidden', 'xl:inline-flex', 'bg-brand-primary']))
    await diToolbar.trigger('click')
    await flushPromises()
    expect(document.body.querySelector('[data-field="nip"]')).not.toBeNull()
    wrapper.unmount()
    document.body.innerHTML = ''
    const satker = await mountList(Role.ADMIN_SATKER)
    expect(satker.wrapper.find('[data-testid="add-pegawai-toolbar"]').exists()).toBe(false)
  })

  it('CR-217 (N2): role tanpa chip tersisa → fokus jatuh ke tombol Filter', async () => {
    vi.mocked(pegawaiService.katalogPencarian).mockResolvedValue(KATALOG)
    vi.mocked(pegawaiService.pencarian).mockResolvedValue({ items: [], total: 0, page: 1, per_page: 10 })
    const { wrapper } = await mountList()
    await bukaFilter(wrapper, 'lanjutan')
    await panel().get('[data-testid="pencarian-baris-0"] [data-field="jenis_rwy"] select').setValue('umum')
    await panel().get('[data-testid="pencarian-baris-0"] [data-field="atribut"] select').setValue('nama')
    await panel().get('[data-testid="pencarian-baris-0"] [data-field="nilai"] input').setValue('budi')
    await panel().get('[data-testid="pencarian-lanjutan"]').trigger('submit')
    await flushPromises()
    const x = wrapper.get('[data-testid="chip-lanjutan"] button')
    expect(x.attributes('aria-label')).toBe('Hapus pencarian lanjutan')
    ;(x.element as HTMLButtonElement).focus()
    ;(document.activeElement as HTMLButtonElement).click()
    await flushPromises()
    // Chip lanjutan hilang, chip Status: Aktif muncul → fokus ke ×-nya.
    expect(document.activeElement).toBe(wrapper.get('[data-testid="chip-status"] button').element)
  })

  it('CR-217 (H5): pemilih jumlah baris di kaki tabel berlabel "Baris per halaman"; nilainya dikirim dan halaman kembali 1', async () => {
    const { wrapper } = await mountList()
    const kaki = wrapper.get('[data-testid="pegawai-kaki"]')
    expect(kaki.text()).toContain('Baris per halaman')
    expect(kaki.find('nav[aria-label="Paginasi"]').exists()).toBe(true)
    expect(wrapper.find('[data-testid="pegawai-toolbar"] [data-testid="pegawai-per-halaman"]').exists()).toBe(false)
    await kaki.get('[data-testid="pegawai-per-halaman"] select').setValue('25')
    await settle()
    expect(list.mock.lastCall?.[0]).toMatchObject({ page: 1, per_page: 25 })
  })

  it('role 8 (Pimpinan): tanpa tombol Filter dan tanpa baris chip; cari, Filter Kolom, Ekspor tetap', async () => {
    const { wrapper } = await mountList(Role.PIMPINAN)
    expect(wrapper.find('[data-testid="filter-trigger"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="filter-chips"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="pegawai-toolbar"] input[type="search"]').exists()).toBe(true)
    expect(wrapper.find('[data-testid="column-picker-trigger"]').exists()).toBe(true)
    expect(wrapper.find('[data-testid="export-trigger"]').exists()).toBe(true)
    // CR-218 R1 (S1): tanpa filter, tetapi urutan tetap dikirim. CR-355 (T-12): status bawaan Aktif juga.
    expect(list).toHaveBeenCalledWith({ page: 1, per_page: 10, search: undefined, status: '1', sort: 'nama', order: 'asc' })
  })

  it.each([
    [501, 'Fitur ini belum tersedia di server.'],
    [404, 'Data tidak ditemukan.'],
  ])('galat %i → pesan jelas tanpa tabel/keadaan kosong dan tanpa data contoh', async (status, message) => {
    list.mockRejectedValue(apiError(status))
    const { wrapper } = await mountList()
    expect(wrapper.get('[data-testid="pegawai-failure"] [data-ui="state-message"] p').text()).toBe(message)
    // CR-218 (H7): "Muat Ulang" memanggil muat yang sama; berhasil → tabel kembali.
    list.mockResolvedValue({ items: ITEMS, total: 57, page: 1, per_page: 10 })
    list.mockClear()
    expect(wrapper.find('[data-testid="pegawai-table"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="pegawai-empty"]').exists()).toBe(false)
    expect(wrapper.find('nav[aria-label="Paginasi"]').exists()).toBe(false)
    await wrapper.get('[data-testid="pegawai-muat-ulang"]').trigger('click')
    await flushPromises()
    expect(list).toHaveBeenCalledTimes(1)
    expect(wrapper.find('[data-testid="pegawai-failure"]').exists()).toBe(false)
    expect(rows(wrapper)).toHaveLength(10)
  })
})

describe('DaftarPegawaiPage — popup Filter Kolom', () => {
  it('CR-356 (K-11): pilihan kolom tetap ada setelah halaman dibuka ulang', async () => {
    const { wrapper: pertama } = await mountList()
    const awal = headers(pertama)
    ;(pertama.findComponent({ name: 'PegawaiColumnPicker' }) as unknown as { vm: { $emit: (n: string, v: string[]) => void } }).vm.$emit('update:modelValue', ['nama_nip', 'agama'])
    await flushPromises()
    pertama.unmount()
    const { wrapper: kedua } = await mountList()
    expect(headers(kedua)).not.toEqual(awal)
    expect(headers(kedua).join(' ')).toContain('Agama')
  })

  const picker = () => document.body.querySelector<HTMLElement>('[data-testid="column-picker"]')
  const checkbox = (label: string) =>
    [...(picker()?.querySelectorAll('label') ?? [])].find((l) => l.textContent?.trim() === label)?.querySelector('input') ?? undefined

  const centang = async (label: string, nilai: boolean) => {
    const input = checkbox(label)
    if (!input) throw new Error(`checkbox ${label} tidak ada`)
    input.focus()
    input.checked = nilai
    input.dispatchEvent(new Event('change'))
    await flushPromises()
    return input
  }

  it('CR-204: centang Agama langsung menambah kolom tanpa tombol; popover tetap terbuka dan fokus tetap di checkbox', async () => {
    const { wrapper } = await mountList()
    await wrapper.get('[data-testid="column-picker-trigger"]').trigger('click')
    await flushPromises()
    expect(checkbox('Nama/NIP')).toBeUndefined()
    expect(checkbox('Jenis Pegawai')?.checked).toBe(true)
    expect(document.body.querySelector('[data-testid="column-picker-apply"]')).toBeNull()
    expect(picker()?.textContent).not.toContain('Terapkan Kolom')

    const input = await centang('Agama', true)
    expect(headers(wrapper)).toContain('Agama')
    expect(wrapper.get(`[data-testid="pegawai-row-${ITEMS[0].nip}"]`).text()).toContain('Islam')
    expect(picker()).not.toBeNull()
    expect(document.activeElement).toBe(input)

    // Lepas lagi → kolom langsung hilang; popover tetap terbuka untuk centang berikutnya.
    await centang('Agama', false)
    expect(headers(wrapper)).not.toContain('Agama')
    await centang('Jenis Pegawai', false)
    expect(headers(wrapper)).not.toContain('Jenis Pegawai')
    expect(picker()).not.toBeNull()
  })

  it('CR-204: Pilih/batalkan semua langsung berlaku; kolom terkunci Nama/NIP selalu ada', async () => {
    const { wrapper } = await mountList()
    await wrapper.get('[data-testid="column-picker-trigger"]').trigger('click')
    await flushPromises()
    const semua = checkbox('Pilih/batalkan semua kolom')
    if (!semua) throw new Error('checkbox semua tidak ada')

    semua.checked = true
    semua.dispatchEvent(new Event('change'))
    await flushPromises()
    const penuh = headers(wrapper)
    expect(penuh).toEqual(expect.arrayContaining(['Agama', 'Jenis Pegawai']))
    expect(penuh[0]).toContain('Nama')
    expect(picker()).not.toBeNull()

    semua.checked = false
    semua.dispatchEvent(new Event('change'))
    await flushPromises()
    const kosong = headers(wrapper)
    expect(kosong.some((h) => h.includes('Nama'))).toBe(true)
    expect(kosong).not.toContain('Agama')
    expect(kosong).not.toContain('Jenis Pegawai')
    expect(picker()).not.toBeNull()
  })
  it('CR-205 (saran review CR-204): pilih/batalkan semua dalam mode cari hanya mengubah kolom hasil yang tampil', async () => {
    const { wrapper } = await mountList()
    await wrapper.get('[data-testid="column-picker-trigger"]').trigger('click')
    await flushPromises()
    const cari = document.body.querySelector<HTMLInputElement>('[data-testid="column-picker-search"]')
    if (!cari) throw new Error('kotak cari tidak ada')
    cari.value = 'jenis'
    cari.dispatchEvent(new Event('input'))
    await flushPromises()
    const hasil = [...(picker()?.querySelectorAll('ul label') ?? [])].map((l) => l.textContent?.trim())
    expect(hasil).toEqual(['Jenis Kelamin', 'Jenis Pegawai', 'Jenis Status'])

    const semua = checkbox('Pilih/batalkan semua hasil')
    if (!semua) throw new Error('checkbox semua hasil tidak ada')
    semua.checked = true
    semua.dispatchEvent(new Event('change'))
    await flushPromises()
    expect(headers(wrapper)).toEqual(expect.arrayContaining(['Jenis Kelamin', 'Jenis Pegawai', 'Jenis Status', 'Jabatan']))
    expect(headers(wrapper)).not.toContain('Agama')

    semua.checked = false
    semua.dispatchEvent(new Event('change'))
    await flushPromises()
    const sisa = headers(wrapper)
    for (const h of ['Jenis Kelamin', 'Jenis Pegawai', 'Jenis Status']) expect(sisa).not.toContain(h)
    expect(sisa).toEqual(expect.arrayContaining(['Jabatan', 'Satuan Kerja']))
    expect(sisa.some((h) => h.includes('Nama'))).toBe(true)
    expect(picker()).not.toBeNull()
  })
})

describe('DaftarPegawaiPage — aksi & role', () => {
  const first = ITEMS[0]

  it('Super Admin: ⋮ "Lihat detail" → "Edit Biodata" (CR-243 K-2) → "Hapus" (merah, paling bawah)', async () => {
    const { wrapper } = await mountList()
    const items = await rowMenuActions(wrapper, `pegawai-actions-${first.nip}`)
    expect(items.map((i) => i.label)).toEqual(['Lihat detail', 'Edit Biodata', 'Hapus'])
    expect(items.map((i) => i.danger)).toEqual([false, false, true])
    expect(items[1].disabled).toBe(false)
  })

  it('CR-243: "Edit Biodata" membuka Detail Pegawai dengan ?edit=data-umum; nonaktif untuk pegawai berstatus 10', async () => {
    list.mockResolvedValue({ items: [ITEMS[0], { ...ITEMS[1], status: 10 }], total: 2, page: 1, per_page: 20 } as never)
    const { wrapper, router } = await mountList()
    const hapusBaris = await rowMenuActions(wrapper, `pegawai-actions-${ITEMS[1].nip}`)
    expect(hapusBaris.find((i) => i.key === 'edit-biodata')?.disabled).toBe(true)

    await selectRowAction(wrapper, `pegawai-actions-${first.nip}`, 'edit-biodata')
    await flushPromises()
    expect(router.currentRoute.value.name).toBe('pegawai-detail')
    expect(router.currentRoute.value.params.nip).toBe(first.nip)
    expect(router.currentRoute.value.query).toEqual({ edit: 'data-umum' })
  })

  it('CR-298: penanda "Ada perubahan diproses" tidak lagi tampil di daftar, walau server mengirim ada_pengajuan_biodata', async () => {
    list.mockResolvedValue({ items: [{ ...ITEMS[0], ada_pengajuan_biodata: true }, { ...ITEMS[1], ada_pengajuan_biodata: false }, ITEMS[2]], total: 3, page: 1, per_page: 10 })
    const { wrapper } = await mountList()
    expect(wrapper.findAll('[data-testid^="penanda-pengajuan-"]')).toHaveLength(0)
    expect(wrapper.text()).not.toContain('Ada perubahan diproses')
  })

  it('Admin Satker tanpa "Hapus"; label aksesibel memuat nama pegawai', async () => {
    const { wrapper } = await mountList(Role.ADMIN_SATKER)
    expect((await rowMenuActions(wrapper, `pegawai-actions-${first.nip}`)).map((i) => i.key)).toEqual(['detail'])
    expect(wrapper.get(`[data-testid="pegawai-actions-${first.nip}"]`).attributes('aria-label')).toBe(`Aksi untuk ${first.nama}`)
  })

  it('"Hapus" → ConfirmDialog → DELETE pegawai/{nip} → pemberitahuan + muat ulang (B-05)', async () => {
    hapus.mockResolvedValue({ deleted: true, soft_delete: false, item: ITEMS[0] as never })
    const { wrapper } = await mountList()
    await selectRowAction(wrapper, `pegawai-actions-${first.nip}`, 'hapus')
    await flushPromises()
    const ya = [...document.body.querySelectorAll<HTMLButtonElement>('button')].find((b) => b.textContent?.includes('Ya, hapus'))
    expect(ya).toBeDefined()
    ya?.click()
    await vi.waitFor(() => expect(hapus).toHaveBeenCalledWith(first.nip))
    // CR-218 (H6): sukses hapus = toast (teks tetap), bukan pemberitahuan di halaman.
    await vi.waitFor(() => expect(useToast().items.value.filter((t) => t.type === 'success').map((t) => t.message)).toEqual([`Data pegawai ${first.nama} (${first.nip}) dihapus permanen.`]))
    expect(wrapper.text()).not.toContain('dihapus permanen')
    await vi.waitFor(() => expect(list).toHaveBeenCalledTimes(2))
  })

  it('CR-219: kalimat konfirmasi hapus sesuai backend — permanen, akun dinonaktifkan dan dilepas dari NIP (tidak dihapus, tidak menghalangi), data terkait menghalangi', async () => {
    const { wrapper } = await mountList()
    await selectRowAction(wrapper, `pegawai-actions-${first.nip}`, 'hapus')
    await flushPromises()
    const dialog = document.body.querySelector('[role="alertdialog"]') as HTMLElement
    expect(dialog).not.toBeNull()
    expect(dialog.textContent).toContain('Hapus pegawai?')
    expect(document.getElementById(dialog.getAttribute('aria-describedby') ?? '')?.textContent?.trim()).toBe(
      `Apakah Anda yakin akan menghapus data pegawai ${first.nama} (${first.nip})? Data dan foto pegawai dihapus PERMANEN. ` +
        'Akun login pegawai ini dinonaktifkan dan dilepas dari NIP (tidak ikut dihapus). ' +
        'Pegawai yang masih punya data terkait (riwayat, jabatan, pengajuan, dll.) tidak dapat dihapus.',
    )
    // Kalimat lama yang keliru (akun login menghalangi hapus) tidak ada lagi.
    expect(dialog.textContent).not.toContain('atau akun login tidak dapat dihapus')
    const tombol = [...dialog.querySelectorAll('button')].map((b) => b.textContent?.trim())
    expect(tombol).toEqual(expect.arrayContaining(['Batal', 'Ya, hapus']))
  })

  it('"Hapus" ditolak 422 (masih punya data terkait) → pesan server ditampilkan', async () => {
    hapus.mockRejectedValue(apiError(422, { nip: ['Pegawai tidak dapat dihapus karena masih memiliki data terkait (riwayat, jabatan, akun, dll.).'] }))
    const { wrapper } = await mountList()
    await selectRowAction(wrapper, `pegawai-actions-${first.nip}`, 'hapus')
    await flushPromises()
    ;[...document.body.querySelectorAll<HTMLButtonElement>('button')].find((b) => b.textContent?.includes('Ya, hapus'))?.click()
    // H6: gagal hapus (pesan panjang) tetap pemberitahuan di halaman, bukan toast.
    await vi.waitFor(() => expect(wrapper.text()).toContain('masih memiliki data terkait'))
    expect(useToast().items.value).toHaveLength(0)
  })

  it('"Lihat detail" membuka /pegawai/:nip', async () => {
    const { wrapper, router } = await mountList()
    await selectRowAction(wrapper, `pegawai-actions-${first.nip}`, 'detail')
    await flushPromises()
    expect(router.currentRoute.value.path).toBe(`/pegawai/${first.nip}`)
  })

  it('"+ Data Pegawai" hanya Super Admin dan membuka dialog Tambah Pegawai (B-05)', async () => {
    const admin = await mountList()
    await admin.wrapper.get('[data-testid="add-pegawai"]').trigger('click')
    await flushPromises()
    expect(document.body.querySelector('[data-testid="tambah-pegawai-dialog"]')).not.toBeNull()
    expect(document.body.querySelector('[data-field="nip"]')).not.toBeNull()
    admin.wrapper.unmount()

    const { wrapper } = await mountList(Role.MENTERI)
    expect(wrapper.find('[data-testid="add-pegawai"]').exists()).toBe(false)
  })
})

describe('DaftarPegawaiPage — tampilan V5 (CR-200 D)', () => {
  it('D1: kotak cari Filter Kolom = UiSearchInput V5 (38 px, radius V5), bukan input search bawaan', async () => {
    const { wrapper } = await mountList()
    await wrapper.get('[data-testid="column-picker-trigger"]').trigger('click')
    await flushPromises()
    const cari = document.body.querySelector<HTMLInputElement>('[data-testid="column-picker-search"]')
    expect(cari?.classList.contains('rounded-v5-md')).toBe(true)
    expect(cari?.classList.contains('h-[2.375rem]')).toBe(true)
    expect(cari?.getAttribute('placeholder')).toBe('Cari kolom...')
    expect(document.body.querySelector(`label[for="${cari?.id}"]`)?.textContent).toBe('Cari kolom')
  })

  it('R1: popover Filter Kolom berjarak aman 16 px dari tepi layar dan tingginya dibatasi sisa ruang (bisa digulir)', async () => {
    const { wrapper } = await mountList()
    await wrapper.get('[data-testid="column-picker-trigger"]').trigger('click')
    await flushPromises()
    // collision-padding tidak dirender ke DOM (prop radix ke floating-ui): diperiksa di sumber komponen.
    expect(readFileSync(resolve(__dirname, '../components/PegawaiColumnPicker.vue'), 'utf-8')).toContain(':collision-padding="16"')
    const el = document.body.querySelector<HTMLElement>('[data-testid="column-picker"]')
    expect(el?.className).toContain('max-h-[var(--radix-popover-content-available-height)]')
    // CR-215: lebar popup 340 px (satu lajur), tetap dibatasi lebar layar.
    expect(el?.className).toContain('w-[min(21.25rem,calc(100vw-2rem))]')
  })

  it('CR-217: toolbar berurutan Cari · Filter · Filter Kolom · Ekspor; kepala kartu hanya "+ Data Pegawai"', async () => {
    const { wrapper } = await mountList()
    const toolbar = wrapper.get('[data-testid="pegawai-toolbar"]')
    const urutan = toolbar.findAll('input[type="search"], [data-testid="filter-trigger"], [data-testid="column-picker-trigger"], [data-testid="export-trigger"]')
    expect(urutan.map((e) => e.attributes('data-testid') ?? 'cari')).toEqual(['cari', 'filter-trigger', 'column-picker-trigger', 'export-trigger'])
    expect(toolbar.find('[data-testid="add-pegawai"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="pencarian-toggle"]').exists()).toBe(false)
    expect(wrapper.get('[data-testid="filter-trigger"]').attributes('aria-haspopup')).toBe('dialog')
    expect(wrapper.get('[data-testid="filter-trigger"]').classes()).toEqual(expect.arrayContaining(['w-full', 'sm:w-auto']))
  })

  it('D2: toolbar satu kolom di < sm (kontrol selebar kartu), satu baris di ≥ sm', async () => {
    const { wrapper } = await mountList()
    const toolbar = wrapper.get('[data-testid="pegawai-list-page"] input[type="search"]').element.closest('.flex-col.sm\\:flex-row')
    expect(toolbar).not.toBeNull()
    expect(wrapper.get('[data-testid="column-picker-trigger"]').classes()).toEqual(expect.arrayContaining(['w-full', 'sm:w-auto']))
  })

  it('CR-338: < sm Filter · Filter Kolom · Ekspor dalam satu baris (flex, tidak dilipat; < 360 px boleh turun baris); ≥ sm pembungkus contents', async () => {
    const { wrapper } = await mountList()
    const aksi = wrapper.get('[data-testid="pegawai-toolbar-aksi"]')
    expect(aksi.findAll('[data-testid="filter-trigger"], [data-testid="column-picker-trigger"], [data-testid="export-trigger"]').map((e) => e.attributes('data-testid'))).toEqual([
      'filter-trigger',
      'column-picker-trigger',
      'export-trigger',
    ])
    expect(aksi.classes()).toEqual(expect.arrayContaining(['flex', 'sm:contents', 'max-[359px]:flex-wrap', 'max-sm:[&_button]:whitespace-nowrap']))
    expect(aksi.find('input[type="search"]').exists()).toBe(false)
  })

  it('CR-338: role 8 tanpa Filter → baris aksi hanya Filter Kolom · Ekspor', async () => {
    const { wrapper } = await mountList(Role.PIMPINAN)
    const aksi = wrapper.get('[data-testid="pegawai-toolbar-aksi"]')
    expect(aksi.find('[data-testid="filter-trigger"]').exists()).toBe(false)
    expect(aksi.find('[data-testid="column-picker-trigger"]').exists()).toBe(true)
    expect(aksi.find('[data-testid="export-trigger"]').exists()).toBe(true)
  })

  it('D3: header satu baris berlatar opak (termasuk pojok Aksi) dengan garis bawah yang ikut menempel', async () => {
    const { wrapper } = await mountList()
    expect(wrapper.findAll('[data-testid="pegawai-table"] thead tr')).toHaveLength(1)
    const ths = wrapper.findAll('[data-testid="pegawai-table"] thead th')
    for (const th of ths) expect(th.classes()).toEqual(expect.arrayContaining(['bg-slate-50', 'shadow-[inset_0_-1px_0_rgb(226_232_240)]']))
    expect(ths.at(-1)?.classes()).toEqual(expect.arrayContaining(['sticky', 'right-0']))
  })

  it('D3: header sticky bersama (main.css) di atas isi ber-z-10 (avatar, sel Aksi) dan di bawah navbar (z-20)', () => {
    const css = readFileSync(resolve(__dirname, '../../../assets/main.css'), 'utf-8')
    const z = (sel: string): number => {
      const i = css.indexOf(`${sel} {`)
      expect(i).toBeGreaterThan(-1)
      return Number(/z-index:\s*(\d+)/.exec(css.slice(i, css.indexOf('}', i)))?.[1])
    }
    const header = z(':where(.table-fill) thead th')
    const pojok = z(':where(.table-fill) thead th:is(.sticky, .col-sticky-kiri)')
    expect(header).toBeGreaterThan(10)
    expect(pojok).toBeGreaterThan(header)
    expect(pojok).toBeLessThan(20)
  })
})

describe('DaftarPegawaiPage — tampilan V5 visual murni (CR-215)', () => {
  it('memuat pertama: UiTableSkeleton (role status, aria-busy) di dalam tabel; header kolom tetap ada', async () => {
    list.mockReturnValue(new Promise(() => undefined))
    const { wrapper } = await mountList()
    const kerangka = wrapper.get('[data-testid="pegawai-loading"] [data-ui="table-skeleton"]')
    expect(kerangka.attributes('role')).toBe('status')
    expect(kerangka.attributes('aria-busy')).toBe('true')
    expect(kerangka.attributes('aria-label')).toBe('Memuat data pegawai')
    expect(wrapper.findAll('[data-testid="pegawai-table"] thead th').length).toBeGreaterThan(1)
    expect(wrapper.find('[data-testid="pegawai-empty"]').exists()).toBe(false)
  })

  it('CR-336: memuat pertama juga menampilkan pil spinner "Memuat data pegawai…" (aria-hidden; label status di kerangka)', async () => {
    list.mockReturnValue(new Promise(() => undefined))
    const { wrapper } = await mountList()
    const pil = wrapper.get('[data-testid="pegawai-memuat"]')
    expect(pil.text()).toContain('Memuat data pegawai…')
    expect(pil.find('[data-ui="spinner"]').exists()).toBe(true)
    expect(pil.find('[role="status"]').exists()).toBe(false)
    expect(pil.get('[aria-hidden="true"]').text()).toContain('Memuat data pegawai')
    expect(wrapper.get('[data-testid="pegawai-table"]').attributes('aria-busy')).toBe('true')
  })

  it('CR-336: muat ulang (ganti baris per halaman): baris lama diredupkan + pil spinner role status; hilang sesudah respons', async () => {
    const { wrapper } = await mountList()
    expect(wrapper.find('[data-testid="pegawai-memuat"]').exists()).toBe(false)
    expect(wrapper.get('[data-testid="pegawai-table"]').attributes('aria-busy')).toBeUndefined()

    let selesai!: (v: never) => void
    list.mockReturnValue(new Promise((r) => (selesai = r)))
    await wrapper.get('[data-testid="pegawai-kaki"] [data-testid="pegawai-per-halaman"] select').setValue('25')
    await settle()

    const pil = wrapper.get('[data-testid="pegawai-memuat"]')
    expect(pil.get('[role="status"]').text()).toBe('Memuat data pegawai…')
    expect(pil.find('[data-ui="spinner"]').attributes('aria-hidden')).toBe('true')
    expect(wrapper.get('[data-testid="pegawai-table"]').attributes('aria-busy')).toBe('true')
    expect(rows(wrapper).every((r) => r.classes().includes('opacity-40'))).toBe(true)
    expect(rows(wrapper).length).toBeGreaterThan(0)

    selesai({ items: ITEMS, total: 57, page: 1, per_page: 25 } as never)
    await flushPromises()
    expect(wrapper.find('[data-testid="pegawai-memuat"]').exists()).toBe(false)
    expect(rows(wrapper).some((r) => r.classes().includes('opacity-40'))).toBe(false)
    expect(wrapper.get('[data-testid="pegawai-table"]').attributes('aria-busy')).toBeUndefined()
  })

  it('kosong (bawaan, tanpa kata kunci): UiStateMessage tipe no-data "Belum ada data pegawai" (CR-218: pesan per sebab)', async () => {
    list.mockResolvedValue({ items: [], total: 0, page: 1, per_page: 10 })
    const { wrapper } = await mountList()
    const pesan = wrapper.get('[data-testid="pegawai-empty"] [data-ui="state-message"]')
    expect(pesan.attributes('data-state')).toBe('no-data')
    expect(pesan.attributes('role')).toBe('status')
    expect(pesan.text()).toContain('Belum ada data pegawai')
  })

  it.each([
    [404, 'error', 'alert'],
    [501, 'no-data', 'status'],
  ])('galat %i: UiStateMessage tipe %s (role %s)', async (status, tipe, peran) => {
    list.mockRejectedValue(apiError(status))
    const { wrapper } = await mountList()
    const pesan = wrapper.get('[data-testid="pegawai-failure"] [data-ui="state-message"]')
    expect(pesan.attributes('data-state')).toBe(tipe)
    expect(pesan.attributes('role')).toBe(peran)
  })

  it('tombol "+ Data Pegawai" memakai varian primary, seragam dengan halaman lain (CR-357 U-18)', async () => {
    const { wrapper } = await mountList()
    expect(wrapper.get('[data-testid="add-pegawai"]').classes()).toContain('bg-brand-primary')
  })

  it('popup Filter Kolom: berjudul "Filter Kolom", tombol Tutup tetap ada, daftar satu lajur', async () => {
    const { wrapper } = await mountList()
    await wrapper.get('[data-testid="column-picker-trigger"]').trigger('click')
    await flushPromises()
    const el = document.body.querySelector<HTMLElement>('[data-testid="column-picker"]')
    expect(el?.querySelector('[data-testid="column-picker-title"]')?.textContent).toBe('Filter Kolom')
    // Catatan review CR-215: popup berlabel judulnya (aria-labelledby), bukan aria-label terpisah.
    expect(el?.getAttribute('aria-label')).toBeNull()
    expect(document.getElementById(el?.getAttribute('aria-labelledby') ?? '')?.textContent).toBe('Filter Kolom')
    expect(el?.querySelector('button[aria-label="Tutup"]')).not.toBeNull()
    expect(el?.innerHTML).not.toContain('columns-2')
  })

  it('Pencarian Lanjutan: kartu "Kriteria N" berlabel; penghubung = grup radio pil berlabel, bawaan DAN', async () => {
    vi.mocked(pegawaiService.katalogPencarian).mockResolvedValue(KATALOG)
    const { wrapper } = await mountList()
    await bukaFilter(wrapper, 'lanjutan')
    const baris0 = panel().get('[data-testid="pencarian-baris-0"]')
    expect(baris0.get('section').attributes('aria-label')).toBe('Kriteria 1')
    expect(baris0.text()).toContain('Kriteria 1')
    expect(baris0.find('[data-field="hubung"]').exists()).toBe(false)

    await klikPanel('pencarian-tambah')
    const hubung = panel().get('[data-testid="pencarian-baris-1"] [data-field="hubung"]')
    expect(hubung.element.tagName).toBe('FIELDSET')
    expect(hubung.get('legend').text()).toBe('Penghubung kriteria 1 dan 2')
    expect(hubung.findAll('input[type="radio"]').map((r) => r.attributes('value'))).toEqual(['AND', 'OR'])
    expect((hubung.get('input[value="AND"]').element as HTMLInputElement).checked).toBe(true)
    expect(hubung.text()).toContain('DAN (AND)')
    expect(hubung.text()).toContain('ATAU (OR)')
    expect(panel().find('[data-testid="pencarian-baris-1"] button[aria-label="Hapus kriteria 2"]').exists()).toBe(true)
  })
})

describe('DaftarPegawaiPage — R1 CR-217: satu permintaan per aksi dan 422 lambat di halaman > 1', () => {
  async function keHalaman3(wrapper: ReturnType<typeof mount>): Promise<void> {
    const tombol = wrapper.findAll('nav[aria-label="Paginasi"] button').find((b) => b.text() === '3')
    expect(tombol).toBeDefined()
    await tombol?.trigger('click')
    await settle()
    expect(list.mock.lastCall?.[0]).toMatchObject({ page: 3 })
  }

  it('S1: di halaman 3, Cari dengan 422 yang lambat (> 250 ms) → panel tetap terbuka dengan galat, tanpa chip, daftar sebelumnya pulih', async () => {
    vi.mocked(pegawaiService.katalogPencarian).mockResolvedValue(KATALOG)
    const pencarian = vi.mocked(pegawaiService.pencarian)
    pencarian.mockReset()
    pencarian.mockImplementation(
      () => new Promise((_, tolak) => setTimeout(() => tolak(apiError(422, { 'kriteria.0.nilai': ['Nilai wajib diisi (maksimal 255 karakter).'] })), 400)),
    )
    const { wrapper } = await mountList()
    await keHalaman3(wrapper)
    await bukaFilter(wrapper, 'lanjutan')
    await panel().get('[data-testid="pencarian-baris-0"] [data-field="jenis_rwy"] select').setValue('umum')
    await panel().get('[data-testid="pencarian-baris-0"] [data-field="atribut"] select').setValue('nama')
    list.mockClear()
    await panel().get('[data-testid="pencarian-lanjutan"]').trigger('submit')
    await wait(900)
    await flushPromises()

    expect(pencarian).toHaveBeenCalledTimes(1)
    expect(pencarian.mock.lastCall?.[1]).toMatchObject({ page: 1 })
    expect(panel().exists()).toBe(true)
    expect(panel().get('[data-testid="pencarian-baris-0"]').text()).toContain('Nilai wajib diisi')
    expect(wrapper.find('[data-testid="chip-lanjutan"]').exists()).toBe(false)
    expect(wrapper.get('[data-testid="chip-status"]').text()).toBe('Status: Aktif')
    // Sumber sebelumnya (daftar biasa) dimuat ulang tepat sekali dan barisnya tampil lagi.
    expect(list).toHaveBeenCalledTimes(1)
    expect(rows(wrapper)).toHaveLength(10)
    expect(wrapper.get('[data-testid="pegawai-toolbar"] input[type="search"]').attributes('disabled')).toBeUndefined()
  })

  it('S2: di halaman 3, Terapkan / × chip / Reset masing-masing mengirim tepat satu permintaan (halaman 1)', async () => {
    const options = vi.mocked(masterService.options)
    options.mockImplementation(async (entity: string) => (entity === 'jenis-pegawai' ? [{ id: '1', nama: 'PNS', parent: null }] : []))
    const { wrapper } = await mountList()

    await keHalaman3(wrapper)
    await bukaFilter(wrapper)
    await panel().get('[data-testid="pegawai-filter-jenis"] select').setValue('1')
    list.mockClear()
    await klikPanel('filter-terapkan')
    await settle()
    expect(list).toHaveBeenCalledTimes(1)
    expect(list.mock.lastCall?.[0]).toMatchObject({ page: 1, id_jenis_pegawai: '1' })

    await keHalaman3(wrapper)
    list.mockClear()
    await wrapper.get('[data-testid="chip-id_jenis_pegawai"] button').trigger('click')
    await settle()
    expect(list).toHaveBeenCalledTimes(1)
    expect(list.mock.lastCall?.[0]).toMatchObject({ page: 1, id_jenis_pegawai: '' })

    await wrapper.get('[data-testid="chip-status"] button').trigger('click')
    await settle()
    await keHalaman3(wrapper)
    list.mockClear()
    await wrapper.get('[data-testid="filter-reset"]').trigger('click')
    await settle()
    expect(list).toHaveBeenCalledTimes(1)
    expect(list.mock.lastCall?.[0]).toMatchObject({ page: 1, status: '1' })
    options.mockReset()
    options.mockResolvedValue([])
  })

  it('S3: ganti Unit Kerja ke unit lain lalu langsung Terapkan → Satuan Kerja unit lama tidak ikut terkirim', async () => {
    const options = vi.mocked(masterService.options)
    options.mockImplementation((entity: string) => {
      if (entity === 'unit') return Promise.resolve([{ id: '5', nama: 'Unit A', parent: null }, { id: '6', nama: 'Unit B', parent: null }])
      if (entity === 'satker') return Promise.resolve([{ id: '50', nama: 'Satker A1', parent: '5' }, { id: '60', nama: 'Satker B1', parent: '6' }])
      return Promise.resolve([])
    })
    const { wrapper } = await mountList()
    await bukaFilter(wrapper)
    await panel().get('[data-testid="pegawai-filter-unit"] select').setValue('5')
    await flushPromises()
    await panel().get('[data-testid="pegawai-filter-satker"] select').setValue('50')
    await flushPromises()
    // Unit diganti ke unit lain: satker milik unit lama dikosongkan seketika (sinkron). Terapkan langsung ditekan.
    await panel().get('[data-testid="pegawai-filter-unit"] select').setValue('6')
    list.mockClear()
    await klikPanel('filter-terapkan')
    await settle()
    expect(list).toHaveBeenCalledTimes(1)
    expect(list.mock.lastCall?.[0]).toMatchObject({ id_unit: '6', id_satker: '' })
    expect(wrapper.find('[data-testid="chip-id_satker"]').exists()).toBe(false)
    options.mockReset()
    options.mockResolvedValue([])
  })

  it('C2: kriteria yang sedang diisi tidak hilang saat pindah ke tab Filter Cepat lalu kembali', async () => {
    vi.mocked(pegawaiService.katalogPencarian).mockResolvedValue(KATALOG)
    const { wrapper } = await mountList()
    await bukaFilter(wrapper, 'lanjutan')
    await panel().get('[data-testid="pencarian-baris-0"] [data-field="jenis_rwy"] select').setValue('umum')
    await panel().get('[data-testid="pencarian-baris-0"] [data-field="atribut"] select').setValue('nama')
    await panel().get('[data-testid="pencarian-baris-0"] [data-field="nilai"] input').setValue('budi')
    await klikPanel('pencarian-tambah')
    await panel().findAll('[role="tab"]')[0].trigger('click')
    await flushPromises()
    expect(panel().find('[data-testid="filter-terapkan"]').exists()).toBe(true)
    expect(panel().get('[data-testid="pegawai-filter"]').isVisible()).toBe(true)
    await panel().findAll('[role="tab"]')[1].trigger('click')
    await flushPromises()
    expect(panel().findAll('[data-testid^="pencarian-baris-"]')).toHaveLength(2)
    expect((panel().get('[data-testid="pencarian-baris-0"] [data-field="nilai"] input').element as HTMLInputElement).value).toBe('budi')
  })
})

describe('DaftarPegawaiPage — urut judul kolom, kosong per sebab, toast (CR-218)', () => {
  const sortTh = (w: ReturnType<typeof mount>, kunci: string) => w.get(`[data-testid="urut-${kunci}"]`).element.closest('th') as HTMLElement

  it('H4: judul kolom ber-urut punya tombol + aria-sort; bawaan Nama/NIP naik; kolom tanpa kunci urut berjudul teks biasa', async () => {
    const { wrapper } = await mountList()
    expect(sortTh(wrapper, 'nama_nip').getAttribute('aria-sort')).toBe('ascending')
    for (const k of ['jabatan', 'satker', 'gol_ruang']) expect(sortTh(wrapper, k).getAttribute('aria-sort')).toBe('none')
    // Jenis Pegawai tidak punya kunci urut di server.
    expect(wrapper.find('[data-testid="urut-jenis_pegawai"]').exists()).toBe(false)
    const jenis = wrapper.findAll('[data-testid="pegawai-table"] thead th').find((th) => th.text() === 'Jenis Pegawai')
    expect(jenis?.attributes('aria-sort')).toBeUndefined()
    expect(jenis?.find('button').exists()).toBe(false)
    expect(wrapper.findAll('[data-testid="pegawai-table"] thead th').at(-1)?.text()).toBe('Aksi')
  })

  it('H4: klik judul kolom mengirim sort/order ke server (halaman kembali 1); klik lagi membalik arah; kolom lain mulai naik', async () => {
    const { wrapper } = await mountList()
    list.mockClear()
    await wrapper.get('[data-testid="urut-jabatan"]').trigger('click')
    await flushPromises()
    expect(list).toHaveBeenLastCalledWith(expect.objectContaining({ page: 1, sort: 'jabatan', order: 'asc', status: '1' }))
    expect(sortTh(wrapper, 'jabatan').getAttribute('aria-sort')).toBe('ascending')
    expect(sortTh(wrapper, 'nama_nip').getAttribute('aria-sort')).toBe('none')

    await wrapper.get('[data-testid="urut-jabatan"]').trigger('click')
    await flushPromises()
    expect(list).toHaveBeenLastCalledWith(expect.objectContaining({ sort: 'jabatan', order: 'desc' }))
    expect(sortTh(wrapper, 'jabatan').getAttribute('aria-sort')).toBe('descending')

    await wrapper.get('[data-testid="urut-satker"]').trigger('click')
    await flushPromises()
    expect(list).toHaveBeenLastCalledWith(expect.objectContaining({ sort: 'satker', order: 'asc' }))
    expect(list).toHaveBeenCalledTimes(3)
  })

  it('H4: kolom Unit Kerja (dipilih lewat Filter Kolom) ikut bisa diurutkan; urut juga dipakai pencarian lanjutan', async () => {
    vi.mocked(pegawaiService.katalogPencarian).mockResolvedValue(KATALOG)
    vi.mocked(pegawaiService.pencarian).mockResolvedValue({ items: ITEMS.slice(0, 2), total: 2, page: 1, per_page: 10 })
    const { wrapper } = await mountList()
    await wrapper.get('[data-testid="urut-gol_ruang"]').trigger('click')
    await flushPromises()
    await bukaFilter(wrapper, 'lanjutan')
    await panel().get('[data-testid="pencarian-baris-0"] [data-field="jenis_rwy"] select').setValue('umum')
    await panel().get('[data-testid="pencarian-baris-0"] [data-field="atribut"] select').setValue('nama')
    await panel().get('[data-testid="pencarian-baris-0"] [data-field="nilai"] input').setValue('budi')
    await panel().get('[data-testid="pencarian-lanjutan"]').trigger('submit')
    await flushPromises()
    expect(vi.mocked(pegawaiService.pencarian).mock.lastCall?.[1]).toEqual({ page: 1, per_page: 10, sort: 'gol_ruang', order: 'asc' })
    await wrapper.get('[data-testid="urut-gol_ruang"]').trigger('click')
    await flushPromises()
    expect(vi.mocked(pegawaiService.pencarian).mock.lastCall?.[1]).toEqual({ page: 1, per_page: 10, sort: 'gol_ruang', order: 'desc' })
  })

  it('H7: kosong karena kata kunci → "Pegawai tidak ditemukan" + "Hapus pencarian" (mengosongkan cari, fokus ke kotak cari); paginasi disembunyikan', async () => {
    const { wrapper } = await mountList()
    list.mockResolvedValue({ items: [], total: 0, page: 1, per_page: 10 })
    await wrapper.get('input[type="search"]').setValue('zzz')
    await settle()
    const pesan = wrapper.get('[data-testid="pegawai-empty"] [data-ui="state-message"]')
    expect(pesan.attributes('data-sebab')).toBe('cari')
    expect(pesan.text()).toContain('Pegawai tidak ditemukan')
    expect(wrapper.find('[data-testid="pegawai-kaki"]').exists()).toBe(false)
    list.mockResolvedValue({ items: ITEMS, total: 57, page: 1, per_page: 10 })
    await wrapper.get('[data-testid="kosong-hapus-pencarian"]').trigger('click')
    await settle()
    expect(list.mock.lastCall?.[0]).toMatchObject({ search: undefined })
    expect(rows(wrapper)).toHaveLength(10)
    expect(document.activeElement).toBe(wrapper.get('[data-testid="pegawai-toolbar"] input[type="search"]').element)
    expect(wrapper.find('[data-testid="pegawai-kaki"]').exists()).toBe(true)
  })

  it('H7: kosong karena filter → "Tidak ada pegawai yang cocok" + "Reset" (kembali ke Status: Aktif)', async () => {
    const { wrapper } = await mountList()
    list.mockResolvedValue({ items: [], total: 0, page: 1, per_page: 10 })
    await bukaFilter(wrapper)
    await panel().get('[data-testid="pegawai-filter-status"] input[value="2"]').setValue(true)
    await klikPanel('filter-terapkan')
    const pesan = wrapper.get('[data-testid="pegawai-empty"] [data-ui="state-message"]')
    expect(pesan.attributes('data-sebab')).toBe('filter')
    expect(pesan.text()).toContain('Tidak ada pegawai yang cocok')
    await wrapper.get('[data-testid="kosong-reset"]').trigger('click')
    await flushPromises()
    expect(list.mock.lastCall?.[0]).toMatchObject({ status: '1' })
  })

  it('H7: kosong karena pencarian lanjutan → "Tidak ada pegawai yang memenuhi kriteria" + "Ubah Kriteria" (membuka panel di tab Pencarian Lanjutan)', async () => {
    vi.mocked(pegawaiService.katalogPencarian).mockResolvedValue(KATALOG)
    vi.mocked(pegawaiService.pencarian).mockResolvedValue({ items: [], total: 0, page: 1, per_page: 10 })
    const { wrapper } = await mountList()
    await bukaFilter(wrapper, 'lanjutan')
    await panel().get('[data-testid="pencarian-baris-0"] [data-field="jenis_rwy"] select').setValue('umum')
    await panel().get('[data-testid="pencarian-baris-0"] [data-field="atribut"] select').setValue('nama')
    await panel().get('[data-testid="pencarian-baris-0"] [data-field="nilai"] input').setValue('budi')
    await panel().get('[data-testid="pencarian-lanjutan"]').trigger('submit')
    await flushPromises()
    const pesan = wrapper.get('[data-testid="pegawai-empty"] [data-ui="state-message"]')
    expect(pesan.attributes('data-sebab')).toBe('lanjutan')
    expect(pesan.text()).toContain('Tidak ada pegawai yang memenuhi kriteria')
    await wrapper.get('[data-testid="kosong-ubah-kriteria"]').trigger('click')
    await flushPromises()
    expect(panel().findAll('[role="tab"]')[1].attributes('aria-selected')).toBe('true')
    expect(panel().findAll('[data-testid^="pencarian-baris-"]')).toHaveLength(1)
  })

  it('H7: belum ada data → tombol "+ Data Pegawai" hanya role 1 dan membuka dialog Tambah; role 3 tanpa tombol; role 8 kosong tanpa kata kunci = belum ada data', async () => {
    list.mockResolvedValue({ items: [], total: 0, page: 1, per_page: 10 })
    const admin = await mountList()
    expect(admin.wrapper.get('[data-testid="pegawai-empty"] [data-ui="state-message"]').attributes('data-sebab')).toBe('belum-ada')
    await admin.wrapper.get('[data-testid="kosong-tambah"]').trigger('click')
    await flushPromises()
    expect(document.body.querySelector('[data-field="nip"]')).not.toBeNull()
    admin.wrapper.unmount()
    document.body.innerHTML = ''

    const satker = await mountList(Role.ADMIN_SATKER)
    expect(satker.wrapper.find('[data-testid="kosong-tambah"]').exists()).toBe(false)
    satker.wrapper.unmount()
    document.body.innerHTML = ''

    const pimpinan = await mountList(Role.PIMPINAN)
    expect(pimpinan.wrapper.get('[data-testid="pegawai-empty"] [data-ui="state-message"]').attributes('data-sebab')).toBe('belum-ada')
  })

  it('H6: gagal ekspor → toast galat (teks tetap), bukan pemberitahuan di halaman', async () => {
    vi.mocked(pegawaiService.ekspor).mockRejectedValue(apiError(500))
    const { wrapper } = await mountList()
    await pilihFormat('xlsx')
    const galat = useToast().items.value.filter((t) => t.type === 'error').map((t) => t.message)
    expect(galat).toHaveLength(1)
    expect(galat[0]).toMatch(/^Gagal mengekspor: /)
    expect(wrapper.text()).not.toContain('Gagal mengekspor')
  })
})

describe('DaftarPegawaiPage — catatan review CR-217 R1 (dikerjakan di CR-218)', () => {
  const katalog = () => vi.mocked(pegawaiService.katalogPencarian)

  it('katalog pencarian lanjutan baru di-GET saat tab Pencarian Lanjutan pertama kali dibuka, sekali per pembukaan panel', async () => {
    katalog().mockReset()
    katalog().mockResolvedValue(KATALOG)
    const { wrapper } = await mountList()
    await bukaFilter(wrapper)
    expect(katalog()).not.toHaveBeenCalled()
    expect(panel().find('[data-testid="pencarian-lanjutan"]').exists()).toBe(false)
    await klikPanel('filter-terapkan')
    expect(katalog()).not.toHaveBeenCalled()

    await bukaFilter(wrapper, 'lanjutan')
    expect(katalog()).toHaveBeenCalledTimes(1)
    await panel().get('[data-testid="pencarian-baris-0"] [data-field="jenis_rwy"] select').setValue('umum')
    await panel().findAll('[role="tab"]')[0].trigger('click')
    await panel().findAll('[role="tab"]')[1].trigger('click')
    await flushPromises()
    // Pindah tab tidak memuat ulang katalog dan tidak menghapus isi.
    expect(katalog()).toHaveBeenCalledTimes(1)
    expect((panel().get('[data-testid="pencarian-baris-0"] [data-field="jenis_rwy"] select').element as HTMLSelectElement).value).toBe('umum')
  })

  it('Cari gagal 500 → bukan sukses: panel tetap terbuka dengan pesan, tanpa chip lanjutan, filter cepat tidak ter-reset, daftar sebelumnya pulih', async () => {
    const options = vi.mocked(masterService.options)
    options.mockImplementation(async (entity: string) => (entity === 'jenis-pegawai' ? [{ id: '1', nama: 'PNS', parent: null }] : []))
    katalog().mockResolvedValue(KATALOG)
    vi.mocked(pegawaiService.pencarian).mockReset()
    vi.mocked(pegawaiService.pencarian).mockRejectedValue(apiError(500))
    const { wrapper } = await mountList()
    await bukaFilter(wrapper)
    await panel().get('[data-testid="pegawai-filter-jenis"] select').setValue('1')
    await klikPanel('filter-terapkan')
    await bukaFilter(wrapper, 'lanjutan')
    await panel().get('[data-testid="pencarian-baris-0"] [data-field="jenis_rwy"] select').setValue('umum')
    await panel().get('[data-testid="pencarian-baris-0"] [data-field="atribut"] select').setValue('nama')
    await panel().get('[data-testid="pencarian-baris-0"] [data-field="nilai"] input').setValue('budi')
    list.mockClear()
    await panel().get('[data-testid="pencarian-lanjutan"]').trigger('submit')
    await flushPromises()

    expect(panel().exists()).toBe(true)
    expect(panel().get('[data-testid="pencarian-galat"]').text().length).toBeGreaterThan(0)
    expect(wrapper.find('[data-testid="chip-lanjutan"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="pegawai-failure"]').exists()).toBe(false)
    // Filter cepat yang berlaku tetap (Jenis Pegawai: PNS) dan daftar dimuat ulang darinya tepat sekali.
    expect(wrapper.get('[data-testid="chip-id_jenis_pegawai"]').text()).toBe('Jenis Pegawai: PNS')
    expect(list).toHaveBeenCalledTimes(1)
    expect(list.mock.lastCall?.[0]).toMatchObject({ id_jenis_pegawai: '1', status: '1' })
    expect(rows(wrapper)).toHaveLength(10)
    // Kriteria yang diisi tidak hilang, bisa diperbaiki dan dicoba lagi.
    expect((panel().get('[data-testid="pencarian-baris-0"] [data-field="nilai"] input').element as HTMLInputElement).value).toBe('budi')
    options.mockReset()
    options.mockResolvedValue([])
  })

  it('pantauan halaman: sesudah aksi segera di halaman 3, pindah halaman berikutnya tetap memuat (flag tidak tertinggal)', async () => {
    const { wrapper } = await mountList()
    const ke = async (n: string) => {
      await wrapper.findAll('nav[aria-label="Paginasi"] button').find((b) => b.text() === n)?.trigger('click')
      await settle()
    }
    await ke('3')
    await wrapper.get('[data-testid="chip-status"] button').trigger('click')
    await settle()
    list.mockClear()
    await ke('2')
    expect(list).toHaveBeenCalledTimes(1)
    expect(list.mock.lastCall?.[0]).toMatchObject({ page: 2 })
    // Aksi segera di halaman 1 (page tidak berubah) lalu pindah halaman: tetap satu muat per langkah.
    await ke('1')
    list.mockClear()
    await wrapper.get('[data-testid="chip-status"] button').trigger('click')
    await settle()
    expect(list).toHaveBeenCalledTimes(1)
    await ke('2')
    expect(list).toHaveBeenCalledTimes(2)
    expect(list.mock.lastCall?.[0]).toMatchObject({ page: 2 })
  })

})

describe('DaftarPegawaiPage — R1 CR-218', () => {
  const hapusBarisPertama = async (wrapper: ReturnType<typeof mount>, nip: string): Promise<void> => {
    await selectRowAction(wrapper, `pegawai-actions-${nip}`, 'hapus')
    await flushPromises()
    ;[...document.body.querySelectorAll<HTMLButtonElement>('button')].find((b) => b.textContent?.includes('Ya, hapus'))?.click()
  }

  it('S1: role 8 (tanpa filter) — klik judul kolom mengirim sort/order ke daftar dan ke ekspor bersama status Aktif (CR-355); unit/satker/jenis tetap tidak dikirim', async () => {
    const klik = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => undefined)
    Object.assign(URL, { createObjectURL: vi.fn(() => 'blob:x'), revokeObjectURL: vi.fn() })
    vi.mocked(pegawaiService.ekspor).mockReset()
    vi.mocked(pegawaiService.ekspor).mockResolvedValue({ blob: new Blob(['x']), nama: 'daftar.xlsx' })
    const { wrapper } = await mountList(Role.PIMPINAN)
    list.mockClear()
    await wrapper.get('[data-testid="urut-jabatan"]').trigger('click')
    await wrapper.get('[data-testid="urut-jabatan"]').trigger('click')
    await flushPromises()
    expect(list).toHaveBeenLastCalledWith({ page: 1, per_page: 10, search: undefined, status: '1', sort: 'jabatan', order: 'desc' })
    expect((wrapper.get('[data-testid="urut-jabatan"]').element.closest('th') as HTMLElement).getAttribute('aria-sort')).toBe('descending')
    await pilihFormat('xlsx')
    expect(vi.mocked(pegawaiService.ekspor).mock.lastCall?.[2]).toEqual({ search: undefined, status: '1', sort: 'jabatan', order: 'desc' })
    klik.mockRestore()
  })

  it('R4: ekspor pencarian lanjutan mengikuti urutan judul kolom yang sedang berlaku', async () => {
    const klik = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => undefined)
    Object.assign(URL, { createObjectURL: vi.fn(() => 'blob:x'), revokeObjectURL: vi.fn() })
    vi.mocked(pegawaiService.katalogPencarian).mockResolvedValue(KATALOG)
    vi.mocked(pegawaiService.pencarian).mockReset()
    vi.mocked(pegawaiService.pencarian).mockResolvedValue({ items: ITEMS.slice(0, 2), total: 2, page: 1, per_page: 10 })
    vi.mocked(pegawaiService.eksporPencarian).mockReset()
    vi.mocked(pegawaiService.eksporPencarian).mockResolvedValue({ blob: new Blob(['x']), nama: 'pencarian.xlsx' })
    const { wrapper } = await mountList()
    await bukaFilter(wrapper, 'lanjutan')
    await panel().get('[data-testid="pencarian-baris-0"] [data-field="jenis_rwy"] select').setValue('umum')
    await panel().get('[data-testid="pencarian-baris-0"] [data-field="atribut"] select').setValue('nama')
    await panel().get('[data-testid="pencarian-baris-0"] [data-field="nilai"] input').setValue('budi')
    await panel().get('[data-testid="pencarian-lanjutan"]').trigger('submit')
    await flushPromises()
    await wrapper.get('[data-testid="urut-satker"]').trigger('click')
    await wrapper.get('[data-testid="urut-satker"]').trigger('click')
    await flushPromises()
    await pilihFormat('xlsx')
    expect(vi.mocked(pegawaiService.eksporPencarian).mock.lastCall?.[3]).toEqual({ sort: 'satker', order: 'desc' })
    klik.mockRestore()
  })

  it('S2: hapus baris terakhir di halaman terakhir → mundur ke halaman terakhir (satu muat ulang), paginasi tetap ada, bukan "Belum ada data"', async () => {
    // 21 data, 10 per halaman: halaman 3 berisi 1 baris.
    list.mockImplementation(async (q) => {
      if (q.page === 3) return { items: ITEMS.slice(0, 1), total: 21, page: 3, per_page: 10 }
      return { items: ITEMS, total: 21, page: q.page, per_page: 10 }
    })
    hapus.mockResolvedValue({ deleted: true, soft_delete: false, item: ITEMS[0] as never })
    const { wrapper } = await mountList()
    await wrapper.findAll('nav[aria-label="Paginasi"] button').find((b) => b.text() === '3')?.trigger('click')
    await settle()
    expect(rows(wrapper)).toHaveLength(1)

    // Sesudah hapus: halaman 3 kosong tetapi total 20 → halaman terakhir = 2.
    list.mockImplementation(async (q) => {
      if (q.page >= 3) return { items: [], total: 20, page: q.page, per_page: 10 }
      return { items: ITEMS, total: 20, page: q.page, per_page: 10 }
    })
    list.mockClear()
    await hapusBarisPertama(wrapper, ITEMS[0].nip)
    await vi.waitFor(() => expect(hapus).toHaveBeenCalled())
    await settle()
    await settle()
    expect(list.mock.calls.map((c) => c[0].page)).toEqual([3, 2])
    expect(rows(wrapper)).toHaveLength(10)
    expect(wrapper.find('[data-testid="pegawai-empty"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="pegawai-kaki"] nav[aria-label="Paginasi"]').exists()).toBe(true)
    expect(wrapper.get('[data-testid="pegawai-kaki"]').text()).toContain('dari 20 data')
  })

  it('S2: kaki tabel mengikuti total — kosong sungguhan (total 0) tanpa kaki', async () => {
    list.mockResolvedValue({ items: [], total: 0, page: 1, per_page: 10 })
    const { wrapper } = await mountList()
    expect(wrapper.find('[data-testid="pegawai-kaki"]').exists()).toBe(false)
    expect(wrapper.get('[data-testid="pegawai-empty"] [data-ui="state-message"]').attributes('data-sebab')).toBe('belum-ada')
  })

  it('R1: pemberitahuan "Gagal menghapus…" dari percobaan sebelumnya hilang saat hapus berikutnya dikonfirmasi dan berhasil', async () => {
    hapus.mockRejectedValueOnce(apiError(422, { nip: ['Pegawai tidak dapat dihapus karena masih memiliki data terkait (riwayat, jabatan, akun, dll.).'] }))
    const { wrapper } = await mountList()
    await hapusBarisPertama(wrapper, ITEMS[0].nip)
    await vi.waitFor(() => expect(wrapper.text()).toContain('Gagal menghapus pegawai'))
    hapus.mockResolvedValue({ deleted: true, soft_delete: false, item: ITEMS[1] as never })
    await hapusBarisPertama(wrapper, ITEMS[1].nip)
    await vi.waitFor(() => expect(useToast().items.value.some((t) => t.type === 'success')).toBe(true))
    expect(wrapper.text()).not.toContain('Gagal menghapus pegawai')
  })

  it('R2: sebab kosong memakai kata kunci yang sudah diterapkan, bukan ketikan yang belum dimuat', async () => {
    list.mockResolvedValue({ items: [], total: 0, page: 1, per_page: 10 })
    const { wrapper } = await mountList()
    const sebab = () => wrapper.get('[data-testid="pegawai-empty"] [data-ui="state-message"]').attributes('data-sebab')
    expect(sebab()).toBe('belum-ada')
    await wrapper.get('input[type="search"]').setValue('zzz')
    // Belum lewat debounce: daftar kosong ini masih hasil tanpa kata kunci.
    expect(sebab()).toBe('belum-ada')
    await settle()
    expect(sebab()).toBe('cari')
  })
})

describe('DaftarPegawaiPage — kosong tidak tampil sebelum data dimuat (CR-267)', () => {
  type ListRes = Awaited<ReturnType<typeof pegawaiService.list>>

  async function mountTanpaTunggu() {
    loginAs(Role.SUPER_ADMIN)
    const router = createShellRouter()
    await router.push('/pegawai')
    await router.isReady()
    return mount(DaftarPegawaiPage, { global: { plugins: [router] }, attachTo: document.body })
  }

  it('render pertama dan selama daftar tertunda: bukan teks kosong; sesudah respons kosong: teks kosong', async () => {
    let selesai!: (v: ListRes) => void
    list.mockReturnValue(new Promise((r) => (selesai = r)))
    const w = await mountTanpaTunggu()

    expect(w.find('[data-testid="pegawai-empty"]').exists()).toBe(false)
    await flushPromises()
    expect(list).toHaveBeenCalled()
    expect(w.find('[data-testid="pegawai-empty"]').exists()).toBe(false)
    expect(w.find('[data-testid="pegawai-loading"]').exists()).toBe(true)

    selesai({ items: [], total: 0, page: 1, per_page: 10 } as ListRes)
    await flushPromises()
    expect(w.find('[data-testid="pegawai-empty"]').exists()).toBe(true)
  })

  it('galat muat: hanya pesan galat, tanpa teks kosong', async () => {
    list.mockRejectedValue(apiError(500))
    const w = await mountTanpaTunggu()
    await flushPromises()
    expect(w.find('[data-testid="pegawai-failure"]').exists()).toBe(true)
    expect(w.find('[data-testid="pegawai-empty"]').exists()).toBe(false)
  })
})

describe('DaftarPegawaiPage — filter & tampilan (CR-298)', () => {
  const options = vi.mocked(masterService.options)
  const MASTER: Record<string, { id: string; nama: string; parent: string | null }[]> = {
    unit: [{ id: '5', nama: 'Unit A', parent: null }, { id: '6', nama: 'Unit B', parent: null }],
    satker: [{ id: '50', nama: 'Satker A1', parent: '5' }, { id: '51', nama: 'Satker A2', parent: '5' }, { id: '60', nama: 'Satker B1', parent: '6' }],
    'group-jabatan': [{ id: '1', nama: 'Struktural', parent: null }, { id: '2', nama: 'Fungsional', parent: null }],
    // CR-298 lanjutan: sub group dimuat sekali tanpa induk (semua sub group + group induknya).
    'sub-group-jabatan': [{ id: '11', nama: 'Eselon III', parent: '1' }, { id: '12', nama: 'Eselon IV', parent: '1' }, { id: '21', nama: 'Pranata Komputer', parent: '2' }],
    'jenis-pegawai': [{ id: '1', nama: 'PNS', parent: null }],
  }

  beforeEach(() => {
    options.mockReset()
    options.mockImplementation(async (entity: string) => MASTER[entity] ?? [])
  })
  afterEach(() => {
    options.mockReset()
    options.mockResolvedValue([])
  })

  const pilih = async (testid: string, nilai: string) => {
    await panel().get(`[data-testid="${testid}"] select`).setValue(nilai)
    await flushPromises()
  }
  const nilai = (testid: string) => (panel().get(`[data-testid="${testid}"] select`).element as HTMLSelectElement).value
  const opsi = (testid: string) => panel().findAll(`[data-testid="${testid}"] option`).map((o) => o.text()).filter((t) => t !== '')
  const chip = (w: ReturnType<typeof mount>) => w.findAll('[data-testid="filter-chips"] [data-ui="chip"]').map((c) => c.text())

  it('Satuan Kerja aktif tanpa Unit Kerja: semua satker berlabel "Unit — Satker"; memilih satker mengisi unit induknya', async () => {
    const { wrapper } = await mountList()
    await bukaFilter(wrapper)
    expect(panel().get('[data-testid="pegawai-filter-satker"] select').attributes('disabled')).toBeUndefined()
    expect(opsi('pegawai-filter-satker')).toEqual(expect.arrayContaining(['Unit A — Satker A1', 'Unit A — Satker A2', 'Unit B — Satker B1']))

    await pilih('pegawai-filter-satker', '60')
    expect(nilai('pegawai-filter-unit')).toBe('6')
    expect(nilai('pegawai-filter-satker')).toBe('60')
    // Unit terpilih: daftar satker menyempit ke unit itu, tanpa awalan nama unit.
    expect(opsi('pegawai-filter-satker')).toEqual(expect.arrayContaining(['Satker B1']))
    expect(opsi('pegawai-filter-satker')).not.toEqual(expect.arrayContaining(['Unit A — Satker A1']))

    list.mockClear()
    await klikPanel('filter-terapkan')
    expect(list).toHaveBeenLastCalledWith(expect.objectContaining({ id_unit: '6', id_satker: '60' }))
    expect(chip(wrapper)).toEqual(['Status: Aktif', 'Unit Kerja: Unit B', 'Satuan Kerja: Satker B1'])
  })

  it('mengganti Unit ke unit lain mengosongkan Satker yang tidak cocok; kembali ke "Semua unit" mempertahankan Satker', async () => {
    const { wrapper } = await mountList()
    await bukaFilter(wrapper)
    await pilih('pegawai-filter-unit', '5')
    await pilih('pegawai-filter-satker', '51')
    await pilih('pegawai-filter-unit', '6')
    expect(nilai('pegawai-filter-satker')).toBe('')

    await pilih('pegawai-filter-satker', '60')
    await pilih('pegawai-filter-unit', '')
    expect(nilai('pegawai-filter-satker')).toBe('')
  })

  it('Unit Kerja, Satuan Kerja, Group Jabatan, dan Sub Group Jabatan bisa dicari (kolom ketik role combobox)', async () => {
    const { wrapper } = await mountList()
    await bukaFilter(wrapper)
    for (const id of ['pegawai-filter-unit', 'pegawai-filter-satker', 'pegawai-filter-group', 'pegawai-filter-sub-group']) {
      expect(panel().find(`[data-testid="${id}"] input[role="combobox"]`).exists(), id).toBe(true)
    }
    expect(panel().find('[data-testid="pegawai-filter-jenis"] input[role="combobox"]').exists()).toBe(false)
  })

  it('Sub Group Jabatan tidak terkunci: tanpa Group semua sub group berlabel "Group — Sub Group"; memilih sub group mengisi group induknya', async () => {
    const { wrapper } = await mountList()
    await bukaFilter(wrapper)
    const sub = panel().get('[data-testid="pegawai-filter-sub-group"]')
    expect(sub.get('select').attributes('disabled')).toBeUndefined()
    expect(sub.get('input[role="combobox"]').attributes('placeholder')).toBe('Semua')
    expect(panel().text()).not.toContain('Pilih group jabatan dulu')
    expect(opsi('pegawai-filter-sub-group')).toEqual(expect.arrayContaining(['Struktural — Eselon III', 'Struktural — Eselon IV', 'Fungsional — Pranata Komputer']))
    // Dimuat sekali tanpa induk; tidak ada muat per group.
    expect(options).toHaveBeenCalledWith('sub-group-jabatan', undefined)

    await pilih('pegawai-filter-sub-group', '21')
    expect(nilai('pegawai-filter-group')).toBe('2')
    expect(nilai('pegawai-filter-sub-group')).toBe('21')
    // Group terpilih: daftar menyempit ke group itu, tanpa awalan nama group.
    expect(opsi('pegawai-filter-sub-group')).toEqual(expect.arrayContaining(['Pranata Komputer']))
    expect(opsi('pegawai-filter-sub-group')).not.toEqual(expect.arrayContaining(['Struktural — Eselon III']))
    expect(options).not.toHaveBeenCalledWith('sub-group-jabatan', '2')

    list.mockClear()
    await klikPanel('filter-terapkan')
    expect(list).toHaveBeenLastCalledWith(expect.objectContaining({ id_group_jabatan: '2', id_sub_group_jabatan: '21' }))
    expect(chip(wrapper)).toEqual(['Status: Aktif', 'Group Jabatan: Fungsional', 'Sub Group Jabatan: Pranata Komputer'])
  })

  it('mengganti Group ke group lain mengosongkan Sub Group yang bukan miliknya; sub group milik group yang sama dipertahankan', async () => {
    const { wrapper } = await mountList()
    await bukaFilter(wrapper)
    await pilih('pegawai-filter-group', '1')
    await pilih('pegawai-filter-sub-group', '12')
    expect(nilai('pegawai-filter-group')).toBe('1')
    await pilih('pegawai-filter-group', '2')
    expect(nilai('pegawai-filter-sub-group')).toBe('')

    await pilih('pegawai-filter-sub-group', '21')
    await pilih('pegawai-filter-group', '')
    expect(nilai('pegawai-filter-sub-group')).toBe('')
  })

  it('Group dan Sub Group tetap draf sampai Terapkan; chip ikut; × group melepas sub group', async () => {
    const { wrapper } = await mountList()
    await bukaFilter(wrapper)

    list.mockClear()
    await pilih('pegawai-filter-group', '2')
    expect(opsi('pegawai-filter-sub-group')).toEqual(expect.arrayContaining(['Pranata Komputer']))
    await pilih('pegawai-filter-sub-group', '21')
    // Ganti group mengosongkan sub group milik group lama.
    await pilih('pegawai-filter-group', '1')
    expect(nilai('pegawai-filter-sub-group')).toBe('')
    await pilih('pegawai-filter-sub-group', '11')
    await settle()
    expect(list).not.toHaveBeenCalled()
    expect(chip(wrapper)).toEqual(['Status: Aktif'])

    await klikPanel('filter-terapkan')
    expect(list).toHaveBeenLastCalledWith(expect.objectContaining({ page: 1, id_group_jabatan: '1', id_sub_group_jabatan: '11' }))
    expect(chip(wrapper)).toEqual(['Status: Aktif', 'Group Jabatan: Struktural', 'Sub Group Jabatan: Eselon III'])
    expect(wrapper.get('[data-testid="filter-jumlah"]').text()).toBe('3')

    list.mockClear()
    await wrapper.get('[data-testid="chip-id_sub_group_jabatan"] [data-ui="chip-remove"]').trigger('click')
    await flushPromises()
    expect(list).toHaveBeenLastCalledWith(expect.objectContaining({ id_group_jabatan: '1', id_sub_group_jabatan: '' }))
    expect(chip(wrapper)).toEqual(['Status: Aktif', 'Group Jabatan: Struktural'])

    await bukaFilter(wrapper)
    await pilih('pegawai-filter-sub-group', '12')
    await klikPanel('filter-terapkan')
    list.mockClear()
    await wrapper.get('[data-testid="chip-id_group_jabatan"] [data-ui="chip-remove"]').trigger('click')
    await flushPromises()
    expect(list).toHaveBeenLastCalledWith(expect.objectContaining({ id_group_jabatan: '', id_sub_group_jabatan: '' }))
    expect(chip(wrapper)).toEqual(['Status: Aktif'])
  })

  it('Reset draf mengosongkan group dan sub group; ekspor memakai filter group yang berlaku', async () => {
    vi.mocked(pegawaiService.ekspor).mockResolvedValue({ blob: new Blob(['x']), filename: 'daftar.xlsx' } as never)
    const { wrapper } = await mountList()
    await bukaFilter(wrapper)
    await pilih('pegawai-filter-group', '2')
    await pilih('pegawai-filter-sub-group', '21')
    await klikPanel('filter-terapkan')
    await pilihFormat('xlsx')
    expect(vi.mocked(pegawaiService.ekspor).mock.lastCall?.[2]).toMatchObject({ id_group_jabatan: '2', id_sub_group_jabatan: '21' })

    await bukaFilter(wrapper)
    await klikPanel('filter-reset-draf')
    expect(nilai('pegawai-filter-group')).toBe('')
    expect(nilai('pegawai-filter-sub-group')).toBe('')
  })

  it('Baris per halaman: 10 / 25 / 50 / 100 / Semua; "Semua" mengirim per_page=semua dan kembali ke halaman 1', async () => {
    list.mockResolvedValue({ items: ITEMS, total: 57, page: 1, per_page: 10 })
    const { wrapper } = await mountList()
    const pemilih = wrapper.get('[data-testid="pegawai-per-halaman"]')
    expect(pemilih.findAll('option').filter((o) => o.attributes('value') !== '').map((o) => [o.attributes('value'), o.text()])).toEqual([['10', '10'], ['25', '25'], ['50', '50'], ['100', '100'], ['semua', 'Semua']])

    list.mockClear()
    await pemilih.get('select').setValue('100')
    await settle()
    expect(list).toHaveBeenLastCalledWith(expect.objectContaining({ page: 1, per_page: 100 }))

    list.mockResolvedValue({ items: ITEMS, total: 57, page: 1, per_page: 20000 })
    await pemilih.get('select').setValue('semua')
    await settle()
    expect(list).toHaveBeenLastCalledWith(expect.objectContaining({ page: 1, per_page: 'semua' }))
    // Satu halaman: tombol halaman berikutnya nonaktif, teks rentang sampai total.
    expect(wrapper.get('[aria-label="Halaman berikutnya"]').attributes('disabled')).toBeDefined()
    expect(wrapper.get('[data-testid="pegawai-kaki"]').text()).toContain('57')
  })

  it('Pencarian Lanjutan: dropdown Jenis Riwayat, Jenis Data, dan Atribut bisa dicari', async () => {
    vi.mocked(pegawaiService.katalogPencarian).mockResolvedValue(KATALOG as never)
    const { wrapper } = await mountList()
    await bukaFilter(wrapper, 'lanjutan')
    for (const field of ['jenis_rwy', 'jenis_data', 'atribut']) {
      expect(panel().find(`[data-field="${field}"] input[role="combobox"]`).exists(), field).toBe(true)
    }
    expect(panel().find('[data-field="operator"] input[role="combobox"]').exists()).toBe(false)
  })
})

describe('DaftarPegawaiPage — Periode SKP Periodik (CR-308, K-5; R1 daftar periode dari server)', () => {
  it('pilihan "SKP Periodik" (daftar periode server) berlaku lewat Terapkan; chip berlabel periode; kolom SKP tampil + ikut ekspor; × chip menghapus', async () => {
    const klik = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => undefined)
    vi.mocked(pegawaiService.ekspor).mockResolvedValue({ blob: new Blob(['x']), nama: 'daftar_pegawai_1.xlsx' })
    list.mockResolvedValue({ items: [{ ...ITEMS[0], skp_periode_awal: '2026-10-01', skp_hasil_akhir: 'Baik' }], total: 1, page: 1, per_page: 10 } as never)
    const { wrapper } = await mountList()
    expect(headers(wrapper)).not.toContain('Nilai Akhir SKP Periodik')

    await bukaFilter(wrapper)
    const pilihan = wrapper.findAllComponents({ name: 'UiSelect' }).find((c) => c.props('label') === 'SKP Periodik')
    expect(pilihan).toBeDefined()
    expect((pilihan!.props('options') as { label: string }[]).map((o) => o.label)).toEqual(['November 2026', 'Triwulan IV 2026'])
    pilihan!.vm.$emit('update:modelValue', 'p-2026-tw4')
    await flushPromises()
    expect(list.mock.lastCall?.[0]).not.toMatchObject({ periode_skp: 'p-2026-tw4' }) // masih draf
    await klikPanel('filter-terapkan')

    expect(list.mock.lastCall?.[0]).toMatchObject({ page: 1, periode_skp: 'p-2026-tw4' })
    expect(wrapper.get('[data-testid="chip-periode_skp"]').text()).toBe('SKP Periodik: Triwulan IV 2026')
    expect(headers(wrapper)).toEqual(expect.arrayContaining(['Periode Awal SKP Periodik', 'Periode Akhir SKP Periodik', 'Nilai Sasaran Kerja Periodik', 'Nilai Perilaku Kerja Periodik', 'Nilai Akhir SKP Periodik']))
    expect(wrapper.get(`[data-testid="pegawai-row-${ITEMS[0].nip}"]`).text()).toContain('Baik')

    await pilihFormat('xlsx')
    expect(vi.mocked(pegawaiService.ekspor).mock.lastCall?.[1]).toEqual(expect.arrayContaining(['skp_periode_awal', 'skp_hasil_akhir']))
    expect(vi.mocked(pegawaiService.ekspor).mock.lastCall?.[2]).toMatchObject({ periode_skp: 'p-2026-tw4' })

    await wrapper.get('[data-testid="chip-periode_skp"] button').trigger('click')
    await flushPromises()
    expect(list.mock.lastCall?.[0]).toMatchObject({ periode_skp: '' })
    expect(headers(wrapper)).not.toContain('Nilai Akhir SKP Periodik')
    klik.mockRestore()
  })

  it('kolom SKP tidak ada di popup Filter Kolom', async () => {
    const { groupPickableColumns } = await import('../columns')
    const label = groupPickableColumns().flatMap((g) => g.columns.map((c) => c.label))
    expect(label.some((l) => l.includes('SKP Periodik'))).toBe(false)
  })
})
