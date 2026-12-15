/**
 * MAKE-049 — halaman Rekap Tukin (klien asli, adapter palsu): lingkup role 1 vs 3, kolom densitas tinggi dengan kolom
 * identitas sticky, baris galat tetap tampil, tanpa warna baris, ekspor Excel/PDF (batas PDF 422 → pesan), varian IL,
 * paginasi, galat muat.
 */
import { AxiosError, type AxiosResponse, type InternalAxiosRequestConfig } from 'axios'
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

const server = vi.hoisted(() => ({
  balasan: {} as Record<string, { status: number; body: unknown; headers?: Record<string, string> }>,
  permintaan: [] as { method: string; url: string; params: unknown }[],
}))

vi.mock('@/lib/axios', async (importOriginal) => {
  const actual = await importOriginal<typeof import('@/lib/axios')>()
  const adapter = async (config: InternalAxiosRequestConfig): Promise<AxiosResponse> => {
    const url = config.url ?? ''
    const method = (config.method ?? 'get').toLowerCase()
    server.permintaan.push({ method, url, params: config.params })
    const balasan = server.balasan[`${method} ${url}`]
    if (!balasan) throw new Error(`tidak ada balasan palsu untuk ${method} ${url}`)
    const response: AxiosResponse = { status: balasan.status, statusText: 'x', headers: balasan.headers ?? {}, config, data: balasan.body }
    if (balasan.status >= 400) throw new AxiosError('gagal', 'ERR_BAD_REQUEST', config, null, response)
    return response
  }
  return { ...actual, api: actual.createApiClient({ adapter }) }
})
vi.mock('@/features/master-data/services/master.service', () => ({ masterService: { options: vi.fn(async () => []) } }))

import { Role, type RoleCode } from '@/features/auth/types'
import * as berkas from '@/features/kepegawaian/services/berkasUnduhan'
import { createShellRouter, loginAs } from '@/shared/layouts/__tests__/shellTestUtils'

import { rekapTukinService } from '../services/rekapTukin.service'
import RekapTukinPage from '../views/RekapTukinPage.vue'

enableAutoUnmount(afterEach)

const sukses = (data: unknown) => ({ status: 200, body: { status: 'success', data } })
const galat = (status: number, errors?: Record<string, string[]>) => ({ status, body: { status: 'error', message: 'x', ...(errors ? { errors } : {}) } })
import { useToast } from '@/shared/ui'
const toastTeks = () => useToast().items.value.map((t) => `${t.type}|${t.message}`)
const minta = (url: string) => server.permintaan.filter((p) => p.url === url)

const baris = (nip: string, nama: string, ekstra: Record<string, unknown> = {}) => ({
  nip, nama, unit_es1: 'Biro Uji', unit_es2: 'Satker Uji',
  pengurangan: { TL: '0.2', PSW: '0', TK: '1', TA: '0', CUTI: '0', TB: '0' },
  total_presensi: '1.2', total_skp: '0', total_potongan: '1.2', keterangan: 'Cuti tahunan', penyesuaian: null, galat: null,
  ...ekstra,
})
const rekap = (items: unknown[], ekstra: Record<string, unknown> = {}) => ({
  items, total: String(items.length), page: '1', per_page: '25', bulan: '2026-10',
  periode: { awal: '2026-09-16', akhir: '2026-10-15' }, lingkup: { tipe: 'kementerian', id: null, kode: '0', nama: 'Kementerian Uji' },
  jumlah_galat: '0', ...ekstra,
})
const ITEMS = [baris('199001012020011001', 'Budi Santoso'), baris('199201012021011002', 'Sari Dewi')]

async function mountRekap(role: RoleCode = Role.SUPER_ADMIN, il = false) {
  loginAs(role)
  const router = createShellRouter()
  router.addRoute({ path: '/presensi/tukin/rekap', name: 'presensi-rekap-tukin', component: { render: () => null } })
  router.addRoute({ path: '/presensi/tukin/rekap-il', name: 'presensi-rekap-tukin-il', component: { render: () => null } })
  await router.push('/presensi/tukin/rekap')
  const wrapper = mount(RekapTukinPage, { props: { il }, global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  await flushPromises()
  return { wrapper, router }
}

const bukaEkspor = async (wrapper: Awaited<ReturnType<typeof mountRekap>>['wrapper']) => {
  await wrapper.get('[data-testid="export-trigger"]').trigger('click')
  await flushPromises()
}
const pilihFormat = async (f: string) => {
  ;(document.body.querySelector(`[data-format="${f}"]`) as HTMLElement).click()
  await flushPromises()
}

beforeEach(() => {
  useToast().clear()
  server.balasan = {}
  server.permintaan = []
})

describe('RekapTukinPage', () => {
  it('role 1: parameter awal (unit_satker 0), kolom urut PRD 5B §7.3.4, nomor urut, lingkup & periode', async () => {
    server.balasan['get /presensi/tukin/rekap'] = sukses(rekap(ITEMS))
    const { wrapper } = await mountRekap()

    expect(minta('/presensi/tukin/rekap')[0]!.params).toMatchObject({ unit_satker: '0', page: 1, per_page: 25 })
    expect(wrapper.get('[data-testid="filter-laporan"]').text()).toMatch(/Unit/)
    const heads = wrapper.findAll('thead th').map((h) => h.text())
    expect(heads.slice(0, 5)).toEqual(['No', 'Nama', 'NIP', 'Unit Es. I', 'Unit Es. II'])
    expect(heads).toContain('Jumlah Pengurangan (%)')
    expect(heads.slice(6, 10)).toEqual(['Total Pengurangan Presensi (%)', 'Total Pengurangan SKP (%)', 'Total Potongan (%)', 'Keterangan'])
    expect(wrapper.findAll('thead th').filter((h) => ['TL', 'PSW', 'TK', 'TA', 'CUTI', 'TB'].includes(h.text())).map((h) => h.text())).toEqual(['TL', 'PSW', 'TK', 'TA', 'CUTI', 'TB'])
    expect(wrapper.get('[data-testid="rekap-row-199001012020011001"]').findAll('td')[0]!.text()).toBe('1')
    expect(wrapper.get('[data-testid="rekap-row-199201012021011002"]').findAll('td')[0]!.text()).toBe('2')
    expect(wrapper.get('[data-testid="rekap-ringkas"]').text()).toContain('Kementerian Uji')
    expect(wrapper.get('[data-testid="rekap-ringkas"]').text()).toContain('2 pegawai')
  })

  it('densitas tinggi: No/Nama/NIP sticky kiri dengan offset berurutan; angka koma Indonesia rata kanan', async () => {
    server.balasan['get /presensi/tukin/rekap'] = sukses(rekap(ITEMS))
    const { wrapper } = await mountRekap()

    const sel = wrapper.get('[data-testid="rekap-row-199001012020011001"]').findAll('td')
    expect(sel.slice(0, 3).every((c) => c.classes().includes('col-sticky-kiri'))).toBe(true)
    expect(sel[1]!.attributes('style')).toContain('--sticky-kiri: 3rem')
    expect(sel[2]!.attributes('style')).toContain('--sticky-kiri: 17rem')
    expect(wrapper.findAll('thead th').slice(0, 3).every((h) => h.classes().includes('col-sticky-kiri'))).toBe(true)
    expect(wrapper.get('[data-testid="rekap-row-199001012020011001"] [data-kolom="TL"]').text()).toBe('0,2')
    expect(wrapper.get('[data-testid="rekap-row-199001012020011001"] [data-kolom="TL"]').classes()).toContain('text-right')
    expect(wrapper.get('[data-testid="rekap-row-199001012020011001"] [data-kolom="total_potongan"]').text()).toBe('1,2')
  })

  it('CR-079: kolom Unit Es. I/II diberi lebar minimum supaya nama unit tidak membungkus banyak baris', async () => {
    server.balasan['get /presensi/tukin/rekap'] = sukses(rekap(ITEMS))
    const { wrapper } = await mountRekap()

    const th = wrapper.findAll('thead th').filter((h) => /^Unit Es\./.test(h.text()))
    expect(th.map((h) => h.classes())).toEqual([expect.arrayContaining(['min-w-[16rem]']), expect.arrayContaining(['min-w-[16rem]'])])
  })

  it('tanpa warna baris (legacy rekap tanpa warna) dan tanpa blok penanda tangan di layar', async () => {
    server.balasan['get /presensi/tukin/rekap'] = sukses(rekap(ITEMS))
    const { wrapper } = await mountRekap()
    expect(wrapper.get('[data-testid="rekap-row-199001012020011001"]').classes().join(' ')).not.toMatch(/status-/)
    expect(wrapper.text().toLowerCase()).not.toContain('penanda tangan')
  })

  it('baris galat tetap tampil dengan penanda dan pesan; baris lain tidak hilang', async () => {
    server.balasan['get /presensi/tukin/rekap'] = sukses(
      rekap(
        [
          baris('199001012020011001', 'Budi Santoso'),
          baris('199201012021011002', 'Sari Dewi', { pengurangan: null, total_presensi: null, total_skp: null, total_potongan: null, keterangan: '', galat: { code: 'data_tukin_belum_tersedia', message: 'Data Tukin belum tersedia.' } }),
        ],
        { jumlah_galat: '1' },
      ),
    )
    const { wrapper } = await mountRekap()

    expect(wrapper.findAll('[data-testid^="rekap-row-"]')).toHaveLength(2)
    expect(wrapper.get('[data-testid="rekap-galat-199201012021011002"]').text()).toContain('Data Tukin belum tersedia.')
    expect(wrapper.get('[data-testid="rekap-row-199201012021011002"] [data-kolom="TL"]').text()).toBe('—')
    expect(wrapper.get('[data-testid="rekap-jumlah-galat"]').text()).toContain('1 pegawai')
    expect(wrapper.find('[data-testid="rekap-galat-199001012020011001"]').exists()).toBe(false)
  })

  it('role 3: tanpa pemilih Unit/Satker dan tanpa unit_satker (dipaksa server), tanpa tab Instansi Lain', async () => {
    server.balasan['get /presensi/tukin/rekap'] = sukses(rekap(ITEMS))
    const { wrapper } = await mountRekap(Role.ADMIN_SATKER)
    expect(minta('/presensi/tukin/rekap')[0]!.params).not.toHaveProperty('unit_satker')
    expect(wrapper.get('[data-testid="filter-laporan"]').text()).not.toMatch(/Unit|Satker/)
    expect(wrapper.find('[data-testid="rekap-tab-il"]').exists()).toBe(false)
    // CR-286 R1 (N-6): Ekspor tetap di header kartu untuk role 3 (tanpa tab); grup Jenis Pegawai bernama.
    expect(wrapper.find('header [data-testid="export-trigger"]').exists()).toBe(true)
  })

  it('ekspor Excel memakai filter aktif dan menyimpan berkas dari server', async () => {
    server.balasan['get /presensi/tukin/rekap'] = sukses(rekap(ITEMS))
    server.balasan['get /presensi/tukin/rekap/xlsx'] = {
      status: 200, body: new Blob(['x']), headers: { 'content-disposition': 'attachment; filename="laporan_tukin_0_2026-10.xlsx"' },
    }
    const simpan = vi.spyOn(berkas, 'simpanBerkas').mockImplementation(() => undefined)
    const { wrapper } = await mountRekap()
    await bukaEkspor(wrapper)
    expect([...document.body.querySelectorAll('[data-format]')].map((n) => n.getAttribute('data-format'))).toEqual(['xlsx', 'pdf'])
    await pilihFormat('xlsx')

    expect(minta('/presensi/tukin/rekap/xlsx')[0]!.params).toMatchObject({ unit_satker: '0' })
    expect(minta('/presensi/tukin/rekap/xlsx')[0]!.params).not.toHaveProperty('page')
    expect(simpan).toHaveBeenCalledWith({ blob: expect.any(Blob), nama: 'laporan_tukin_0_2026-10.xlsx' })
    // CR-283: hasil ekspor lewat toast (pola CR-266).
    expect(toastTeks()).toEqual(['success|Berkas laporan_tukin_0_2026-10.xlsx diunduh.'])
    simpan.mockRestore()
  })

  it('ekspor PDF di atas batas / lingkup 0 → 422 unit_satker tampil sebagai pesan, tanpa menyimpan', async () => {
    server.balasan['get /presensi/tukin/rekap'] = sukses(rekap(ITEMS))
    server.balasan['get /presensi/tukin/rekap/pdf'] = galat(422, { unit_satker: ['Persempit lingkup atau unduh XLSX.'] })
    const simpan = vi.spyOn(berkas, 'simpanBerkas').mockImplementation(() => undefined)
    const { wrapper } = await mountRekap()
    await bukaEkspor(wrapper)
    await pilihFormat('pdf')

    // CR-283: galat ekspor = toast error; notice lama tidak ada, galat-muat tidak muncul, tabel tetap.
    expect(toastTeks()).toEqual(['error|Gagal mengekspor: Persempit lingkup atau unduh XLSX.'])
    expect(wrapper.find('[data-testid="rekap-ekspor-galat"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="rekap-tukin-galat"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="tabel-rekap-tukin"]').exists()).toBe(true)
    expect(simpan).not.toHaveBeenCalled()
    simpan.mockRestore()
  })

  it('varian Instansi Lain: /rekap-il, tanpa filter unit/jenis, hanya ekspor Excel', async () => {
    server.balasan['get /presensi/tukin/rekap-il'] = sukses(rekap(ITEMS, { lingkup: null }))
    const { wrapper } = await mountRekap(Role.SUPER_ADMIN, true)

    expect(minta('/presensi/tukin/rekap-il')[0]!.params).toEqual({ bulan: expect.stringMatching(/^\d{4}-\d{2}$/), page: 1, per_page: 25 })
    expect(wrapper.get('h1').text()).toBe('Rekap Tukin Instansi Lain')
    expect(wrapper.find('[data-testid="filter-jenis-pegawai"]').exists()).toBe(false)
    await bukaEkspor(wrapper)
    expect([...document.body.querySelectorAll('[data-format]')].map((n) => n.getAttribute('data-format'))).toEqual(['xlsx'])
  })

  it('tab Pegawai/Instansi Lain untuk role 1 berpindah route', async () => {
    server.balasan['get /presensi/tukin/rekap'] = sukses(rekap(ITEMS))
    const { wrapper, router } = await mountRekap()
    await wrapper.get('[data-testid="rekap-tab-il"]').trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.name).toBe('presensi-rekap-tukin-il')
  })

  it('paginasi server: halaman 2 meminta page=2 dan nomor urut melanjutkan', async () => {
    server.balasan['get /presensi/tukin/rekap'] = sukses(rekap(ITEMS, { total: '60' }))
    const { wrapper } = await mountRekap()
    const halaman2 = wrapper.findAll('button').find((b) => b.text().trim() === '2')
    expect(halaman2).toBeDefined()
    await halaman2!.trigger('click')
    await flushPromises()
    expect(minta('/presensi/tukin/rekap').at(-1)!.params).toMatchObject({ page: 2 })
    expect(wrapper.get('[data-testid="rekap-row-199001012020011001"]').findAll('td')[0]!.text()).toBe('26')
  })

  it('kosong dan galat muat (403) ditampilkan sebagai pesan', async () => {
    server.balasan['get /presensi/tukin/rekap'] = sukses(rekap([]))
    expect((await mountRekap()).wrapper.find('[data-testid="rekap-tukin-kosong"]').exists()).toBe(true)

    server.balasan['get /presensi/tukin/rekap'] = galat(403)
    expect((await mountRekap()).wrapper.get('[data-testid="rekap-tukin-galat"]').text()).toContain('tidak berhak')
  })
})

describe('RekapTukinPage — kosong tidak tampil sebelum data dimuat (CR-267)', () => {
  type DaftarRes = Awaited<ReturnType<typeof rekapTukinService.daftar>>

  async function mountTanpaTunggu() {
    loginAs(Role.SUPER_ADMIN)
    const router = createShellRouter()
    router.addRoute({ path: '/presensi/tukin/rekap', name: 'presensi-rekap-tukin', component: { render: () => null } })
    await router.push('/presensi/tukin/rekap')
    return mount(RekapTukinPage, { props: { il: false }, global: { plugins: [router] }, attachTo: document.body })
  }

  it('render pertama dan selama daftar tertunda: bukan teks kosong; sesudah respons kosong: teks kosong', async () => {
    let selesai!: (v: DaftarRes) => void
    const spy = vi.spyOn(rekapTukinService, 'daftar').mockReturnValue(new Promise((r) => (selesai = r)))
    try {
      const w = await mountTanpaTunggu()
      expect(w.find('[data-testid="rekap-tukin-kosong"]').exists()).toBe(false)
      await flushPromises()
      expect(spy).toHaveBeenCalled()
      expect(w.find('[data-testid="rekap-tukin-kosong"]').exists()).toBe(false)
      selesai({ ...rekap([]), total: 0, page: 1, per_page: 25, jumlah_galat: 0 } as unknown as DaftarRes)
      await flushPromises()
      expect(w.find('[data-testid="rekap-tukin-kosong"]').exists()).toBe(true)
    } finally {
      spy.mockRestore()
    }
  })

  it('galat muat: hanya pesan galat, tanpa teks kosong', async () => {
    server.balasan['get /presensi/tukin/rekap'] = galat(500)
    const w = await mountTanpaTunggu()
    await flushPromises()
    await flushPromises()
    expect(w.find('[data-testid="rekap-tukin-galat"]').exists()).toBe(true)
    expect(w.find('[data-testid="rekap-tukin-kosong"]').exists()).toBe(false)
  })
})

describe('CR-277: tampilan V5 (Figma Fase 5 E-01/E-01b)', () => {
  it('kartu kaca berjudul halaman; pemilih Pegawai / Instansi Lain di header; subjudul sejajar Ekspor; kepala tabel V5', async () => {
    server.balasan['get /presensi/tukin/rekap'] = sukses(rekap(ITEMS))
    const { wrapper: w } = await mountRekap()
    const panel = w.get('[data-testid="rekap-tukin-panel"]')
    expect(panel.attributes('data-glass')).toBe('true')
    expect(panel.get('header h2').text()).toBe('Rekap Tukin')
    expect(w.get('[data-testid="rekap-tukin-page"] h1').classes()).toContain('sr-only')
    expect(panel.get('header [data-testid="rekap-tab-pegawai"]').attributes('aria-pressed')).toBe('true')
    expect(panel.get('header [data-testid="rekap-tab-pegawai"]').classes()).toContain('bg-v5-primary')
    expect(panel.get('header [data-testid="rekap-tab-il"]').classes()).toContain('bg-v5-disabled')
    // CR-286: judul seksi ganda dihapus; Ekspor di header kartu; ringkasan + per halaman satu toolbar dengan Jenis Pegawai.
    expect(panel.findAll('h2').map((j) => j.text())).toEqual(['Rekap Tukin'])
    expect(panel.get('header').text()).toContain('Rekap potongan tunjangan kinerja seluruh pegawai pada lingkup dan bulan yang dipilih.')
    expect(panel.find('header [data-testid="export-trigger"]').exists()).toBe(true)
    // R1 (N-2): urutan DOM/fokus — pemilih Pegawai / Instansi Lain sebelum Ekspor.
    const tab = panel.get('header [data-testid="rekap-tab-il"]').element
    const eks = panel.get('header [data-testid="export-trigger"]').element
    expect(tab.compareDocumentPosition(eks) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy()
    const toolbar = panel.get('[data-testid="filter-toolbar"]')
    expect(toolbar.find('[data-testid="rekap-ringkas"]').exists()).toBe(true)
    expect(toolbar.find('[aria-label="Jumlah baris"]').exists()).toBe(true)
    expect(w.get('[data-testid="tabel-rekap-tukin"] th').classes()).toEqual(expect.arrayContaining(['col-sticky-kiri', '!bg-slate-50']))
    expect(w.find('[data-testid="rekap-legenda"]').exists()).toBe(true)
  })

  it('varian Instansi Lain: judul kartu dan tombol aktif berpindah', async () => {
    server.balasan['get /presensi/tukin/rekap-il'] = sukses(rekap(ITEMS, { lingkup: null }))
    const { wrapper: w } = await mountRekap(Role.SUPER_ADMIN, true)
    const panel = w.get('[data-testid="rekap-tukin-panel"]')
    expect(panel.get('header h2').text()).toBe('Rekap Tukin Instansi Lain')
    expect(panel.get('header [data-testid="rekap-tab-il"]').attributes('aria-pressed')).toBe('true')
  })

  it('kosong → UiStateMessage tanpa tabel; galat muat → UiStateMessage tanpa tabel', async () => {
    server.balasan['get /presensi/tukin/rekap'] = sukses(rekap([]))
    const { wrapper: w } = await mountRekap()
    expect(w.get('[data-testid="rekap-tukin-kosong"] [data-ui="state-message"]').text()).toContain('Tidak ada data untuk filter ini.')
    expect(w.find('[data-testid="tabel-rekap-tukin"]').exists()).toBe(false)
    w.unmount()

    server.balasan['get /presensi/tukin/rekap'] = galat(500)
    const { wrapper: w2 } = await mountRekap()
    expect(w2.find('[data-testid="rekap-tukin-galat"] [data-ui="state-message"]').exists()).toBe(true)
    expect(w2.find('[data-testid="tabel-rekap-tukin"]').exists()).toBe(false)
  })
})
