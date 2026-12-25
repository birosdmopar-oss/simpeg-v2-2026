/**
 * Paket 7 M7 (MAKE-026) — PmkPage: tab per role (Riwayat PMK semua, Pengajuan Saya role 2, Perlu Persetujuan PIC, Monitoring
 * 1/3), menu ⋮ dari `aksi {}`/`aksi_tersedia[]`/berkas server (AGENTS §1), proses PIC (Proses/Setujui/Tolak), unduh berkas,
 * hapus, riwayat final (arsip/hapus hanya `can_edit`), dan keadaan galat. Service di-mock; amplop diuji di pmk.service.amplop.spec.
 */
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
vi.mock('@/features/kepegawaian/services/berkasUnduhan', async (importOriginal) => ({ ...(await importOriginal<object>()), simpanBerkas: vi.fn() }))

import { Role } from '@/features/auth/types'
import { simpanBerkas } from '@/features/kepegawaian/services/berkasUnduhan'
import type { ApiError } from '@/lib/axios'
import { rowMenuActions, selectRowAction } from '@/shared/components/__tests__/rowActionsMenu.helpers'
import { createShellRouter, loginAs } from '@/shared/layouts/__tests__/shellTestUtils'
import { useToast } from '@/shared/ui'

import { pmkService } from '../services/pmk.service'
import type { AksiProsesPmk, PmkItem, PmkListResponse, PmkOpsi, RiwayatPmkResponse } from '../types'
import PmkPage from '../views/PmkPage.vue'

const svc = vi.mocked(pmkService)
/** Label tab utama (tanpa pemilih tampilan pill CR-306). */
const labelTab = (w: { findAll: (s: string) => { map: <T>(f: (t: { text: () => string }) => T) => T[] } }) =>
  w.findAll('[data-testid="pmk-tabs"] [role="tab"]').map((t) => t.text())
const q = <T extends Element = HTMLElement>(sel: string) => document.body.querySelector<T>(sel)

const apiError = (status: number, errors: Record<string, string[]> | null = null): ApiError =>
  ({ status, message: `HTTP ${status}`, errors, isNetworkError: false, original: new Error('x') }) as ApiError

const OPSI: PmkOpsi = {
  jenis_pmk: ['Swasta', 'Negeri'],
  pegawai: null,
  tmt_cpns: null,
  tgl_awal_maks: null,
  berkas: { file_kontrak: 'Surat kontrak kerja', file_paklaring: 'Surat paklaring', file_surat_phk: 'Surat PHK', file_slip_gaji: 'Slip gaji' },
  can_create: true,
  adalah_pic: true,
}

const baris = (id: number, extra: Partial<PmkItem> & { aksi?: Record<string, boolean> } = {}): PmkItem =>
  ({
    id,
    nip: '198001012005011001',
    jenis_pmk: 'Swasta',
    instansi: 'PT Contoh',
    tgl_awal: '2001-01-01',
    tgl_akhir: '2003-06-30',
    mker_th: 2,
    mker_bl: 5,
    status: 0,
    reason_note: null,
    berkas: { file_kontrak: false, file_paklaring: false, file_surat_phk: false, file_slip_gaji: false },
    aksi_tersedia: [],
    created_at: null,
    approved_at: null,
    label_status: 'Menunggu PIC',
    nada_status: 'warning',
    tahap: [],
    ...extra,
    aksi: { ubah: false, hapus: false, proses: false, ...(extra.aksi ?? {}) },
  }) as PmkItem

const daftar = (mode: PmkListResponse['mode'], items: PmkItem[], can_create = false, can_process = false): PmkListResponse => ({
  items,
  total: items.length,
  page: 1,
  per_page: 20,
  mode,
  can_create,
  can_process,
})

const RIWAYAT: RiwayatPmkResponse = {
  items: [{ id: 5, nip: '198001012005011001', no_sk: 'SK-PMK-1', tgl_sk: '2020-01-01', instansi: 'PT Lama', tgl_awal: '1999-01-01', tgl_akhir: '2000-12-31', mker_th: 1, mker_bl: 11, arsip: [{ id_attachment: 9, display_name: 'sk.pdf' }] }],
  total: 1,
  page: 1,
  per_page: 20,
  can_edit: true,
}

async function mountPage(role: number, query = '') {
  loginAs(role as never)
  const router = createShellRouter()
  router.addRoute({ path: '/layanan/pmk', name: 'layanan-pmk', component: PmkPage })
  router.addRoute({ path: '/layanan/pmk/pengajuan/:id', name: 'layanan-pmk-detail', component: { render: () => null } })
  await router.push(`/layanan/pmk${query}`)
  await router.isReady()
  const wrapper = mount(PmkPage, { global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  return { wrapper, router }
}

function isi(sel: string, nilai: string): void {
  const el = q<HTMLTextAreaElement>(sel)
  if (!el) throw new Error(`isian ${sel} tidak ada`)
  el.value = nilai
  el.dispatchEvent(new Event('input'))
}

afterEach(() => {
  document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)

beforeEach(() => {
  for (const fn of Object.values(svc)) fn.mockReset()
  useToast().clear()
  vi.mocked(simpanBerkas).mockReset()
  svc.opsi.mockResolvedValue(OPSI)
  svc.riwayat.mockResolvedValue({ ...RIWAYAT, items: [], total: 0, can_edit: false })
  svc.list.mockImplementation(async (query) => daftar(query.mode, []))
})

describe('PmkPage — tab per role', () => {
  it('pegawai (2) — CR-306: Pengajuan Saya, Perlu Persetujuan; tanpa tab Riwayat PMK & Monitoring', async () => {
    const { wrapper } = await mountPage(Role.PEGAWAI)
    expect(labelTab(wrapper)).toEqual(['Pengajuan Saya', 'Perlu Persetujuan'])
    expect(svc.list.mock.lastCall?.[0]).toMatchObject({ mode: 'saya' })
    expect(svc.riwayat).not.toHaveBeenCalled()
  })

  it('super admin (1) dan admin satker (3) — CR-306: Perlu Persetujuan, Monitoring; tanpa Riwayat PMK & Pengajuan Saya', async () => {
    for (const role of [Role.SUPER_ADMIN, Role.ADMIN_SATKER]) {
      const { wrapper } = await mountPage(role)
      expect(labelTab(wrapper)).toEqual(['Perlu Persetujuan', 'Monitoring'])
      wrapper.unmount()
    }
  })

  it('adalah_pic=false dari server menyembunyikan tab Perlu Persetujuan; true/unknown menampilkannya', async () => {
    svc.opsi.mockResolvedValue({ ...OPSI, adalah_pic: false })
    const { wrapper } = await mountPage(Role.PEGAWAI)
    expect(labelTab(wrapper)).toEqual(['Pengajuan Saya'])
    wrapper.unmount()

    svc.opsi.mockResolvedValue({ ...OPSI, adalah_pic: true })
    const { wrapper: w2 } = await mountPage(Role.PEGAWAI)
    expect(labelTab(w2)).toContain('Perlu Persetujuan')
  })

  it('tombol Ajukan PMK hanya pada tampilan pengajuan dan bila can_create dari server', async () => {
    const { wrapper } = await mountPage(Role.PEGAWAI, '?tab=saya&tampil=riwayat')
    expect(wrapper.find('[data-testid="pmk-tambah"]').exists()).toBe(false)

    await wrapper.get('[data-testid="pmk-tampil"]').findAll('[role="tab"]')[0]!.trigger('click')
    await flushPromises()
    expect(wrapper.find('[data-testid="pmk-tambah"]').exists()).toBe(true)

    svc.opsi.mockResolvedValue({ ...OPSI, can_create: false })
    const { wrapper: w3 } = await mountPage(Role.ADMIN_SATKER, '?tab=admin')
    expect(w3.find('[data-testid="pmk-tambah"]').exists()).toBe(false)
  })
})

describe('PmkPage — menu ⋮ dari server', () => {
  it('urutan AGENTS §1: Edit → Lihat detail → Proses/Setujui/Tolak → Unduh berkas → Hapus (danger)', async () => {
    svc.list.mockImplementation(async (query) =>
      daftar(query.mode, [
        baris(31, {
          aksi: { ubah: true, hapus: true, proses: true },
          aksi_tersedia: ['proses', 'setujui', 'tolak'] as AksiProsesPmk[],
          berkas: { file_kontrak: true, file_paklaring: false, file_surat_phk: true, file_slip_gaji: false },
        }),
      ]),
    )
    const { wrapper } = await mountPage(Role.PEGAWAI, '?tab=pic')

    const aksi = await rowMenuActions(wrapper, 'pmk-actions-31')

    expect(aksi.map((a) => a.key)).toEqual(['edit', 'detail', 'proses', 'setujui', 'tolak', 'berkas:file_kontrak', 'berkas:file_surat_phk', 'hapus'])
    expect(aksi.find((a) => a.key === 'berkas:file_kontrak')?.label).toBe('Unduh Surat kontrak kerja')
    expect(aksi.at(-1)).toMatchObject({ key: 'hapus', danger: true })
    expect(q('[data-testid="pmk-actions-31"]')?.getAttribute('aria-label')).toContain('Aksi untuk PMK')
  })

  it('status Diproses (3): hanya Setujui dan Tolak (aksi_tersedia dari server)', async () => {
    svc.list.mockImplementation(async (query) => daftar(query.mode, [baris(32, { status: 3, aksi: { proses: true }, aksi_tersedia: ['setujui', 'tolak'] as AksiProsesPmk[] })]))
    const { wrapper } = await mountPage(Role.PEGAWAI, '?tab=pic')

    expect((await rowMenuActions(wrapper, 'pmk-actions-32')).map((a) => a.key)).toEqual(['detail', 'setujui', 'tolak'])
  })

  it('tanpa hak: hanya Lihat detail', async () => {
    svc.list.mockImplementation(async (query) => daftar(query.mode, [baris(33)]))
    const { wrapper } = await mountPage(Role.ADMIN_SATKER, '?tab=admin')

    expect((await rowMenuActions(wrapper, 'pmk-actions-33')).map((a) => a.key)).toEqual(['detail'])
  })

  it('Lihat detail membuka route detail', async () => {
    svc.list.mockImplementation(async (query) => daftar(query.mode, [baris(34)]))
    const { wrapper, router } = await mountPage(Role.PEGAWAI, '?tab=saya')

    await selectRowAction(wrapper, 'pmk-actions-34', 'detail')
    await flushPromises()

    expect(router.currentRoute.value.name).toBe('layanan-pmk-detail')
    expect(router.currentRoute.value.params.id).toBe('34')
  })
})

describe('PmkPage — proses PIC', () => {
  beforeEach(() => {
    svc.list.mockImplementation(async (query) => daftar(query.mode, [baris(40, { aksi: { proses: true }, aksi_tersedia: ['proses', 'setujui', 'tolak'] as AksiProsesPmk[] })], false, true))
  })

  it('Proses: dialog konfirmasi, memanggil process("proses") tanpa alasan lalu memuat ulang', async () => {
    svc.process.mockResolvedValue()
    const { wrapper } = await mountPage(Role.PEGAWAI, '?tab=pic')

    await selectRowAction(wrapper, 'pmk-actions-40', 'proses')
    await flushPromises()
    q<HTMLButtonElement>('[data-testid="pmk-proses-confirm"]')!.click()
    await flushPromises()

    expect(svc.process).toHaveBeenCalledWith(40, 'proses', undefined)
    expect(useToast().items.value.map((t) => [t.type, t.message])).toEqual([['success', 'Pengajuan PMK diproses.']])
    expect(q('[data-testid="pmk-notice"]')).toBeNull()
    expect(svc.list.mock.calls.length).toBeGreaterThan(1)
  })

  it('Tolak tanpa alasan tidak terkirim; dengan alasan mengirim reason_note', async () => {
    svc.process.mockResolvedValue()
    const { wrapper } = await mountPage(Role.PEGAWAI, '?tab=pic')

    await selectRowAction(wrapper, 'pmk-actions-40', 'tolak')
    await flushPromises()
    q<HTMLButtonElement>('[data-testid="approval-confirm"]')!.click()
    await flushPromises()
    expect(svc.process).not.toHaveBeenCalled()

    isi('[data-testid="approval-reason"]', 'Berkas tidak lengkap')
    q<HTMLButtonElement>('[data-testid="approval-confirm"]')!.click()
    await flushPromises()

    expect(svc.process).toHaveBeenCalledWith(40, 'tolak', 'Berkas tidak lengkap')
  })

  it('Setujui mengirim aksi setujui; galat 422 status final tampil di dialog', async () => {
    svc.process.mockRejectedValueOnce(apiError(422, { status: ['Pengajuan sudah final.'] }))
    const { wrapper } = await mountPage(Role.PEGAWAI, '?tab=pic')

    await selectRowAction(wrapper, 'pmk-actions-40', 'setujui')
    await flushPromises()
    q<HTMLButtonElement>('[data-testid="approval-confirm"]')!.click()
    await flushPromises()

    expect(svc.process).toHaveBeenCalledWith(40, 'setujui', undefined)
    expect(q('[data-testid="approval-error"]')).not.toBeNull()
  })

  it('403 pada tab PIC → pesan bukan PIC aktif', async () => {
    svc.list.mockRejectedValue(apiError(403))
    await mountPage(Role.PEGAWAI, '?tab=pic')
    expect(q('[data-testid="pmk-error"]')?.textContent).toContain('bukan PIC')
  })
})

describe('PmkPage — unduh berkas dan hapus', () => {
  it('Unduh berkas memanggil service dengan kolom yang dipilih lalu menyimpan berkas', async () => {
    const berkas = { blob: new Blob(['x']), nama: 'k.pdf' }
    svc.berkas.mockResolvedValue(berkas)
    svc.list.mockImplementation(async (query) => daftar(query.mode, [baris(41, { berkas: { file_kontrak: true, file_paklaring: false, file_surat_phk: false, file_slip_gaji: false } })]))
    const { wrapper } = await mountPage(Role.PEGAWAI, '?tab=saya')

    await selectRowAction(wrapper, 'pmk-actions-41', 'berkas:file_kontrak')
    await flushPromises()

    expect(svc.berkas).toHaveBeenCalledWith(41, 'file_kontrak')
    expect(simpanBerkas).toHaveBeenCalledWith(berkas)
  })

  it('404 berkas → pesan baku', async () => {
    svc.berkas.mockRejectedValue(apiError(404))
    svc.list.mockImplementation(async (query) => daftar(query.mode, [baris(42, { berkas: { file_kontrak: true, file_paklaring: false, file_surat_phk: false, file_slip_gaji: false } })]))
    const { wrapper } = await mountPage(Role.PEGAWAI, '?tab=saya')

    await selectRowAction(wrapper, 'pmk-actions-42', 'berkas:file_kontrak')
    await flushPromises()

    expect(useToast().items.value.map((t) => [t.type, t.message])).toEqual([['error', expect.stringContaining('tidak ditemukan')]])
    expect(q('[data-testid="pmk-notice"]')).toBeNull()
  })

  it('Hapus meminta konfirmasi lalu memanggil remove', async () => {
    svc.remove.mockResolvedValue()
    svc.list.mockImplementation(async (query) => daftar(query.mode, [baris(43, { aksi: { hapus: true } })]))
    const { wrapper } = await mountPage(Role.PEGAWAI, '?tab=saya')

    await selectRowAction(wrapper, 'pmk-actions-43', 'hapus')
    await flushPromises()
    expect(svc.remove).not.toHaveBeenCalled()
    ;[...document.body.querySelectorAll<HTMLButtonElement>('button')].find((b) => b.textContent?.includes('Ya, hapus'))?.click()
    await flushPromises()

    expect(svc.remove).toHaveBeenCalledWith(43)
  })
})

describe('PmkPage — riwayat PMK final', () => {
  it('menu ⋮: Unduh arsip untuk semua yang melihat; Kelola arsip → Hapus hanya bila can_edit server', async () => {
    svc.riwayat.mockResolvedValue(RIWAYAT)
    const { wrapper } = await mountPage(Role.SUPER_ADMIN, '?tab=admin&tampil=riwayat')

    expect((await rowMenuActions(wrapper, 'riwayat-pmk-actions-5')).map((a) => a.key)).toEqual(['unduh:9', 'arsip', 'hapus'])

    svc.riwayat.mockResolvedValue({ ...RIWAYAT, can_edit: false })
    const { wrapper: w2 } = await mountPage(Role.PEGAWAI, '?tab=saya&tampil=riwayat')
    expect((await rowMenuActions(w2, 'riwayat-pmk-actions-5')).map((a) => a.key)).toEqual(['unduh:9'])
    expect(w2.find('[data-testid="riwayat-pmk-row-5"]').text()).toContain('SK-PMK-1')
  })

  it('Unduh arsip memanggil service dengan id riwayat dan arsip lalu menyimpan berkas; 404 → pesan baku', async () => {
    const berkas = { blob: new Blob(['x']), nama: 'sk.pdf' }
    svc.riwayat.mockResolvedValue({ ...RIWAYAT, can_edit: false })
    svc.arsip.mockResolvedValueOnce(berkas)
    const { wrapper } = await mountPage(Role.PEGAWAI, '?tab=saya&tampil=riwayat')

    await selectRowAction(wrapper, 'riwayat-pmk-actions-5', 'unduh:9')
    await flushPromises()
    expect(svc.arsip).toHaveBeenCalledWith(5, 9)
    expect(simpanBerkas).toHaveBeenCalledWith(berkas)

    svc.arsip.mockRejectedValueOnce(apiError(404))
    await selectRowAction(wrapper, 'riwayat-pmk-actions-5', 'unduh:9')
    await flushPromises()
    expect(useToast().items.value.map((t) => [t.type, t.message])).toEqual([['error', expect.stringContaining('tidak ditemukan')]])
    expect(q('[data-testid="pmk-notice"]')).toBeNull()
  })

  it('Kelola arsip: tambah arsip memanggil service; galat minimal-satu-arsip tampil per kolom', async () => {
    svc.riwayat.mockResolvedValue(RIWAYAT)
    svc.hapusArsip.mockRejectedValueOnce(apiError(422, { arsip: ['Minimal satu arsip SK harus tersisa.'] }))
    const { wrapper } = await mountPage(Role.SUPER_ADMIN, '?tab=admin&tampil=riwayat')

    await selectRowAction(wrapper, 'riwayat-pmk-actions-5', 'arsip')
    await flushPromises()
    expect(q('[data-testid="arsip-pmk-list"]')?.textContent).toContain('sk.pdf')

    q<HTMLButtonElement>('[data-testid="arsip-pmk-hapus-9"]')!.click()
    await flushPromises()
    ;[...document.body.querySelectorAll<HTMLButtonElement>('button')].find((b) => b.textContent?.includes('Ya, hapus'))?.click()
    await flushPromises()

    expect(svc.hapusArsip).toHaveBeenCalledWith(5, 9)
    expect(q('[data-testid="arsip-pmk-error"]')?.textContent).toContain('Minimal satu arsip')
  })

  it('Hapus riwayat meminta konfirmasi lalu memanggil hapusRiwayat', async () => {
    svc.riwayat.mockResolvedValue(RIWAYAT)
    svc.hapusRiwayat.mockResolvedValue()
    const { wrapper } = await mountPage(Role.SUPER_ADMIN, '?tab=admin&tampil=riwayat')

    await selectRowAction(wrapper, 'riwayat-pmk-actions-5', 'hapus')
    await flushPromises()
    ;[...document.body.querySelectorAll<HTMLButtonElement>('button')].find((b) => b.textContent?.includes('Ya, hapus'))?.click()
    await flushPromises()

    expect(svc.hapusRiwayat).toHaveBeenCalledWith(5)
  })

  it('keadaan kosong berbahasa Indonesia', async () => {
    const { wrapper } = await mountPage(Role.PEGAWAI, '?tab=saya&tampil=riwayat')
    expect(wrapper.find('[data-testid="riwayat-pmk-empty"]').text()).toContain('Belum ada riwayat PMK')
  })
})

describe('PmkPage — V5 (CR-252)', () => {
  const subjudul = () => q('[data-testid="pmk-page"] h2 + p')?.textContent?.trim()
  const klikTab = async (wrapper: Awaited<ReturnType<typeof mountPage>>['wrapper'], label: string) => {
    await wrapper.findAll('[role="tab"]').find((t) => t.text() === label)?.trigger('click')
    await flushPromises()
  }

  it('kartu "Daftar PMK" dengan subjudul = judul seksi per tab (D-6 / B-10); h1 modul tetap ada', async () => {
    const { wrapper } = await mountPage(Role.PEGAWAI, '?tab=saya&tampil=riwayat')
    expect(q('h1')?.textContent?.trim()).toBe('Peninjauan Masa Kerja (PMK)')
    expect(q('[data-testid="pmk-page"] h2')?.textContent).toBe('Daftar PMK')
    expect(wrapper.get('[data-testid="pmk-tabs"]').attributes('role')).toBe('tablist')
    expect(subjudul()).toBe('Riwayat PMK')
    await klikTab(wrapper, 'Pengajuan')
    expect(subjudul()).toBe('Pengajuan PMK Saya')
    await klikTab(wrapper, 'Perlu Persetujuan')
    expect(subjudul()).toBe('Antrean Persetujuan PMK')
    wrapper.unmount()
    document.body.innerHTML = ''
    const admin = await mountPage(Role.SUPER_ADMIN, '?tab=admin')
    expect(subjudul()).toBe('Monitoring PMK')
    admin.wrapper.unmount()
  })

  it('toolbar — CR-306: Status + cari di kiri, Ajukan PMK di kanan; Status hanya pada tampilan pengajuan', async () => {
    svc.list.mockImplementation(async (query) => daftar(query.mode, [], true))
    const { wrapper } = await mountPage(Role.PEGAWAI, '?tab=saya&tampil=riwayat')
    expect(labelTab(wrapper)).toEqual(['Pengajuan Saya', 'Perlu Persetujuan'])
    const toolbar = wrapper.get('[data-testid="pmk-filter"]')
    expect(toolbar.find('[data-testid="pmk-status"]').exists()).toBe(false)
    expect(toolbar.find('[data-testid="pmk-tambah"]').exists()).toBe(false)
    await klikTab(wrapper, 'Pengajuan')
    expect(toolbar.find('[data-slot="right"] [data-testid="pmk-tambah"]').exists()).toBe(true)
    expect(toolbar.find('[data-slot="left"] [data-testid="pmk-status"]').exists()).toBe(true)
    expect(toolbar.find('[data-slot="left"] [data-testid="pmk-cari"]').exists()).toBe(true)
    expect(toolbar.find('[data-slot="left"] [data-testid="pmk-tambah"]').exists()).toBe(false)
  })

  it('D-10: tab Pengajuan Saya punya cari instansi (dikirim sebagai search); Riwayat pegawai tanpa cari, admin cari nama atau NIP (CR-396)', async () => {
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] })
    const { wrapper } = await mountPage(Role.PEGAWAI, '?tab=saya&tampil=riwayat')
    expect(wrapper.find('[data-testid="pmk-cari"]').exists()).toBe(false)
    await klikTab(wrapper, 'Pengajuan')
    const cari = wrapper.get('[data-testid="pmk-cari"]')
    expect(cari.attributes('placeholder')).toBe('Cari instansi')
    await cari.setValue('PT Contoh')
    await vi.advanceTimersByTimeAsync(300)
    await flushPromises()
    expect(svc.list.mock.lastCall?.[0]).toMatchObject({ mode: 'saya', search: 'PT Contoh', page: 1 })
    vi.useRealTimers()
    wrapper.unmount()
    document.body.innerHTML = ''

    const admin = await mountPage(Role.SUPER_ADMIN, '?tab=admin&tampil=riwayat')
    expect(admin.wrapper.get('[data-testid="pmk-cari"]').attributes('placeholder')).toBe('Cari nama atau NIP')
    expect(admin.wrapper.find('[data-testid="pmk-status"]').exists()).toBe(false)
  })

  it('kosong: Pengajuan Saya punya baris kedua (B-10); tab lain tanpa; dengan filter = "no-result" tanpa baris kedua', async () => {
    const { wrapper } = await mountPage(Role.PEGAWAI, '?tab=saya')
    const kosong = () => wrapper.get('[data-testid="pmk-empty"] [data-ui="state-message"]')
    expect(kosong().attributes('data-state')).toBe('no-data')
    expect(kosong().text()).toContain('Belum ada pengajuan PMK.')
    expect(kosong().text()).toContain('Pengajuan PMK yang Anda buat akan tampil di sini.')
    await wrapper.get('[data-testid="pmk-status"] select').setValue('1')
    await flushPromises()
    expect(kosong().attributes('data-state')).toBe('no-result')
    expect(kosong().text()).not.toContain('akan tampil di sini')
    await klikTab(wrapper, 'Perlu Persetujuan')
    expect(kosong().text()).toContain('Tidak ada pengajuan yang menunggu proses PIC.')
    expect(kosong().text()).not.toContain('akan tampil di sini')
    await klikTab(wrapper, 'Pengajuan Saya')
    await klikTab(wrapper, 'Riwayat SK')
    expect(wrapper.get('[data-testid="riwayat-pmk-empty"] [data-ui="state-message"]').text()).toContain('Belum ada riwayat PMK.')
  })

  it('memuat = skeleton; galat muat = State Message + "Muat Ulang" yang memuat ulang', async () => {
    svc.list.mockReturnValueOnce(new Promise(() => undefined))
    const memuat = await mountPage(Role.PEGAWAI, '?tab=saya')
    expect(memuat.wrapper.find('[data-testid="pmk-memuat"] [data-ui="table-skeleton"]').exists()).toBe(true)
    memuat.wrapper.unmount()
    document.body.innerHTML = ''

    svc.list.mockRejectedValueOnce(apiError(500))
    const { wrapper } = await mountPage(Role.SUPER_ADMIN, '?tab=admin')
    expect(wrapper.get('[data-testid="pmk-error"] [data-ui="state-message"]').attributes('role')).toBe('alert')
    expect(wrapper.find('[data-testid="pmk-table"]').exists()).toBe(false)
    const sebelum = svc.list.mock.calls.length
    await wrapper.get('[data-testid="pmk-muat-ulang"]').trigger('click')
    await flushPromises()
    expect(svc.list.mock.calls.length).toBe(sebelum + 1)
    expect(wrapper.find('[data-testid="pmk-error"]').exists()).toBe(false)
  })

  it('tabel: kolom tetap (K6), periode tanggal penuh, baris "Ditolak: <alasan>", menu tetap ⋮', async () => {
    svc.list.mockImplementation(async (query) => daftar(query.mode, [baris(3, { status: 2, reason_note: 'Berkas tidak lengkap', label_status: 'Ditolak', nada_status: 'danger' })]))
    const { wrapper } = await mountPage(Role.SUPER_ADMIN, '?tab=admin')
    expect(wrapper.findAll('[data-testid="pmk-table"] thead th').map((th) => th.text())).toEqual(['Pegawai', 'Jenis', 'Instansi', 'Periode', 'Masa Kerja', 'Status', 'Aksi'])
    const teks = wrapper.get('[data-testid="pmk-row-3"]').text()
    expect(teks).toContain('1 Januari 2001 s.d. 30 Juni 2003')
    expect(teks).toContain('Ditolak: Berkas tidak lengkap')
    expect(q('[data-testid="pmk-actions-3"]')?.getAttribute('aria-haspopup')).toBe('menu')
  })

  it('Proses: dialog V5 berlabel judul, fokus di dalam dialog; Esc menutup', async () => {
    svc.list.mockImplementation(async (query) => daftar(query.mode, [baris(7, { nama: 'Budi Santoso', aksi: { proses: true }, aksi_tersedia: ['proses'] as AksiProsesPmk[] })]))
    const { wrapper } = await mountPage(Role.PEGAWAI, '?tab=pic')
    await selectRowAction(wrapper, 'pmk-actions-7', 'proses')
    await flushPromises()
    const dialog = q('[data-testid="pmk-proses-dialog"]') as HTMLElement
    expect(dialog.getAttribute('role')).toBe('dialog')
    expect(document.getElementById(dialog.getAttribute('aria-labelledby') ?? '')?.textContent).toBe('Proses PMK Budi Santoso')
    expect(document.getElementById(dialog.getAttribute('aria-describedby') ?? '')?.textContent?.trim()).toBe('Pengajuan ditandai sedang diproses PIC dan pemohon diberi tahu.')
    expect(dialog.contains(document.activeElement)).toBe(true)
    ;(document.activeElement ?? dialog).dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', code: 'Escape', bubbles: true, cancelable: true }))
    await flushPromises()
    expect(q('[data-testid="pmk-proses-dialog"]')).toBeNull()
    expect(svc.process).not.toHaveBeenCalled()
  })

  it('Kelola arsip V5: Unduh per arsip di dalam dialog (D-3) memakai endpoint arsip; satu unduhan sekaligus; galat tampil', async () => {
    svc.riwayat.mockResolvedValue({ ...RIWAYAT, items: [{ ...RIWAYAT.items[0], arsip: [{ id_attachment: 9, display_name: 'sk.pdf' }, { id_attachment: 10, display_name: 'sk-lampiran.png' }] }] })
    let selesai: (v: unknown) => void = () => undefined
    svc.arsip.mockReturnValueOnce(new Promise((r) => (selesai = r)) as never)
    const { wrapper } = await mountPage(Role.SUPER_ADMIN, '?tab=admin&tampil=riwayat')
    await selectRowAction(wrapper, 'riwayat-pmk-actions-5', 'arsip')
    await flushPromises()

    const dialog = q('[data-testid="arsip-pmk-dialog"]') as HTMLElement
    expect(dialog.getAttribute('role')).toBe('dialog')
    expect(q('[data-testid="arsip-pmk-berkas-9-nama"]')?.textContent).toBe('sk.pdf')
    expect(q('[data-testid="arsip-pmk-berkas-9-meta"]')?.textContent).toBe('PDF')
    expect(q('[data-testid="arsip-pmk-berkas-10-meta"]')?.textContent).toBe('PNG')
    expect(q('[data-testid="arsip-pmk-hapus-9"]')?.textContent).toContain('Hapus')
    expect(dialog.querySelector('[data-testid="file-dropzone"]')).not.toBeNull()

    const unduh9 = q<HTMLButtonElement>('[data-testid="arsip-pmk-berkas-9-unduh"]')!
    expect(unduh9.getAttribute('aria-label')).toBe('Unduh sk.pdf')
    unduh9.click()
    unduh9.click()
    q<HTMLButtonElement>('[data-testid="arsip-pmk-berkas-10-unduh"]')?.click()
    await flushPromises()
    expect(svc.arsip).toHaveBeenCalledTimes(1)
    expect(svc.arsip).toHaveBeenCalledWith(5, 9)
    // R1 F-4: selama satu arsip diunduh, tombol Hapus nonaktif.
    expect(q<HTMLButtonElement>('[data-testid="arsip-pmk-hapus-9"]')?.disabled).toBe(true)
    expect(q<HTMLButtonElement>('[data-testid="arsip-pmk-hapus-10"]')?.disabled).toBe(true)
    selesai({ blob: new Blob(['x']), nama: 'sk.pdf' })
    await flushPromises()
    expect(q<HTMLButtonElement>('[data-testid="arsip-pmk-hapus-9"]')?.disabled).toBe(false)
    expect(vi.mocked(simpanBerkas)).toHaveBeenCalledTimes(1)

    svc.arsip.mockRejectedValueOnce(apiError(404))
    q<HTMLButtonElement>('[data-testid="arsip-pmk-berkas-10-unduh"]')!.click()
    await flushPromises()
    expect(svc.arsip).toHaveBeenLastCalledWith(5, 10)
    expect(q('[data-testid="arsip-pmk-error"]')?.textContent).toContain('tidak ditemukan')
  })
})

describe('PmkPage — kosong tidak tampil sebelum data dimuat (CR-267)', () => {
  async function mountTanpaTunggu() {
    loginAs(Role.PEGAWAI as never)
    const router = createShellRouter()
    router.addRoute({ path: '/layanan/pmk', name: 'layanan-pmk', component: PmkPage })
    await router.push('/layanan/pmk?tab=saya')
    await router.isReady()
    return mount(PmkPage, { global: { plugins: [router] }, attachTo: document.body })
  }

  it('daftar tertunda: bukan teks kosong; sesudah respons kosong: teks kosong tampil', async () => {
    let selesai!: (v: PmkListResponse) => void
    svc.list.mockReturnValue(new Promise((r) => (selesai = r)))
    const w = await mountTanpaTunggu()
    expect(w.find('[data-testid="pmk-empty"]').exists()).toBe(false)
    await flushPromises()
    expect(w.find('[data-testid="pmk-empty"]').exists()).toBe(false)

    selesai({ items: [], total: 0, page: 1, per_page: 20, mode: 'saya', can_create: true, can_process: false } as PmkListResponse)
    await flushPromises()
    expect(w.find('[data-testid="pmk-empty"]').exists()).toBe(true)
  })

  it('galat muat: hanya galat, tanpa teks kosong', async () => {
    svc.list.mockRejectedValue(apiError(500))
    const w = await mountTanpaTunggu()
    await flushPromises()
    expect(w.find('[data-testid="pmk-error"]').exists()).toBe(true)
    expect(w.find('[data-testid="pmk-empty"]').exists()).toBe(false)
  })
})

describe('PmkPage — CR-306 gabung Riwayat PMK ke Monitoring + pemilih tampilan', () => {
  const pilihTampil = async (wrapper: Awaited<ReturnType<typeof mountPage>>['wrapper'], label: 'Pengajuan' | 'Riwayat SK') => {
    await wrapper.get('[data-testid="pmk-tampil"]').findAll('[role="tab"]').find((t) => t.text() === label)!.trigger('click')
    await flushPromises()
  }

  it.each([Role.SUPER_ADMIN, Role.ADMIN_SATKER])('role %i: Monitoring punya pemilih Pengajuan | Riwayat SK; Riwayat SK memuat GET pmk & tersimpan di URL', async (role) => {
    svc.riwayat.mockResolvedValue(RIWAYAT)
    const { wrapper, router } = await mountPage(role, '?tab=admin')
    const pemilih = wrapper.get('[data-testid="pmk-tampil"]')
    expect(pemilih.findAll('[role="tab"]').map((t) => t.text())).toEqual(['Pengajuan', 'Riwayat SK'])
    expect(pemilih.find('[aria-selected="true"]').text()).toBe('Pengajuan')
    expect(svc.list.mock.lastCall?.[0]).toMatchObject({ mode: 'admin' })
    expect(svc.riwayat).not.toHaveBeenCalled()

    await pilihTampil(wrapper, 'Riwayat SK')
    expect(router.currentRoute.value.query).toMatchObject({ tab: 'admin', tampil: 'riwayat' })
    expect(svc.riwayat).toHaveBeenCalledTimes(1)
    expect(wrapper.find('[data-testid="riwayat-pmk-row-5"]').exists()).toBe(true)
    expect(wrapper.find('[data-testid="pmk-status"]').exists()).toBe(false)
    expect(wrapper.get('[data-testid="pmk-cari"]').attributes('placeholder')).toBe('Cari nama atau NIP')

    await pilihTampil(wrapper, 'Pengajuan')
    expect(router.currentRoute.value.query.tampil).toBeUndefined()
    expect(wrapper.find('[data-testid="pmk-status"]').exists()).toBe(true)
    wrapper.unmount()
  })

  it('role 2: Pengajuan Saya punya pemilih yang sama; Riwayat SK miliknya tanpa cari (seperti main)', async () => {
    svc.riwayat.mockResolvedValue({ ...RIWAYAT, can_edit: false })
    const { wrapper } = await mountPage(Role.PEGAWAI)
    await pilihTampil(wrapper, 'Riwayat SK')
    expect(svc.riwayat).toHaveBeenCalled()
    expect(wrapper.find('[data-testid="riwayat-pmk-row-5"]').exists()).toBe(true)
    expect(wrapper.find('[data-testid="pmk-cari"]').exists()).toBe(false)
    expect((await rowMenuActions(wrapper, 'riwayat-pmk-actions-5')).map((a) => a.key)).toEqual(['unduh:9'])
  })

  it('tab Perlu Persetujuan tanpa pemilih tampilan (tetap)', async () => {
    const { wrapper } = await mountPage(Role.PEGAWAI, '?tab=pic')
    expect(wrapper.find('[data-testid="pmk-tampil"]').exists()).toBe(false)
    expect(svc.list.mock.lastCall?.[0]).toMatchObject({ mode: 'pic' })
  })

  it.each([
    [Role.PEGAWAI, 'saya'],
    [Role.SUPER_ADMIN, 'admin'],
    [Role.ADMIN_SATKER, 'admin'],
  ])('tautan lama ?tab=riwayat (role %i) → tab %s + tampil=riwayat, tanpa 404', async (role, tabSetara) => {
    svc.riwayat.mockResolvedValue(RIWAYAT)
    const { wrapper, router } = await mountPage(role, '?tab=riwayat')
    expect(router.currentRoute.value.query).toMatchObject({ tab: tabSetara, tampil: 'riwayat' })
    expect(wrapper.find('[data-testid="riwayat-pmk-row-5"]').exists()).toBe(true)
    expect(svc.list).not.toHaveBeenCalled()
    wrapper.unmount()
  })

  it('ganti tampilan mengosongkan data lama: selama Riwayat SK memuat tabel pengajuan lama tidak tampil (CR-289)', async () => {
    svc.list.mockImplementation(async (query) => daftar(query.mode, [baris(50)]))
    let lepas!: (v: RiwayatPmkResponse) => void
    svc.riwayat.mockReturnValue(new Promise((r) => (lepas = r)))
    const { wrapper } = await mountPage(Role.SUPER_ADMIN, '?tab=admin')
    expect(wrapper.find('[data-testid="pmk-row-50"]').exists() || wrapper.text().includes('PT Contoh')).toBe(true)
    await pilihTampil(wrapper, 'Riwayat SK')
    expect(wrapper.text()).not.toContain('PT Contoh')
    expect(wrapper.find('[data-testid="riwayat-pmk-empty"]').exists()).toBe(false)
    lepas(RIWAYAT)
    await flushPromises()
    expect(wrapper.find('[data-testid="riwayat-pmk-row-5"]').exists()).toBe(true)
  })
})

describe('PmkPage — CR-396 (U-49)', () => {
  it('Riwayat SK: nama pegawai tampil dan pencarian dikirim sebagai search', async () => {
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] })
    const { wrapper } = await mountPage(Role.SUPER_ADMIN, '?tab=admin&tampil=riwayat')
    await wrapper.get('[data-testid="pmk-cari"]').setValue('Budi')
    await vi.advanceTimersByTimeAsync(300)
    await flushPromises()
    vi.useRealTimers()
    expect(svc.riwayat.mock.lastCall?.[0]).toMatchObject({ search: 'Budi', page: 1 })
    expect(svc.riwayat.mock.lastCall?.[0]).not.toHaveProperty('nip')
  })
})
