/**
 * Paket 7 M7 (MAKE-026) — PmkFormDialog + PmkDetailPage: kalkulator masa kerja dari server (debounce 300 ms, tanpa hitung
 * di FE), mker dikirim apa adanya, 4 berkas (2 MB) dengan galat 422 per kolom, role 1 memilih pegawai (pencarian server),
 * ubah (prefill, berkas yang sudah ada tidak wajib), dan halaman detail (data, stepper server, berkas, menu ⋮, galat).
 */
import { terapkanBatasUnggah } from '@/shared/batasUnggah'
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../services/pmk.service', () => ({
  KOLOM_BERKAS_PMK: ['file_kontrak', 'file_paklaring', 'file_surat_phk', 'file_slip_gaji'],
  pmkService: {
    list: vi.fn(),
    detail: vi.fn(),
    opsi: vi.fn(),
    hitungMker: vi.fn(),
    create: vi.fn(),
    update: vi.fn(),
    remove: vi.fn(),
    process: vi.fn(),
    berkas: vi.fn(),
    riwayat: vi.fn(),
    arsip: vi.fn(),
    tambahArsip: vi.fn(),
    hapusRiwayat: vi.fn(),
    hapusArsip: vi.fn(),
  },
}))
vi.mock('@/features/kepegawaian/services/pegawai.service', () => ({ pegawaiService: { list: vi.fn() } }))

import { Role } from '@/features/auth/types'
import { pegawaiService } from '@/features/kepegawaian/services/pegawai.service'
import type { ApiError } from '@/lib/axios'
import { rowMenuActions, selectRowAction } from '@/shared/components/__tests__/rowActionsMenu.helpers'
import { createShellRouter, loginAs } from '@/shared/layouts/__tests__/shellTestUtils'

import PmkFormDialog from '../components/PmkFormDialog.vue'
import { pmkService } from '../services/pmk.service'
import type { PmkItem, PmkOpsi } from '../types'
import PmkDetailPage from '../views/PmkDetailPage.vue'

const svc = vi.mocked(pmkService)
const pegawaiList = vi.mocked(pegawaiService.list)
const q = <T extends Element = HTMLElement>(sel: string) => document.body.querySelector<T>(sel)

const apiError = (status: number, errors: Record<string, string[]> | null = null): ApiError =>
  ({ status, message: `HTTP ${status}`, errors, isNetworkError: false, original: new Error('x') }) as ApiError

const OPSI: PmkOpsi = {
  jenis_pmk: ['Swasta', 'Negeri'],
  pegawai: { nip: '198001012005011001', nama: 'Budi' },
  tmt_cpns: '2005-01-01',
  tgl_awal_maks: '2004-12-31',
  berkas: { file_kontrak: 'Surat kontrak kerja', file_paklaring: 'Surat paklaring', file_surat_phk: 'Surat PHK', file_slip_gaji: 'Slip gaji' },
  can_create: true,
  adalah_pic: false,
}

const ITEM = {
  id: 31,
  nip: '198001012005011001',
  jenis_pmk: 'Swasta',
  instansi: 'PT Contoh',
  tgl_awal: '2001-01-01',
  tgl_akhir: '2003-06-30',
  mker_th: 2,
  mker_bl: 5,
  status: 0,
  reason_note: null,
  berkas: { file_kontrak: true, file_paklaring: false, file_surat_phk: false, file_slip_gaji: false },
  aksi_tersedia: [],
  label_status: 'Menunggu PIC',
  nada_status: 'warning',
  tahap: [
    { kode: 'diajukan', label: 'Diajukan', state: 'done', nama_petugas: null },
    { kode: 'pic', label: 'Diproses PIC', state: 'current', nama_petugas: null },
    { kode: 'selesai', label: 'Selesai', state: 'todo', nama_petugas: null },
  ],
  aksi: { ubah: true, hapus: true, proses: false },
} as unknown as PmkItem

function isi(sel: string, nilai: string): void {
  const el = q<HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement>(sel)
  if (!el) throw new Error(`isian ${sel} tidak ada`)
  el.value = nilai
  el.dispatchEvent(new Event(el.tagName === 'SELECT' ? 'change' : 'input'))
}

async function lewatJeda(ms = 300): Promise<void> {
  await vi.advanceTimersByTimeAsync(ms)
  await flushPromises()
}

async function mountForm(role: number = Role.PEGAWAI, row: PmkItem | null = null) {
  loginAs(role as never)
  const router = createShellRouter()
  await router.push('/')
  await router.isReady()
  const wrapper = mount(PmkFormDialog, { props: { open: true, row }, global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  return wrapper
}

async function isiDasar(): Promise<void> {
  isi('[data-testid="pmk-jenis"] select', 'Swasta')
  isi('[data-testid="pmk-instansi"] input', 'PT Contoh')
  isi('[data-testid="pmk-tgl-awal"] input', '2001-01-01')
  isi('[data-testid="pmk-tgl-akhir"] input', '2003-06-30')
  await lewatJeda()
}

afterEach(() => {
  terapkanBatasUnggah()
  document.body.innerHTML = ''
  vi.useRealTimers()
})
enableAutoUnmount(afterEach)

beforeEach(() => {
  for (const fn of Object.values(svc)) fn.mockReset()
  pegawaiList.mockReset()
  svc.opsi.mockResolvedValue(OPSI)
  svc.hitungMker.mockResolvedValue({ mker_th: 2, mker_bl: 5, peringatan: null })
  vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] })
})

describe('PmkFormDialog — kalkulator masa kerja', () => {
  it('debounce 300 ms: satu panggilan hitung-mker; angka dari server ditampilkan', async () => {
    await mountForm()
    isi('[data-testid="pmk-tgl-awal"] input', '2001-01-01')
    isi('[data-testid="pmk-tgl-akhir"] input', '2003-06-30')
    await vi.advanceTimersByTimeAsync(299)
    expect(svc.hitungMker).not.toHaveBeenCalled()

    await lewatJeda(2)

    expect(svc.hitungMker).toHaveBeenCalledTimes(1)
    expect(svc.hitungMker).toHaveBeenCalledWith('2001-01-01', '2003-06-30')
    expect(q('[data-testid="pmk-mker-th"]')?.textContent).toBe('2')
    expect(q('[data-testid="pmk-mker-bl"]')?.textContent).toBe('5')
  })

  it('peringatan dan galat 422 kalkulator tampil tanpa mengunci Simpan', async () => {
    svc.hitungMker.mockResolvedValueOnce({ mker_th: 0, mker_bl: 0, peringatan: 'Masa kerja kurang dari satu bulan.' })
    await mountForm()
    await isiDasar()
    expect(q('[data-testid="pmk-peringatan"]')?.textContent).toContain('kurang dari satu bulan')

    svc.hitungMker.mockRejectedValueOnce(apiError(422, { tgl_akhir: ['Tanggal akhir tidak boleh sebelum tanggal awal.'] }))
    isi('[data-testid="pmk-tgl-akhir"] input', '2000-01-01')
    await lewatJeda()

    expect(q('[data-testid="pmk-tgl-akhir"]')?.textContent).toContain('tidak boleh sebelum')
    expect(q<HTMLButtonElement>('[data-testid="pmk-simpan"]')?.disabled).toBe(false)
  })
})

describe('PmkFormDialog — simpan', () => {
  it('pegawai: kirim isian + mker dari server + berkas terpilih; selesai menutup dialog', async () => {
    svc.create.mockResolvedValue(ITEM)
    const wrapper = await mountForm()
    await isiDasar()
    const berkas = new File(['%PDF'], 'kontrak.pdf', { type: 'application/pdf' })
    const input = q<HTMLInputElement>('[data-testid="pmk-berkas-file_kontrak"] input[type="file"]')!
    Object.defineProperty(input, 'files', { value: [berkas], configurable: true })
    input.dispatchEvent(new Event('change'))
    await flushPromises()

    q('[data-testid="pmk-form"]')?.dispatchEvent(new Event('submit'))
    await flushPromises()

    expect(svc.create).toHaveBeenCalledWith(
      { jenis_pmk: 'Swasta', instansi: 'PT Contoh', tgl_awal: '2001-01-01', tgl_akhir: '2003-06-30', mker_th: '2', mker_bl: '5' },
      { file_kontrak: berkas },
    )
    expect(wrapper.emitted('saved')).toHaveLength(1)
    expect(wrapper.emitted('update:open')?.at(-1)).toEqual([false])
  })

  it('CR-362: Simpan sebelum jeda kalkulator selesai menunggu hitungan tanggal terbaru', async () => {
    svc.create.mockResolvedValue(ITEM)
    await mountForm()
    await isiDasar()
    svc.hitungMker.mockResolvedValue({ mker_th: 3, mker_bl: 0, peringatan: null })
    isi('[data-testid="pmk-tgl-akhir"] input', '2004-01-02')
    q('[data-testid="pmk-form"]')?.dispatchEvent(new Event('submit'))
    await flushPromises()
    expect(svc.hitungMker).toHaveBeenLastCalledWith('2001-01-01', '2004-01-02')
    expect(svc.create).toHaveBeenCalledWith(expect.objectContaining({ tgl_akhir: '2004-01-02', mker_th: '3', mker_bl: '0' }), {})
  })

  it('CR-362: hitungan gagal saat mengubah → tidak mengirim masa kerja lama', async () => {
    svc.hitungMker.mockRejectedValue({ status: 500, message: 'Galat', isNetworkError: false, original: new Error('x') })
    await mountForm(Role.PEGAWAI, ITEM)
    q('[data-testid="pmk-form"]')?.dispatchEvent(new Event('submit'))
    await flushPromises()
    expect(svc.update).not.toHaveBeenCalled()
    expect(q('[data-testid="pmk-kalkulator-galat"]')).not.toBeNull()
  })

  it('422 per kolom: tanggal, berkas, dan galat umum; dialog tetap terbuka', async () => {
    svc.create.mockRejectedValue(
      apiError(422, { tgl_awal: ['Tanggal awal harus sebelum TMT CPNS.'], file_kontrak: ['Surat kontrak kerja wajib diunggah.'], file_slip_gaji: ['Slip gaji wajib diunggah.'], lain: ['Tumpang tindih.'] }),
    )
    const wrapper = await mountForm()
    await isiDasar()

    q('[data-testid="pmk-form"]')?.dispatchEvent(new Event('submit'))
    await flushPromises()

    expect(q('[data-testid="pmk-tgl-awal"]')?.textContent).toContain('sebelum TMT CPNS')
    expect(q('[data-testid="pmk-berkas-file_kontrak"]')?.textContent).toContain('wajib diunggah')
    expect(q('[data-testid="pmk-berkas-file_slip_gaji"]')?.textContent).toContain('wajib diunggah')
    expect(q('[data-testid="pmk-form-error"]')?.textContent).toContain('Tumpang tindih')
    expect(wrapper.emitted('saved')).toBeUndefined()
  })

  it('opsi tanpa hak mengajukan (bukan PNS): pesan dan Simpan nonaktif', async () => {
    svc.opsi.mockResolvedValue({ ...OPSI, can_create: false })
    await mountForm()
    expect(q('[data-testid="pmk-tidak-bisa"]')).not.toBeNull()
    expect(q<HTMLButtonElement>('[data-testid="pmk-simpan"]')?.disabled).toBe(true)
  })

  it('role 1: cari pegawai → pilih saran memuat opsi?nip=, kirim nip', async () => {
    svc.create.mockResolvedValue(ITEM)
    pegawaiList.mockResolvedValue({ items: [{ nip: '198001012005011001', nama: 'Budi Santoso', glr_awal: null, glr_akhir: null }], total: 1, page: 1, per_page: 10 } as never)
    await mountForm(Role.SUPER_ADMIN)
    expect(svc.opsi).not.toHaveBeenCalled()
    expect(q('[data-testid="pmk-jenis"]')).toBeNull()

    isi('[data-testid="pegawai-picker"] input', 'budi')
    await lewatJeda()
    expect(pegawaiList).toHaveBeenCalledWith({ page: 1, per_page: 10, search: 'budi' })
    isi('[data-testid="pegawai-picker"] input', '198001012005011001 — Budi Santoso')
    await flushPromises()
    expect(svc.opsi).toHaveBeenCalledWith('198001012005011001')

    await isiDasar()
    q('[data-testid="pmk-form"]')?.dispatchEvent(new Event('submit'))
    await flushPromises()
    expect(svc.create.mock.calls[0]![0]).toMatchObject({ nip: '198001012005011001' })
  })

  it('ubah: prefill dari baris, opsi tanpa nip untuk pemilik, update dengan id dan berkas yang sudah ada tidak diminta ulang', async () => {
    svc.update.mockResolvedValue(ITEM)
    await mountForm(Role.PEGAWAI, ITEM)
    await lewatJeda()

    expect(q<HTMLInputElement>('[data-testid="pmk-instansi"] input')?.value).toBe('PT Contoh')
    expect(q('[data-testid="pmk-berkas-file_kontrak"]')?.textContent).toContain('Sudah ada')
    // R2: judul grup "Berkas Wajib (maks. 5 MB)" tidak tampil di mode Ubah.
    expect(q('[data-testid="pmk-berkas-judul-grup"]')).toBeNull()
    expect(q('[data-testid="pmk-berkas-file_paklaring"]')?.textContent).toContain('Wajib')

    q('[data-testid="pmk-form"]')?.dispatchEvent(new Event('submit'))
    await flushPromises()

    expect(svc.update).toHaveBeenCalledWith(31, expect.objectContaining({ instansi: 'PT Contoh', mker_th: '2', mker_bl: '5' }), {})
    expect(svc.create).not.toHaveBeenCalled()
  })
})

describe('PmkDetailPage', () => {
  async function mountDetail(role: number = Role.PEGAWAI) {
    vi.useRealTimers()
    loginAs(role as never)
    const router = createShellRouter()
    router.addRoute({ path: '/layanan/pmk', name: 'layanan-pmk', component: { render: () => null } })
    router.addRoute({ path: '/layanan/pmk/pengajuan/:id', name: 'layanan-pmk-detail', component: PmkDetailPage })
    await router.push('/layanan/pmk/pengajuan/31')
    await router.isReady()
    const wrapper = mount(PmkDetailPage, { global: { plugins: [router] }, attachTo: document.body })
    await flushPromises()
    return wrapper
  }

  it('menampilkan data, stepper dari tahap server, berkas, dan menu ⋮ tanpa Lihat detail', async () => {
    svc.detail.mockResolvedValue({ ...ITEM, berkas: { file_kontrak: true, file_paklaring: false, file_surat_phk: false, file_slip_gaji: true } })
    const wrapper = await mountDetail()

    expect(wrapper.get('[data-testid="pmk-detail-data"]').text()).toContain('1 Januari 2001 s.d. 30 Juni 2003')
    expect(wrapper.get('[data-testid="pmk-detail-data"]').text()).toContain('2 tahun 5 bulan')
    expect(wrapper.get('[data-testid="pmk-stepper"]').text()).toContain('Diproses PIC')
    expect(wrapper.get('[data-testid="pmk-berkas"]').text()).toContain('Surat kontrak kerja')
    expect((await rowMenuActions(wrapper, 'pmk-actions-31')).map((a) => a.key)).toEqual(['edit', 'berkas:file_kontrak', 'berkas:file_slip_gaji', 'hapus'])
  })

  it('pengajuan ditolak menampilkan alasan; 404 dan 403 pesan baku', async () => {
    svc.detail.mockResolvedValueOnce({ ...ITEM, status: 2, reason_note: 'Berkas tidak lengkap', label_status: 'Ditolak', nada_status: 'danger' })
    const wrapper = await mountDetail()
    expect(wrapper.get('[data-testid="pmk-alasan"]').text()).toContain('Berkas tidak lengkap')
    wrapper.unmount()

    svc.detail.mockRejectedValueOnce(apiError(404))
    const w2 = await mountDetail()
    expect(q('[data-testid="pmk-detail-error"]')?.textContent).toContain('Data tidak ditemukan')
    w2.unmount()

    svc.detail.mockRejectedValueOnce(apiError(403))
    await mountDetail()
    expect(q('[data-testid="pmk-detail-error"]')?.textContent).toContain('tidak berhak')
  })
})

describe('PmkFormDialog — V5 (CR-252)', () => {
  it('kerangka dialog V5: role dialog berlabel judul, lebar lg, fokus di dalam; Simpan di footer mengirim form lewat atribut form', async () => {
    await mountForm()
    const dialog = q('[data-testid="pmk-form-dialog"]') as HTMLElement
    expect(dialog.getAttribute('role')).toBe('dialog')
    expect(document.getElementById(dialog.getAttribute('aria-labelledby') ?? '')?.textContent).toBe('Ajukan PMK')
    expect(dialog.className).toContain('max-w-[50rem]')
    expect(dialog.contains(document.activeElement)).toBe(true)
    const form = q('[data-testid="pmk-form"]') as HTMLFormElement
    const simpan = q<HTMLButtonElement>('[data-ui="form-dialog-footer"] [data-testid="pmk-simpan"]')!
    expect(simpan.getAttribute('type')).toBe('submit')
    expect(simpan.getAttribute('form')).toBe(form.id)
    expect(form.id).not.toBe('')
    // Putusan Horii (R1): label "Tanggal Mulai" dan judul grup berkas; tombol tetap "Simpan".
    expect(form.querySelector('[data-testid="pmk-tgl-awal"]')?.textContent).toContain('Tanggal Mulai')
    expect(form.querySelector('[data-testid="pmk-tgl-awal"]')?.textContent).not.toContain('Tanggal Awal')
    expect(form.querySelector('[data-testid="pmk-berkas-judul-grup"]')?.textContent).toBe('Berkas Wajib (maks. 5 MB)')
    expect(simpan.textContent?.trim()).toBe('Simpan')
  })

  it('unggahan memakai tampilan dropzone untuk keempat berkas', async () => {
    await mountForm()
    for (const kolom of ['file_kontrak', 'file_paklaring', 'file_surat_phk', 'file_slip_gaji']) {
      expect(q(`[data-testid="pmk-berkas-${kolom}"] [data-testid="file-dropzone"]`)?.getAttribute('data-appearance')).toBe('dropzone')
    }
  })

  it('R1 F-5: berkas melebihi batas Web Config ditolak inline di kolomnya dan tidak ikut dikirim', async () => {
    svc.create.mockResolvedValue(ITEM)
    await mountForm()
    await isiDasar()
    terapkanBatasUnggah(3)
    const besar = new File([new Uint8Array(4 * 1024 * 1024)], 'kontrak-besar.pdf', { type: 'application/pdf' })
    const input = q<HTMLInputElement>('[data-testid="pmk-berkas-file_kontrak"] input[type="file"]')!
    Object.defineProperty(input, 'files', { value: [besar], configurable: true })
    input.dispatchEvent(new Event('change'))
    await flushPromises()

    expect(q('[data-testid="pmk-berkas-file_kontrak"]')?.textContent).toContain('Ukuran berkas melebihi 3 MB.')
    expect(q('[data-testid="pmk-form-error"]')).toBeNull()
    q('[data-testid="pmk-form"]')?.dispatchEvent(new Event('submit'))
    await flushPromises()
    for (const panggilan of svc.create.mock.calls) expect(JSON.stringify(panggilan[1] ?? {})).not.toContain('file_kontrak')
  })

  it('D-7: periode tumpang tindih (422 tgl_awal) tetap inline di Tanggal Mulai dengan pesan server, bukan banner atas', async () => {
    const pesan = 'Tanggal pengajuan PMK sudah terdaftar didalam sistem, silahkan gunakan tanggal pengajuan yang berbeda.'
    svc.create.mockRejectedValue(apiError(422, { tgl_awal: [pesan] }))
    await mountForm()
    await isiDasar()
    q<HTMLFormElement>('[data-testid="pmk-form"]')!.dispatchEvent(new Event('submit', { cancelable: true }))
    await flushPromises()
    expect(q('[data-testid="pmk-tgl-awal"]')?.textContent).toContain(pesan)
    expect(q('[data-testid="pmk-form-error"]')).toBeNull()
  })

  it('Esc menutup dialog (emit update:open false)', async () => {
    const wrapper = await mountForm()
    const dialog = q('[data-testid="pmk-form-dialog"]') as HTMLElement
    ;(document.activeElement ?? dialog).dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', code: 'Escape', bubbles: true, cancelable: true }))
    await flushPromises()
    expect(wrapper.emitted('update:open')?.at(-1)).toEqual([false])
  })
})

describe('PmkDetailPage — V5 (CR-252)', () => {
  async function mountDetail() {
    vi.useRealTimers()
    loginAs(Role.PEGAWAI as never)
    const router = createShellRouter()
    router.addRoute({ path: '/layanan/pmk', name: 'layanan-pmk', component: { render: () => null } })
    router.addRoute({ path: '/layanan/pmk/pengajuan/:id', name: 'layanan-pmk-detail', component: PmkDetailPage })
    await router.push('/layanan/pmk/pengajuan/31')
    await router.isReady()
    const wrapper = mount(PmkDetailPage, { global: { plugins: [router] }, attachTo: document.body })
    await flushPromises()
    return wrapper
  }
  const item = (extra: Record<string, unknown> = {}) =>
    ({
      ...ITEM,
      nama: 'Budi Santoso',
      berkas: { file_kontrak: true, file_paklaring: false, file_surat_phk: false, file_slip_gaji: true },
      format_berkas: { file_kontrak: 'pdf', file_paklaring: null, file_surat_phk: null, file_slip_gaji: 'png' },
      ...extra,
    }) as PmkItem

  it('kartu "Detail PMK"; kepala "PMK <jenis> - <nama>" (D-6), NIP, badge; satu h2', async () => {
    svc.detail.mockResolvedValue(item())
    const wrapper = await mountDetail()
    const halaman = wrapper.get('[data-testid="pmk-detail-page"]')
    expect(halaman.findAll('h2').map((h) => h.text())).toEqual(['Detail PMK'])
    expect(halaman.get('[data-testid="pmk-detail-kepala"] h3').text()).toBe('PMK Swasta - Budi Santoso')
    expect(halaman.get('[data-testid="pmk-detail-kepala"]').text()).toContain('NIP 198001012005011001')
    expect(halaman.get('[data-testid="status-layanan-badge"]').text()).toBe('Menunggu PIC')
  })

  it('nama kosong dari server → kepala memakai NIP', async () => {
    svc.detail.mockResolvedValue(item({ nama: '' }))
    const wrapper = await mountDetail()
    expect(wrapper.get('[data-testid="pmk-detail-kepala"] h3').text()).toBe('PMK Swasta - 198001012005011001')
  })

  it('stepper chip besar: state dari server; caption nama PIC dan waktu hanya bila dikirim (D-2)', async () => {
    svc.detail.mockResolvedValue(
      item({
        tahap: [
          { kode: 'diajukan', label: 'Diajukan', state: 'done', nama_petugas: null, waktu: '2026-11-01 08:15:00' },
          { kode: 'pic', label: 'Diproses PIC', state: 'current', nama_petugas: 'PIC Contoh', waktu: null },
          { kode: 'selesai', label: 'Selesai', state: 'todo', nama_petugas: null, waktu: null },
        ],
      }),
    )
    const wrapper = await mountDetail()
    const stepper = wrapper.get('[data-testid="pmk-stepper"] [data-ui="stepper-chip"]')
    expect(stepper.attributes('data-size')).toBe('besar')
    const langkah = stepper.findAll('[role="listitem"]')
    expect(langkah.map((l) => l.attributes('data-state'))).toEqual(['done', 'current', 'todo'])
    const caption = langkah.map((l) => l.find('[data-ui="stepper-caption"]'))
    expect(caption[0].text()).toContain('2026')
    expect(caption[1].text()).toBe('PIC Contoh')
    expect(caption[2].exists()).toBe(false)
  })

  it('Berkas: baris berkas + Unduh per berkas yang ada (D-3), format dari format_berkas, tanpa ukuran; yang belum ada "Belum ada"', async () => {
    svc.detail.mockResolvedValue(item())
    svc.berkas.mockResolvedValue({ blob: new Blob(['x']), nama: 'kontrak.pdf' } as never)
    Object.assign(URL, { createObjectURL: () => 'blob:x', revokeObjectURL: () => undefined })
    const klik = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => undefined)
    const wrapper = await mountDetail()
    expect(wrapper.get('[data-testid="pmk-detail-berkas-file_kontrak-nama"]').text()).toBe('Surat kontrak kerja')
    expect(wrapper.get('[data-testid="pmk-detail-berkas-file_kontrak-meta"]').text()).toBe('PDF')
    expect(wrapper.get('[data-testid="pmk-detail-berkas-file_slip_gaji-meta"]').text()).toBe('PNG')
    expect(wrapper.get('[data-testid="pmk-detail-berkas-file_paklaring-kosong"]').text()).toContain('Belum ada')
    expect(wrapper.find('[data-testid="pmk-detail-berkas-file_paklaring-unduh"]').exists()).toBe(false)
    expect(wrapper.get('[data-testid="pmk-berkas"]').text()).not.toMatch(/\d\s?(KB|MB)/)

    const tombol = wrapper.get('[data-testid="pmk-detail-berkas-file_kontrak-unduh"]')
    expect(tombol.attributes('aria-label')).toBe('Unduh Surat kontrak kerja')
    await tombol.trigger('click')
    await flushPromises()
    expect(svc.berkas).toHaveBeenCalledTimes(1)
    expect(svc.berkas).toHaveBeenCalledWith(31, 'file_kontrak')
    // Item ⋮ "Unduh …" tetap ada (tidak dihapus).
    expect((await rowMenuActions(wrapper, 'pmk-actions-31')).map((a) => a.key)).toEqual(['edit', 'berkas:file_kontrak', 'berkas:file_slip_gaji', 'hapus'])
    klik.mockRestore()
  })

  it('R1 U-2: kartu data menampilkan Nama dan Diajukan dari respons yang sudah ada; tanpa created_at → "-"', async () => {
    svc.detail.mockResolvedValue(item({ created_at: '2026-12-01 01:15:00' }))
    const wrapper = await mountDetail()
    expect(wrapper.get('[data-testid="pmk-detail-nama"]').text()).toBe('Budi Santoso')
    expect(wrapper.get('[data-testid="pmk-detail-diajukan"]').text()).toMatch(/2026/)
    expect(wrapper.get('[data-testid="pmk-detail-data"]').findAll('dt').map((d) => d.text())).toEqual(['Nama', 'Jenis PMK', 'Instansi', 'Periode', 'Masa Kerja', 'Diajukan'])
    wrapper.unmount()

    svc.detail.mockResolvedValue(item({ created_at: null }))
    const w2 = await mountDetail()
    expect(w2.get('[data-testid="pmk-detail-diajukan"]').text()).toBe('-')
  })

  it('R1 F-2: pmk/opsi gagal → nama berkas memakai label bawaan (bukan kunci kolom), sama dengan menu ⋮', async () => {
    svc.opsi.mockRejectedValueOnce(new Error('jaringan'))
    svc.detail.mockResolvedValue(item())
    const wrapper = await mountDetail()
    expect(wrapper.get('[data-testid="pmk-detail-berkas-file_kontrak-nama"]').text()).toBe('Surat Kontrak Kerja')
    expect(wrapper.get('[data-testid="pmk-detail-berkas-file_kontrak-unduh"]').attributes('aria-label')).toBe('Unduh Surat Kontrak Kerja')
    expect(wrapper.get('[data-testid="pmk-detail-berkas-file_paklaring-kosong"]').text()).toContain('Surat Paklaring')
    expect(wrapper.get('[data-testid="pmk-berkas"]').text()).not.toContain('file_')
  })

  it('R1 F-3: unduhan yang berjalan dari menu ⋮ menahan tombol Unduh di kartu Berkas (satu unduhan sekaligus)', async () => {
    let selesai: (v: unknown) => void = () => undefined
    svc.berkas.mockReturnValueOnce(new Promise((r) => (selesai = r)) as never)
    Object.assign(URL, { createObjectURL: () => 'blob:x', revokeObjectURL: () => undefined })
    const klik = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => undefined)
    svc.detail.mockResolvedValue(item())
    const wrapper = await mountDetail()

    await selectRowAction(wrapper, 'pmk-actions-31', 'berkas:file_kontrak')
    await flushPromises()
    const kartu = wrapper.get('[data-testid="pmk-detail-berkas-file_slip_gaji-unduh"]')
    const nonaktif = (el: { attributes: (n: string) => string | undefined }) => el.attributes('disabled') !== undefined || el.attributes('aria-disabled') === 'true'
    expect(nonaktif(kartu)).toBe(true)
    await kartu.trigger('click')
    await flushPromises()
    expect(svc.berkas).toHaveBeenCalledTimes(1)

    selesai({ blob: new Blob(['x']), nama: 'kontrak.pdf' })
    await flushPromises()
    expect(nonaktif(wrapper.get('[data-testid="pmk-detail-berkas-file_slip_gaji-unduh"]'))).toBe(false)
    klik.mockRestore()
  })

  it('R1 F-1: testid kartu Berkas di detail tidak sama dengan testid field unggah form', async () => {
    svc.detail.mockResolvedValue(item())
    const wrapper = await mountDetail()
    expect(wrapper.find('[data-testid="pmk-berkas-file_kontrak"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="pmk-detail-berkas-file_kontrak"]').exists()).toBe(true)
  })

  it('CR-255: tahap PIC ber-state rejected → chip ditolak dan caption merah di detail PMK', async () => {
    svc.detail.mockResolvedValue(
      item({
        status: 2,
        label_status: 'Ditolak',
        nada_status: 'danger',
        tahap: [
          { kode: 'diajukan', label: 'Diajukan', state: 'done', nama_petugas: null, waktu: '2026-12-01 08:15:00' },
          { kode: 'pic', label: 'Ditolak oleh PIC Contoh', state: 'rejected', nama_petugas: 'PIC Contoh', waktu: '2026-12-03 02:00:00' },
          { kode: 'selesai', label: 'Selesai', state: 'done', nama_petugas: null, waktu: '2026-12-03 02:00:00' },
        ],
      }),
    )
    const wrapper = await mountDetail()
    const langkah = wrapper.get('[data-testid="pmk-stepper"] [data-ui="stepper-chip"]').findAll('[role="listitem"]')
    expect(langkah.map((l) => l.attributes('data-state'))).toEqual(['done', 'rejected', 'done'])
    expect(langkah[1].text()).toContain('Ditolak oleh PIC Contoh, ditolak')
    expect(langkah[1].get('[data-ui="stepper-caption"]').classes()).toContain('text-danger-strong')
    expect(langkah[0].get('[data-ui="stepper-caption"]').classes()).not.toContain('text-danger-strong')
  })

  it('data lama tanpa format_berkas tidak membuat halaman gagal (tanpa meta format)', async () => {
    svc.detail.mockResolvedValue({ ...ITEM, berkas: { file_kontrak: true, file_paklaring: false, file_surat_phk: false, file_slip_gaji: false } } as PmkItem)
    const wrapper = await mountDetail()
    expect(wrapper.get('[data-testid="pmk-detail-berkas-file_kontrak-nama"]').text()).toBe('Surat kontrak kerja')
    expect(wrapper.find('[data-testid="pmk-detail-berkas-file_kontrak-meta"]').exists()).toBe(false)
  })
})

describe('PmkFormDialog — CR-396', () => {
  it('O-75: opsi pegawai sebelumnya yang datang terlambat diabaikan', async () => {
    const A = '198001012005011001'
    const B = '199001012015011002'
    const lepas: Record<string, (o: PmkOpsi) => void> = {}
    svc.opsi.mockImplementation((nip?: string) => new Promise((r) => (lepas[nip!] = r)))
    const w = await mountForm(Role.SUPER_ADMIN)
    const picker = w.findComponent({ name: 'PegawaiPicker' })
    picker.vm.$emit('pilih', A)
    await flushPromises()
    picker.vm.$emit('pilih', B)
    await flushPromises()
    lepas[B]!({ ...OPSI, berkas: { ...OPSI.berkas, file_kontrak: 'Berkas milik B' } })
    await flushPromises()
    lepas[A]!({ ...OPSI, berkas: { ...OPSI.berkas, file_kontrak: 'Berkas milik A' } })
    await flushPromises()
    expect(document.body.textContent).toContain('Berkas milik B')
    expect(document.body.textContent).not.toContain('Berkas milik A')
  })
})
