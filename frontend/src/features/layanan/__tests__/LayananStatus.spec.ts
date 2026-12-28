/**
 * Paket 8 M7 (MAKE-026) — Status Layanan: service dengan KLIEN ASLI (amplop backend nyata, string MySQLi, tautan internal
 * saja) dan halaman (filter Unit/Satker hanya role 1/3/4/5, Jenis/Status/pencarian/jumlah baris, stepper + PIC dari server,
 * ⋮ "Lihat detail" hanya bila server mengizinkan, navigasi ke `url_detail`, galat 403, keadaan kosong).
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
vi.mock('@/features/master-data/services/master.service', () => ({ masterService: { options: vi.fn() } }))

import { clickIconAction, iconActions } from '@/shared/components/__tests__/iconActions.helpers'
import { Role } from '@/features/auth/types'
import { masterService } from '@/features/master-data/services/master.service'
import { createShellRouter, loginAs } from '@/shared/layouts/__tests__/shellTestUtils'

import * as berkas from '@/features/kepegawaian/services/berkasUnduhan'

import { layananStatusService } from '../services/layananStatus.service'
import LayananStatusPage from '../views/LayananStatusPage.vue'

const options = vi.mocked(masterService.options)
const q = <T extends Element = HTMLElement>(sel: string) => document.body.querySelector<T>(sel)

const sukses = (data: unknown) => ({ status: 200, body: { status: 'success', data } })
const galat = (status: number) => ({ status, body: { status: 'error', message: 'x', errors: null } })

const item = (extra: Record<string, unknown> = {}) => ({
  jenis: 'tb',
  jenis_layanan: 'Tugas Belajar',
  id: '12',
  nip: '199001012015011001',
  nama: 'Contoh Pegawai, S.E.',
  unit: 'Unit Contoh',
  satker: 'Satker Contoh',
  tanggal_pengajuan: '2026-10-21T08:00:00+07:00', // ISO WIB (CR-086); tahap[].waktu tetap UTC tanpa zona
  status: '0',
  ringkasan: 'Tugas Belajar S.1 - Universitas Contoh',
  label_status: 'Menunggu PIC',
  nada_status: 'warning',
  tahap: [
    { kode: 'diajukan', label: 'Diajukan', state: 'done', nama_petugas: null, waktu: '2026-10-21 01:00:00' },
    { kode: 'pic', label: 'Verifikasi PIC', state: 'current', nama_petugas: null, waktu: null },
    { kode: 'selesai', label: 'Selesai', state: 'todo', nama_petugas: null, waktu: null },
  ],
  petugas: [{ peran: 'PIC', nip: '198001012005011001', nama: 'Contoh PIC' }],
  catatan: null,
  url_detail: '/layanan/tb/12',
  aksi: { lihat_detail: '1' },
  ...extra,
})

const daftar = (items: unknown[], total = items.length, canExport: unknown = true) =>
  sukses({ items, total: String(total), page: '1', per_page: '10', jenis: [], can_export: canExport })

beforeEach(() => {
  server.balasan = {}
  server.permintaan = []
  options.mockReset()
  options.mockResolvedValue([{ id: 'U1', nama: 'Unit Satu', parent: null }])
})

describe('layananStatusService — amplop backend nyata lewat klien asli', () => {
  it('list() membuka amplop, menormalkan string, tahap + waktu, petugas, dan parameter', async () => {
    server.balasan['get /layanan/status'] = daftar([item()], 41)

    const hasil = await layananStatusService.list({ page: 2, per_page: 10, jenis: 'tb', status: 'berjalan', id_unit: 'U1', id_satker: '', search: 'contoh' })

    expect(hasil.total).toBe(41)
    expect(hasil.page).toBe(1)
    const row = hasil.items[0]!
    expect(row.id).toBe(12)
    expect(row.status).toBe(0)
    expect(row.jenis).toBe('tb')
    expect(row.nada_status).toBe('warning')
    expect(row.tahap).toHaveLength(3)
    expect(row.tahap[0]).toMatchObject({ kode: 'diajukan', state: 'done', waktu: '2026-10-21 01:00:00' })
    expect(row.petugas).toEqual([{ peran: 'PIC', nip: '198001012005011001', nama: 'Contoh PIC' }])
    expect(row.lihat_detail).toBe(true)
    expect(row.url_detail).toBe('/layanan/tb/12')
    expect(server.permintaan[0]?.params).toEqual({ page: 2, per_page: 10, jenis: 'tb', status: 'berjalan', id_unit: 'U1', search: 'contoh' })
  })

  it('tautan tidak aman (https://, //, tanpa /) dibuang; lihat_detail=false tanpa url', async () => {
    server.balasan['get /layanan/status'] = daftar([
      item({ id: '1', url_detail: 'https://jahat.example/x' }),
      item({ id: '2', url_detail: '//jahat.example/x' }),
      item({ id: '3', url_detail: 'layanan/tb/3' }),
      item({ id: '4', url_detail: null, aksi: { lihat_detail: '0' } }),
      item({ id: '5', url_detail: '/layanan/tb/5', aksi: { lihat_detail: '0' } }),
    ])

    const { items } = await layananStatusService.list({ page: 1, per_page: 10 })

    expect(items.map((r) => [r.url_detail, r.lihat_detail])).toEqual([
      [null, false],
      [null, false],
      [null, false],
      [null, false],
      ['/layanan/tb/5', false],
    ])
  })

  it('data kosong/rusak tidak melempar; jenis tak dikenal tidak merusak daftar', async () => {
    server.balasan['get /layanan/status'] = sukses({})
    expect((await layananStatusService.list({ page: 1, per_page: 10 })).items).toEqual([])

    server.balasan['get /layanan/status'] = daftar([{ jenis: 'xyz', id: '1' }])
    expect((await layananStatusService.list({ page: 1, per_page: 10 })).items[0]?.petugas).toEqual([])
  })

  it('422 diteruskan sebagai ApiError', async () => {
    server.balasan['get /layanan/status'] = { status: 422, body: { status: 'error', message: 'Validasi gagal.', errors: { status: ['Filter status kode memerlukan jenis layanan.'] } } }
    await expect(layananStatusService.list({ page: 1, per_page: 10, status: '1' })).rejects.toMatchObject({ status: 422 })
  })
})

describe('layananStatusService.ekspor — klien asli, biner', () => {
  it('memanggil GET layanan/status/ekspor dengan format + filter aktif (kosong dibuang) dan memberi nama dari server', async () => {
    server.balasan['get /layanan/status/ekspor'] = {
      status: 200,
      body: new Blob(['PK']),
      headers: { 'content-disposition': 'attachment; filename="status_layanan_20261028_101500.xlsx"', 'content-type': 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' },
    }

    const hasil = await layananStatusService.ekspor('xlsx', { jenis: 'tb', status: '', id_unit: 'U1', id_satker: '', search: 'contoh' })

    expect(server.permintaan[0]?.params).toEqual({ format: 'xlsx', jenis: 'tb', id_unit: 'U1', search: 'contoh' })
    expect(hasil.blob).toBeInstanceOf(Blob)
    expect(hasil.nama).toBe('status_layanan_20261028_101500.xlsx')
  })

  it('list() membaca can_export (boolean/"1"); tanpa flag → false', async () => {
    server.balasan['get /layanan/status'] = daftar([], 0, true)
    expect((await layananStatusService.list({ page: 1, per_page: 10 })).can_export).toBe(true)
    server.balasan['get /layanan/status'] = daftar([], 0, '1')
    expect((await layananStatusService.list({ page: 1, per_page: 10 })).can_export).toBe(true)
    server.balasan['get /layanan/status'] = sukses({ items: [], total: '0' })
    expect((await layananStatusService.list({ page: 1, per_page: 10 })).can_export).toBe(false)
  })
})

describe('LayananStatusPage', () => {
  async function mountPage(role: number = Role.PEGAWAI) {
    loginAs(role as never)
    const router = createShellRouter()
    router.addRoute({ path: '/layanan/status', name: 'layanan-status', component: LayananStatusPage })
    router.addRoute({ path: '/layanan/tb/:id', name: 'tb-detail', component: { render: () => null } })
    await router.push('/layanan/status')
    await router.isReady()
    const wrapper = mount(LayananStatusPage, { global: { plugins: [router] }, attachTo: document.body })
    await flushPromises()
    return { wrapper, router }
  }

  afterEach(() => {
    document.body.innerHTML = ''
  })
  enableAutoUnmount(afterEach)

  it('baris: avatar + NIP + satker, jenis + ringkasan, stepper dan badge dari server, PIC', async () => {
    server.balasan['get /layanan/status'] = daftar([item()])
    const { wrapper } = await mountPage()

    const baris = wrapper.get('[data-testid="layanan-row-tb-12"]')
    expect(baris.text()).toContain('Contoh Pegawai, S.E.')
    expect(baris.text()).toContain('199001012015011001')
    expect(baris.get('[data-testid="layanan-jenis"]').text()).toBe('Tugas Belajar')
    expect(baris.text()).toContain('Tugas Belajar S.1 - Universitas Contoh')
    expect(baris.get('td [data-ui="stepper-chip"][data-size="ringkas"]').text()).toContain('Verifikasi PIC')
    expect(baris.get('[data-testid="status-layanan-badge"]').text()).toBe('Menunggu PIC')
    expect(baris.get('[data-testid="layanan-petugas"]').text()).toContain('PIC: Contoh PIC')
  })

  it('CR-395 (U-63): kotak jumlah baris rata bawah dengan filter lain (mengalahkan `sm:items-center` bawaan toolbar)', async () => {
    server.balasan['get /layanan/status'] = daftar([item()])
    const { wrapper } = await mountPage()
    expect(wrapper.get('[data-ui="table-toolbar"]').classes()).toContain('sm:!items-end')
  })

  it('CR-255: tahap ber-state rejected tampil sebagai chip merah di stepper ringkas (teks pembaca layar "ditolak")', async () => {
    server.balasan['get /layanan/status'] = daftar([
      item({
        status: '2',
        label_status: 'Ditolak',
        nada_status: 'danger',
        tahap: [
          { kode: 'diajukan', label: 'Diajukan', state: 'done', nama_petugas: null, waktu: '2026-10-21 01:00:00' },
          { kode: 'pic', label: 'Ditolak oleh Contoh PIC', state: 'rejected', nama_petugas: 'Contoh PIC', waktu: '2026-10-22 01:00:00' },
          { kode: 'selesai', label: 'Selesai', state: 'done', nama_petugas: null, waktu: '2026-10-22 01:00:00' },
        ],
      }),
    ])
    const { wrapper } = await mountPage()

    const langkah = wrapper.get('[data-testid="layanan-row-tb-12"]').findAll('[data-ui="stepper-chip"] li')
    expect(langkah.map((l) => l.attributes('data-state'))).toEqual(['done', 'rejected', 'done'])
    expect(langkah[1]!.text()).toContain('Ditolak oleh Contoh PIC, ditolak')
    expect(langkah[1]!.attributes('aria-current')).toBeUndefined()
  })

  it('tanpa PIC: catatan server tampil; tombol ikon Lihat detail (MAKE-099) membuka url_detail', async () => {
    server.balasan['get /layanan/status'] = daftar([item({ petugas: [], catatan: 'PIC belum ditunjuk' })])
    const { wrapper, router } = await mountPage()
    expect(wrapper.get('[data-testid="layanan-petugas"] .text-danger').text()).toContain('PIC belum ditunjuk')

    expect(iconActions(wrapper, 'layanan-row-tb-12')).toEqual([
      { testid: 'layanan-detail-tb-12', label: 'Lihat detail Tugas Belajar Contoh Pegawai, S.E.', danger: false, disabled: false },
    ])
    await clickIconAction(wrapper, 'layanan-detail-tb-12')
    await flushPromises()

    expect(router.currentRoute.value.path).toBe('/layanan/tb/12')
  })

  it('tanpa hak detail (role 4/5): tidak ada tombol Lihat detail', async () => {
    server.balasan['get /layanan/status'] = daftar([item({ url_detail: null, aksi: { lihat_detail: '0' } })])
    const { wrapper } = await mountPage(Role.ADMIN_VIEW_ESELON1)

    expect(wrapper.find('[data-testid="layanan-detail-tb-12"]').exists()).toBe(false)
    expect(wrapper.get('[data-testid="layanan-row-tb-12"]').text()).toContain('Contoh Pegawai')
  })

  it('filter Unit/Satker hanya untuk role 1, 3, 4, 5; role 2 tanpa filter itu dan tanpa panggilan opsi master', async () => {
    server.balasan['get /layanan/status'] = daftar([])
    const { wrapper } = await mountPage(Role.PEGAWAI)
    expect(wrapper.get('[data-testid="layanan-status-filter"]').text()).not.toContain('Unit')
    expect(options).not.toHaveBeenCalled()
    wrapper.unmount()

    await mountPage(Role.SUPER_ADMIN)
    expect(q('[data-testid="layanan-status-filter"]')?.textContent).toContain('Unit')
    expect(options).toHaveBeenCalledWith('unit', undefined)
  })

  it('CR-404: pilihan Jenis Admin Satker hanya Cuti', async () => {
    server.balasan['get /layanan/status'] = daftar([])
    const { wrapper } = await mountPage(Role.ADMIN_SATKER)
    const pilihan = wrapper.get('[data-testid="layanan-status-filter"]').findAll('select').map((s) => s.findAll('option').map((o) => o.element.value).filter(Boolean))
    expect(pilihan).toContainEqual(['cuti'])
    expect(pilihan.flat()).not.toContain('tb')
  })

  it('filter Jenis dan Status mengirim parameter ke server dan kembali ke halaman 1', async () => {
    server.balasan['get /layanan/status'] = daftar([])
    const { wrapper } = await mountPage()
    const awal = server.permintaan.length

    const jenis = wrapper.get('[data-testid="layanan-status-filter"]').findAll('select')[0]!
    await jenis.setValue('pmk')
    await flushPromises()
    const status = wrapper.get('[data-testid="layanan-status-filter"]').findAll('select')[1]!
    await status.setValue('berjalan')
    await flushPromises()

    expect(server.permintaan.length).toBeGreaterThan(awal)
    expect(server.permintaan.at(-1)?.params).toMatchObject({ page: 1, per_page: 10, jenis: 'pmk', status: 'berjalan' })
  })

  it('403 → pesan baku Indonesia; daftar kosong → "Tidak ada data pada lingkup ini."', async () => {
    server.balasan['get /layanan/status'] = galat(403)
    const { wrapper } = await mountPage()
    expect(q('[data-testid="layanan-status-error"]')?.textContent).toContain('tidak berhak')
    const error = wrapper.get('[data-testid="layanan-status-error"][data-state="error"]')
    expect(error.get('button').text()).toBe('Muat Ulang')
    server.balasan['get /layanan/status'] = daftar([])
    await error.get('button').trigger('click')
    await flushPromises()
    expect(wrapper.get('[data-testid="layanan-status-empty"][data-ui="state-message"]').text()).toBe('Tidak ada data pada lingkup ini.')
  })

  it('tombol Ekspor hanya bila server mengizinkan (can_export)', async () => {
    server.balasan['get /layanan/status'] = daftar([item()], 1, false)
    const { wrapper } = await mountPage()
    expect(wrapper.find('[data-testid="export-trigger"]').exists()).toBe(false)
    wrapper.unmount()

    server.balasan['get /layanan/status'] = daftar([item()], 1, true)
    await mountPage()
    expect(q('[data-testid="export-trigger"]')?.textContent).toContain('Ekspor')
  })

  it('Ekspor memakai filter aktif, memilih CSV/XLSX, dan menyimpan berkas dari server', async () => {
    server.balasan['get /layanan/status'] = daftar([item()])
    server.balasan['get /layanan/status/ekspor'] = {
      status: 200,
      body: new Blob(['x']),
      headers: { 'content-disposition': 'attachment; filename="status_layanan_20261028_101500.csv"', 'content-type': 'text/csv; charset=UTF-8' },
    }
    const simpan = vi.spyOn(berkas, 'simpanBerkas').mockImplementation(() => undefined)
    const { wrapper } = await mountPage()
    await wrapper.get('[data-testid="layanan-status-filter"]').findAll('select')[0]!.setValue('tb')
    await flushPromises()

    await wrapper.get('[data-testid="export-trigger"]').trigger('click')
    await flushPromises()
    expect([...document.body.querySelectorAll('[data-format]')].map((n) => n.getAttribute('data-format'))).toEqual(['xlsx', 'csv'])
    ;(document.body.querySelector('[data-format="csv"]') as HTMLElement).click()
    await flushPromises()

    const minta = server.permintaan.find((p) => p.url === '/layanan/status/ekspor')
    expect(minta?.params).toEqual({ format: 'csv', jenis: 'tb' })
    expect(simpan).toHaveBeenCalledWith({ blob: expect.any(Blob), nama: 'status_layanan_20261028_101500.csv' })
    simpan.mockRestore()
  })

  it('Ekspor gagal (422 batas baris) → pesan galat, tidak menyimpan berkas', async () => {
    server.balasan['get /layanan/status'] = daftar([item()])
    const pesan = 'Data terlalu banyak untuk diekspor (maksimal 20000 baris); persempit filter.'
    server.balasan['get /layanan/status/ekspor'] = {
      status: 422,
      body: new Blob([JSON.stringify({ errors: { format: pesan } })], { type: 'application/json' }),
    }
    const simpan = vi.spyOn(berkas, 'simpanBerkas').mockImplementation(() => undefined)
    const { wrapper } = await mountPage()

    await wrapper.get('[data-testid="export-trigger"]').trigger('click')
    await flushPromises()
    ;(document.body.querySelector('[data-format="xlsx"]') as HTMLElement).click()
    await flushPromises()

    expect(q('[data-testid="layanan-status-ekspor-error"]')?.textContent).toContain(`Gagal mengekspor: ${pesan}`)
    expect(simpan).not.toHaveBeenCalled()
    simpan.mockRestore()
  })

  it('paginasi muncul bila total melebihi jumlah baris', async () => {
    server.balasan['get /layanan/status'] = daftar([item()], 35)
    const { wrapper } = await mountPage()
    expect(wrapper.text()).toContain('35')
    expect(wrapper.find('nav[aria-label], [role="navigation"]').exists()).toBe(true)
  })
})

describe('LayananStatusPage — kosong tidak tampil sebelum data dimuat (CR-267)', () => {
  async function mountTanpaTunggu() {
    loginAs(Role.PEGAWAI as never)
    const router = createShellRouter()
    router.addRoute({ path: '/layanan/status', name: 'layanan-status', component: LayananStatusPage })
    await router.push('/layanan/status')
    await router.isReady()
    return mount(LayananStatusPage, { global: { plugins: [router] }, attachTo: document.body })
  }

  afterEach(() => vi.restoreAllMocks())

  it('daftar tertunda: bukan teks kosong; sesudah respons kosong: teks kosong tampil', async () => {
    type Res = Awaited<ReturnType<typeof layananStatusService.list>>
    let selesai!: (v: Res) => void
    vi.spyOn(layananStatusService, 'list').mockReturnValue(new Promise((r) => (selesai = r)))
    const w = await mountTanpaTunggu()
    expect(w.find('[data-testid="layanan-status-empty"]').exists()).toBe(false)
    await flushPromises()
    expect(w.find('[data-testid="layanan-status-empty"]').exists()).toBe(false)

    selesai({ items: [], total: 0, page: 1, per_page: 10, jenis: [], can_export: false } as unknown as Res)
    await flushPromises()
    expect(w.find('[data-testid="layanan-status-empty"]').exists()).toBe(true)
  })

  it('galat muat: hanya galat, tanpa teks kosong', async () => {
    vi.spyOn(layananStatusService, 'list').mockRejectedValue(new Error('x'))
    const w = await mountTanpaTunggu()
    await flushPromises()
    expect(w.find('[data-testid="layanan-status-error"]').exists()).toBe(true)
    expect(w.find('[data-testid="layanan-status-empty"]').exists()).toBe(false)
  })
})
