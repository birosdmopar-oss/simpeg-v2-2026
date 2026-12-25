/**
 * DokumenPage F-09 (MAKE-037): daftar dari `GET dokumen/{jenis}` + pemilih lingkup dari `statistik/lingkup`, unduh
 * PDF/XLSX, fallback PDF F7-15 (tombol PDF nonaktif + alasan saat lingkup kementerian / di atas 1.700 baris, pesan 422
 * server dari body Blob tampil apa adanya), filter Pensiun, Baperjakat (centang lintas halaman + judul → POST), aksi
 * baris "Lihat DRH" lewat menu ⋮, galat daftar sebagai notice.
 */
import { UiPagination } from '@/shared/ui'
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { h } from 'vue'

vi.mock('@/lib/axios', () => ({
  api: { get: vi.fn(), post: vi.fn() },
  isApiError: (v: unknown) => typeof v === 'object' && v !== null && 'status' in v && 'original' in v,
}))
vi.mock('@/features/kepegawaian/services/berkasUnduhan', () => ({ ambilBerkas: vi.fn(), kirimBerkas: vi.fn(), simpanBerkas: vi.fn() }))

import { clickIconAction } from '@/shared/components/__tests__/iconActions.helpers'
import { Role } from '@/features/auth/types'
import { ambilBerkas, kirimBerkas, simpanBerkas } from '@/features/kepegawaian/services/berkasUnduhan'
import type { LingkupTersedia } from '@/features/laporan/types'
import { api } from '@/lib/axios'
import { createShellRouter, loginAs } from '@/shared/layouts/__tests__/shellTestUtils'

import { paramsDokumen, pesanGalatUnduhan } from '../dokumen.service'
import type { DokumenData, DokumenJenis } from '../types'
import DokumenPage from '../views/DokumenPage.vue'

const get = vi.mocked(api.get)
const stub = { render: () => h('div') }
const berkas = { blob: new Blob(['x']), nama: 'berkas.pdf' }

const LINGKUP: LingkupTersedia = {
  kementerian: { nama: 'Kementerian Uji' },
  unit: [{ id: 3, nama: 'Unit A', satker: [{ id: 31, nama: 'Satker A1' }] }],
}

const KOLOM = { nama: 'NAMA', nip: 'NIP', gol_ruang: 'KP (GOL)', tmtsk_pangkat: 'KP (TMT)', jabatan: 'JABATAN', satker: 'SATUAN KERJA', tmtsk_cpns: 'TMT CPNS', tgl_lahir: 'TGL LAHIR', nip_lama: 'NIP LAMA' }

function dokumen(jenis: DokumenJenis, opsi: { total?: number; lingkup?: DokumenData['lingkup'] } = {}): DokumenData {
  return {
    jenis,
    judul: `Judul ${jenis}`,
    lingkup: opsi.lingkup ?? { tipe: 'kementerian', id: null, nama: 'Kementerian Uji' },
    parameter: jenis === 'pensiun' ? { tahun: 2026, sampai: 2026 } : [],
    kolom: KOLOM,
    items: [
      { no: 1, nama: 'Citra, S.H.', nip: '196805152000032001', gol_ruang: 'IV/a', jabatan: 'Kepala Biro', satker: 'Satker A1', nip_lama: '' },
      { no: 2, nama: 'Budi', nip: '198501012010011002', gol_ruang: 'III/a', jabatan: 'Analis', satker: 'Satker A1', nip_lama: '' },
    ],
    // Angka sebagai string meniru MySQLi.
    total: String(opsi.total ?? 2) as unknown as number,
    page: 1,
    per_page: 20,
    periode: '2026-10-21',
  }
}

/** Bentuk setelah interceptor `@/lib/axios` membuka amplop {status, data}: `response.data` = payload (CR-059). */
function envelope<T>(data: T) {
  return Promise.resolve({ data, headers: {} })
}

/** Galat unduhan seperti dari interceptor: body JSON datang sebagai Blob (responseType blob). */
function galatBlob(status: number, body: unknown) {
  return { status, message: `HTTP ${status}`, errors: null, isNetworkError: false, original: { response: { status, data: new Blob([JSON.stringify(body)], { type: 'application/json' }) } } }
}

function pasangApi(opsi: { total?: number; gagal?: number; lingkup?: LingkupTersedia } = {}): void {
  get.mockReset()
  get.mockImplementation((url: string, config?: { params?: unknown }) => {
    if (url === '/statistik/lingkup') return envelope(opsi.lingkup ?? LINGKUP) as never
    if (opsi.gagal) return Promise.reject({ status: opsi.gagal, message: 'x', errors: null, isNetworkError: false, original: {} }) as never
    const jenis = url.replace('/dokumen/', '') as DokumenJenis
    const p = (config?.params ?? {}) as Record<string, string>
    const lingkup = p.lingkup === 'satker' ? { tipe: 'satker' as const, id: Number(p.id), nama: `Satker ${p.id}` } : undefined
    return envelope(dokumen(jenis, { total: opsi.total, lingkup })) as never
  })
}

async function mountPage(jenis: DokumenJenis, role: number = Role.SUPER_ADMIN) {
  loginAs(role as never)
  const router = createShellRouter()
  router.addRoute({ path: '/dokumen/:jenis', name: 'dokumen', component: stub })
  await router.push(`/dokumen/${jenis}`)
  await router.isReady()
  const wrapper = mount(DokumenPage, { global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  return wrapper
}

/** Pilih opsi UiSelect lingkup lewat elemen native di dalamnya. */
async function pilihLingkup(wrapper: Awaited<ReturnType<typeof mountPage>>, nilai: string): Promise<void> {
  const select = wrapper.get('[data-testid="dokumen-lingkup"] select')
  await select.setValue(nilai)
  await flushPromises()
}

/** CR-212: ekspor lewat UiExportMenu "Ekspor" (menu PDF/Excel), bukan dua tombol "Unduh PDF"/"Unduh XLSX". */
const menuEkspor = () => document.body.querySelector('[data-testid="export-menu"]')
async function bukaEkspor(): Promise<void> {
  if (!menuEkspor()) document.body.querySelector<HTMLElement>('[data-testid="dokumen-ekspor"]')?.click()
  await flushPromises()
}
async function pilihEkspor(format: 'pdf' | 'xlsx'): Promise<void> {
  await bukaEkspor()
  document.body.querySelector<HTMLElement>(`[data-testid="export-menu"] [data-format="${format}"]`)?.click()
  await flushPromises()
}
async function pdfNonaktif(): Promise<boolean> {
  await bukaEkspor()
  return document.body.querySelector('[data-testid="export-menu"] [data-format="pdf"]')?.hasAttribute('data-disabled') ?? false
}
const panggilDaftar = (jenis: DokumenJenis) => get.mock.calls.filter(([url]) => url === `/dokumen/${jenis}`)

enableAutoUnmount(afterEach)

beforeEach(() => {
  vi.mocked(ambilBerkas).mockReset().mockResolvedValue(berkas)
  vi.mocked(kirimBerkas).mockReset().mockResolvedValue(berkas)
  vi.mocked(simpanBerkas).mockReset()
  vi.mocked(api.post).mockReset()
})

afterEach(() => {
  vi.useRealTimers()
})

describe('DokumenPage — daftar & unduh (MAKE-037)', () => {
  it('memuat DUK: lingkup + daftar halaman 1, kolom inti berlabel server, baris tabel, unduh XLSX seluruh kementerian', async () => {
    pasangApi()
    const wrapper = await mountPage('duk')

    expect(get).toHaveBeenCalledWith('/statistik/lingkup')
    expect(panggilDaftar('duk')[0]?.[1]).toEqual({ params: { page: '1', per_page: '20' } })
    expect(wrapper.get('[data-testid="dokumen-page"]').text()).toContain('Judul duk')
    const header = wrapper.get('[data-testid="dokumen-table"] thead').text()
    expect(header).toContain('KP (GOL)')
    expect(header).not.toContain('NIP LAMA') // kolom lengkap hanya di XLSX
    expect(wrapper.get('[data-testid="dokumen-row-196805152000032001"]').text()).toContain('Citra, S.H.')

    await pilihEkspor('xlsx')
    await flushPromises()
    expect(ambilBerkas).toHaveBeenCalledWith('/dokumen/duk/xlsx', 'dokumen_duk', {})
    expect(simpanBerkas).toHaveBeenCalledWith(berkas)
  })

  it('CR-064 T6: admin satker (pilih_unit false) tidak ditawari unit pembungkus; hanya satkernya', async () => {
    pasangApi({ lingkup: { kementerian: null, unit: [{ id: 3, nama: 'Unit A', pilih_unit: false, satker: [{ id: 31, nama: 'Satker A1' }] }] } })
    const wrapper = await mountPage('duk', Role.ADMIN_SATKER)
    const opsi = [...wrapper.get('[data-testid="dokumen-lingkup"]').element.querySelectorAll('option')].map((o) => o.value).filter(Boolean)
    expect(opsi).toEqual(['satker:31'])
  })

  it('fallback F7-15: PDF nonaktif + alasan pada lingkup kementerian; pilih satker → PDF aktif dan dikirim dengan lingkup', async () => {
    pasangApi()
    const wrapper = await mountPage('duk')

    expect(await pdfNonaktif()).toBe(true)
    expect(wrapper.get('[data-testid="dokumen-pdf-alasan"]').text()).toContain('PDF hanya tersedia per unit/satker')

    await pilihLingkup(wrapper, 'satker:31')
    expect(panggilDaftar('duk').at(-1)?.[1]).toEqual({ params: { lingkup: 'satker', id: '31', page: '1', per_page: '20' } })
    expect(wrapper.find('[data-testid="dokumen-pdf-alasan"]').exists()).toBe(false)

    await pilihEkspor('pdf')
    await flushPromises()
    expect(ambilBerkas).toHaveBeenCalledWith('/dokumen/duk/pdf', 'dokumen_duk', { lingkup: 'satker', id: '31' })
  })

  it('di atas 1.700 baris PDF nonaktif dengan saran XLSX; pesan 422 server (body Blob) tampil apa adanya', async () => {
    pasangApi({ total: 1701 })
    const wrapper = await mountPage('nominatif')
    await pilihLingkup(wrapper, 'unit:3')

    expect(await pdfNonaktif()).toBe(true)
    expect(wrapper.get('[data-testid="dokumen-pdf-alasan"]').text()).toContain('Persempit lingkup atau unduh XLSX')

    // Data berubah di server sesudah daftar dimuat: 422 tetap terbaca.
    pasangApi({ total: 2 })
    await pilihLingkup(wrapper, 'satker:31')
    vi.mocked(ambilBerkas).mockRejectedValueOnce(galatBlob(422, { status: 'error', message: 'Validasi gagal.', errors: { lingkup: ['Persempit lingkup atau unduh XLSX.'] } }))
    await pilihEkspor('pdf')
    await flushPromises()
    expect(wrapper.get('[data-testid="dokumen-unduh-galat"]').text()).toBe('Persempit lingkup atau unduh XLSX.')
    expect(simpanBerkas).not.toHaveBeenCalled()
  })

  it('Pensiun: tahun/sampai dikirim ke daftar (tertunda) dan ke unduhan', async () => {
    pasangApi()
    const wrapper = await mountPage('pensiun')
    vi.useFakeTimers()

    await wrapper.get('[data-testid="dokumen-rentang"] input[name="tahun"]').setValue('2027')
    await wrapper.get('[data-testid="dokumen-rentang"] input[name="sampai"]').setValue('2029')
    await vi.advanceTimersByTimeAsync(350)
    vi.useRealTimers()
    await flushPromises()
    expect(panggilDaftar('pensiun').at(-1)?.[1]).toEqual({ params: { page: '1', per_page: '20', tahun: '2027', sampai: '2029' } })

    await pilihEkspor('xlsx')
    await flushPromises()
    expect(ambilBerkas).toHaveBeenCalledWith('/dokumen/pensiun/xlsx', 'dokumen_pensiun', { tahun: '2027', sampai: '2029' })
  })

  it('aksi baris tombol ikon "Lihat DRH" (MAKE-099) mengunduh DRH pegawai', async () => {
    pasangApi()
    const wrapper = await mountPage('duk')
    expect(wrapper.get('[data-testid="dokumen-drh-198501012010011002"]').attributes('aria-label')).toBe('Lihat DRH Budi')

    await clickIconAction(wrapper, 'dokumen-drh-198501012010011002')
    await flushPromises()
    expect(ambilBerkas).toHaveBeenCalledWith('/pegawai/198501012010011002/drh', 'drh_198501012010011002')
    expect(simpanBerkas).toHaveBeenCalledWith(berkas)
  })

  it('galat daftar (403) tampil sebagai notice', async () => {
    pasangApi({ gagal: 403 })
    const wrapper = await mountPage('duk')
    expect(wrapper.get('[data-testid="dokumen-failure"]').text()).toBe('Anda tidak berhak mengakses data ini.')
  })
})

describe('DokumenPage — Baperjakat (MAKE-037)', () => {
  it('centang baris + judul → POST nip[] terpilih; tanpa judul / tanpa pilihan ditolak di klien', async () => {
    pasangApi()
    const wrapper = await mountPage('baperjakat')

    await pilihEkspor('xlsx')
    await flushPromises()
    expect(kirimBerkas).not.toHaveBeenCalled()
    expect(wrapper.get('[data-testid="dokumen-bap-nip-galat"]').text()).toBe('Pilih minimal satu pegawai.')
    expect(wrapper.get('[data-testid="dokumen-baperjakat"]').text()).toContain('Judul wajib diisi.')

    await wrapper.get('[data-testid="dokumen-pilih-halaman"] input').setValue(true)
    await wrapper.get('[data-testid="dokumen-pilih-196805152000032001"] input').setValue(false)
    await wrapper.get('[data-testid="dokumen-baperjakat"] input[name="judul"]').setValue('  Rapat Baperjakat  ')
    await wrapper.get('[data-testid="dokumen-bap-teks"]').setValue('Catatan')
    expect(wrapper.get('[data-testid="dokumen-terpilih"]').text()).toBe('1 pegawai dipilih')

    await pilihEkspor('xlsx')
    await flushPromises()
    expect(kirimBerkas).toHaveBeenCalledWith('/dokumen/baperjakat/xlsx', { nip: ['198501012010011002'], judul: 'Rapat Baperjakat', teks: 'Catatan' }, 'dokumen_baperjakat')
  })

  it('pilihan bertahan lintas halaman; 422 server errors.nip tampil; PDF tidak terkunci lingkup', async () => {
    pasangApi({ total: 40 })
    const wrapper = await mountPage('baperjakat')
    expect(wrapper.find('[data-testid="dokumen-pdf-alasan"]').exists()).toBe(false)

    await wrapper.get('[data-testid="dokumen-pilih-198501012010011002"] input').setValue(true)
    await wrapper.get('[data-testid="dokumen-baperjakat"] input[name="judul"]').setValue('Baperjakat')
    // Pindah halaman: daftar dimuat ulang, pilihan tetap.
    await wrapper.findAll('button').find((b) => b.text() === '2')?.trigger('click')
    await flushPromises()
    expect(panggilDaftar('baperjakat').at(-1)?.[1]).toEqual({ params: { page: '2', per_page: '20' } })
    expect(wrapper.get('[data-testid="dokumen-terpilih"]').text()).toBe('1 pegawai dipilih')

    vi.mocked(kirimBerkas).mockRejectedValueOnce(galatBlob(422, { status: 'error', message: 'Validasi gagal.', errors: { nip: ['NIP tidak ditemukan, nonaktif, atau di luar lingkup Anda: 198501012010011002.'] } }))
    await pilihEkspor('pdf')
    await flushPromises()
    expect(kirimBerkas).toHaveBeenCalledWith('/dokumen/baperjakat/pdf', { nip: ['198501012010011002'], judul: 'Baperjakat' }, 'dokumen_baperjakat')
    expect(wrapper.get('[data-testid="dokumen-unduh-galat"]').text()).toContain('di luar lingkup Anda')
  })
})

describe('dokumen.service', () => {
  it('paramsDokumen: lingkup dari pemilih, nilai kosong tidak dikirim', () => {
    expect(paramsDokumen('', { search: '  ', page: 1 })).toEqual({ page: '1' })
    expect(paramsDokumen('unit:3', { search: ' Budi ', tahun: '' })).toEqual({ lingkup: 'unit', id: '3', search: 'Budi' })
    expect(paramsDokumen('kementerian')).toEqual({ lingkup: 'kementerian' })
  })

  it('pesanGalatUnduhan: errors.* dari body Blob, lalu message, lalu pesan baku (429, bukan JSON)', async () => {
    expect(await pesanGalatUnduhan(galatBlob(422, { message: 'Validasi gagal.', errors: { lingkup: ['PDF hanya tersedia per unit/satker.'] } }))).toBe('PDF hanya tersedia per unit/satker.')
    expect(await pesanGalatUnduhan(galatBlob(404, { message: 'Jenis dokumen tidak dikenal.' }))).toBe('Jenis dokumen tidak dikenal.')
    const bukanJson = { status: 429, message: 'x', errors: null, isNetworkError: false, original: { response: { data: new Blob(['<html>']) } } }
    expect(await pesanGalatUnduhan(bukanJson)).toBe('Terlalu banyak unduhan dokumen. Coba lagi dalam satu menit.')
    expect(await pesanGalatUnduhan(new Error('x'))).toBe('Terjadi kesalahan. Coba lagi.')
  })
})

describe('DokumenPage — 5 jenis CR-227 (XLSX saja, filter per jenis)', () => {
  /** Pilih opsi UiSelect filter lewat elemen native di dalamnya (`data-field`). */
  async function pilihFilter(wrapper: Awaited<ReturnType<typeof mountPage>>, field: string, nilai: string): Promise<void> {
    await wrapper.get(`[data-field="${field}"] select`).setValue(nilai)
    await flushPromises()
  }

  it.each(['kp', 'kgb', 'tanda-jasa', 'alamat-struktural', 'ulang-tahun'] as const)('%s: hanya Excel (tombol langsung "Ekspor Excel", tanpa PDF)', async (jenis) => {
    pasangApi()
    const wrapper = await mountPage(jenis)
    const tombol = wrapper.get('[data-testid="dokumen-ekspor"]')
    expect(tombol.attributes('data-format')).toBe('xlsx')
    expect(tombol.text()).toBe('Ekspor Excel')
    expect(wrapper.find('[data-testid="dokumen-pdf-alasan"]').exists()).toBe(false)
  })

  it('semua kolom respons ditampilkan (tanpa kolom inti) untuk jenis baru', async () => {
    pasangApi()
    const wrapper = await mountPage('kgb')
    expect(wrapper.get('[data-testid="dokumen-table"] thead').text()).toContain('NIP LAMA')
  })

  it('KP: filter "Periode" April/Oktober → periode_kp ke daftar dan XLSX (bersama search + lingkup)', async () => {
    vi.useFakeTimers()
    pasangApi()
    const wrapper = await mountPage('kp')
    const opsi = [...wrapper.get('[data-field="periode_kp"] select').element.querySelectorAll('option:not([value=""])')].map((o) => o.textContent?.trim())
    expect(opsi).toEqual(['April', 'Oktober'])
    await pilihLingkup(wrapper, 'satker:31')
    await pilihFilter(wrapper, 'periode_kp', 'oktober')
    expect(panggilDaftar('kp').at(-1)?.[1]).toEqual({ params: { lingkup: 'satker', id: '31', page: '1', per_page: '20', periode_kp: 'oktober' } })
    await wrapper.get('[data-testid="dokumen-page"] input[type="search"]').setValue('budi')
    await vi.advanceTimersByTimeAsync(350)
    await flushPromises()
    await pilihEkspor('xlsx')
    expect(ambilBerkas).toHaveBeenLastCalledWith('/dokumen/kp/xlsx', 'dokumen_kp', { lingkup: 'satker', id: '31', search: 'budi', periode_kp: 'oktober' })
  })

  it('CR-386 (P-F): keterangan PPPK hanya di KGB per unit/satker; tabel mengisi layar (U-23, page-fill)', async () => {
    pasangApi()
    const wrapper = await mountPage('kgb')
    expect(wrapper.find('[data-testid="dokumen-kgb-cakupan"]').exists()).toBe(false)
    await pilihLingkup(wrapper, 'satker:31')
    expect(wrapper.get('[data-testid="dokumen-kgb-cakupan"]').text()).toContain('PPPK tidak termasuk')
    expect(wrapper.get('[data-testid="dokumen-table"]').element.closest('.table-fill')?.closest('.page-fill')).not.toBeNull()
  })

  it('KGB: "Jenis Pegawai" PNS/PPPK → jenis_pegawai', async () => {
    pasangApi()
    const wrapper = await mountPage('kgb')
    await pilihFilter(wrapper, 'jenis_pegawai', '6')
    expect(panggilDaftar('kgb').at(-1)?.[1]).toEqual({ params: { page: '1', per_page: '20', jenis_pegawai: '6' } })
    await pilihEkspor('xlsx')
    expect(ambilBerkas).toHaveBeenLastCalledWith('/dokumen/kgb/xlsx', 'dokumen_kgb', { jenis_pegawai: '6' })
  })

  it('Alamat Struktural: "Eselon" Eselon I/II/Koordinator/Subkoordinator → eselon', async () => {
    pasangApi()
    const wrapper = await mountPage('alamat-struktural')
    const opsi = [...wrapper.get('[data-field="eselon"] select').element.querySelectorAll('option:not([value=""])')].map((o) => o.textContent?.trim())
    expect(opsi).toEqual(['Eselon I', 'Eselon II', 'Koordinator', 'Subkoordinator'])
    await pilihFilter(wrapper, 'eselon', '3')
    expect(panggilDaftar('alamat-struktural').at(-1)?.[1]).toEqual({ params: { page: '1', per_page: '20', eselon: '3' } })
  })

  it('Ulang Tahun: "Bulan" bawaan bulan berjalan (tanggal lokal), ganti bulan → bulan', async () => {
    pasangApi()
    const wrapper = await mountPage('ulang-tahun')
    const bulanIni = String(new Date().getMonth() + 1)
    expect(panggilDaftar('ulang-tahun')[0]?.[1]).toEqual({ params: { page: '1', per_page: '20', bulan: bulanIni } })
    const opsi = [...wrapper.get('[data-field="bulan"] select').element.querySelectorAll('option:not([value=""])')].map((o) => o.textContent?.trim())
    expect(opsi[0]).toBe('Januari')
    expect(opsi).toHaveLength(12)
    await pilihFilter(wrapper, 'bulan', '2')
    expect(panggilDaftar('ulang-tahun').at(-1)?.[1]).toEqual({ params: { page: '1', per_page: '20', bulan: '2' } })
    await pilihEkspor('xlsx')
    expect(ambilBerkas).toHaveBeenLastCalledWith('/dokumen/ulang-tahun/xlsx', 'dokumen_ulang-tahun', { bulan: '2' })
  })

  it('Tanda Jasa: tanpa filter khusus; subjudul legacy dari server ditampilkan', async () => {
    pasangApi()
    get.mockImplementation(((url: string) => {
      if (url === '/statistik/lingkup') return envelope(LINGKUP)
      return envelope({ ...dokumen('tanda-jasa'), subjudul: 'Subjudul uji 2027' })
    }) as never)
    const wrapper = await mountPage('tanda-jasa')
    expect(wrapper.get('[data-testid="dokumen-subjudul"]').text()).toBe('Subjudul uji 2027')
    expect(wrapper.find('[data-field="periode_kp"]').exists()).toBe(false)
    expect(panggilDaftar('tanda-jasa')[0]?.[1]).toEqual({ params: { page: '1', per_page: '20' } })
  })

  it('pindah jenis mereset filter tanpa muat ganda', async () => {
    pasangApi()
    const wrapper = await mountPage('kp')
    await pilihFilter(wrapper, 'periode_kp', 'april')
    const router = (wrapper.vm as unknown as { $router: import('vue-router').Router }).$router
    get.mockClear()
    await router.push('/dokumen/kgb')
    await flushPromises()
    expect(panggilDaftar('kgb')).toHaveLength(1)
    expect(panggilDaftar('kgb')[0]?.[1]).toEqual({ params: { page: '1', per_page: '20' } })
  })
})

describe('DokumenPage — CR-227 R1', () => {
  it('5 jenis XLSX-saja: tooltip ".xlsx" tanpa "Kolom lengkap", subtitle filter disembunyikan', async () => {
    pasangApi()
    const wrapper = await mountPage('kp')
    expect(wrapper.get('[data-testid="dokumen-ekspor"]').attributes('data-tooltip')).toBe('Excel (.xlsx)')
    expect(wrapper.text()).not.toContain('Kolom lengkap')
  })

  it('jenis lama tetap: subtitle "Kolom lengkap tersedia di XLSX"', async () => {
    pasangApi()
    const wrapper = await mountPage('duk')
    expect(wrapper.text()).toContain('Kolom lengkap tersedia di XLSX')
  })

  it('Alamat Struktural: sel memakai whitespace-pre-line sehingga "\n" tampil per baris', async () => {
    get.mockReset()
    get.mockImplementation(((url: string) => {
      if (url === '/statistik/lingkup') return envelope(LINGKUP)
      return envelope({
        ...dokumen('alamat-struktural'),
        kolom: { nama: 'NAMA', nip: 'NIP', alamat_rumah: 'ALAMAT RUMAH' },
        items: [{ no: 1, nama: 'Citra', nip: '196805152000032001', alamat_rumah: 'Jalan Contoh 1\nKota Contoh' }],
        total: 1,
      })
    }) as never)
    const wrapper = await mountPage('alamat-struktural')
    const sel = wrapper.get('[data-testid="dokumen-row-196805152000032001"]').findAll('td').find((t) => t.text().includes('Jalan Contoh 1'))!
    expect(sel.classes()).toContain('whitespace-pre-line')
    expect(sel.element.textContent).toBe('Jalan Contoh 1\nKota Contoh')
  })

  it('race: respons jenis lama yang datang setelah pindah jenis diabaikan; data lama dikosongkan saat pindah', async () => {
    let lepasKp: (v: unknown) => void = () => {}
    get.mockReset()
    get.mockImplementation(((url: string) => {
      if (url === '/statistik/lingkup') return envelope(LINGKUP)
      if (url === '/dokumen/kp') return new Promise((r) => (lepasKp = r))
      return envelope(dokumen(url.replace('/dokumen/', '') as DokumenJenis))
    }) as never)
    const wrapper = await mountPage('kp')
    const router = (wrapper.vm as unknown as { $router: import('vue-router').Router }).$router
    await router.push('/dokumen/kgb')
    await flushPromises()
    expect(wrapper.get('[data-testid="dokumen-page"] h1').text()).toBe('Judul kgb')
    lepasKp({ data: dokumen('kp'), headers: {} })
    await flushPromises()
    expect(wrapper.get('[data-testid="dokumen-page"] h1').text()).toBe('Judul kgb')
  })

  it('pindah jenis: judul jenis lama tidak tampil selama jenis baru dimuat', async () => {
    let lepasKgb: (v: unknown) => void = () => {}
    get.mockReset()
    get.mockImplementation(((url: string) => {
      if (url === '/statistik/lingkup') return envelope(LINGKUP)
      if (url === '/dokumen/kgb') return new Promise((r) => (lepasKgb = r))
      return envelope(dokumen(url.replace('/dokumen/', '') as DokumenJenis))
    }) as never)
    const wrapper = await mountPage('kp')
    expect(wrapper.get('[data-testid="dokumen-page"] h1').text()).toBe('Judul kp')
    const router = (wrapper.vm as unknown as { $router: import('vue-router').Router }).$router
    await router.push('/dokumen/kgb')
    await flushPromises()
    expect(wrapper.get('[data-testid="dokumen-page"] h1').text()).not.toBe('Judul kp')
    expect(wrapper.find('[data-testid="dokumen-row-196805152000032001"]').exists()).toBe(false)
    lepasKgb({ data: dokumen('kgb'), headers: {} })
    await flushPromises()
    expect(wrapper.get('[data-testid="dokumen-page"] h1').text()).toBe('Judul kgb')
  })

  it.each(['kp', 'kgb', 'tanda-jasa', 'alamat-struktural', 'ulang-tahun'] as const)('%s: unduhan tidak pernah ke /pdf', async (jenis) => {
    pasangApi()
    const wrapper = await mountPage(jenis)
    await wrapper.get('[data-testid="dokumen-ekspor"]').trigger('click')
    await flushPromises()
    expect(ambilBerkas).toHaveBeenCalledTimes(1)
    for (const [url] of vi.mocked(ambilBerkas).mock.calls) expect(String(url)).not.toMatch(/\/pdf$/)
    expect(ambilBerkas).toHaveBeenCalledWith(`/dokumen/${jenis}/xlsx`, `dokumen_${jenis}`, expect.any(Object))
  })

  it('K-5: Admin Satker (role 3) di Ulang Tahun memakai bawaan server (tanpa param lingkup/id)', async () => {
    pasangApi({ lingkup: { kementerian: null, unit: [{ id: 3, nama: 'Unit A', pilih_unit: false, satker: [{ id: 31, nama: 'Satker A1' }] }] } })
    await mountPage('ulang-tahun', Role.ADMIN_SATKER)
    const p = panggilDaftar('ulang-tahun')[0]?.[1] as { params: Record<string, string> }
    expect(p.params).not.toHaveProperty('lingkup')
    expect(p.params).not.toHaveProperty('id')
    expect(p.params.bulan).toBe(String(new Date().getMonth() + 1))
  })
})

describe('DokumenPage — baris filter sejajar (CR-271)', () => {
  it('CR-388 (menggantikan rata bawah CR-271): baris-filter — kotak cari sejajar isian berlabel, juga saat ada petunjuk atau galat', async () => {
    pasangApi()
    const wrapper = await mountPage('duk')
    const filter = wrapper.get('[data-testid="dokumen-filter"]')
    expect(filter.classes()).toEqual(expect.arrayContaining(['grid', 'baris-filter', 'md:grid-cols-3']))
    expect(filter.find('[data-testid="dokumen-lingkup"]').exists()).toBe(true)
    expect(filter.find('label.sr-only').text()).toBe('Cari pegawai')
  })
})

describe('DokumenPage — celah header tabel dan tata letak Baperjakat (CR-288)', () => {
  const SEMUA: DokumenJenis[] = ['duk', 'nominatif', 'kp', 'pensiun', 'kgb', 'tanda-jasa', 'alamat-struktural', 'ulang-tahun', 'baperjakat']

  it.each(SEMUA)('%s: baris header tanpa border <tr> (collapse tidak ikut sticky); garis = bayangan inset pada tiap <th>', async (jenis) => {
    pasangApi()
    const wrapper = await mountPage(jenis)
    const tr = wrapper.get('[data-testid="dokumen-table"] thead tr')
    expect(tr.classes().some((c) => c.startsWith('border'))).toBe(false)
    const th = wrapper.findAll('[data-testid="dokumen-table"] thead th')
    expect(th.length).toBeGreaterThan(2)
    for (const h of th) expect(h.classes().join(' ')).toContain('inset_0_-1px_0_rgb(226_232_240)')
    expect(wrapper.get('.table-fill').find('thead').exists()).toBe(true)
  })

  it('kartu "Filter" terpisah dihapus: filter jadi toolbar di dalam kartu tabel (semua jenis)', async () => {
    pasangApi()
    for (const jenis of SEMUA) {
      const wrapper = await mountPage(jenis)
      expect(wrapper.findAll('h2').map((h) => h.text())).not.toContain('Filter')
      const kartuTabel = wrapper.get('[data-testid="dokumen-table"]').element.closest('section')!
      expect(kartuTabel.querySelector('[data-testid="dokumen-filter"]')).not.toBeNull()
      wrapper.unmount()
    }
  })

  it('Baperjakat: isian (Judul, Subjudul, Teks) satu kartu ringkas; "N pegawai dipilih" di toolbar tabel; teks 2 baris tanpa resize bawaan', async () => {
    pasangApi()
    const wrapper = await mountPage('baperjakat')
    const kartu = wrapper.get('[data-testid="dokumen-baperjakat"]')
    expect(kartu.text()).not.toContain('pegawai dipilih')
    expect(kartu.find('input[name="judul"]').exists()).toBe(true)
    expect(kartu.find('input[name="subjudul"]').exists()).toBe(true)
    // P-1: Teks memakai shared/ui UiTextarea (label terhubung, penghitung karakter dari maxChars, 2 baris).
    const teks = kartu.get('[data-testid="dokumen-bap-teks"]')
    expect(teks.element.tagName).toBe('TEXTAREA')
    expect(teks.attributes('rows')).toBe('2')
    expect(kartu.find('[data-ui="textarea"]').exists()).toBe(true)
    const label = kartu.get('[data-ui="textarea"] label')
    expect(label.text()).toBe('Teks')
    expect(label.attributes('for')).toBe(teks.attributes('id'))
    expect(kartu.get('[data-ui="textarea"]').text()).toMatch(/0\s*\/\s*\d+/)
    const terpilih = wrapper.get('[data-testid="dokumen-terpilih"]')
    expect(terpilih.element.closest('[data-testid="dokumen-filter"]')).not.toBeNull()
    expect(terpilih.text()).toBe('0 pegawai dipilih')
    expect(terpilih.attributes('aria-live')).toBe('polite')
    expect(terpilih.attributes('aria-atomic')).toBe('true')
    // Urutan DOM: isian → toolbar + tabel (satu kartu sejak CR-395).
    const posisi = kartu.element.compareDocumentPosition(wrapper.get('[data-testid="dokumen-table"]').element)
    expect(posisi & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy()
  })

  it('Baperjakat: label kotak centang (pilih semua / pilih pegawai) hanya untuk pembaca layar, tidak memperlebar kolom', async () => {
    pasangApi()
    const wrapper = await mountPage('baperjakat')
    const semua = wrapper.get('[data-testid="dokumen-pilih-halaman"]')
    expect(semua.find('span.sr-only').text()).toBe('Pilih semua di halaman ini')
    const baris = wrapper.get('[data-testid^="dokumen-pilih-1"]')
    expect(baris.find('span.sr-only').exists()).toBe(true)
    expect(baris.find('input').exists()).toBe(true)
  })

  it('jenis non-Baperjakat tidak punya "N pegawai dipilih"', async () => {
    pasangApi()
    const wrapper = await mountPage('duk')
    expect(wrapper.find('[data-testid="dokumen-terpilih"]').exists()).toBe(false)
  })
})

describe('DokumenPage — satu kartu dan baris rapat (CR-395)', () => {
  it.each(['duk', 'kgb', 'alamat-struktural', 'baperjakat'] as DokumenJenis[])('%s: judul, keterangan, Ekspor, filter, dan tabel dalam satu kartu', async (jenis) => {
    pasangApi()
    const wrapper = await mountPage(jenis)
    const kartu = wrapper.get('[data-testid="dokumen-table"]').element.closest('.glass-regular')!
    expect(wrapper.findAll('[data-testid="dokumen-page"] .glass-regular')).toHaveLength(1)
    expect(kartu.querySelector('h1')).not.toBeNull()
    expect(kartu.textContent).toMatch(/pegawai · Data per/)
    for (const id of ['dokumen-ekspor', 'dokumen-filter']) expect(kartu.querySelector(`[data-testid="${id}"]`), id).not.toBeNull()
    // U-31: judul kolom boleh turun baris di laptop.
    expect(wrapper.get('[data-testid="dokumen-table"]').classes()).toContain('tabel-padat')
  })

  it('Baperjakat: keterangan cara memilih pegawai tetap tampil', async () => {
    pasangApi()
    expect((await mountPage('baperjakat')).text()).toContain('Daftar pegawai aktif; centang pegawai yang dimasukkan ke dokumen')
  })
})

describe('DokumenPage — CR-324 (N4)', () => {
  it('lingkup di halaman 2 → satu request; ganti jenis → satu request (dulu hingga 3)', async () => {
    pasangApi({ total: 120 })
    const wrapper = await mountPage('duk')
    wrapper.findComponent(UiPagination).vm.$emit('update:page', 2)
    await flushPromises()
    expect(String((panggilDaftar('duk').at(-1)?.[1] as { params: { page: unknown } }).params.page)).toBe('2')

    get.mockClear()
    await pilihLingkup(wrapper, 'satker:31')
    await new Promise((r) => setTimeout(r, 350))
    await flushPromises()
    expect(panggilDaftar('duk')).toHaveLength(1)
    expect(String((panggilDaftar('duk')[0][1] as { params: { page: unknown } }).params.page)).toBe('1')

    get.mockClear()
    await wrapper.vm.$router.push('/dokumen/kp')
    await new Promise((r) => setTimeout(r, 350))
    await flushPromises()
    expect(panggilDaftar('kp')).toHaveLength(1)
    expect(panggilDaftar('duk')).toHaveLength(0)
  })
})

it('CR-396 (P-X): rentang tahun ditolak server → judul tetap, pesan di area isi', async () => {
  pasangApi()
  vi.useFakeTimers()
  const wrapper = await mountPage('pensiun')
  expect(wrapper.text()).toContain('Judul pensiun')
  get.mockRejectedValue({ status: 422, message: 'Rentang tahun tidak sah.', errors: { sampai: ['Rentang tahun tidak sah.'] }, isNetworkError: false, original: {} })
  await wrapper.get('[data-testid="dokumen-rentang"] input[name="tahun"]').setValue('2029')
  await wrapper.get('[data-testid="dokumen-rentang"] input[name="sampai"]').setValue('2027')
  await vi.advanceTimersByTimeAsync(350)
  vi.useRealTimers()
  await flushPromises()
  expect(wrapper.find('[data-testid="dokumen-failure"]').exists()).toBe(true)
  expect(wrapper.text()).toContain('Judul pensiun')
})
