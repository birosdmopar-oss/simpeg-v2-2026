/**
 * LaporanPage F-03 (MAKE-036): data dari `GET statistik/{jenis}` + pemilih lingkup dari `statistik/lingkup`, tabel +
 * Subtotal server, pencarian baris, ekspor Excel ke `statistik/{jenis}/xlsx`, galat 403 tampil sebagai notice.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { h } from 'vue'

vi.mock('@/lib/axios', () => ({ api: { get: vi.fn() }, isApiError: (v: unknown) => typeof v === 'object' && v !== null && 'status' in v && 'original' in v }))
vi.mock('@/features/kepegawaian/services/berkasUnduhan', () => ({ ambilBerkas: vi.fn(), simpanBerkas: vi.fn() }))

import { Role } from '@/features/auth/types'
import { ambilBerkas, simpanBerkas } from '@/features/kepegawaian/services/berkasUnduhan'
import { api } from '@/lib/axios'
import { createShellRouter, loginAs } from '@/shared/layouts/__tests__/shellTestUtils'

import { isLaporanTipe, lingkupKeQuery } from '../laporan.service'
import { warnaSeri, type DetailJfData, type LingkupTersedia, type StatistikData } from '../types'
import LaporanPage from '../views/LaporanPage.vue'

const get = vi.mocked(api.get)
const stub = { render: () => h('div') }

const LINGKUP: LingkupTersedia = {
  kementerian: { nama: 'Kementerian Uji' },
  unit: [
    { id: 3, nama: 'Unit A', satker: [{ id: 31, nama: 'Satker A1' }, { id: 32, nama: 'Satker A2' }] },
    { id: 4, nama: 'Unit B', satker: [] },
  ],
}

const statistik = (jenis: StatistikData['jenis'], lingkup: StatistikData['lingkup'] = { tipe: 'kementerian', id: null, nama: 'Kementerian Uji' }): StatistikData => ({
  jenis,
  judul: `Formasi ${jenis}`,
  lingkup,
  label_kategori: lingkup.tipe === 'kementerian' ? 'Unit Kerja Eselon I' : 'Satuan Kerja',
  kategori: [{ id: '3', label: 'Unit A' }, { id: '4', label: 'Unit B' }],
  seri: [{ key: 'pns', label: 'PNS' }, { key: 'pppk', label: 'PPPK' }],
  // Angka sebagai string meniru MySQLi.
  baris: [
    { kategori_id: '3', label: 'Unit A', nilai: ['1200' as unknown as number, 300 as number], total: '1500' as unknown as number },
    { kategori_id: '4', label: 'Unit B', nilai: [626, 10], total: 636 },
  ],
  subtotal: ['1826' as unknown as number, 310],
  total: 2136,
  periode: '2026-10-21',
  cache: { hit: false, ttl: 900 },
})

/** Bentuk setelah interceptor `@/lib/axios` membuka amplop {status, data}: `response.data` = payload (CR-059). */
function envelope<T>(data: T) {
  return Promise.resolve({ data, headers: {} })
}

function pasangApi(opsi: { gagal?: number; lingkup?: LingkupTersedia; kosong?: boolean; data?: (jenis: string) => unknown } = {}): void {
  get.mockReset()
  get.mockImplementation((url: string, config?: { params?: unknown }) => {
    if (url === '/statistik/lingkup') return envelope(opsi.lingkup ?? LINGKUP) as never
    if (opsi.gagal) {
      return Promise.reject({ status: opsi.gagal, message: 'x', errors: null, isNetworkError: false, original: {} }) as never
    }
    const jenis = url.replace('/statistik/', '') as StatistikData['jenis']
    const kustom = opsi.data?.(jenis)
    if (kustom) return envelope(kustom) as never
    const p = (config?.params ?? {}) as Record<string, string>
    const lingkup = p.lingkup === 'satker' ? { tipe: 'satker' as const, id: Number(p.id), nama: `Satker ${p.id}` } : undefined
    const data = statistik(jenis, lingkup)
    if (opsi.kosong) Object.assign(data, { baris: [], kategori: [], subtotal: [0, 0], total: 0 })
    return envelope(data) as never
  })
}

async function mountPage(tipe: string) {
  loginAs(Role.SUPER_ADMIN)
  const router = createShellRouter()
  router.addRoute({ path: '/laporan/:tipe/cetak', name: 'laporan-cetak', component: stub })
  router.addRoute({ path: '/laporan/:tipe', name: 'laporan', component: stub })
  await router.push(`/laporan/${tipe}`)
  await router.isReady()
  const wrapper = mount(LaporanPage, { global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  return { wrapper, router }
}

beforeEach(() => pasangApi())
afterEach(() => {
  document.body.innerHTML = ''
  vi.mocked(ambilBerkas).mockReset()
  vi.mocked(simpanBerkas).mockReset()
})
enableAutoUnmount(afterEach)

const settle = () => new Promise((r) => setTimeout(r, 40))

describe('LaporanPage', () => {
  it('memuat lingkup + statistik unit-kerja: baris, Subtotal server (1.826 / 310 / 2.136), judul dari API', async () => {
    const { wrapper } = await mountPage('unit-kerja')
    expect(get).toHaveBeenCalledWith('/statistik/lingkup')
    expect(get).toHaveBeenCalledWith('/statistik/unit-kerja', { params: {} })
    expect(wrapper.text()).toContain('Formasi unit-kerja')
    expect(wrapper.get('[data-testid="laporan-cakupan"]').text()).toBe('Hanya PNS dan PPPK yang memiliki unit kerja.')
    expect(wrapper.findAll('[data-testid^="laporan-row-"]')).toHaveLength(2)
    expect(wrapper.get('[data-testid="laporan-row-3"]').text()).toContain('1.500')
    const sub = wrapper.get('[data-testid="laporan-subtotal"]').text()
    expect(sub).toContain('1.826')
    expect(sub).toContain('310')
    expect(sub).toContain('2.136')
    // Pemilih lingkup: kementerian + 2 unit + 2 satker.
    const opsi = [...wrapper.get('[data-testid="laporan-lingkup"]').element.querySelectorAll('option')].map((o) => o.value).filter(Boolean)
    expect(opsi).toEqual(['kementerian', 'unit:3', 'satker:31', 'satker:32', 'unit:4'])
  })

  it('memilih lingkup satker mengirim lingkup+id dan memperbarui kolom kategori', async () => {
    const { wrapper } = await mountPage('usia')
    const select = wrapper.get('[data-testid="laporan-lingkup"] select').element as HTMLSelectElement
    select.value = 'satker:31'
    select.dispatchEvent(new Event('change'))
    await flushPromises()
    expect(get).toHaveBeenCalledWith('/statistik/usia', { params: { lingkup: 'satker', id: '31' } })
    expect(wrapper.get('[data-testid="laporan-table"] thead').text()).toContain('Satuan Kerja')
  })

  it('CR-060: pemilih lingkup = dropdown custom; klik trigger lalu klik opsi (bukan <select> native) memuat ulang statistik', async () => {
    const { wrapper } = await mountPage('usia')
    const trigger = wrapper.get('[data-testid="laporan-lingkup"] [role="combobox"]')
    expect(trigger.element.tagName).toBe('BUTTON')

    await trigger.trigger('click')
    const opsi = [...document.body.querySelectorAll<HTMLElement>('[role="listbox"] [role="option"]')]
    // Opsi pertama = pilihan bawaan server (clearable, nilai kosong).
    expect(opsi.map((o) => o.dataset.value)).toEqual(['', 'kementerian', 'unit:3', 'satker:31', 'satker:32', 'unit:4'])

    opsi.find((o) => o.dataset.value === 'satker:32')?.click()
    await flushPromises()

    expect(get).toHaveBeenCalledWith('/statistik/usia', { params: { lingkup: 'satker', id: '32' } })
    expect(document.body.querySelector('[role="listbox"]')).toBeNull()
  })

  it('pindah tipe lewat route memuat ulang statistik tipe baru', async () => {
    const { router } = await mountPage('jabatan')
    expect(get).toHaveBeenCalledWith('/statistik/jabatan', { params: {} })
    await router.push('/laporan/golongan')
    await flushPromises()
    expect(get).toHaveBeenCalledWith('/statistik/golongan', { params: {} })
  })

  it('pencarian menyaring baris; tanpa hasil menampilkan keadaan kosong', async () => {
    const { wrapper } = await mountPage('unit-kerja')
    const input = wrapper.get('[data-testid="laporan-table"]').element.closest('section')!.querySelector('input')!
    input.value = 'Unit B'
    input.dispatchEvent(new Event('input'))
    await settle()
    await flushPromises()
    expect(wrapper.findAll('[data-testid^="laporan-row-"]')).toHaveLength(1)
    input.value = 'zzz'
    input.dispatchEvent(new Event('input'))
    await settle()
    await flushPromises()
    expect(wrapper.find('[data-testid="laporan-empty"]').exists()).toBe(true)
  })

  it('CR-064 T5: subjudul kartu memakai label kategori apa adanya ("Per Unit Kerja Eselon I", bukan "eselon i")', async () => {
    const { wrapper } = await mountPage('unit-kerja')
    expect(wrapper.text()).toContain('Per Unit Kerja Eselon I')
    expect(wrapper.text()).not.toContain('eselon i')
    expect(wrapper.text()).toContain('Komposisi per Unit Kerja Eselon I')
  })

  it('CR-064 T4 + CR-212: satu format (Usia, tanpa PDF K-1) → tombol langsung "Ekspor Excel" berbahasa Indonesia, tooltip "Excel (.xlsx): Isi"', async () => {
    const { wrapper } = await mountPage('usia')
    const tombol = wrapper.get('[data-testid="export-trigger"]')
    expect(tombol.text()).toBe('Ekspor Excel')
    expect(tombol.attributes('data-format')).toBe('xlsx')
    expect(tombol.attributes('data-tooltip')).toBe('Excel (.xlsx): Jumlah pegawai sesuai lingkup')
    expect(wrapper.text()).not.toContain('Export')
    expect(document.body.textContent).not.toContain('Export')
  })

  it('CR-064 T11: baris Subtotal mengikuti pencarian (dijumlah dari baris tampil, berlabel); total keseluruhan lingkup tetap dari server', async () => {
    const { wrapper } = await mountPage('unit-kerja')
    expect(wrapper.find('[data-testid="laporan-total-keseluruhan"]').exists()).toBe(false)

    const input = wrapper.get('[data-testid="laporan-table"]').element.closest('section')!.querySelector('input')!
    input.value = 'Unit B'
    input.dispatchEvent(new Event('input'))
    await settle()
    await flushPromises()

    const sub = wrapper.get('[data-testid="laporan-subtotal"]').text()
    expect(sub).toContain('Subtotal hasil pencarian (1 baris)')
    expect(sub).toContain('626')
    expect(sub).toContain('10')
    expect(sub).toContain('636')
    expect(sub).not.toContain('1.826')
    const semua = wrapper.get('[data-testid="laporan-total-keseluruhan"]').text()
    expect(semua).toContain('Total keseluruhan lingkup')
    expect(semua).toContain('1.826')
    expect(semua).toContain('2.136')

    // Pencarian tanpa hasil: Subtotal 0, bukan angka seluruh lingkup.
    input.value = 'zzz'
    input.dispatchEvent(new Event('input'))
    await settle()
    await flushPromises()
    expect(wrapper.get('[data-testid="laporan-subtotal"]').text()).toContain('Subtotal hasil pencarian (0 baris)')
    expect(wrapper.get('[data-testid="laporan-subtotal"]').text()).not.toContain('1.826')

    // Pencarian dikosongkan → kembali ke Subtotal server.
    input.value = ''
    input.dispatchEvent(new Event('input'))
    await settle()
    await flushPromises()
    expect(wrapper.get('[data-testid="laporan-subtotal"]').text()).toContain('1.826')
    expect(wrapper.find('[data-testid="laporan-total-keseluruhan"]').exists()).toBe(false)
  })

  it('CR-064 T12: lingkup tanpa pegawai menampilkan "Tidak ada data pada lingkup ini" tanpa diagram, donat, dan tabel 0', async () => {
    pasangApi({ kosong: true })
    const { wrapper } = await mountPage('golongan')
    // CR-346: keadaan kosong = UiStateMessage (judul sama + deskripsi frame `3201:229089`).
    expect(wrapper.get('[data-testid="laporan-kosong"] [data-ui="state-message"] p').text()).toBe('Tidak ada data pada lingkup ini')
    expect(wrapper.find('figure').exists()).toBe(false)
    expect(wrapper.find('svg[role="img"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="laporan-table"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="laporan-subtotal"]').exists()).toBe(false)
    // Judul dan ekspor tetap ada.
    expect(wrapper.get('h1').text()).toContain('Formasi golongan')
  })

  it('CR-064 T6: admin satker tidak ditawari unit pembungkus (403); satker miliknya tetap bisa dipilih', async () => {
    pasangApi({ lingkup: { kementerian: null, unit: [{ id: 3, nama: 'Unit A', pilih_unit: false, satker: [{ id: 31, nama: 'Satker A1' }] }] } })
    const { wrapper } = await mountPage('usia')
    const opsi = [...wrapper.get('[data-testid="laporan-lingkup"]').element.querySelectorAll('option')].map((o) => o.value).filter(Boolean)
    expect(opsi).toEqual(['satker:31'])

    // Admin unit (pilih_unit true) tetap melihat unitnya.
    pasangApi({ lingkup: { kementerian: null, unit: [{ id: 3, nama: 'Unit A', pilih_unit: true, satker: [{ id: 31, nama: 'Satker A1' }] }] } })
    const { wrapper: unit } = await mountPage('usia')
    const opsiUnit = [...unit.get('[data-testid="laporan-lingkup"]').element.querySelectorAll('option')].map((o) => o.value).filter(Boolean)
    expect(opsiUnit).toEqual(['unit:3', 'satker:31'])
  })

  it('ekspor Excel mengunduh statistik/{jenis}/xlsx dengan lingkup aktif', async () => {
    vi.mocked(ambilBerkas).mockResolvedValue({ blob: new Blob(['PK']), nama: 'statistik_usia.xlsx' })
    const { wrapper } = await mountPage('usia')
    // CR-212: satu format → tombol langsung (tanpa menu), satu klik = satu unduhan.
    await wrapper.get('[data-testid="export-trigger"]').trigger('click')
    await flushPromises()
    expect(document.body.querySelector('[data-testid="export-menu"]')).toBeNull()
    expect(ambilBerkas).toHaveBeenCalledTimes(1)
    expect(ambilBerkas).toHaveBeenCalledWith('/statistik/usia/xlsx', 'statistik_usia', {})
    expect(simpanBerkas).toHaveBeenCalledWith({ blob: expect.any(Blob), nama: 'statistik_usia.xlsx' })
  })

  it('galat 403 dari server tampil sebagai notice, tabel tidak dirender', async () => {
    pasangApi({ gagal: 403 })
    const { wrapper } = await mountPage('eselon')
    expect(wrapper.get('[data-testid="laporan-failure"]').text()).toContain('tidak berhak')
    expect(wrapper.find('[data-testid="laporan-table"]').exists()).toBe(false)
  })
})

describe('laporan.service', () => {
  it('lingkupKeQuery memetakan pilihan ke parameter endpoint', () => {
    expect(lingkupKeQuery('')).toEqual({})
    expect(lingkupKeQuery('kementerian')).toEqual({ lingkup: 'kementerian' })
    expect(lingkupKeQuery('unit:3')).toEqual({ lingkup: 'unit', id: '3' })
    expect(lingkupKeQuery('satker:31')).toEqual({ lingkup: 'satker', id: '31' })
  })

  it('isLaporanTipe mengenali 11 tipe (CR-225)', () => {
    for (const t of ['unit-kerja', 'jenis-kelamin', 'jabatan', 'eselon', 'pendidikan', 'usia', 'golongan', 'fungsional', 'detail-jf', 'agama', 'kinerja']) {
      expect(isLaporanTipe(t)).toBe(true)
    }
    expect(isLaporanTipe('struktural')).toBe(false)
  })
})

describe('LaporanPage — CR-225 (11 laporan, PDF/Cetak/Unduh semua)', () => {
  const DETAIL_JF: DetailJfData = {
    jenis: 'detail-jf',
    judul: 'Detil Jabatan Fungsional',
    lingkup: { tipe: 'kementerian', id: null, nama: 'Kementerian Uji' },
    kolom: ['PNS', 'PPPK', 'TOTAL'],
    kelompok: [
      { label: 'Analis', pns: '5' as unknown as number, pppk: 1, total: 6, jabatan: [{ label: 'Analis Kebijakan', pns: 5, pppk: 1, total: 6 }] },
      { label: 'Pranata', pns: 2, pppk: 0, total: 2, jabatan: [{ label: 'Pranata Komputer', pns: 2, pppk: 0, total: 2 }] },
    ],
    grand_total: { pns: 7, pppk: 1, total: 8 },
    periode: '2026-12-08',
    cache: { hit: false, ttl: 900 },
  }

  const kinerja = (): StatistikData => ({
    ...statistik('kinerja'),
    seri: [{ key: 'sangat-baik', label: 'Sangat Baik' }, { key: 'baik', label: 'Baik' }],
    persentase: [25, 75, 100],
    periode_bkn: null,
  })

  it.each([
    ['unit-kerja', true],
    ['jenis-kelamin', true],
    ['eselon', true],
    ['golongan', false],
    ['pendidikan', true],
    ['usia', false],
    ['jabatan', true],
    ['fungsional', false],
    ['detail-jf', true],
    ['agama', true],
    ['kinerja', true],
  ])('K-1 %s: PDF & Cetak = %s; Excel & Unduh semua selalu ada', async (tipe, ber) => {
    if (tipe === 'detail-jf') pasangApi({ data: (j) => (j === 'detail-jf' ? DETAIL_JF : undefined) })
    const { wrapper } = await mountPage(tipe)
    expect(wrapper.find('[data-testid="laporan-unduh-semua"]').text()).toBe('Unduh semua (Excel)')
    expect(wrapper.find('[data-testid="laporan-cetak"]').exists()).toBe(ber)
    const tombol = wrapper.get('[data-testid="export-trigger"]')
    if (!ber) {
      expect(tombol.attributes('data-format')).toBe('xlsx')
      return
    }
    await tombol.trigger('click')
    await flushPromises()
    const item = [...document.body.querySelectorAll('[data-testid="export-menu"] [role="menuitem"]')].map((e) => e.textContent?.trim())
    expect(item).toEqual(['Excel (.xlsx) Jumlah pegawai sesuai lingkup', 'PDF (.pdf) Jumlah pegawai sesuai lingkup'])
  })

  it('PDF mengunduh statistik/{jenis}/pdf dengan lingkup aktif', async () => {
    vi.mocked(ambilBerkas).mockResolvedValue({ blob: new Blob(['%PDF']), nama: 'statistik_agama.pdf' })
    const { wrapper } = await mountPage('agama')
    await wrapper.get('[data-testid="export-trigger"]').trigger('click')
    await flushPromises()
    ;[...document.body.querySelectorAll<HTMLElement>('[data-testid="export-menu"] [role="menuitem"]')].find((e) => e.textContent?.includes('PDF'))!.click()
    await flushPromises()
    expect(ambilBerkas).toHaveBeenCalledWith('/statistik/agama/pdf', 'statistik_agama', {})
    expect(simpanBerkas).toHaveBeenCalledTimes(1)
  })

  it('Unduh semua memanggil statistik/semua/xlsx dengan lingkup yang dipilih', async () => {
    vi.mocked(ambilBerkas).mockResolvedValue({ blob: new Blob(['PK']), nama: 'statistik_semua.xlsx' })
    const { wrapper } = await mountPage('golongan')
    await wrapper.get('[data-testid="laporan-unduh-semua"]').trigger('click')
    await flushPromises()
    expect(ambilBerkas).toHaveBeenCalledWith('/statistik/semua/xlsx', 'statistik_semua', {})
    expect(simpanBerkas).toHaveBeenCalledTimes(1)
  })

  it('Cetak membuka halaman cetak di tab baru dengan lingkup yang sama', async () => {
    const buka = vi.spyOn(window, 'open').mockReturnValue(null)
    const { wrapper } = await mountPage('eselon')
    await wrapper.get('[data-testid="laporan-cetak"]').trigger('click')
    expect(buka).toHaveBeenCalledWith('/laporan/eselon/cetak', '_blank', 'noopener')
    buka.mockRestore()
  })

  it('Kinerja: baris Persentase dari server (format legacy "25%"), tanpa pemilih bulan dan tanpa teks periode BKN', async () => {
    pasangApi({ data: (j) => (j === 'kinerja' ? kinerja() : undefined) })
    const { wrapper } = await mountPage('kinerja')
    const baris = wrapper.get('[data-testid="laporan-persentase"]')
    expect(baris.findAll('td').map((t) => t.text())).toEqual(['Persentase', '25%', '75%', '100%'])
    expect(wrapper.text()).not.toContain('Periode BKN')
    // K-4: tanpa pemilih bulan — satu-satunya pemilih di halaman = Lingkup; tidak ada input bulan dan kueri tanpa `bulan`.
    expect(wrapper.findAll('[role="combobox"]')).toHaveLength(1)
    expect(wrapper.get('[data-testid="laporan-lingkup"]').find('[role="combobox"]').exists()).toBe(true)
    expect(wrapper.find('input[type="month"]').exists()).toBe(false)
    expect(wrapper.text()).not.toMatch(/Bulan/)
    const kueri = get.mock.calls.filter(([u]) => u === '/statistik/kinerja').map(([, c]) => (c as { params?: Record<string, unknown> })?.params ?? {})
    expect(kueri.length).toBeGreaterThan(0)
    for (const q of kueri) expect(q).not.toHaveProperty('bulan')
  })

  it('Detil JF: tabel pohon (kelompok bernomor → jabatan) + Grand Total, tanpa grafik', async () => {
    pasangApi({ data: (j) => (j === 'detail-jf' ? DETAIL_JF : undefined) })
    const { wrapper } = await mountPage('detail-jf')
    expect(wrapper.get('[data-testid="laporan-kelompok-0"]').text()).toContain('Analis')
    expect(wrapper.get('[data-testid="laporan-kelompok-0"]').text()).toContain('6')
    expect(wrapper.get('[data-testid="laporan-jabatan-1-0"]').text()).toContain('Pranata Komputer')
    expect(wrapper.get('[data-testid="laporan-grand-total"]').findAll('td').map((t) => t.text())).toEqual(['Grand Total', '7', '1', '8'])
    expect(wrapper.find('[data-testid="laporan-table"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="laporan-lingkup"]').exists()).toBe(true)
    // AGENTS §3.4: halaman tabel murni → page-fill + table-fill.
    expect(wrapper.get('[data-testid="laporan-page"]').classes()).toContain('page-fill')
    expect(wrapper.get('[data-testid="laporan-pohon"]').element.closest('.table-fill')).not.toBeNull()
  })

  it('laporan bergrafik (matriks) tetap menggulir normal, bukan page-fill', async () => {
    const { wrapper } = await mountPage('agama')
    expect(wrapper.get('[data-testid="laporan-page"]').classes()).not.toContain('page-fill')
  })
})

describe('LaporanPage — CR-225 R1 (lingkup terpilih, race)', () => {
  async function pilihSatker31(wrapper: Awaited<ReturnType<typeof mountPage>>['wrapper']): Promise<void> {
    const select = wrapper.get('[data-testid="laporan-lingkup"] select').element as HTMLSelectElement
    select.value = 'satker:31'
    select.dispatchEvent(new Event('change'))
    await flushPromises()
  }

  it('PDF, Unduh semua, dan Cetak memakai lingkup terpilih (satker:31)', async () => {
    vi.mocked(ambilBerkas).mockResolvedValue({ blob: new Blob(['x']), nama: 'x' })
    const buka = vi.spyOn(window, 'open').mockReturnValue(null)
    const { wrapper } = await mountPage('eselon')
    await pilihSatker31(wrapper)

    await wrapper.get('[data-testid="export-trigger"]').trigger('click')
    await flushPromises()
    ;[...document.body.querySelectorAll<HTMLElement>('[data-testid="export-menu"] [role="menuitem"]')].find((e) => e.textContent?.includes('PDF'))!.click()
    await flushPromises()
    expect(ambilBerkas).toHaveBeenCalledWith('/statistik/eselon/pdf', 'statistik_eselon', { lingkup: 'satker', id: '31' })

    await wrapper.get('[data-testid="laporan-unduh-semua"]').trigger('click')
    await flushPromises()
    expect(ambilBerkas).toHaveBeenCalledWith('/statistik/semua/xlsx', 'statistik_semua', { lingkup: 'satker', id: '31' })

    await wrapper.get('[data-testid="laporan-cetak"]').trigger('click')
    expect(buka).toHaveBeenCalledWith('/laporan/eselon/cetak?lingkup=satker&id=31', '_blank', 'noopener')
    buka.mockRestore()
  })

  it('gagal unduh semua memakai teks yang ada "Gagal mengekspor: …"', async () => {
    vi.mocked(ambilBerkas).mockRejectedValue({ status: 500, message: 'x', errors: null, isNetworkError: false, original: {} })
    const { wrapper } = await mountPage('usia')
    await wrapper.get('[data-testid="laporan-unduh-semua"]').trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('Gagal mengekspor:')
    expect(wrapper.text()).not.toContain('Gagal mengunduh')
  })

  it('race: respons basi tipe lama (matriks) yang datang belakangan tidak menimpa tipe baru (Detil JF)', async () => {
    const DETAIL = { jenis: 'detail-jf', judul: 'Detil Jabatan Fungsional', lingkup: { tipe: 'kementerian', id: null, nama: 'K' }, kolom: ['PNS', 'PPPK', 'TOTAL'], kelompok: [], grand_total: { pns: 0, pppk: 0, total: 0 }, periode: '2026-12-08', cache: { hit: false, ttl: 900 } }
    let lepasLama: (v: unknown) => void = () => {}
    get.mockImplementation(((url: string) => {
      if (url === '/statistik/lingkup') return envelope(LINGKUP)
      if (url === '/statistik/agama') return new Promise((r) => (lepasLama = r))
      if (url === '/statistik/detail-jf') return envelope(DETAIL)
      return envelope(statistik('usia'))
    }) as never)
    const { wrapper, router } = await mountPage('agama')
    await router.push('/laporan/detail-jf')
    await flushPromises()
    expect(wrapper.find('[data-testid="laporan-pohon"]').exists()).toBe(true)
    lepasLama({ data: statistik('agama'), headers: {} })
    await flushPromises()
    expect(wrapper.get('[data-testid="laporan-page"] h1').text()).toBe('Detil Jabatan Fungsional')
    expect(wrapper.find('[data-testid="laporan-pohon"]').exists()).toBe(true)
  })
})

describe('LaporanPage — loading state saat berganti sub menu (CR-287)', () => {
  /** Respons yang bisa diselesaikan manual per tipe (promise tertunda). */
  function tunda(tipeTunda: string) {
    let selesai!: (v: unknown) => void
    const janji = new Promise((r) => { selesai = r })
    get.mockImplementation((url: string) => {
      if (url === '/statistik/lingkup') return envelope(LINGKUP) as never
      const jenis = url.replace('/statistik/', '')
      if (jenis === tipeTunda) return janji.then((v) => ({ data: v, headers: {} })) as never
      return envelope(statistik(jenis as StatistikData['jenis'])) as never
    })
    return (jenis: string) => selesai(statistik(jenis as StatistikData['jenis']))
  }

  it('ganti tipe: isi tipe lama hilang, skeleton tampil, teks kosong tidak tampil; setelah resolve → data tipe baru', async () => {
    const { wrapper, router } = await mountPage('unit-kerja')
    expect(wrapper.find('[data-testid="laporan-row-3"]').exists() || wrapper.findAll('[data-testid^="laporan-row-"]').length > 0).toBe(true)
    expect(wrapper.text()).toContain('Formasi unit-kerja')

    const selesai = tunda('golongan')
    await router.push('/laporan/golongan')
    await flushPromises()

    expect(wrapper.findAll('[data-testid^="laporan-row-"]')).toHaveLength(0)
    expect(wrapper.text()).not.toContain('Formasi unit-kerja')
    expect(wrapper.find('[data-ui="content-skeleton"]').exists()).toBe(true)
    expect(wrapper.find('[data-testid="laporan-kosong"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="laporan-empty"]').exists()).toBe(false)
    expect(wrapper.get('[data-testid="laporan-page"]').attributes('aria-busy')).toBe('true')

    selesai('golongan')
    await flushPromises()
    expect(wrapper.text()).toContain('Formasi golongan')
    expect(wrapper.find('[data-ui="content-skeleton"]').exists()).toBe(false)
    expect(wrapper.findAll('[data-testid^="laporan-row-"]').length).toBeGreaterThan(0)
  })

  it('respons usang (tipe lama datang belakangan) dibuang', async () => {
    let selesaiLama!: (v: unknown) => void
    get.mockImplementation((url: string) => {
      if (url === '/statistik/lingkup') return envelope(LINGKUP) as never
      if (url === '/statistik/jabatan') return new Promise((r) => { selesaiLama = (v) => r({ data: v, headers: {} }) }) as never
      return envelope(statistik(url.replace('/statistik/', '') as StatistikData['jenis'])) as never
    })
    const { wrapper, router } = await mountPage('jabatan')
    await router.push('/laporan/golongan')
    await flushPromises()
    expect(wrapper.text()).toContain('Formasi golongan')
    selesaiLama(statistik('jabatan'))
    await flushPromises()
    expect(wrapper.text()).toContain('Formasi golongan')
    expect(wrapper.text()).not.toContain('Formasi jabatan')
  })

  it('muat ulang tipe yang SAMA (ganti lingkup) mempertahankan baris lama sampai data baru tiba (CR-082)', async () => {
    const { wrapper } = await mountPage('unit-kerja')
    const awal = wrapper.findAll('[data-testid^="laporan-row-"]').length
    expect(awal).toBeGreaterThan(0)

    let selesai!: (v: unknown) => void
    get.mockImplementation((url: string) => {
      if (url === '/statistik/lingkup') return envelope(LINGKUP) as never
      return new Promise((r) => { selesai = (v) => r({ data: v, headers: {} }) }) as never
    })
    const combo = wrapper.get('[data-testid="laporan-page"] [role="combobox"]')
    await combo.trigger('click')
    await flushPromises()
    ;[...document.body.querySelectorAll<HTMLElement>('[role="option"]')].find((o) => o.dataset.value === 'satker:31')?.click()
    await flushPromises()

    expect(wrapper.findAll('[data-testid^="laporan-row-"]')).toHaveLength(awal)
    expect(wrapper.find('[data-ui="content-skeleton"]').exists()).toBe(false)
    selesai(statistik('unit-kerja', { tipe: 'satker', id: 31, nama: 'Satker 31' }))
    await flushPromises()
    expect(wrapper.findAll('[data-testid^="laporan-row-"]').length).toBeGreaterThan(0)
  })

  it('galat tipe baru: hanya pesan galat (tanpa isi tipe lama maupun teks kosong)', async () => {
    const { wrapper, router } = await mountPage('unit-kerja')
    get.mockImplementation((url: string) => {
      if (url === '/statistik/lingkup') return envelope(LINGKUP) as never
      return Promise.reject({ status: 500, message: 'Gagal memuat.', errors: null, isNetworkError: false, original: {} }) as never
    })
    await router.push('/laporan/golongan')
    await flushPromises()
    expect(wrapper.findAll('[data-testid^="laporan-row-"]')).toHaveLength(0)
    expect(wrapper.find('[data-testid="laporan-failure"]').exists()).toBe(true)
    expect(wrapper.text()).not.toContain('Formasi unit-kerja')
    expect(wrapper.find('[data-ui="content-skeleton"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="laporan-kosong"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="laporan-empty"]').exists()).toBe(false)
  })
})

describe('CR-386 — grafik Golongan/Pendidikan dan tebal Detail JF', () => {
  const PNS = ['I/a', 'I/b', 'I/c', 'I/d', 'II/a', 'II/b', 'II/c', 'II/d', 'III/a', 'III/b', 'III/c', 'III/d', 'IV/a', 'IV/b', 'IV/c', 'IV/d', 'IV/e']
  const PPPK = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII', 'XIII', 'XIV', 'XV', 'XVI', 'XVII']
  const golongan = [
    ...PNS.map((label) => ({ key: `pns_${label.toLowerCase().replace('/', '_')}`, label })),
    ...PPPK.map((label) => ({ key: `pppk_${label.toLowerCase()}`, label })),
    { key: 'tanpa', label: 'Tanpa data' },
  ]

  it('U-21: setiap golongan punya warna sendiri dan warnanya tidak bergantung pada posisi kolom', () => {
    const warna = golongan.map((s, i) => warnaSeri(s, i))
    expect(new Set(warna).size).toBe(golongan.length)
    expect(warnaSeri({ key: 'pns_iii_a', label: 'III/a' }, 0)).toBe(warnaSeri({ key: 'pns_iii_a', label: 'III/a' }, 7))
  })

  it('U-22: "Tanpa data" Pendidikan (seri ke-9) tidak sewarna dengan SD maupun jenjang lain', () => {
    const seri = ['SD', 'SLTP', 'SLTA', 'D.III', 'D.IV', 'S.1', 'S.2', 'S.3', 'Tanpa data'].map((label, i) => ({ key: i === 8 ? 'tanpa' : `j${i}`, label }))
    expect(new Set(seri.map((s, i) => warnaSeri(s, i))).size).toBe(9)
  })

  it('U-21: lebar grafik mengikuti jumlah seri sehingga batang tetap punya lebar di HP; seri sedikit tetap 88px', async () => {
    const lebar = (w: Awaited<ReturnType<typeof mountPage>>['wrapper']) => w.get('figure [style*="min-width"]').attributes('style')
    const seri = golongan.slice(0, 18)
    pasangApi({
      data: (jenis) => {
        if (jenis !== 'golongan') return undefined
        const nilai = seri.map(() => 1)
        return { ...statistik('golongan'), seri, subtotal: nilai, total: 18, baris: ['A', 'B', 'C', 'D'].map((label) => ({ kategori_id: label, label, nilai, total: 18 })) }
      },
    })
    const { wrapper, router } = await mountPage('golongan')
    expect(lebar(wrapper)).toContain(`min-width: ${(4 * (18 * 14 + 16)) / 16}rem`)
    await router.push('/laporan/unit-kerja')
    await flushPromises()
    expect(lebar(wrapper)).toContain('min-width: 20rem')
  })

  it('U-36: Detail JF — baris kelompok tebal, baris rincian biasa', async () => {
    const pohon: DetailJfData = {
      jenis: 'detail-jf', judul: 'Detail JF', lingkup: { tipe: 'kementerian', id: null, nama: 'Kementerian Uji' }, kolom: ['PNS', 'PPPK', 'TOTAL'],
      kelompok: [{ label: 'Analis', pns: 1, pppk: 0, total: 1, jabatan: [{ label: 'Analis Muda', pns: 1, pppk: 0, total: 1 }] }],
      grand_total: { pns: 1, pppk: 0, total: 1 }, periode: '2026-12-25', cache: { hit: false, ttl: 900 },
    }
    pasangApi({ data: (jenis) => (jenis === 'detail-jf' ? pohon : undefined) })
    const { wrapper } = await mountPage('detail-jf')
    expect(wrapper.get('[data-testid="laporan-kelompok-0"]').classes()).toContain('font-semibold')
    expect(wrapper.get('[data-testid="laporan-jabatan-0-0"]').classes()).not.toContain('font-semibold')
  })
})
